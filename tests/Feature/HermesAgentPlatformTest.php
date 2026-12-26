<?php

namespace Tests\Feature;

use App\AI\Providers\AIProviderFactory;
use App\AI\Tools\BuiltIn\CalculatorTool;
use App\Models\Conversation;
use App\Models\ModelProvider;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserKeyToken;
use App\Models\Workspace;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HermesAgentPlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sql_seed_contains_expected_user_and_valid_bcrypt_hash(): void
    {
        $sql = file_get_contents(database_path('sql/create_admin_user.sql'));

        $this->assertNotFalse($sql);
        $this->assertStringContainsString('Muhammad Rizki Sumantri', $sql);
        $this->assertStringContainsString('19250779@bsi.ac.id', $sql);
        $this->assertStringContainsString("'admin'", $sql);

        preg_match('/\$2y\$12\$[A-Za-z0-9\.\/]{53}/', $sql, $matches);
        $this->assertNotEmpty($matches);
        $this->assertTrue(password_verify('140306', $matches[0]));
    }

    public function test_jwt_house_key_auto_login_and_revocation_flow(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        /** @var JwtService $jwtService */
        $jwtService = app(JwtService::class);

        $issued = $jwtService->issueForUser($user, 'Test Laptop Key', 30);
        $jwt = $issued['jwt'];
        /** @var UserKeyToken $record */
        $record = $issued['record'];

        // Tampered JWT must fail.
        $this->postJson(route('auth.jwt-login'), ['jwt' => $jwt.'tamper'])
            ->assertStatus(401)
            ->assertJson(['authenticated' => false]);

        // Valid JWT auto-logs user in.
        $this->postJson(route('auth.jwt-login'), ['jwt' => $jwt])
            ->assertOk()
            ->assertJson([
                'authenticated' => true,
                'redirect' => route('dashboard'),
            ]);

        $this->assertAuthenticatedAs($user);

        // Logout and revoke key; subsequent auto-login must be rejected.
        $this->post(route('logout'));
        $this->assertGuest();

        $jwtService->revoke($record);

        $this->postJson(route('auth.jwt-login'), ['jwt' => $jwt])
            ->assertStatus(401);
    }

    public function test_client_side_api_key_is_never_persisted_in_database(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $rawKey = 'sk-client-secret-key-9988776655';
        $fingerprint = AIProviderFactory::fingerprint($rawKey);
        $hint = AIProviderFactory::maskHint($rawKey);

        $this->post(route('models.store'), [
            'name' => 'OpenAI Client Vault',
            'driver' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'default_model' => 'gpt-4o-mini',
            'key_storage_mode' => 'client',
            'api_key' => $rawKey, // Even if sent, client mode must NOT persist it.
            'key_fingerprint' => $fingerprint,
            'key_hint' => $hint,
            'is_default' => '1',
        ])->assertRedirect(route('models.index'));

        $provider = ModelProvider::firstOrFail();

        $this->assertSame('client', $provider->key_storage_mode);
        $this->assertNull($provider->api_key_encrypted);
        $this->assertSame($fingerprint, $provider->key_fingerprint);
        $this->assertSame($hint, $provider->key_hint);
    }

    public function test_github_skill_import_and_catalog_search(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        Http::fake([
            'https://raw.githubusercontent.com/hermes-demo/skills/main/SKILL.md' => Http::response(
                "---\nname: SQL Tuner\ndescription: Optimizes PostgreSQL queries cleanly.\nallowed_tools: [calculator, text_processing]\ntags: [postgres, sql]\n---\n\nAlways inspect query plans before suggesting indexes.",
                200
            ),
            'https://api.github.com/*' => Http::response(['items' => []], 200),
        ]);

        $this->post(route('skills.import-github'), [
            'github_url' => 'https://github.com/hermes-demo/skills',
        ])->assertRedirect(route('skills.index'));

        $skill = Skill::where('name', 'SQL Tuner')->firstOrFail();
        $this->assertSame('github', $skill->source_type);
        $this->assertSame(['calculator', 'text_processing'], $skill->allowed_tools);

        // Install from built-in catalog and search.
        $this->post(route('skills.install-catalog'), [
            'slug' => 'deep-researcher',
        ])->assertRedirect(route('skills.index'));

        $this->get(route('skills.index', ['q' => 'SQL', 'github' => 0]))
            ->assertOk()
            ->assertSee('SQL Tuner');
    }

    public function test_calculator_tool_and_agent_loop_execute_multi_step_tool_calling_with_realtime_usage(): void
    {
        $calc = new CalculatorTool();
        $this->assertSame(23, $calc->execute(['expression' => '(10 + 5) + 4 * 2'])['result']);

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        $clientApiKey = 'sk-or-v1-live-client-key-4321';
        $provider = ModelProvider::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'OpenAI Test',
            'driver' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'key_storage_mode' => 'client',
            'key_fingerprint' => AIProviderFactory::fingerprint($clientApiKey),
            'key_hint' => AIProviderFactory::maskHint($clientApiKey),
            'default_model' => 'gpt-4o-mini',
            'is_active' => true,
            'is_default' => true,
        ]);

        $conversation = Conversation::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'model_provider_id' => $provider->id,
            'title' => 'New Agent Session',
            'model' => 'gpt-4o-mini',
        ]);

        Http::fakeSequence('https://api.openai.com/v1/chat/completions')
            ->push([
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'finish_reason' => 'tool_calls',
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_calc_1',
                            'type' => 'function',
                            'function' => [
                                'name' => 'calculator',
                                'arguments' => json_encode(['expression' => '144 / 12 + 8']),
                            ],
                        ]],
                    ],
                ]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 25, 'total_tokens' => 145],
            ], 200)
            ->push([
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'finish_reason' => 'stop',
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Hasil perhitungan (144 / 12 + 8) adalah 20.',
                    ],
                ]],
                'usage' => ['prompt_tokens' => 180, 'completion_tokens' => 30, 'total_tokens' => 210],
            ], 200);

        $response = $this->postJson(route('agents.run'), [
            'goal' => 'Hitung 144 / 12 + 8 pakai calculator.',
            'provider_id' => $provider->id,
            'model' => 'gpt-4o-mini',
            'client_api_key' => $clientApiKey,
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => 'completed',
                'final_output' => 'Hasil perhitungan (144 / 12 + 8) adalah 20.',
            ]);

        $this->assertDatabaseHas('usage_ledgers', [
            'workspace_id' => $workspace->id,
            'total_tokens' => 145,
        ]);
        $this->assertDatabaseHas('usage_ledgers', [
            'workspace_id' => $workspace->id,
            'total_tokens' => 210,
        ]);

        $this->assertDatabaseHas('tool_executions', [
            'workspace_id' => $workspace->id,
            'tool_name' => 'calculator',
            'status' => 'completed',
        ]);

        // Realtime usage endpoint must reflect the client API key fingerprint & hint.
        $this->getJson(route('usage.realtime'))
            ->assertOk()
            ->assertJsonPath('totals.total_tokens', 355)
            ->assertJsonPath('by_api_key.0.key_hint', AIProviderFactory::maskHint($clientApiKey))
            ->assertJsonPath('by_api_key.0.key_fingerprint', AIProviderFactory::fingerprint($clientApiKey));
    }

    public function test_provider_catalog_search_finds_100milionseek_and_custom_domains(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->getJson(route('models.search-providers', ['q' => '100milion']))
            ->assertOk()
            ->assertJsonFragment([
                'id' => '100milionseek',
                'name' => '100MilionSeek',
                'base_url' => 'https://100milionseek.top/v1',
                'driver' => 'compatible',
            ]);

        $this->getJson(route('models.search-providers', ['q' => 'https://custom-ai.example']))
            ->assertOk()
            ->assertJsonFragment([
                'base_url' => 'https://custom-ai.example/v1',
                'driver' => 'compatible',
            ]);
    }

    public function test_settings_profile_update_and_role_display(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'role' => 'owner',
        ]);

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Role: owner');

        $this->patch(route('settings.profile.update'), [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
            'timezone' => 'Asia/Jakarta',
            'role' => 'admin', // Attempted escalation must be ignored.
        ])->assertRedirect(route('settings.index'));

        $fresh = $user->fresh();
        $this->assertSame('Updated Name', $fresh->name);
        $this->assertSame('updated@example.com', $fresh->email);
        $this->assertSame('Asia/Jakarta', $fresh->timezone);
        $this->assertSame('owner', $fresh->role);
    }

    public function test_admin_and_owner_panel_authorization_and_role_management(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($member)->get(route('admin.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.index'))->assertOk();
        $this->actingAs($owner)->get(route('admin.index'))->assertOk();

        // Admin cannot directly promote member -> admin; it creates a pending RoleChangeRequest for Owner ACC.
        $this->actingAs($admin)
            ->patch(route('admin.users.role', $member), ['role' => 'admin'])
            ->assertRedirect(route('admin.index'));

        $this->assertSame('member', $member->fresh()->role);
        $roleReq = \App\Models\RoleChangeRequest::firstOrFail();
        $this->assertSame('pending', $roleReq->status);
        $this->assertSame('admin', $roleReq->to_role);

        // Admin cannot self-approve the request (403).
        $this->actingAs($admin)
            ->post(route('admin.role-requests.approve', $roleReq))
            ->assertForbidden();

        // Owner approves (ACC) the request -> member becomes admin.
        $this->actingAs($owner)
            ->post(route('admin.role-requests.approve', $roleReq))
            ->assertRedirect(route('admin.index'));

        $this->assertSame('admin', $member->fresh()->role);
        $this->assertSame('approved', $roleReq->fresh()->status);

        // Owner can also directly demote admin back to member without needing approval.
        $this->actingAs($owner)
            ->patch(route('admin.users.role', $member), ['role' => 'member'])
            ->assertRedirect(route('admin.index'));

        $this->assertSame('member', $member->fresh()->role);

        // Admin cannot modify an Owner account.
        $this->actingAs($admin)
            ->patch(route('admin.users.role', $owner), ['role' => 'member'])
            ->assertForbidden();
    }

    public function test_tools_tester_agents_direct_run_and_tasks_run_now(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        // Sync tools and test calculator inline endpoint.
        $this->get(route('tools.index'))->assertOk();
        $calcTool = \App\Models\Tool::where('name', 'calculator')->firstOrFail();

        $this->postJson(route('tools.test', $calcTool), [
            'arguments_json' => '{"expression":"(12 + 8) * 3"}',
        ])->assertOk()->assertJsonPath('output.result', 60);

        // Configure provider & test Agent direct run + Task Run Now.
        $clientApiKey = 'sk-test-agent-run-key-5678';
        $provider = ModelProvider::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'OpenAI Test',
            'driver' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'key_storage_mode' => 'client',
            'key_fingerprint' => AIProviderFactory::fingerprint($clientApiKey),
            'key_hint' => AIProviderFactory::maskHint($clientApiKey),
            'default_model' => 'gpt-4o-mini',
            'is_active' => true,
            'is_default' => true,
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'finish_reason' => 'stop',
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Direct agent execution completed.',
                    ],
                ]],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 15, 'total_tokens' => 65],
            ], 200),
        ]);

        $this->postJson(route('agents.run'), [
            'goal' => 'Summarize workspace status.',
            'provider_id' => $provider->id,
            'client_api_key' => $clientApiKey,
        ])->assertOk()->assertJson(['ok' => true, 'status' => 'completed']);

        $this->post(route('tasks.store'), [
            'name' => 'Morning Digest',
            'cron_expression' => '0 8 * * *',
            'prompt' => 'Check status.',
            'model_provider_id' => $provider->id,
        ])->assertRedirect(route('tasks.index'));

        $task = \App\Models\ScheduledTask::firstOrFail();

        $this->postJson(route('tasks.run', $task), [
            'provider_id' => $provider->id,
            'client_api_key' => $clientApiKey,
        ])->assertOk()->assertJson(['ok' => true]);

        $this->assertNotNull($task->fresh()->last_agent_run_id);
    }

    public function test_github_skill_importer_strips_html_badges_from_description(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        Http::fake([
            'https://raw.githubusercontent.com/demo/sec/main/SKILL.md' => Http::response('', 404),
            'https://raw.githubusercontent.com/demo/sec/master/SKILL.md' => Http::response('', 404),
            'https://raw.githubusercontent.com/demo/sec/main/README.md' => Http::response(
                "<p align=\"center\"><img src=\"banner.png\"></p>\n[![Badge](https://img.shields.io/badge/a-b)](https://example.com)\n# Sec Repo\nPractical security workflows for agents.",
                200
            ),
        ]);

        $this->post(route('skills.import-github'), [
            'github_url' => 'https://github.com/demo/sec',
        ])->assertRedirect(route('skills.index'));

        $skill = Skill::where('name', 'Sec Repo')->firstOrFail();
        $this->assertStringNotContainsString('<p align', $skill->description);
        $this->assertStringContainsString('Practical security workflows for agents.', $skill->description);
    }

    public function test_mobile_hamburger_navigation_manifest_and_apk_projects_exist(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Open navigation menu"', false)
            ->assertSee('aria-label="Mobile quick navigation"', false)
            ->assertSee('manifest.webmanifest', false);

        $this->assertFileExists(public_path('manifest.webmanifest'));
        $this->assertFileExists(base_path('aplikasi/settings.gradle.kts'));
        $this->assertFileExists(base_path('aplikasi/build.gradle.kts'));
        $this->assertFileExists(base_path('aplikasi/gradle.properties'));
        $this->assertFileExists(base_path('aplikasi/app/build.gradle.kts'));
        $this->assertFileExists(base_path('aplikasi/app/src/main/AndroidManifest.xml'));
        $this->assertFileExists(base_path('aplikasi/app/src/main/java/id/my/qorvanta/hermes/MainActivity.java'));
    }

    public function test_database_seeder_runs_idempotently_without_faker(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $admin = User::where('email', '19250779@bsi.ac.id')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('Muhammad Rizki Sumantri', $admin->name);
        $this->assertTrue(password_verify('140306', $admin->password));
    }

    public function test_schedule_task_tool_and_agent_run_management_actions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        $tool = new \App\AI\Tools\BuiltIn\ScheduleTaskTool();
        $res = $tool->execute([
            'name' => 'Notif Halo Jam 7 Pagi',
            'cron_expression' => '0 7 * * *',
            'timezone' => 'Asia/Jakarta',
            'prompt' => 'Halo! Ini pengingat jam 7 pagi.',
        ], [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
        ]);

        $this->assertSame('active', $res['status']);
        $this->assertDatabaseHas('scheduled_tasks', [
            'workspace_id' => $workspace->id,
            'name' => 'Notif Halo Jam 7 Pagi',
            'cron_expression' => '0 7 * * *',
            'timezone' => 'Asia/Jakarta',
        ]);

        // Missing client key returns 422 before creating a failed AgentRun.
        $provider = ModelProvider::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => '100MilionSeek',
            'driver' => 'compatible',
            'base_url' => 'https://100milionseek.top/v1',
            'key_storage_mode' => 'client',
            'default_model' => 'deepseek-v4.1-flash-free',
            'is_active' => true,
        ]);

        $this->postJson(route('agents.run'), [
            'goal' => 'Test goal',
            'provider_id' => $provider->id,
        ])->assertStatus(422);

        $this->assertSame(0, \App\Models\AgentRun::count());

        $failedRun = \App\Models\AgentRun::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'status' => \App\Models\AgentRun::STATUS_FAILED,
            'goal' => 'Failed test run',
            'error_message' => 'Provider [compatible] HTTP 403',
        ]);

        $this->post(route('agents.clear-failed'))->assertRedirect(route('agents.index'));
        $this->assertDatabaseMissing('agent_runs', ['id' => $failedRun->id]);
    }

    public function test_notifications_dispatch_due_tasks_and_send_notification_tool(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        // SendNotificationTool dispatches a live notification.
        $tool = new \App\AI\Tools\BuiltIn\SendNotificationTool();
        $result = $tool->execute([
            'title' => 'Peringatan Cuaca Badai',
            'message' => 'Hujan lebat & angin kencang di Jakarta pukul 07:00 WIB.',
            'severity' => 'urgent',
        ], [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
        ]);

        $this->assertTrue($result['sent']);

        // Due scheduled task is automatically dispatched on poll.
        \App\Models\ScheduledTask::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'Tes notifikasi jam 7 pagi (halo)',
            'prompt' => 'Halo! Ini tes notifikasi jam 7 pagi (WIB).',
            'cron_expression' => '0 7 * * *',
            'timezone' => 'Asia/Jakarta',
            'status' => 'active',
            'next_run_at' => now()->subMinute(),
        ]);

        $this->getJson(route('notifications.poll'))
            ->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('unread_count', 2)
            ->assertJsonFragment(['title' => 'Peringatan Cuaca Badai'])
            ->assertJsonFragment(['title' => 'Tes notifikasi jam 7 pagi (halo)']);

        // Subsequent poll should have 0 newly pending (already marked delivered).
        $this->getJson(route('notifications.poll'))
            ->assertOk()
            ->assertJsonCount(0, 'pending');

        $this->postJson(route('notifications.read-all'))->assertOk();
        $this->getJson(route('notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_admin_maintenance_mode_and_global_announcement_broadcast(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($member)->get(route('dashboard'))->assertOk();

        // Enable Maintenance Mode.
        $this->actingAs($admin)
            ->post(route('admin.maintenance.update'), [
                'enabled' => '1',
                'message' => 'Sedang update sistem Hermes.',
            ])
            ->assertRedirect(route('admin.index'));

        // Member gets 503 maintenance page, while Admin keeps access.
        $this->actingAs($member)->get(route('dashboard'))->assertStatus(503)->assertSee('Sedang update sistem Hermes.');
        $this->actingAs($admin)->get(route('admin.index'))->assertOk();

        // Disable Maintenance Mode and publish Global Announcement with push broadcast.
        $this->actingAs($admin)
            ->post(route('admin.maintenance.update'), [
                'enabled' => '0',
                'message' => 'Online',
            ])
            ->assertRedirect(route('admin.index'));

        $this->actingAs($admin)
            ->post(route('admin.announcement.update'), [
                'enabled' => '1',
                'title' => 'Peringatan Cuaca Ekstrem',
                'message' => 'Waspada hujan badai di wilayah Jabodetabek hari ini.',
                'level' => 'urgent',
                'broadcast_push' => '1',
            ])
            ->assertRedirect(route('admin.index'));

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Peringatan Cuaca Ekstrem')
            ->assertSee('Waspada hujan badai di wilayah Jabodetabek hari ini.');

        $this->assertDatabaseHas('agent_notifications', [
            'user_id' => $member->id,
            'title' => 'Peringatan Cuaca Ekstrem',
            'severity' => 'urgent',
        ]);
    }

    public function test_whatsapp_qr_pairing_code_and_auto_notification_forwarding(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        // Create WhatsApp connection via QR method (wa.me fallback / pairing code).
        $this->post(route('whatsapp.store'), [
            'label' => 'HP Rizki',
            'driver' => 'fonnte',
            'gateway_url' => 'https://api.fonnte.com/send',
            'phone_number' => '081234567890',
            'api_token' => 'fonnte-secret-token',
            'link_method' => 'qr',
        ])->assertRedirect(route('whatsapp.index'));

        $conn = \App\Models\WhatsappConnection::firstOrFail();
        $this->assertSame('6281234567890', $conn->phone_number);
        $this->assertNotNull($conn->pairing_code);
        $this->assertSame('qr_ready', $conn->status);

        // Verify with the generated pairing code.
        $this->post(route('whatsapp.verify', $conn), [
            'pairing_code' => $conn->pairing_code,
        ])->assertRedirect(route('whatsapp.index'));

        $this->assertSame('connected', $conn->fresh()->status);

        // Sending a Hermes notification automatically forwards to connected WhatsApp!
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true], 200),
        ]);

        app(\App\Services\NotificationDispatcherService::class)->send(
            workspace: $workspace,
            user: $user,
            title: 'Notif Jam 7 Pagi',
            body: 'Halo! Ini pesan masuk ke HP dan WhatsApp.',
            severity: 'urgent',
        );

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request['target'] === '6281234567890'
                && str_contains($request['message'], 'Notif Jam 7 Pagi');
        });

        // Verify Android monochrome notification icon exists & mobile dropdown fixes are present.
        $this->assertFileExists(base_path('aplikasi/app/src/main/res/drawable/ic_stat_hermes.xml'));
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('fixed inset-x-3 top-16', false);
    }

    public function test_chatgpt_style_chat_is_separated_from_autonomous_agent_loop(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        $provider = ModelProvider::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'OpenRouter Chat',
            'driver' => 'openrouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'key_storage_mode' => 'client',
            'default_model' => 'openai/gpt-4o-mini',
            'is_active' => true,
            'is_default' => true,
        ]);

        $conversation = Conversation::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'model_provider_id' => $provider->id,
            'title' => 'New Chat',
            'model' => 'openai/gpt-4o-mini',
        ]);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'openai/gpt-4o-mini',
                'choices' => [[
                    'finish_reason' => 'stop',
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Halo! Saya siap mengobrol seperti ChatGPT tanpa menjalankan AgentLoop.',
                    ],
                ]],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 20, 'total_tokens' => 60],
            ], 200),
        ]);

        $this->postJson(route('chat.send', $conversation), [
            'message' => 'Halo, jelaskan konsep singkat Laravel.',
            'provider_id' => $provider->id,
            'model' => 'openai/gpt-4o-mini',
            'client_api_key' => 'sk-or-v1-test-chat-only',
        ])->assertOk()->assertJson([
            'ok' => true,
            'mode' => 'chat',
            'assistant_message' => [
                'content' => 'Halo! Saya siap mengobrol seperti ChatGPT tanpa menjalankan AgentLoop.',
                'total_tokens' => 60,
            ],
        ]);

        $this->assertSame(0, \App\Models\AgentRun::count());
    }

    public function test_workspace_quota_limit_2_and_admin_quota_increase(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member', 'workspace_limit' => 2]);

        // First login creates 1st personal workspace automatically.
        $this->actingAs($member)->get(route('dashboard'))->assertOk();
        $this->assertSame(1, $member->ownedWorkspaces()->count());

        // Member creates 2nd workspace (allowed).
        $this->actingAs($member)
            ->post(route('workspaces.store'), ['name' => 'Workspace Kedua'])
            ->assertRedirect(route('workspaces.index'));
        $this->assertSame(2, $member->ownedWorkspaces()->count());

        // 3rd workspace must be blocked at limit 2 with contact admin prompt.
        $this->actingAs($member)
            ->post(route('workspaces.store'), ['name' => 'Workspace Ketiga'])
            ->assertSessionHasErrors('workspace');
        $this->assertSame(2, $member->ownedWorkspaces()->count());

        // Admin raises member workspace_limit to 4.
        $this->actingAs($admin)
            ->patch(route('admin.users.workspace-limit', $member), ['workspace_limit' => 4])
            ->assertRedirect(route('admin.index'));
        $this->assertSame(4, $member->fresh()->workspace_limit);

        // Member can now create 3rd workspace.
        $this->actingAs($member->fresh())
            ->post(route('workspaces.store'), ['name' => 'Workspace Ketiga'])
            ->assertRedirect(route('workspaces.index'));
        $this->assertSame(3, $member->ownedWorkspaces()->count());
    }

    public function test_multi_device_notification_polling_delivers_to_both_phone_and_laptop(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($member)->get(route('dashboard'))->assertOk();

        // Admin broadcasts announcement.
        $this->actingAs($admin)
            ->post(route('admin.announcement.update'), [
                'enabled' => '1',
                'title' => 'Info Badai Nasional',
                'message' => 'Siaga cuaca ekstrem di seluruh Indonesia.',
                'level' => 'urgent',
                'broadcast_push' => '1',
            ])
            ->assertRedirect(route('admin.index'));

        // Laptop polls with since_id=0 and receives the alert + announcement.
        $laptopPoll = $this->actingAs($member)
            ->getJson(route('notifications.poll', ['since_id' => 0]))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Info Badai Nasional'])
            ->assertJsonPath('announcement.enabled', true);

        $latestId = $laptopPoll->json('latest_id');
        $this->assertGreaterThan(0, $latestId);

        // Phone (different device with since_id=0) ALSO receives the same alert even after laptop polled!
        $this->actingAs($member)
            ->getJson(route('notifications.poll', ['since_id' => 0]))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Info Badai Nasional'])
            ->assertJsonPath('announcement.enabled', true);

        // Laptop polling again with since_id=$latestId does NOT receive duplicate alert.
        $this->actingAs($member)
            ->getJson(route('notifications.poll', ['since_id' => $latestId]))
            ->assertOk()
            ->assertJsonCount(0, 'pending');
    }

    public function test_whatsapp_system_vs_custom_gateway_selection_and_admin_config(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->actingAs($member)->get(route('dashboard'))->assertOk();

        // Admin configures System WhatsApp Gateway.
        $this->actingAs($admin)
            ->post(route('admin.whatsapp-gateway.update'), [
                'driver' => 'waha',
                'gateway_url' => 'https://sys-wa.qorvanta.my.id',
                'session_name' => 'auto',
                'bearer_token' => 'sys-secret-123',
                'enabled' => '1',
            ])
            ->assertRedirect(route('admin.index'));

        Http::fake([
            'https://sys-wa.qorvanta.my.id/api/sessions' => Http::response(['status' => 'SCAN_QR_CODE'], 200),
            'https://sys-wa.qorvanta.my.id/api/sessions/hermes_u*' => Http::sequence()
                ->push(['status' => 'SCAN_QR_CODE'], 200)
                ->push(['status' => 'SCAN_QR_CODE'], 200)
                ->push(['status' => 'WORKING'], 200),
            'https://sys-wa.qorvanta.my.id/api/hermes_u*' => Http::response([
                'ok' => true,
                'status' => 'SCAN_QR_CODE',
                'data' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            ], 200),
        ]);

        // Member selects 'system' gateway mode without specifying custom gateway_url & gets real scannable QR.
        $this->actingAs($member)
            ->post(route('whatsapp.store'), [
                'label' => 'WA Sistem HP',
                'gateway_mode' => 'system',
                'phone_number' => '081987654321',
                'link_method' => 'qr',
            ])
            ->assertRedirect(route('whatsapp.index'))
            ->assertSessionHasNoErrors();

        $conn = \App\Models\WhatsappConnection::where('label', 'WA Sistem HP')->firstOrFail();
        $this->assertSame('system', $conn->gateway_mode);
        $this->assertSame('6281987654321', $conn->phone_number);
        $this->assertSame('qr_ready', $conn->status);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $conn->qr_payload);
        $this->assertNull($conn->pairing_code);

        // Live status polling detects WORKING and automatically flips connection to 'connected'!
        $this->actingAs($member)
            ->getJson(route('whatsapp.status', $conn))
            ->assertOk()
            ->assertJson(['connected' => false, 'status' => 'qr_ready']);

        $this->actingAs($member)
            ->getJson(route('whatsapp.status', $conn))
            ->assertOk()
            ->assertJson(['connected' => true, 'status' => 'connected']);

        $this->assertSame('connected', $conn->fresh()->status);
        $this->assertFileExists(base_path('wa-gateway/server.js'));
        $this->assertFileExists(base_path('wa-gateway/package.json'));
    }

    public function test_email_account_send_tool_and_drive_backup_zip_creation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        // Store SMTP account.
        $this->post(route('emails.accounts.store'), [
            'label' => 'Gmail Kerja',
            'from_name' => 'Rizki',
            'from_email' => 'rizki@example.com',
            'smtp_host' => 'smtp.example.com',
            'smtp_port' => 587,
            'smtp_encryption' => 'tls',
            'password' => 'secret-app-password',
        ])->assertRedirect();

        $account = \App\Models\EmailAccount::firstOrFail();
        $this->assertNotSame('secret-app-password', $account->getRawOriginal('password_encrypted'));
        $this->assertSame('secret-app-password', $account->password_encrypted);

        // Local ZIP Backup & Drive Backup tool execution.
        $backupTool = new \App\AI\Tools\BuiltIn\BackupToDriveTool();
        $backupRes = $backupTool->execute(['destination' => 'local'], [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
        ]);

        $this->assertSame('uploaded', $backupRes['status']);
        $this->assertGreaterThan(0, $backupRes['size_bytes']);
        $backupRecord = \App\Models\DriveBackup::findOrFail($backupRes['backup_id']);
        $this->assertTrue(\Illuminate\Support\Facades\Storage::disk('local')->exists($backupRecord->local_path));

        // Download endpoint works cleanly.
        $this->get(route('backups.download', $backupRecord))->assertOk();

        // Usage chart endpoint includes 14-day daily_series.
        $this->getJson(route('usage.realtime'))
            ->assertOk()
            ->assertJsonCount(14, 'daily_series');
    }

    public function test_branding_assets_seo_meta_robots_and_sitemap(): void
    {
        $this->assertFileExists(public_path('images/qh-favicon.png'));
        $this->assertFileExists(public_path('images/qorvanta-hermes-logo.png'));
        $this->assertFileExists(public_path('robots.txt'));

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Sitemap: https://qorvanta.my.id/sitemap.xml', (string) $robots);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('images/qh-favicon.png', false)
            ->assertSee('images/qorvanta-hermes-logo.png', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('og:image', false);

        $appUrl = rtrim(config('app.url'), '/');
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<urlset', false)
            ->assertSee($appUrl.'/login', false);
    }

    public function test_user_to_user_email_inbox_detection_and_realtime_polling(): void
    {
        $userA = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $userB = User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);

        $this->actingAs($userA)->get(route('dashboard'))->assertOk();
        $this->actingAs($userB)->get(route('dashboard'))->assertOk();

        // Alice sends an email directly to Bob's Hermes email address without needing SMTP.
        $this->actingAs($userA)
            ->post(route('emails.send'), [
                'to_email' => 'bob@example.com',
                'subject' => 'Halo Bob!',
                'body' => 'Ini pesan langsung dari Alice ke Inbox Bob.',
            ])
            ->assertRedirect();

        // Bob polls his live inbox and sees Alice's message as inbound.
        $this->actingAs($userB)
            ->getJson(route('emails.poll'))
            ->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('inbound_count', 1)
            ->assertJsonFragment([
                'direction' => 'inbound',
                'from_email' => 'alice@example.com',
                'subject' => 'Halo Bob!',
                'body' => 'Ini pesan langsung dari Alice ke Inbox Bob.',
            ]);

        // Bob also received a live notification alert.
        $this->assertDatabaseHas('agent_notifications', [
            'user_id' => $userB->id,
            'title' => 'Email masuk dari Alice',
        ]);
    }

    public function test_drive_backup_includes_api_keys_and_chat_sessions_and_restores_them(): void
    {
        $user = User::factory()->create(['email' => 'owner-backup@example.com']);
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        $conv = Conversation::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'title' => 'Sesi Penting',
            'model' => 'gpt-4o-mini',
        ]);

        \App\Models\Message::create([
            'conversation_id' => $conv->id,
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => 'Catatan penting saya',
        ]);

        \App\Models\Memory::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'category' => 'preference',
            'title' => 'Bahasa',
            'content' => 'Selalu jawab dalam Bahasa Indonesia.',
            'source' => 'manual',
        ]);

        $clientKeys = ['1' => 'sk-personal-vault-backup-999'];

        $this->actingAs($user)
            ->post(route('backups.store'), [
                'destination' => 'local',
                'include_api_keys' => '1',
                'client_api_keys_json' => json_encode($clientKeys),
            ])
            ->assertRedirect();

        $backup = \App\Models\DriveBackup::latest('id')->firstOrFail();

        // Remove conversation & memory, then restore from the backup.
        $conv->delete();
        \App\Models\Memory::where('workspace_id', $workspace->id)->delete();
        $this->assertSame(0, Conversation::where('workspace_id', $workspace->id)->count());

        $this->actingAs($user)
            ->post(route('backups.restore', $backup))
            ->assertRedirect()
            ->assertSessionHas('restored_client_api_keys', $clientKeys);

        $this->assertDatabaseHas('conversations', [
            'workspace_id' => $workspace->id,
            'title' => 'Sesi Penting',
        ]);
        $this->assertDatabaseHas('messages', [
            'workspace_id' => $workspace->id,
            'content' => 'Catatan penting saya',
        ]);
        $this->assertDatabaseHas('memories', [
            'workspace_id' => $workspace->id,
            'content' => 'Selalu jawab dalam Bahasa Indonesia.',
        ]);
    }

    public function test_security_headers_ssrf_guard_suspended_jwt_and_rbac(): void
    {
        // 1. Security Headers present on web responses
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy');

        // 2. SSRF Protection blocks internal / cloud metadata URLs
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->actingAs($user)
            ->post(route('models.store'), [
                'name' => 'SSRF Probe',
                'driver' => 'compatible',
                'base_url' => 'http://169.254.169.254/latest/meta-data/',
                'default_model' => 'gpt-4o-mini',
                'key_storage_mode' => 'client',
            ])
            ->assertSessionHasErrors('base_url');

        $this->actingAs($user)
            ->post(route('whatsapp.store'), [
                'label' => 'SSRF WA',
                'gateway_mode' => 'custom',
                'driver' => 'waha',
                'gateway_url' => 'http://127.0.0.1:5432',
                'phone_number' => '081234567890',
                'link_method' => 'qr',
            ])
            ->assertSessionHasErrors('gateway_url');

        $this->actingAs($user)
            ->post(route('emails.accounts.store'), [
                'label' => 'SSRF SMTP',
                'from_name' => 'Test',
                'from_email' => 'test@example.com',
                'smtp_host' => '127.0.0.1',
                'smtp_port' => 25,
                'smtp_encryption' => 'none',
                'password' => 'pass',
            ])
            ->assertSessionHasErrors('smtp_host');

        // 3. Suspended user cannot auto-login via previously issued House Key JWT
        $jwt = app(JwtService::class)->issueForUser($user, 'Old Key', 30)['jwt'];
        $user->update(['is_active' => false]);
        auth()->logout();

        $this->postJson(route('auth.jwt-login'), ['jwt' => $jwt])
            ->assertStatus(401)
            ->assertJson(['authenticated' => false]);
    }
}
