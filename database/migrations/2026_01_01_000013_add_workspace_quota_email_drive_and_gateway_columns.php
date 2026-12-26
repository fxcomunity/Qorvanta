<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'workspace_limit')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->unsignedSmallInteger('workspace_limit')->default(2)->after('role');
            });
        }

        if (Schema::hasTable('whatsapp_connections') && ! Schema::hasColumn('whatsapp_connections', 'gateway_mode')) {
            Schema::table('whatsapp_connections', function (Blueprint $table): void {
                $table->string('gateway_mode', 20)->default('custom')->after('label'); // system, custom
            });
        }

        if (! Schema::hasTable('email_accounts')) {
            Schema::create('email_accounts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('label', 120);
                $table->string('from_name', 120)->nullable();
                $table->string('from_email', 255);
                $table->string('smtp_host', 255);
                $table->unsignedSmallInteger('smtp_port')->default(587);
                $table->string('smtp_encryption', 16)->default('tls'); // tls, ssl, none
                $table->string('imap_host', 255)->nullable();
                $table->unsignedSmallInteger('imap_port')->default(993);
                $table->string('username', 255);
                $table->text('password_encrypted');
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamps();

                $table->index(['workspace_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('email_messages')) {
            Schema::create('email_messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
                $table->foreignId('email_account_id')->nullable()->constrained('email_accounts')->nullOnDelete();
                $table->string('direction', 16)->default('outbound'); // inbound, outbound
                $table->string('from_email', 255);
                $table->string('to_email', 255);
                $table->string('subject', 300);
                $table->longText('body');
                $table->string('in_reply_to', 255)->nullable();
                $table->string('status', 24)->default('sent'); // received, sent, failed
                $table->text('error_message')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->index(['workspace_id', 'direction', 'created_at']);
            });
        }

        if (! Schema::hasTable('drive_backups')) {
            Schema::create('drive_backups', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('destination', 32)->default('google_drive'); // google_drive, webhook, local
                $table->string('file_name', 255);
                $table->string('local_path', 500)->nullable();
                $table->string('external_file_id', 255)->nullable();
                $table->string('external_url', 500)->nullable();
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->string('status', 24)->default('completed'); // completed, failed
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->index(['workspace_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_backups');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_accounts');

        if (Schema::hasTable('whatsapp_connections') && Schema::hasColumn('whatsapp_connections', 'gateway_mode')) {
            Schema::table('whatsapp_connections', function (Blueprint $table): void {
                $table->dropColumn('gateway_mode');
            });
        }

        if (Schema::hasColumn('users', 'workspace_limit')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('workspace_limit');
            });
        }
    }
};
