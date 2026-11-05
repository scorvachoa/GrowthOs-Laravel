<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CRUD de canales desde /company y generación de códigos de invitación.
 * Los canales se autorizan con los permisos de empresa (ChannelPolicy) y el
 * binding de ruta está acotado por el global scope de organización.
 */
class CompanyChannelCrudTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create();

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Canal Nuevo',
            'color' => '#ff0000',
            'locales' => ['es'],
        ], $overrides);
    }

    public function test_admin_creates_a_channel_in_his_organization(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/channels', $this->payload())
            ->assertRedirect();

        $channel = Channel::where('name', 'Canal Nuevo')->firstOrFail();

        $this->assertSame($this->org->id, $channel->organization_id);
        $this->assertSame(['es'], $channel->locales);
        $this->assertSame('#ff0000', $channel->color);
    }

    public function test_channel_name_is_unique_per_organization_only(): void
    {
        Channel::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Repetido',
        ]);
        Channel::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'name' => 'Repetido',
        ]);

        // Mismo nombre en la propia empresa → falla.
        $this->actingAs($this->admin)
            ->post('/company/channels', $this->payload(['name' => 'Repetido']))
            ->assertSessionHasErrors('name');

        // El mismo nombre usado por otra empresa no debe bloquear.
        $this->actingAs($this->admin)
            ->post('/company/channels', $this->payload(['name' => 'Andino']))
            ->assertRedirect();

        $this->assertDatabaseHas('channels', [
            'name' => 'Andino',
            'organization_id' => $this->org->id,
        ]);
    }

    public function test_admin_updates_a_channel_of_his_organization(): void
    {
        $channel = Channel::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Canal Original',
        ]);

        $this->actingAs($this->admin)
            ->post("/company/channels/{$channel->id}", $this->payload([
                'name' => 'Canal Editado',
                'color' => '#00ff00',
                'locales' => ['es', 'en'],
            ]))
            ->assertRedirect();

        $channel->refresh();

        $this->assertSame('Canal Editado', $channel->name);
        $this->assertSame('#00ff00', $channel->color);
        $this->assertSame(['es', 'en'], $channel->locales);
    }

    public function test_admin_deletes_a_channel_of_his_organization(): void
    {
        $channel = Channel::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->admin)
            ->post("/company/channels/{$channel->id}/delete")
            ->assertRedirect();

        $this->assertDatabaseMissing('channels', ['id' => $channel->id]);
    }

    public function test_channel_from_another_organization_is_not_reachable(): void
    {
        $foreignChannel = Channel::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
        ]);

        $this->actingAs($this->admin)
            ->post("/company/channels/{$foreignChannel->id}", $this->payload(['name' => 'Secuestrado']))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->post("/company/channels/{$foreignChannel->id}/delete")
            ->assertNotFound();

        $this->assertDatabaseHas('channels', [
            'id' => $foreignChannel->id,
            'name' => $foreignChannel->name,
        ]);
    }

    public function test_channel_requires_at_least_one_locale(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/channels', $this->payload(['locales' => []]))
            ->assertSessionHasErrors('locales');
    }

    public function test_admin_generates_an_invite_code_for_his_organization(): void
    {
        $this->actingAs($this->admin)
            ->post('/company/generate-invite')
            ->assertRedirect();

        $this->assertNotNull($this->org->refresh()->invite_code);
    }

    public function test_admin_cannot_generate_an_invite_code_for_another_organization(): void
    {
        $foreignOrg = Organization::factory()->create(['invite_code' => null]);

        $this->actingAs($this->admin)
            ->post('/company/generate-invite', ['organization_id' => $foreignOrg->id])
            ->assertForbidden();

        $this->assertNull($foreignOrg->refresh()->invite_code);
    }

    public function test_employee_without_company_permissions_cannot_manage_channels(): void
    {
        $employee = User::factory()->create(['organization_id' => $this->org->id]);
        $employee->assignRole('Employee');

        $this->actingAs($employee)
            ->post('/company/channels', $this->payload())
            ->assertForbidden();

        $this->assertDatabaseMissing('channels', [
            'name' => 'Canal Nuevo',
            'organization_id' => $this->org->id,
        ]);
    }
}
