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
        if (! Schema::hasTable('user_key_tokens')) {
            Schema::create('user_key_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('jti', 64)->unique();
                $table->string('name', 120)->default('Browser House Key');
                $table->string('token_hash', 64)->unique();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'revoked_at', 'expires_at']);
            });
        }

        if (! Schema::hasColumn('model_providers', 'key_storage_mode')) {
            Schema::table('model_providers', function (Blueprint $table): void {
                $table->string('key_storage_mode', 20)->default('client')->after('base_url');
                $table->string('key_fingerprint', 64)->nullable()->after('key_storage_mode');
                $table->string('key_hint', 24)->nullable()->after('key_fingerprint');
            });
        }

        if (! Schema::hasColumn('usage_ledgers', 'key_fingerprint')) {
            Schema::table('usage_ledgers', function (Blueprint $table): void {
                $table->string('key_fingerprint', 64)->nullable()->after('agent_run_id');
                $table->string('key_hint', 24)->nullable()->after('key_fingerprint');

                $table->index(['workspace_id', 'key_fingerprint', 'created_at']);
            });
        }

        if (! Schema::hasColumn('skills', 'source_type')) {
            Schema::table('skills', function (Blueprint $table): void {
                $table->string('source_type', 32)->default('manual')->after('slug'); // manual, github, catalog
                $table->string('source_url', 500)->nullable()->after('source_type');
                $table->json('tags')->nullable()->after('configuration');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('skills', 'source_type')) {
            Schema::table('skills', function (Blueprint $table): void {
                $table->dropColumn(['source_type', 'source_url', 'tags']);
            });
        }

        if (Schema::hasColumn('usage_ledgers', 'key_fingerprint')) {
            Schema::table('usage_ledgers', function (Blueprint $table): void {
                $table->dropIndex(['workspace_id', 'key_fingerprint', 'created_at']);
                $table->dropColumn(['key_fingerprint', 'key_hint']);
            });
        }

        if (Schema::hasColumn('model_providers', 'key_storage_mode')) {
            Schema::table('model_providers', function (Blueprint $table): void {
                $table->dropColumn(['key_storage_mode', 'key_fingerprint', 'key_hint']);
            });
        }

        Schema::dropIfExists('user_key_tokens');
    }
};
