<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\JwtAuthController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\MemoryController;
use App\Http\Controllers\ModelProviderController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ScheduledTaskController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\UsageController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('/sitemap.xml', function () {
    $appUrl = rtrim(config('app.url', 'https://qorvanta.my.id'), '/');
    $urls = [
        ['loc' => $appUrl.'/', 'priority' => '1.0', 'changefreq' => 'daily'],
        ['loc' => $appUrl.'/login', 'priority' => '0.9', 'changefreq' => 'weekly'],
        ['loc' => $appUrl.'/register', 'priority' => '0.8', 'changefreq' => 'weekly'],
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($urls as $item) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>'.e($item['loc'])."</loc>\n";
        $xml .= '    <lastmod>'.now()->toAtomString()."</lastmod>\n";
        $xml .= '    <changefreq>'.$item['changefreq']."</changefreq>\n";
        $xml .= '    <priority>'.$item['priority']."</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::post('/auth/jwt-login', [JwtAuthController::class, 'authenticate'])
        ->middleware('throttle:jwt-login')
        ->name('auth.jwt-login');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');
});

Route::middleware(['auth', 'workspace.active'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Workspaces
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
    Route::patch('/workspaces/{workspace}', [WorkspaceController::class, 'update'])->name('workspaces.update');
    Route::delete('/workspaces/{workspace}', [WorkspaceController::class, 'destroy'])->name('workspaces.destroy');

    // AI Chat & Agent Execution
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/{conversation}', [ChatController::class, 'index'])->name('chat.show');
    Route::post('/chat/conversations', [ChatController::class, 'storeConversation'])->name('chat.conversations.store');
    Route::post('/chat/{conversation}/send', [ChatController::class, 'send'])
        ->middleware('throttle:ai-requests')
        ->name('chat.send');
    Route::delete('/chat/{conversation}', [ChatController::class, 'destroy'])->name('chat.conversations.destroy');

    // Agents
    Route::get('/agents', [AgentController::class, 'index'])->name('agents.index');
    Route::post('/agents/run', [AgentController::class, 'run'])
        ->middleware('throttle:ai-requests')
        ->name('agents.run');
    Route::post('/agents/clear-failed', [AgentController::class, 'clearFailed'])->name('agents.clear-failed');
    Route::post('/agents/{agentRun}/cancel', [AgentController::class, 'cancel'])->name('agents.cancel');
    Route::delete('/agents/{agentRun}', [AgentController::class, 'destroy'])->name('agents.destroy');

    // Scheduled Tasks
    Route::get('/tasks', [ScheduledTaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [ScheduledTaskController::class, 'store'])->name('tasks.store');
    Route::patch('/tasks/{task}', [ScheduledTaskController::class, 'update'])->name('tasks.update');
    Route::post('/tasks/{task}/run', [ScheduledTaskController::class, 'runNow'])->name('tasks.run');
    Route::post('/tasks/{task}/toggle', [ScheduledTaskController::class, 'toggle'])->name('tasks.toggle');
    Route::delete('/tasks/{task}', [ScheduledTaskController::class, 'destroy'])->name('tasks.destroy');

    // Memory
    Route::get('/memory', [MemoryController::class, 'index'])->name('memory.index');
    Route::post('/memory', [MemoryController::class, 'store'])->name('memory.store');
    Route::patch('/memory/{memory}', [MemoryController::class, 'update'])->name('memory.update');
    Route::delete('/memory/{memory}', [MemoryController::class, 'destroy'])->name('memory.destroy');

    // Skills (Manual, Catalog Search & GitHub Import)
    Route::get('/skills', [SkillController::class, 'index'])->name('skills.index');
    Route::post('/skills', [SkillController::class, 'store'])->name('skills.store');
    Route::patch('/skills/{skill}', [SkillController::class, 'update'])->name('skills.update');
    Route::post('/skills/import-github', [SkillController::class, 'importFromGithub'])->name('skills.import-github');
    Route::post('/skills/install-catalog', [SkillController::class, 'installFromCatalog'])->name('skills.install-catalog');
    Route::post('/skills/{skill}/toggle', [SkillController::class, 'toggle'])->name('skills.toggle');
    Route::delete('/skills/{skill}', [SkillController::class, 'destroy'])->name('skills.destroy');

    // Tools
    Route::get('/tools', [ToolController::class, 'index'])->name('tools.index');
    Route::post('/tools/{tool}/toggle', [ToolController::class, 'toggle'])->name('tools.toggle');
    Route::post('/tools/{tool}/test', [ToolController::class, 'test'])->name('tools.test');

    // Model Providers (Client-side & Encrypted Server Key Support)
    Route::get('/models', [ModelProviderController::class, 'index'])->name('models.index');
    Route::get('/models/search-providers', [ModelProviderController::class, 'searchCatalog'])->name('models.search-providers');
    Route::post('/models', [ModelProviderController::class, 'store'])->name('models.store');
    Route::post('/models/{provider}/default', [ModelProviderController::class, 'setDefault'])->name('models.default');
    Route::post('/models/{provider}/test', [ModelProviderController::class, 'testConnection'])->name('models.test');
    Route::delete('/models/{provider}', [ModelProviderController::class, 'destroy'])->name('models.destroy');

    // Usage & Realtime Token Ledger
    Route::get('/usage', [UsageController::class, 'index'])->name('usage.index');
    Route::get('/usage/realtime', [UsageController::class, 'realtime'])->name('usage.realtime');

    // Settings, Profile & House Key JWT Manager
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::patch('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::post('/settings/house-keys', [JwtAuthController::class, 'store'])->name('house-keys.store');
    Route::delete('/settings/house-keys/{token}', [JwtAuthController::class, 'destroy'])->name('house-keys.destroy');

    // Realtime Notifications (Browser Push & Android Native Bridge)
    Route::get('/notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('/notifications/test', [NotificationController::class, 'test'])->name('notifications.test');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    // Email Automation & AI Reply
    Route::get('/emails', [EmailController::class, 'index'])->name('emails.index');
    Route::get('/emails/poll', [EmailController::class, 'poll'])->name('emails.poll');
    Route::post('/emails/accounts', [EmailController::class, 'storeAccount'])->name('emails.accounts.store');
    Route::post('/emails/accounts/{emailAccount}/sync', [EmailController::class, 'syncInbox'])->name('emails.accounts.sync');
    Route::delete('/emails/accounts/{emailAccount}', [EmailController::class, 'destroyAccount'])->name('emails.accounts.destroy');
    Route::post('/emails/send', [EmailController::class, 'send'])
        ->middleware('throttle:email-send')
        ->name('emails.send');

    // Workspace Backup to Google Drive / Webhook
    Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('/backups', [BackupController::class, 'store'])->name('backups.store');
    Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->name('backups.download');
    Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->name('backups.restore');
    Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->name('backups.destroy');

    // WhatsApp Bridge (QR Code, Pairing Code & Auto-Notify)
    Route::get('/whatsapp', [WhatsAppController::class, 'index'])->name('whatsapp.index');
    Route::post('/whatsapp', [WhatsAppController::class, 'store'])
        ->middleware('throttle:whatsapp-actions')
        ->name('whatsapp.store');
    Route::post('/whatsapp/{connection}/qr', [WhatsAppController::class, 'generateQr'])
        ->middleware('throttle:whatsapp-actions')
        ->name('whatsapp.qr');
    Route::post('/whatsapp/{connection}/code', [WhatsAppController::class, 'generateCode'])
        ->middleware('throttle:whatsapp-actions')
        ->name('whatsapp.code');
    Route::get('/whatsapp/{connection}/status', [WhatsAppController::class, 'status'])->name('whatsapp.status');
    Route::post('/whatsapp/{connection}/verify', [WhatsAppController::class, 'verify'])
        ->middleware('throttle:whatsapp-actions')
        ->name('whatsapp.verify');
    Route::post('/whatsapp/{connection}/test', [WhatsAppController::class, 'sendTest'])
        ->middleware('throttle:whatsapp-actions')
        ->name('whatsapp.test');
    Route::post('/whatsapp/{connection}/toggle', [WhatsAppController::class, 'toggleNotify'])->name('whatsapp.toggle');
    Route::delete('/whatsapp/{connection}', [WhatsAppController::class, 'destroy'])->name('whatsapp.destroy');

    // Admin & Owner Panel
    Route::middleware('admin.panel')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::post('/maintenance', [AdminController::class, 'updateMaintenance'])->name('maintenance.update');
        Route::post('/announcement', [AdminController::class, 'updateAnnouncement'])->name('announcement.update');
        Route::post('/whatsapp-gateway', [AdminController::class, 'updateSystemWhatsAppGateway'])->name('whatsapp-gateway.update');
        Route::post('/whatsapp-gateway/start', [AdminController::class, 'startLocalWhatsAppGateway'])->name('whatsapp-gateway.start');
        Route::post('/billing-contact', [AdminController::class, 'updateBillingContact'])->name('billing-contact.update');
        Route::patch('/users/{user}/role', [AdminController::class, 'updateUserRole'])->name('users.role');
        Route::post('/role-requests/{roleRequest}/approve', [AdminController::class, 'approveRoleRequest'])->name('role-requests.approve');
        Route::post('/role-requests/{roleRequest}/reject', [AdminController::class, 'rejectRoleRequest'])->name('role-requests.reject');
        Route::patch('/users/{user}/workspace-limit', [AdminController::class, 'updateWorkspaceLimit'])->name('users.workspace-limit');
        Route::post('/users/{user}/toggle', [AdminController::class, 'toggleUserActive'])->name('users.toggle');
        Route::post('/migrations/run', [AdminController::class, 'runMigrations'])->name('migrations.run');
    });
});
