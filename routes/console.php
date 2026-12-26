<?php

use App\Models\ScheduledTask;
use App\Services\NotificationDispatcherService;
use Cron\CronExpression;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('hermes:tasks-tick', function (NotificationDispatcherService $dispatcher) {
    if (! $dispatcher->isReady()) {
        $this->warn('agent_notifications table not migrated yet.');

        return;
    }

    $dueTasks = ScheduledTask::query()
        ->where('status', 'active')
        ->whereNotNull('next_run_at')
        ->where('next_run_at', '<=', now())
        ->with(['workspace', 'user'])
        ->limit(50)
        ->get();

    foreach ($dueTasks as $task) {
        if ($task->workspace && $task->user) {
            $dispatcher->send(
                workspace: $task->workspace,
                user: $task->user,
                title: $task->name,
                body: $task->prompt,
                severity: 'urgent',
                task: $task,
                actionUrl: route('tasks.index'),
            );
        }

        $nextRun = null;
        try {
            $cron = new CronExpression($task->cron_expression);
            $nextRun = $cron->getNextRunDate('now', 0, false, $task->timezone ?: 'Asia/Jakarta');
        } catch (Throwable) {
        }

        $task->update([
            'last_run_at' => now(),
            'next_run_at' => $nextRun ?? now()->addDay(),
        ]);
    }

    $this->info('Dispatched '.$dueTasks->count().' due Hermes task notification(s).');
})->purpose('Dispatch due scheduled Hermes task notifications');

Schedule::command('hermes:tasks-tick')->everyMinute();
