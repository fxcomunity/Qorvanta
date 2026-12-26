<?php

namespace App\Services;

use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\Workspace;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

/**
 * Sends and replies to emails per workspace using configured SMTP accounts (or system mailer).
 */
class EmailService
{
    public function send(
        Workspace $workspace,
        string $toEmail,
        string $subject,
        string $body,
        ?EmailAccount $account = null,
        ?string $inReplyTo = null,
    ): EmailMessage {
        if (! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("Invalid recipient email [{$toEmail}].");
        }

        if ($account === null) {
            $account = EmailAccount::query()
                ->where('workspace_id', $workspace->id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->latest('id')
                ->first();
        }

        $fromEmail = $account?->from_email ?: (string) config('mail.from.address', 'noreply@qorvanta.my.id');
        $fromName = $account?->from_name ?: (string) config('mail.from.name', 'Qorvanta Hermes');

        $record = EmailMessage::create([
            'workspace_id' => $workspace->id,
            'email_account_id' => $account?->id,
            'direction' => 'outbound',
            'from_email' => $fromEmail,
            'to_email' => $toEmail,
            'subject' => $subject,
            'body' => $body,
            'in_reply_to' => $inReplyTo,
            'status' => 'sending',
        ]);

        try {
            if ($account && ! empty($account->smtp_host)) {
                $scheme = match (strtolower((string) $account->smtp_encryption)) {
                    'ssl', 'smtps' => 'smtps',
                    default => 'smtp',
                };

                $mailer = Mail::build([
                    'transport' => 'smtp',
                    'scheme' => $scheme,
                    'host' => $account->smtp_host,
                    'port' => (int) ($account->smtp_port ?: 587),
                    'username' => $account->username ?: $account->from_email,
                    'password' => $account->password_encrypted,
                    'timeout' => 15,
                ]);
            } else {
                $mailer = Mail::mailer();
            }

            $mailer->raw($body, function ($message) use ($fromEmail, $fromName, $toEmail, $subject, $inReplyTo): void {
                $message->from($fromEmail, $fromName)
                    ->to($toEmail)
                    ->subject($subject);

                if ($inReplyTo !== null && $inReplyTo !== '') {
                    $message->getHeaders()->addTextHeader('In-Reply-To', $inReplyTo);
                }
            });

            $record->forceFill([
                'status' => 'sent',
                'sent_at' => now(),
                'error_message' => null,
            ])->save();
        } catch (Throwable $e) {
            $record->forceFill([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 500),
            ])->save();
        }

        return $record->fresh();
    }

    /**
     * Fetch recent unread/latest messages via pure-PHP IMAP over TLS/SSL without requiring ext-imap.
     */
    public function syncImapInbox(EmailAccount $account, int $limit = 8): int
    {
        if (empty($account->imap_host)) {
            throw new InvalidArgumentException('IMAP Host belum diatur untuk akun email ini.');
        }

        $port = (int) ($account->imap_port ?: 993);
        $transport = $port === 143 ? 'tcp' : 'ssl';
        $errno = 0;
        $errstr = '';

        $socket = @stream_socket_client(
            "{$transport}://{$account->imap_host}:{$port}",
            $errno,
            $errstr,
            12,
        );

        if (! $socket) {
            throw new InvalidArgumentException("Gagal terhubung ke IMAP {$account->imap_host}:{$port} ({$errstr}).");
        }

        stream_set_timeout($socket, 10);
        $imported = 0;

        try {
            $this->imapReadUntil($socket, '* ');
            $user = addcslashes((string) ($account->username ?: $account->from_email), "\"\\");
            $pass = addcslashes((string) $account->password_encrypted, "\"\\");

            fwrite($socket, "A1 LOGIN \"{$user}\" \"{$pass}\"\r\n");
            $loginResp = $this->imapReadTag($socket, 'A1');
            if (! str_contains($loginResp, 'A1 OK')) {
                throw new InvalidArgumentException('Login IMAP ditolak oleh server email.');
            }

            fwrite($socket, "A2 SELECT INBOX\r\n");
            $selectResp = $this->imapReadTag($socket, 'A2');

            preg_match('/\* (\d+) EXISTS/i', $selectResp, $m);
            $exists = (int) ($m[1] ?? 0);

            if ($exists > 0) {
                $start = max(1, $exists - $limit + 1);
                fwrite($socket, "A3 FETCH {$start}:{$exists} (BODY.PEEK[HEADER.FIELDS (FROM SUBJECT MESSAGE-ID)] BODY.PEEK[1])\r\n");
                $fetchResp = $this->imapReadTag($socket, 'A3');

                $imported = $this->parseAndStoreImapMessages($account, $fetchResp);
            }

            fwrite($socket, "A4 LOGOUT\r\n");
        } finally {
            fclose($socket);
        }

        $account->forceFill(['last_checked_at' => now()])->save();

        return $imported;
    }

    /**
     * @param  resource  $socket
     */
    private function imapReadUntil($socket, string $prefix): string
    {
        $buffer = '';
        while (! feof($socket)) {
            $line = fgets($socket, 4096);
            if ($line === false) {
                break;
            }
            $buffer .= $line;
            if (str_contains($line, $prefix)) {
                break;
            }
        }

        return $buffer;
    }

    /**
     * @param  resource  $socket
     */
    private function imapReadTag($socket, string $tag): string
    {
        $buffer = '';
        while (! feof($socket)) {
            $line = fgets($socket, 4096);
            if ($line === false) {
                break;
            }
            $buffer .= $line;
            if (preg_match('/^'.preg_quote($tag, '/').' (OK|NO|BAD)\b/i', ltrim($line))) {
                break;
            }
        }

        return $buffer;
    }

    private function parseAndStoreImapMessages(EmailAccount $account, string $raw): int
    {
        $chunks = preg_split('/^\* \d+ FETCH\b/m', $raw) ?: [];
        $count = 0;

        foreach ($chunks as $chunk) {
            if (trim($chunk) === '') {
                continue;
            }

            preg_match('/^From:\s*(.+)$/mi', $chunk, $fromMatch);
            preg_match('/^Subject:\s*(.+)$/mi', $chunk, $subjMatch);
            preg_match('/^Message-ID:\s*(.+)$/mi', $chunk, $idMatch);

            $fromHeader = trim((string) ($fromMatch[1] ?? ''));
            if (preg_match('/<([^>]+@[^>]+)>/', $fromHeader, $addr)) {
                $fromEmail = trim($addr[1]);
            } else {
                $fromEmail = trim($fromHeader) ?: 'unknown@sender.local';
            }

            $subject = trim((string) ($subjMatch[1] ?? '(Tanpa Subjek)'));
            $messageId = trim((string) ($idMatch[1] ?? ''));

            if ($messageId !== '' && EmailMessage::where('workspace_id', $account->workspace_id)->where('in_reply_to', $messageId)->exists()) {
                continue;
            }

            // Extract plain preview after headers.
            $bodyParts = preg_split("/\r?\n\r?\n/", $chunk, 2);
            $preview = mb_substr(trim(strip_tags((string) ($bodyParts[1] ?? $chunk))), 0, 2000);

            EmailMessage::create([
                'workspace_id' => $account->workspace_id,
                'email_account_id' => $account->id,
                'direction' => 'inbound',
                'from_email' => mb_substr($fromEmail, 0, 180),
                'to_email' => $account->from_email,
                'subject' => mb_substr($subject, 0, 250),
                'body' => $preview,
                'in_reply_to' => $messageId ?: null,
                'status' => 'received',
                'sent_at' => now(),
            ]);
            $count++;
        }

        return $count;
    }
}
