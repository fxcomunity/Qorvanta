const express = require('express');
const fs = require('fs');
const path = require('path');
const pino = require('pino');
const QRCode = require('qrcode');
const {
    default: makeWASocket,
    Browsers,
    DisconnectReason,
    fetchLatestBaileysVersion,
    useMultiFileAuthState,
} = require('@whiskeysockets/baileys');

const PORT = Number(process.env.WA_GATEWAY_PORT || process.env.PORT || 3001);
const HOST = process.env.WA_GATEWAY_HOST || '0.0.0.0';
const API_KEY = (process.env.HERMES_WA_API_KEY || '').trim();
const SESSIONS_ROOT = path.join(__dirname, 'sessions');

fs.mkdirSync(SESSIONS_ROOT, { recursive: true });

const app = express();
app.use(express.json({ limit: '1mb' }));

const logger = pino({ level: process.env.LOG_LEVEL || 'warn' });

/** @type {Map<string, {
 *   name: string,
 *   sock: any,
 *   status: 'STARTING' | 'SCAN_QR_CODE' | 'WORKING' | 'STOPPED',
 *   qrText: string | null,
 *   qrDataUri: string | null,
 *   pairingCode: string | null,
 *   lastError: string | null,
 *   startingPromise: Promise<any> | null,
 *   me: any
 * }>} */
const sessions = new Map();

function sanitizeSessionName(raw) {
    const cleaned = String(raw || 'default').replace(/[^a-zA-Z0-9_-]/g, '');
    return cleaned || 'default';
}

