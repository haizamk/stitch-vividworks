<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class I2OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_onboarding_creates_tenant_membership_and_free_subscription(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/onboarding');

        $response->assertCreated()
            ->assertJsonPath('plan_code', 'free');

        $this->assertDatabaseHas('tenant_memberships', [
            'user_id' => $user->id,
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'plan_code' => 'free',
            'status' => 'active',
        ]);
    }

    public function test_onboarding_is_idempotent_for_same_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/onboarding')->assertCreated();
        $count = Tenant::query()->count();

        $this->postJson('/api/onboarding')->assertOk();
        $this->assertSame($count, Tenant::query()->count());
    }

    public function test_verified_user_can_create_project_after_onboarding(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/onboarding')->assertCreated();

        $response = $this->postJson('/api/projects', [
            'display_name' => 'Laman utama',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['project_id', 'public_id']);

        $projectId = $response->json('project_id');
        $this->assertIsString($projectId);
        $this->assertLessThanOrEqual(64, strlen($projectId));
        $this->assertStringStartsWith('vw_', $projectId);

        $this->assertDatabaseHas('projects', [
            'project_id' => $projectId,
        ]);
    }

    public function test_unverified_user_cannot_create_project(): void
    {
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);
        $this->postJson('/api/onboarding')->assertCreated();

        $this->postJson('/api/projects', ['display_name' => 'X'])
            ->assertForbidden();
    }
}