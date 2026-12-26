<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_connections')) {
            Schema::create('whatsapp_connections', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('label', 120)->default('My WhatsApp');
                $table->string('driver', 32)->default('waha'); // waha, evolution, fonnte, wablas, cloud_api, webhook
                $table->string('gateway_url', 500)->nullable();
                $table->string('session_name', 120)->default('default');
                $table->string('phone_number', 32);
                $table->text('api_token_encrypted')->nullable();
                $table->string('status', 32)->default('pending'); // pending, qr_ready, pairing_code, connected, disconnected
                $table->string('pairing_code', 32)->nullable();
                $table->timestamp('pairing_code_expires_at')->nullable();
                $table->text('qr_payload')->nullable();
                $table->boolean('notify_enabled')->default(true);
                $table->timestamp('connected_at')->nullable();
                $table->timestamp('last_sent_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->index(['workspace_id', 'user_id', 'notify_enabled']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_connections');
    }
};
