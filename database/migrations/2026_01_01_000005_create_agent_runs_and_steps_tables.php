<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->string('status', 32)->default('queued'); // queued, running, completed, failed, cancelled
            $table->text('goal');
            $table->json('plan')->nullable();
            $table->longText('final_output')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('iteration_count')->default(0);
            $table->unsignedSmallInteger('max_iterations')->default(12);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'created_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('agent_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_run_id')->constrained('agent_runs')->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->unsignedSmallInteger('step_number');
            $table->string('type', 32); // plan, thought, tool_call, tool_result, response, error
            $table->string('status', 32)->default('queued'); // queued, running, completed, failed, cancelled
            $table->string('title', 200)->nullable();
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('tokens_used')->default(0);
            $table->timestamps();

            $table->index(['agent_run_id', 'step_number']);
            $table->index(['workspace_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_steps');
        Schema::dropIfExists('agent_runs');
    }
};