function normalizeJid(input) {
    const raw = String(input || '').trim();
    if (!raw) return '';
    if (raw.endsWith('@s.whatsapp.net') || raw.endsWith('@g.us')) {
        return raw;
    }
    const digits = raw.replace(/@c\.us$/i, '').replace(/\D+/g, '');
    if (!digits) return '';
    return `${digits}@s.whatsapp.net`;
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

// Optional API key authentication middleware
app.use((req, res, next) => {
    if (req.path === '/health') return next();
    if (!API_KEY) return next();

    const headerKey = String(req.headers['x-api-key'] || '').trim();
    const auth = String(req.headers.authorization || '').trim();
    const bearer = auth.toLowerCase().startsWith('bearer ') ? auth.slice(7).trim() : '';

    if (headerKey === API_KEY || bearer === API_KEY) {
        return next();
    }

    return res.status(401).json({ ok: false, error: 'Unauthorized WhatsApp Gateway API Key' });
});

async function startSession(rawName, forceFresh = false) {
    const name = sanitizeSessionName(rawName);
    const existing = sessions.get(name);

    if (!forceFresh && existing && existing.status === 'WORKING' && existing.sock) {
        return existing;
    }

    if (!forceFresh && existing && existing.startingPromise) {
        return existing.startingPromise;
    }

    const sessionDir = path.join(SESSIONS_ROOT, name);
    fs.mkdirSync(sessionDir, { recursive: true });

    const stateObj = existing || {
        name,
        sock: null,
        status: 'STARTING',
        qrText: null,
        qrDataUri: null,
        pairingCode: null,
        lastError: null,
        startingPromise: null,
        me: null,
    };

    stateObj.status = 'STARTING';
    stateObj.lastError = null;
    sessions.set(name, stateObj);

    const boot = (async () => {
        try {
            if (stateObj.sock) {
                try { stateObj.sock.end(undefined); } catch {}
            }

            const { state, saveCreds } = await useMultiFileAuthState(sessionDir);
            let version;
            try {
                const latest = await fetchLatestBaileysVersion();
                version = latest.version;
            } catch {
                version = undefined;
            }

            const sock = makeWASocket({
                ...(version ? { version } : {}),
                auth: state,
                logger,
                printQRInTerminal: false,
                browser: Browsers.ubuntu('Qorvanta Hermes'),
                connectTimeoutMs: 25000,
                syncFullHistory: false,
            });

            stateObj.sock = sock;

            sock.ev.on('creds.update', saveCreds);

            sock.ev.on('connection.update', async (update) => {
                const { connection, lastDisconnect, qr } = update;

                if (qr) {
                    try {
                        stateObj.qrText = qr;
                        stateObj.qrDataUri = await QRCode.toDataURL(qr, {
                            width: 320,
                            margin: 2,
                            color: { dark: '#000000', light: '#ffffff' },
                        });
                        stateObj.status = 'SCAN_QR_CODE';
                        stateObj.lastError = null;
                    } catch (err) {
                        stateObj.lastError = err.message;
                    }
                }

                if (connection === 'open') {
                    stateObj.status = 'WORKING';
                    stateObj.qrText = null;
                    stateObj.qrDataUri = null;
                    stateObj.pairingCode = null;
                    stateObj.lastError = null;
                    stateObj.me = sock.user || null;
                }

                if (connection === 'close') {
                    const statusCode = lastDisconnect?.error?.output?.statusCode;
                    const errMsg = lastDisconnect?.error?.message || 'Connection closed';
                    const loggedOut = statusCode === DisconnectReason.loggedOut || statusCode === 401;

                    if (loggedOut) {
                        stateObj.status = 'STOPPED';
                        stateObj.qrText = null;
                        stateObj.qrDataUri = null;
                        stateObj.pairingCode = null;
                        stateObj.me = null;
                        stateObj.lastError = 'Perangkat keluar (logged out). Scan ulang QR untuk menyambungkan.';
                        try { fs.rmSync(sessionDir, { recursive: true, force: true }); } catch {}
                    } else {
                        // Automatically reconnect on stream restart (e.g. 515 right after QR scan)
                        stateObj.status = 'STARTING';
                        stateObj.lastError = null;
                        setTimeout(() => {
                            startSession(name, true).catch(() => {});
                        }, 1200);
                    }
                }
            });

            return stateObj;
        } catch (err) {
            stateObj.status = 'STOPPED';
            stateObj.lastError = err.message || 'Failed to start WA socket';
            throw err;
        } finally {
            stateObj.startingPromise = null;
        }
    })();

    stateObj.startingPromise = boot;
    return boot;
}

app.get('/health', (_req, res) => {
    const summary = Array.from(sessions.values()).map((s) => ({
        name: s.name,
        status: s.status,
        me: s.me?.id || null,
    }));
    res.json({ ok: true, service: 'hermes-wa-gateway', sessions: summary });
});

app.post('/api/sessions', async (req, res) => {
    try {
        const name = sanitizeSessionName(req.body?.name || 'default');
        const sess = await startSession(name);
        res.json({ name: sess.name, status: sess.status });
    } catch (err) {
        res.status(500).json({ ok: false, error: err.message });
    }
});

app.post('/api/sessions/:session/start', async (req, res) => {
    try {
        const sess = await startSession(req.params.session);
        res.json({ name: sess.name, status: sess.status });
    } catch (err) {
        res.status(500).json({ ok: false, error: err.message });
    }
});

app.get('/api/sessions/:session', (req, res) => {
    const name = sanitizeSessionName(req.params.session);
    const sess = sessions.get(name);
    if (!sess) {
        return res.json({ name, status: 'STOPPED', me: null });
    }
    return res.json({
        name: sess.name,
        status: sess.status,
        me: sess.me,
        lastError: sess.lastError,
    });
});

app.get('/api/:session/auth/qr', async (req, res) => {
    try {
        const name = sanitizeSessionName(req.params.session);
        const sess = await startSession(name);

        // Wait up to 12 seconds for WhatsApp Web to emit QR or become WORKING.
        for (let i = 0; i < 48; i++) {
            if (sess.status === 'WORKING' || sess.qrDataUri) {
                break;
            }
            if (sess.status === 'STOPPED' && sess.lastError) {
                break;
            }
            await sleep(250);
        }

        if (sess.status === 'WORKING') {
            return res.json({
                ok: true,
                status: 'WORKING',
                message: 'WhatsApp sudah terhubung.',
                me: sess.me,
            });
        }

        if (!sess.qrDataUri) {
            return res.status(503).json({
                ok: false,
                status: sess.status,
                error: sess.lastError || 'QR belum siap dari WhatsApp server, silakan coba lagi.',
            });
        }

        if (req.query.format === 'image' && String(req.headers.accept || '').includes('image/')) {
            const b64 = sess.qrDataUri.split(',')[1];
            res.setHeader('Content-Type', 'image/png');
            return res.send(Buffer.from(b64, 'base64'));
        }

        return res.json({
            ok: true,
            status: sess.status,
            mimetype: 'image/png',
            data: sess.qrDataUri,
            qr: sess.qrText,
        });
    } catch (err) {
        return res.status(500).json({ ok: false, error: err.message });
    }
});

app.post('/api/:session/auth/request-code', async (req, res) => {
    try {
        const name = sanitizeSessionName(req.params.session);
        const digits = String(req.body?.phoneNumber || '').replace(/\D+/g, '');
        if (digits.length < 9) {
            return res.status(422).json({ ok: false, error: 'Nomor WhatsApp tidak valid.' });
        }

        // Fresh socket without existing creds ensures clean pairing code handshake.
        const sessionDir = path.join(SESSIONS_ROOT, name);
        if (!sessions.has(name) || sessions.get(name)?.status !== 'WORKING') {
            try { fs.rmSync(sessionDir, { recursive: true, force: true }); } catch {}
        }

        const sess = await startSession(name, true);
        if (sess.status === 'WORKING') {
            return res.json({ ok: true, status: 'WORKING', code: '', message: 'Sudah terhubung.' });
        }

        // Wait briefly for socket handshake / QR emission before requesting pairing code.
        for (let i = 0; i < 24; i++) {
            if (sess.sock && (sess.status === 'SCAN_QR_CODE' || i >= 8)) {
                break;
            }
            await sleep(250);
        }

        const rawCode = await sess.sock.requestPairingCode(digits);
        const formatted = String(rawCode).match(/.{1,4}/g)?.join('-') || String(rawCode);
        sess.pairingCode = formatted;

        return res.json({
            ok: true,
            code: formatted,
            phoneNumber: digits,
        });
    } catch (err) {
        return res.status(500).json({ ok: false, error: err.message || 'Gagal meminta pairing code.' });
    }
});

app.post('/api/sendText', async (req, res) => {
    try {
        const name = sanitizeSessionName(req.body?.session || 'default');
        const jid = normalizeJid(req.body?.chatId || req.body?.phoneNumber || '');
        const text = String(req.body?.text || '');

        if (!jid || !text) {
            return res.status(422).json({ ok: false, error: 'chatId dan text wajib diisi.' });
        }

        let sess = sessions.get(name);
        if (!sess || sess.status !== 'WORKING') {
            // Try restoring saved session from disk if available
            const sessionDir = path.join(SESSIONS_ROOT, name);
            if (fs.existsSync(path.join(sessionDir, 'creds.json'))) {
                sess = await startSession(name);
                for (let i = 0; i < 24; i++) {
                    if (sess.status === 'WORKING') break;
                    await sleep(250);
                }
            }
        }

        if (!sess || sess.status !== 'WORKING' || !sess.sock) {
            return res.status(409).json({
                ok: false,
                error: `Session [${name}] belum tersambung (status: ${sess?.status || 'STOPPED'}). Silakan scan QR terlebih dahulu.`,
            });
        }

        const result = await sess.sock.sendMessage(jid, { text });
        return res.json({ ok: true, id: result?.key?.id || null });
    } catch (err) {
        return res.status(500).json({ ok: false, error: err.message });
    }
});

app.post('/api/:session/logout', async (req, res) => {
    const name = sanitizeSessionName(req.params.session);
    const sess = sessions.get(name);
    if (sess?.sock) {
        try { await sess.sock.logout(); } catch {}
        try { sess.sock.end(undefined); } catch {}
    }
    sessions.delete(name);
    try { fs.rmSync(path.join(SESSIONS_ROOT, name), { recursive: true, force: true }); } catch {}
    res.json({ ok: true, name, status: 'STOPPED' });
});

// Auto-restore saved sessions on startup
for (const entry of fs.readdirSync(SESSIONS_ROOT, { withFileTypes: true })) {
    if (entry.isDirectory() && fs.existsSync(path.join(SESSIONS_ROOT, entry.name, 'creds.json'))) {
        startSession(entry.name).catch(() => {});
    }
}

app.listen(PORT, HOST, () => {
    console.log(`Hermes WhatsApp Gateway listening on http://${HOST}:${PORT}`);
});
