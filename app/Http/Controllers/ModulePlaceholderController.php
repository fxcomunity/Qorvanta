<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Serves clean Phase 1 foundation views for upcoming Phase 2-6 modules.
 */
class ModulePlaceholderController extends Controller
{
    private const MODULES = [
        'chat' => [
            'title' => 'AI Chat',
            'phase' => 'Phase 2',
            'summary' => 'Multi-provider natural language conversation interface with streaming, model selector, attachments, and live agent indicators.',
        ],
        'agents' => [
            'title' => 'Agent Engine',
            'phase' => 'Phase 3',
            'summary' => 'Autonomous AgentLoop planning, multi-step execution logs, iteration limits, and tool approval controls.',
        ],
        'tasks' => [
            'title' => 'Scheduled Tasks & Jobs',
            'phase' => 'Phase 6',
            'summary' => 'Database-queued background tasks and scheduled agent workflows compatible with KiosPanel.',
        ],
        'memory' => [
            'title' => 'Memory System',
            'phase' => 'Phase 4',
            'summary' => 'Short-term context window summaries and persistent long-term workspace memories with user management.',
        ],
        'skills' => [
            'title' => 'Skills Registry',
            'phase' => 'Phase 5',
            'summary' => 'Modular, validated AI capabilities with scoped tool permissions and per-workspace activation.',
        ],
        'tools' => [
            'title' => 'Tool Registry',
            'phase' => 'Phase 5',
            'summary' => 'Built-in safe tools (Calculator, Web Search, File Reader, Summarizer, Date/Time, Text Processing) with strict authorization.',
        ],
        'models' => [
            'title' => 'AI Model Providers',
            'phase' => 'Phase 2',
            'summary' => 'Encrypted API key vault and adapter configuration for OpenAI, OpenRouter, Anthropic, and compatible endpoints.',
        ],
        'usage' => [
            'title' => 'Usage & Token Ledger',
            'phase' => 'Phase 6',
            'summary' => 'Workspace token accounting, provider usage breakdown, and cost estimation.',
        ],
        'settings' => [
            'title' => 'Workspace & Security Settings',
            'phase' => 'Phase 1 / 7',
            'summary' => 'Workspace preferences, queue mode visibility, and KiosPanel environment diagnostics.',
        ],
    ];

    public function __invoke(Request $request, string $module): View
    {
        abort_unless(array_key_exists($module, self::MODULES), 404);

        return view('modules.placeholder', [
            'moduleKey' => $module,
            'module' => self::MODULES[$module],
        ]);
    }
}
