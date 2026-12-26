<?php

namespace App\Http\Controllers;

use App\Models\WhatsappConnection;
use App\Models\Workspace;
use App\Services\AuditLogService;
use App\Services\PlatformControlService;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class WhatsAppController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $whatsApp,
        private readonly PlatformControlService $platformControl,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        $ready = $this->whatsApp->isReady();

        $connections = $ready
            ? WhatsappConnection::query()
                ->where('workspace_id', $workspace->id)
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->get()
            : collect();

        $systemGateway = $this->platformControl->all()['whatsapp_system_gateway'] ?? [];
        $systemHealth = $this->whatsApp->checkGatewayHealth(
            $systemGateway['gateway_url'] ?? null,
            (string) ($systemGateway['driver'] ?? 'waha'),
            (string) ($systemGateway['api_token'] ?? ''),
        );
        $diagnostics = $this->whatsApp->environmentDiagnostics();

        return view('whatsapp.index', [
            'ready' => $ready,
            'connections' => $connections,
            'systemGateway' => $systemGateway,
            'systemHealth' => $systemHealth,
            'diagnostics' => $diagnostics,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $this->whatsApp->isReady()) {
            return back()->withErrors(['whatsapp' => 'Tabel whatsapp_connections belum dimigrasi. Jalankan migrasi di Admin Panel.']);
        }

        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $validated = $request->validate([
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'gateway_mode' => ['nullable', 'in:system,custom'],
            'driver' => ['nullable', 'in:waha,evolution,fonnte,wablas,cloud_api,webhook'],
            'gateway_url' => ['nullable', 'url', 'max:500'],
            'session_name' => ['nullable', 'string', 'max:120'],
            'phone_number' => ['required', 'string', 'min:8', 'max:32'],
            'api_token' => ['nullable', 'string', 'max:500'],
            'link_method' => ['required', 'in:qr,code,direct'],
        ]);

        $systemGateway = $this->platformControl->all()['whatsapp_system_gateway'] ?? [];
        $mode = $validated['gateway_mode'] ?? 'custom';

        if ($mode === 'system' && empty($systemGateway['gateway_url'])) {
            return back()->withInput()->withErrors([
                'gateway_mode' => 'Gateway sistem belum dikonfigurasi oleh Admin. Gunakan gateway Punya Sendiri.',
            ]);
        }

        if ($mode === 'custom' && in_array($validated['driver'] ?? 'waha', ['waha', 'evolution', 'webhook', 'cloud_api'], true) && empty($validated['gateway_url'])) {
            return back()->withInput()->withErrors([
                'gateway_url' => 'URL Gateway wajib diisi untuk driver '.$validated['driver'].'.',
            ]);
        }

        if ($mode === 'custom' && ! empty($validated['gateway_url'])) {
            try {
                app(\App\Services\UrlSafetyService::class)->assertSafeExternalUrl($validated['gateway_url'], 'WhatsApp Gateway URL');
            } catch (\InvalidArgumentException $e) {
                return back()->withInput()->withErrors(['gateway_url' => $e->getMessage()]);
            }
        }

        $phone = $this->whatsApp->normalizePhone($validated['phone_number']);
        if (strlen($phone) < 9) {
            return back()->withInput()->withErrors(['phone_number' => 'Nomor WhatsApp tidak valid (contoh: 081234567890 atau 6281234567890).']);
        }

        $sysSession = trim((string) ($systemGateway['session_name'] ?? 'auto'));
        $attributes = [
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'label' => trim($validated['label']),
            'driver' => $mode === 'system' ? ($systemGateway['driver'] ?? 'waha') : ($validated['driver'] ?? 'waha'),
            'gateway_url' => $mode === 'system' ? null : ($validated['gateway_url'] ?: null),
            'session_name' => $mode === 'system'
                ? ($sysSession === 'auto' ? 'default' : ($sysSession ?: 'default'))
                : (trim((string) ($validated['session_name'] ?? '')) ?: 'default'),
            'phone_number' => $phone,
            'api_token_encrypted' => $mode === 'system'
                ? null
                : (! empty($validated['api_token']) ? trim($validated['api_token']) : null),
            'status' => 'pending',
            'notify_enabled' => true,
        ];

        if (Schema::hasColumn('whatsapp_connections', 'gateway_mode')) {
            $attributes['gateway_mode'] = $mode;
        }

        $conn = WhatsappConnection::create($attributes);

        if ($mode === 'system' && $sysSession === 'auto') {
            $conn->update(['session_name' => "hermes_u{$request->user()->id}_{$conn->id}"]);
        }

        $this->auditLogService->record(
            action: 'whatsapp.connection_created',
            user: $request->user(),
            workspace: $workspace,
            auditable: $conn,
            context: ['gateway_mode' => $mode, 'driver' => $conn->driver, 'phone' => $conn->phone_number],
            request: $request,
        );

        if ($validated['link_method'] === 'qr') {
            $qr = $this->whatsApp->requestQrCode($conn);
            if (! $qr['ok']) {
                return redirect()->route('whatsapp.index')->withErrors(['whatsapp' => $qr['message']]);
            }

            return redirect()->route('whatsapp.index')->with('status', $qr['message']);
        }

        if ($validated['link_method'] === 'code') {
            $codeRes = $this->whatsApp->requestPairingCode($conn);
            if (! $codeRes['ok']) {
                return redirect()->route('whatsapp.index')->withErrors(['whatsapp' => $codeRes['message']]);
            }

            return redirect()->route('whatsapp.index')->with('status', $codeRes['message']);
        }

        $sent = $this->whatsApp->sendNotification($conn, 'Hermes WhatsApp Terhubung', 'Notifikasi AI Agent & jadwal Hermes siap dikirim ke WhatsApp ini.', 'alert');
        if ($sent['ok']) {
            $conn->update(['status' => 'connected', 'connected_at' => now()]);

            return redirect()->route('whatsapp.index')->with('status', "WhatsApp {$phone} berhasil terhubung dan pesan tes terkirim!");
        }

        return redirect()->route('whatsapp.index')->with('status', 'Koneksi disimpan. Scan QR atau gunakan Kode Pairing untuk menautkan perangkat.');
    }

    public function generateQr(Request $request, WhatsappConnection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);
        $res = $this->whatsApp->requestQrCode($connection);

        if (! $res['ok']) {
            return redirect()->route('whatsapp.index')->withErrors(['whatsapp' => $res['message']]);
        }

        return redirect()->route('whatsapp.index')->with('status', $res['message']);
    }

    public function generateCode(Request $request, WhatsappConnection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);
        $res = $this->whatsApp->requestPairingCode($connection);

        if (! $res['ok']) {
            return redirect()->route('whatsapp.index')->withErrors(['whatsapp' => $res['message']]);
        }

        return redirect()->route('whatsapp.index')->with('status', $res['message']);
    }

    public function status(Request $request, WhatsappConnection $connection): JsonResponse
    {
        $this->authorizeOwner($request, $connection);
        $live = $this->whatsApp->checkLiveConnectionStatus($connection);

        return response()->json([
            'ok' => $live['ok'],
            'connected' => $live['connected'],
            'status' => $live['status'],
            'message' => $live['message'],
        ]);
    }

    public function verify(Request $request, WhatsappConnection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);
        $validated = $request->validate([
            'pairing_code' => ['nullable', 'string', 'max:32'],
        ]);

        $res = $this->whatsApp->verifyAndConnect($connection, $validated['pairing_code'] ?? null);

        if (! $res['ok']) {
            return redirect()->route('whatsapp.index')->withErrors(['whatsapp' => $res['message']]);
        }

        return redirect()->route('whatsapp.index')->with('status', $res['message']);
    }

    public function sendTest(Request $request, WhatsappConnection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);
        $nowWib = now('Asia/Jakarta')->format('d M Y H:i:s').' WIB';

        $res = $this->whatsApp->sendNotification(
            $connection,
            'Tes Notifikasi WhatsApp Hermes',
            "Halo! Notifikasi WhatsApp dari Hermes Agent aktif.\nWaktu: {$nowWib}",
            'urgent'
        );

        if (! $res['ok']) {
            return redirect()->route('whatsapp.index')->withErrors(['whatsapp' => 'Gagal kirim WA: '.$res['message']]);
        }

        if ($connection->status !== 'connected') {
            $connection->update(['status' => 'connected', 'connected_at' => now()]);
        }

        return redirect()->route('whatsapp.index')->with('status', $res['message']);
    }

    public function toggleNotify(Request $request, WhatsappConnection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);
        $connection->update(['notify_enabled' => ! $connection->notify_enabled]);

        return redirect()->route('whatsapp.index')->with('status', 'Preferensi notifikasi WhatsApp diperbarui.');
    }

    public function destroy(Request $request, WhatsappConnection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);
        $connection->delete();

        return redirect()->route('whatsapp.index')->with('status', 'Koneksi WhatsApp dihapus.');
    }

    private function authorizeOwner(Request $request, WhatsappConnection $connection): void
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless(
            $connection->workspace_id === $workspace->id && $connection->user_id === $request->user()->id,
            403
        );
    }
}
