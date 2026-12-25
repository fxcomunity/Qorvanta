<?php

namespace Tests\Feature;

use App\Livewire\WorkspaceSwitcher;
use App\Models\AuditLog;
use App\Models\ModelProvider;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AuthAndWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_hermes_tables_exist_after_migration(): void
    {
        $expectedTables = [
            'users',
            'workspaces',
            'workspace_members',
            'model_providers',
            'conversations',
            'messages',
            'agent_runs',
            'agent_steps',
            'memories',
            'tools',
            'skills',
            'tool_executions',
            'scheduled_tasks',
            'usage_ledgers',
            'uploaded_files',
            'audit_logs',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }
    }

    public function test_registration_creates_user_personal_workspace_and_redirects_to_dashboard(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Alya Rahman',
            'email' => 'alya@example.com',
            'workspace_name' => 'Alya Lab',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'alya@example.com')->firstOrFail();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        $this->assertSame('Alya Lab', $workspace->name);
        $this->assertTrue($workspace->is_personal);
        $this->assertDatabaseHas('workspace_members', [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'auth.registered',
        ]);
    }

    public function test_login_logout_and_dashboard_access_flow(): void
    {
        $user = User::factory()->create([
            'password' => 'SecretPass123!',
        ]);

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Workspace Overview')
            ->assertSee("{$user->name}'s Workspace");

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_user_can_create_switch_update_and_delete_secondary_workspace(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // First dashboard visit provisions personal workspace.
        $this->get(route('dashboard'))->assertOk();
        $personal = Workspace::where('owner_id', $user->id)->where('is_personal', true)->firstOrFail();

        // Create secondary workspace.
        $this->post(route('workspaces.store'), [
            'name' => 'Research Ops',
            'description' => 'Secondary project workspace',
        ])->assertRedirect(route('workspaces.index'));

        $secondary = Workspace::where('owner_id', $user->id)->where('name', 'Research Ops')->firstOrFail();
        $this->assertFalse($secondary->is_personal);

        // Update secondary workspace.
        $this->patch(route('workspaces.update', $secondary), [
            'name' => 'Research Ops v2',
            'description' => 'Updated description',
        ])->assertRedirect(route('workspaces.index'));

        $this->assertSame('Research Ops v2', $secondary->fresh()->name);

        // Livewire switcher switches back to personal workspace.
        Livewire::test(WorkspaceSwitcher::class)
            ->call('switchTo', $personal->id)
            ->assertSet('activeWorkspaceId', $personal->id);

        // Personal workspace cannot be deleted.
        $this->delete(route('workspaces.destroy', $personal))->assertForbidden();

        // Secondary workspace can be deleted.
        $this->delete(route('workspaces.destroy', $secondary))->assertRedirect(route('workspaces.index'));
        $this->assertSoftDeleted('workspaces', ['id' => $secondary->id]);
    }

    public function test_users_cannot_access_or_modify_other_users_workspaces(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
        $ownerWorkspace = Workspace::where('owner_id', $owner->id)->firstOrFail();

        $this->actingAs($intruder)
            ->post(route('workspaces.switch', $ownerWorkspace))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->patch(route('workspaces.update', $ownerWorkspace), ['name' => 'Hijacked'])
            ->assertForbidden();
    }

    public function test_all_navigation_module_pages_render_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (['chat', 'agents', 'tasks', 'memory', 'skills', 'tools', 'models', 'usage', 'settings', 'workspaces'] as $routePrefix) {
            $this->get(route("{$routePrefix}.index"))->assertOk();
        }
    }

    public function test_model_provider_api_key_is_encrypted_and_hidden_from_serialization(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $workspace = Workspace::where('owner_id', $user->id)->firstOrFail();

        $provider = ModelProvider::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'name' => 'OpenAI Primary',
            'driver' => 'openai',
            'api_key_encrypted' => 'sk-test-secret-key-123',
            'default_model' => 'gpt-4o-mini',
        ]);

        $serialized = $provider->toArray();
        $this->assertArrayNotHasKey('api_key_encrypted', $serialized);
        $this->assertSame('sk-test-secret-key-123', $provider->fresh()->api_key_encrypted);
        $this->assertDatabaseMissing('model_providers', [
            'id' => $provider->id,
            'api_key_encrypted' => 'sk-test-secret-key-123',
        ]);

        $this->assertGreaterThanOrEqual(1, AuditLog::count());
    }
}
