<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agent_notifications')) {
            Schema::create('agent_notifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('scheduled_task_id')->nullable()->constrained('scheduled_tasks')->nullOnDelete();
                $table->foreignId('agent_run_id')->nullable()->constrained('agent_runs')->nullOnDelete();
                $table->string('title', 160);
                $table->text('body');
                $table->string('severity', 24)->default('info'); // info, alert, urgent
                $table->string('action_url', 500)->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['workspace_id', 'user_id', 'delivered_at']);
                $table->index(['user_id', 'read_at', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_notifications');
    }
};
