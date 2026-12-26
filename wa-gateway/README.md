# Hermes Built-in WhatsApp Web Gateway

Gateway WhatsApp Web Multi-Device (WAHA-compatible REST API) berbasis Node.js + Baileys untuk Qorvanta Hermes.

## Menjalankan Gateway di KiosPanel / Local

```bash
cd wa-gateway
npm install
node server.js
```

Secara default gateway berjalan pada port `3001` (`http://127.0.0.1:3001`).

Jika ingin dijalankan bersamaan dengan Laravel dalam satu startup command KiosPanel:

```bash
(cd wa-gateway && ([ -d node_modules ] || npm install --omit=dev) && PORT=3001 node server.js &) && php -S 0.0.0.0:${PORT:-${SERVER_PORT:-3000}} -t public
```

Environment variables opsional:
- `WA_GATEWAY_PORT=3001`
- `HERMES_WA_API_KEY=` (jika diisi, isi token yang sama di `/admin` -> System WhatsApp Gateway)
