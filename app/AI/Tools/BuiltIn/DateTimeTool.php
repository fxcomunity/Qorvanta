<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

class DateTimeTool implements ToolInterface
{
    public function name(): string
    {
        return 'date_time';
    }

    public function description(): string
    {
        return 'Get current date and time in a given timezone or format a timestamp.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'timezone' => [
                    'type' => 'string',
                    'description' => 'IANA timezone identifier, e.g. Asia/Jakarta or UTC.',
                ],
                'datetime' => [
                    'type' => 'string',
                    'description' => 'Optional ISO date string to convert/format.',
                ],
            ],
            'required' => [],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $timezone = trim((string) ($arguments['timezone'] ?? 'Asia/Jakarta')) ?: 'UTC';

        try {
            $dt = ! empty($arguments['datetime'])
                ? CarbonImmutable::parse((string) $arguments['datetime'])->setTimezone($timezone)
                : CarbonImmutable::now($timezone);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Invalid date or timezone: '.$e->getMessage());
        }

        return [
            'iso' => $dt->toIso8601String(),
            'formatted' => $dt->format('Y-m-d H:i:s'),
            'timezone' => $dt->timezoneName,
            'day_of_week' => $dt->englishDayOfWeek,
            'unix' => $dt->timestamp,
        ];
    }
}
