<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use App\Models\Workspace;
use App\Services\EmailService;
use InvalidArgumentException;

/**
 * Allows Hermes Agent to send or reply to emails via configured workspace SMTP.
 */
class SendEmailTool implements ToolInterface
{
    public function name(): string
    {
        return 'send_email';
    }

    public function description(): string
    {
        return 'Send an email or reply to a recipient using the workspace configured SMTP email account.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'to' => [
                    'type' => 'string',
                    'description' => 'Recipient email address.',
                ],
                'subject' => [
                    'type' => 'string',
                    'description' => 'Email subject line.',
                ],
                'body' => [
                    'type' => 'string',
                    'description' => 'Plain-text email body or reply message.',
                ],
                'in_reply_to' => [
                    'type' => 'string',
                    'description' => 'Optional Message-ID header when replying to an existing thread.',
                ],
            ],
            'required' => ['to', 'subject', 'body'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $workspaceId = (int) ($context['workspace_id'] ?? 0);
        if ($workspaceId <= 0) {
            throw new InvalidArgumentException('Valid workspace_id context is required.');
        }

        $to = trim((string) ($arguments['to'] ?? ''));
        $subject = trim((string) ($arguments['subject'] ?? ''));
        $body = trim((string) ($arguments['body'] ?? ''));
        $inReplyTo = isset($arguments['in_reply_to']) ? trim((string) $arguments['in_reply_to']) : null;

        if ($to === '' || $subject === '' || $body === '') {
            throw new InvalidArgumentException('Fields to, subject, and body are required.');
        }

        $workspace = Workspace::query()->findOrFail($workspaceId);

        /** @var EmailService $emailService */
        $emailService = app(EmailService::class);
        $msg = $emailService->send(
            workspace: $workspace,
            toEmail: $to,
            subject: $subject,
            body: $body,
            inReplyTo: $inReplyTo ?: null,
        );

        return [
            'message_id' => $msg->id,
            'status' => $msg->status,
            'to' => $msg->to_email,
            'subject' => $msg->subject,
            'error' => $msg->error_message,
        ];
    }
}
