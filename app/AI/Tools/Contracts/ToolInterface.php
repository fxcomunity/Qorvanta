<?php

namespace App\AI\Tools\Contracts;

/**
 * Standard contract for Hermes tools registered in the Tool Registry (Phase 3/5).
 */
interface ToolInterface
{
    /**
     * Unique snake_case tool identifier.
     */
    public function name(): string;

    /**
     * Human- and AI-readable description of what the tool does.
     */
    public function description(): string;

    /**
     * JSON Schema definition describing valid tool input parameters.
     *
     * @return array<string, mixed>
     */
    public function inputSchema(): array;

    /**
     * Whether executing this tool requires explicit user approval.
     */
    public function requiresApproval(): bool;

    /**
     * Execute the tool with validated arguments.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function execute(array $arguments, array $context = []): array;
}
