<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Hermes Platform Identity & Schema
    |--------------------------------------------------------------------------
    */
    'name' => env('APP_NAME', 'Hermes'),
    'schema' => env('DB_SCHEMA', 'hermes'),

    /*
    |--------------------------------------------------------------------------
    | Queue & Background Processing (KiosPanel Compatible)
    |--------------------------------------------------------------------------
    | On KiosPanel, prefer 'database' when a queue worker / cron runner is
    | available; set QUEUE_CONNECTION=sync or use the configured fallback when
    | running without a persistent background worker.
    */
    'queue' => [
        'connection' => env('QUEUE_CONNECTION', 'database'),
        'fallback' => env('HERMES_QUEUE_FALLBACK', 'sync'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Agent Execution Defaults (Used in Phase 3+)
    |--------------------------------------------------------------------------
    */
    'agent' => [
        'max_iterations' => (int) env('HERMES_AGENT_MAX_ITERATIONS', 12),
        'timeout_seconds' => (int) env('HERMES_AGENT_TIMEOUT_SECONDS', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Navigation Structure
    |--------------------------------------------------------------------------
    */
    'navigation' => [
        ['key' => 'dashboard', 'label' => 'Overview', 'route' => 'dashboard', 'group' => 'Core'],
        ['key' => 'chat', 'label' => 'Chat AI', 'route' => 'chat.index', 'group' => 'Core'],
        ['key' => 'agents', 'label' => 'Agents', 'route' => 'agents.index', 'group' => 'Core'],
        ['key' => 'tasks', 'label' => 'Tasks', 'route' => 'tasks.index', 'group' => 'Core'],
        ['key' => 'memory', 'label' => 'Memory', 'route' => 'memory.index', 'group' => 'Intelligence'],
        ['key' => 'skills', 'label' => 'Skills', 'route' => 'skills.index', 'group' => 'Intelligence'],
        ['key' => 'tools', 'label' => 'Tools', 'route' => 'tools.index', 'group' => 'Intelligence'],
        ['key' => 'models', 'label' => 'Models', 'route' => 'models.index', 'group' => 'Intelligence'],
        ['key' => 'emails', 'label' => 'Emails', 'route' => 'emails.index', 'group' => 'Automation'],
        ['key' => 'backups', 'label' => 'Drive Backup', 'route' => 'backups.index', 'group' => 'Automation'],
        ['key' => 'whatsapp', 'label' => 'WhatsApp', 'route' => 'whatsapp.index', 'group' => 'Automation'],
        ['key' => 'usage', 'label' => 'Usage', 'route' => 'usage.index', 'group' => 'System'],
        ['key' => 'workspaces', 'label' => 'Workspaces', 'route' => 'workspaces.index', 'group' => 'System'],
        ['key' => 'settings', 'label' => 'Settings', 'route' => 'settings.index', 'group' => 'System'],
        ['key' => 'admin', 'label' => 'Admin & Owner', 'route' => 'admin.index', 'group' => 'System', 'admin_only' => true],
    ],
];
