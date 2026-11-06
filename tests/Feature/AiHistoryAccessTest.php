<?php

namespace Tests\Feature;

use App\Models\GeneratedVideo;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresión de Fase 1: show/destroy/downloadTxt resuelven el video con
 * baseQuery(), que aplica el scope de propiedad (user_scope). Un Admin solo
 * encuentra sus propios videos; el Super Admin ve todos.
 */
class AiHistoryAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $adminA;

    private User $adminB;

    private User $superAdmin;

    private GeneratedVideo $videoA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();

        $this->adminA = User::factory()->create(['organization_id' => $this->org->id]);
        $this->adminA->assignRole('Admin');

        $this->adminB = User::factory()->create(['organization_id' => $this->org->id]);
        $this->adminB->assignRole('Admin');

        $this->superAdmin = User::factory()->create(['organization_id' => null]);
        $this->superAdmin->assignRole('Super Admin');

        $this->videoA = GeneratedVideo::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->adminA->id,
            'idea' => 'Idea privada del admin A',
            'script' => 'Guion privado',
            'status' => GeneratedVideo::STATUS_COMPLETED,
        ]);
    }

    public function test_another_admin_of_the_same_company_cannot_read_the_video(): void
    {
        $this->actingAs($this->adminB)
            ->getJson("/ai/history/{$this->videoA->id}")
            ->assertNotFound();
    }

    public function test_another_admin_of_the_same_company_cannot_download_the_video(): void
    {
        $this->actingAs($this->adminB)
            ->get("/ai/history/{$this->videoA->id}/download")
            ->assertNotFound();
    }

    public function test_another_admin_of_the_same_company_cannot_delete_the_video(): void
    {
        $this->actingAs($this->adminB)
            ->deleteJson("/ai/history/{$this->videoA->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('generated_videos', ['id' => $this->videoA->id]);
    }

    public function test_owner_can_read_and_download_his_own_video(): void
    {
        $this->actingAs($this->adminA)
            ->getJson("/ai/history/{$this->videoA->id}")
            ->assertOk()
            ->assertJsonFragment(['id' => $this->videoA->id]);

        $this->actingAs($this->adminA)
            ->get("/ai/history/{$this->videoA->id}/download")
            ->assertOk();
    }

    public function test_super_admin_can_read_any_video(): void
    {
        $this->actingAs($this->superAdmin)
            ->withSession(['active_company_id' => $this->org->id])
            ->getJson("/ai/history/{$this->videoA->id}")
            ->assertOk()
            ->assertJsonFragment(['id' => $this->videoA->id]);
    }

    public function test_super_admin_in_platform_mode_cannot_read_tenant_data(): void
    {
        $this->actingAs($this->superAdmin)
            ->getJson("/ai/history/{$this->videoA->id}")
            ->assertForbidden();
    }

    public function test_history_listing_does_not_include_other_users_videos(): void
    {
        GeneratedVideo::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->adminB->id,
            'idea' => 'Idea del admin B',
            'script' => 'Guion B',
            'status' => GeneratedVideo::STATUS_COMPLETED,
        ]);

        $this->actingAs($this->adminA)
            ->get('/ai/history')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('AI/History')
                ->has('videos.data', 1)
                ->where('videos.data.0.idea', 'Idea privada del admin A'));
    }
}
