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
}
