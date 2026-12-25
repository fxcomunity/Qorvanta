<?php

namespace App\AI\Tools\BuiltIn;

use App\AI\Tools\Contracts\ToolInterface;
use InvalidArgumentException;

/**
 * Safe mathematical expression evaluator (no eval).
 */
class CalculatorTool implements ToolInterface
{
    public function name(): string
    {
        return 'calculator';
    }

    public function description(): string
    {
        return 'Evaluate arithmetic expressions safely (+, -, *, /, %, ^, parentheses).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'expression' => [
                    'type' => 'string',
                    'description' => 'Arithmetic expression to evaluate, e.g. "(125 * 4) + 18.5 / 2".',
                ],
            ],
            'required' => ['expression'],
        ];
    }

    public function requiresApproval(): bool
    {
        return false;
    }

    public function execute(array $arguments, array $context = []): array
    {
        $expr = trim((string) ($arguments['expression'] ?? ''));

        if ($expr === '' || strlen($expr) > 200) {
            throw new InvalidArgumentException('Expression must be between 1 and 200 characters.');
        }

        if (! preg_match('/^[0-9+\-*\/%^().\s]+$/', $expr)) {
            throw new InvalidArgumentException('Expression contains unsupported characters.');
        }

        $tokens = $this->tokenize($expr);
        $rpn = $this->toRpn($tokens);
        $result = $this->evalRpn($rpn);

        return [
            'expression' => $expr,
            'result' => $result,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $expr): array
    {
        preg_match_all('/\d+(?:\.\d+)?|[+\-*\/%^()]/', str_replace(' ', '', $expr), $matches);
        $tokens = $matches[0];
        $normalized = [];

        foreach ($tokens as $i => $token) {
            // Convert unary minus to "0 - x" semantics.
            if ($token === '-' && ($i === 0 || in_array($tokens[$i - 1], ['+', '-', '*', '/', '%', '^', '('], true))) {
                $normalized[] = '0';
            }
            $normalized[] = $token;
        }

        return $normalized;
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function toRpn(array $tokens): array
    {
        $precedence = ['+' => 1, '-' => 1, '*' => 2, '/' => 2, '%' => 2, '^' => 3];
        $output = [];
        $ops = [];

        foreach ($tokens as $token) {
            if (is_numeric($token)) {
                $output[] = $token;
                continue;
            }

            if ($token === '(') {
                $ops[] = $token;
                continue;
            }

            if ($token === ')') {
                while ($ops !== [] && end($ops) !== '(') {
                    $output[] = array_pop($ops);
                }
                if ($ops === []) {
                    throw new InvalidArgumentException('Mismatched parentheses in expression.');
                }
                array_pop($ops);
                continue;
            }

            while ($ops !== [] && end($ops) !== '(' && (
                ($precedence[end($ops)] ?? 0) > ($precedence[$token] ?? 0)
                || (($precedence[end($ops)] ?? 0) === ($precedence[$token] ?? 0) && $token !== '^')
            )) {
                $output[] = array_pop($ops);
            }

            $ops[] = $token;
        }

        while ($ops !== []) {
            $op = array_pop($ops);
            if ($op === '(' || $op === ')') {
                throw new InvalidArgumentException('Mismatched parentheses in expression.');
            }
            $output[] = $op;
        }

        return $output;
    }

    /**
     * @param  array<int, string>  $rpn
     */
    private function evalRpn(array $rpn): float|int
    {
        $stack = [];

        foreach ($rpn as $token) {
            if (is_numeric($token)) {
                $stack[] = str_contains($token, '.') ? (float) $token : (int) $token;
                continue;
            }

            if (count($stack) < 2) {
                throw new InvalidArgumentException('Invalid arithmetic expression.');
            }

            $b = array_pop($stack);
            $a = array_pop($stack);

            $stack[] = match ($token) {
                '+' => $a + $b,
                '-' => $a - $b,
                '*' => $a * $b,
                '/' => $b == 0 ? throw new InvalidArgumentException('Division by zero.') : $a / $b,
                '%' => $b == 0 ? throw new InvalidArgumentException('Modulo by zero.') : fmod((float) $a, (float) $b),
                '^' => $a ** $b,
                default => throw new InvalidArgumentException("Unsupported operator [{$token}]."),
            };
        }

        if (count($stack) !== 1) {
            throw new InvalidArgumentException('Invalid arithmetic expression.');
        }

        return $stack[0];
    }
}
