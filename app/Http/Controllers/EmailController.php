<?php

namespace App\Http\Controllers;

use App\AI\Providers\AIProviderFactory;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\ModelProvider;
use App\Models\User;
use App\Models\Workspace;
use App\Services\EmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class EmailController extends Controller
{
    public function __construct(
        private readonly EmailService $emailService,
        private readonly AIProviderFactory $providerFactory,
    ) {}

    public function index(Request $request): View
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        $ready = Schema::hasTable('email_accounts') && Schema::hasTable('email_messages');

        $accounts = $ready
            ? EmailAccount::query()->where('workspace_id', $workspace->id)->orderByDesc('is_default')->latest('id')->get()
            : collect();

        $messages = $ready
            ? EmailMessage::query()->where('workspace_id', $workspace->id)->latest('id')->limit(40)->get()
            : collect();

        $providers = ModelProvider::query()
            ->where('workspace_id', $workspace->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->get();

        $hermesUsers = User::query()
            ->where('is_active', true)
            ->where('id', '!=', $request->user()->id)
            ->orderBy('name')
            ->limit(25)
            ->get(['id', 'name', 'email']);

        return view('emails.index', [
            'ready' => $ready,
            'accounts' => $accounts,
            'messages' => $messages,
            'providers' => $providers,
            'hermesUsers' => $hermesUsers,
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        if (! Schema::hasTable('email_messages')) {
            return response()->json(['ready' => false, 'messages' => [], 'inbound_count' => 0]);
        }

        $messages = EmailMessage::query()
            ->where('workspace_id', $workspace->id)
            ->latest('id')
            ->limit(40)
            ->get();

        return response()->json([
            'ready' => true,
            'inbound_count' => $messages->where('direction', 'inbound')->count(),
            'messages' => $messages->map(fn (EmailMessage $m): array => [
                'id' => $m->id,
                'direction' => $m->direction,
                'from_email' => $m->from_email,
                'to_email' => $m->to_email,
                'subject' => $m->subject,
                'body' => $m->body,
                'in_reply_to' => $m->in_reply_to,
                'status' => $m->status,
                'error_message' => $m->error_message,
                'created_at_human' => $m->created_at?->diffForHumans(),
            ])->values(),
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        if (! Schema::hasTable('email_accounts')) {
            return back()->withErrors(['email' => 'Tabel email_accounts belum ada. Jalankan migrasi terlebih dahulu di Admin Panel.']);
        }

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'from_name' => ['required', 'string', 'max:120'],
            'from_email' => ['required', 'email', 'max:180'],
            'smtp_host' => ['required', 'string', 'max:180'],
            'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', 'in:tls,ssl,none'],
            'imap_host' => ['nullable', 'string', 'max:180'],
            'imap_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'username' => ['nullable', 'string', 'max:180'],
            'password' => ['required', 'string', 'max:500'],
        ]);

        $urlSafety = app(\App\Services\UrlSafetyService::class);
        try {
            $urlSafety->assertSafeHost($validated['smtp_host'], 'SMTP Host');
            if (! empty($validated['imap_host'])) {
                $urlSafety->assertSafeHost($validated['imap_host'], 'IMAP Host');
            }
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['smtp_host' => $e->getMessage()]);
        }

        $hasAny = EmailAccount::query()->where('workspace_id', $workspace->id)->exists();

        EmailAccount::create([
            'workspace_id' => $workspace->id,
            'user_id' => $request->user()->id,
            'label' => $validated['label'],
            'from_name' => $validated['from_name'],
            'from_email' => $validated['from_email'],
            'smtp_host' => $validated['smtp_host'],
            'smtp_port' => (int) $validated['smtp_port'],
            'smtp_encryption' => $validated['smtp_encryption'],
            'imap_host' => $validated['imap_host'] ?? null,
            'imap_port' => ! empty($validated['imap_port']) ? (int) $validated['imap_port'] : 993,
            'username' => $validated['username'] ?? $validated['from_email'],
            'password_encrypted' => $validated['password'],
            'is_active' => true,
            'is_default' => ! $hasAny,
        ]);

        return back()->with('status', 'Akun Email SMTP berhasil disimpan (password terenkripsi di server).');
    }

    public function send(Request $request): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');

        if (! Schema::hasTable('email_messages')) {
            return back()->withErrors(['email' => 'Tabel email_messages belum dimigrasi.']);
        }

        $validated = $request->validate([
            'email_account_id' => ['nullable', 'integer'],
            'to_email' => ['required', 'email', 'max:180'],
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:20000'],
            'in_reply_to' => ['nullable', 'string', 'max:250'],
            'draft_with_ai' => ['nullable', 'boolean'],
            'provider_id' => ['nullable', 'integer'],
            'client_api_key' => ['nullable', 'string', 'max:500'],
        ]);

        $account = ! empty($validated['email_account_id'])
            ? EmailAccount::query()->where('workspace_id', $workspace->id)->find($validated['email_account_id'])
            : null;

        $body = $validated['body'];

        if (! empty($validated['draft_with_ai']) && ! empty($validated['provider_id'])) {
            $providerModel = ModelProvider::query()
                ->where('workspace_id', $workspace->id)
                ->find($validated['provider_id']);

            if ($providerModel) {
                try {
                    $ai = $this->providerFactory->fromModelProvider($providerModel, $validated['client_api_key'] ?? null);
                    $res = $ai->chat([
                        [
                            'role' => 'system',
                            'content' => 'Kamu adalah asisten penulis email profesional. Tulis isi balasan email yang rapi, sopan, jelas, tanpa placeholder yang belum diisi.',
                        ],
                        [
                            'role' => 'user',
                            'content' => "Penerima: {$validated['to_email']}\nSubjek: {$validated['subject']}\nInstruksi/Konteks balasan:\n{$body}",
                        ],
                    ], ['model' => $providerModel->default_model]);

                    if (! empty($res['content'])) {
                        $body = trim((string) $res['content']);
                    }
                } catch (Throwable $e) {
                    return back()->withInput()->withErrors(['email' => 'Gagal menyusun balasan AI: '.$e->getMessage()]);
                }
            }
        }

        $record = $this->emailService->send(
            workspace: $workspace,
            toEmail: $validated['to_email'],
            subject: $validated['subject'],
            body: $body,
            account: $account,
            inReplyTo: $validated['in_reply_to'] ?? null,
            sender: $request->user(),
        );

        if ($record->status === 'failed') {
            return back()->withInput()->withErrors(['email' => 'Email gagal dikirim via SMTP: '.$record->error_message]);
        }

        return back()->with('status', "Email terkirim ke {$record->to_email} ({$record->subject}).");
    }

    public function syncInbox(Request $request, EmailAccount $emailAccount): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($emailAccount->workspace_id === $workspace->id, 403);

        try {
            $count = $this->emailService->syncImapInbox($emailAccount);

            return back()->with('status', "Sinkronisasi IMAP selesai: {$count} email baru diambil.");
        } catch (Throwable $e) {
            return back()->withErrors(['email' => $e->getMessage()]);
        }
    }

    public function destroyAccount(Request $request, EmailAccount $emailAccount): RedirectResponse
    {
        /** @var Workspace $workspace */
        $workspace = $request->attributes->get('workspace');
        abort_unless($emailAccount->workspace_id === $workspace->id, 403);

        $emailAccount->delete();

        return back()->with('status', 'Akun SMTP dihapus.');
    }
}
