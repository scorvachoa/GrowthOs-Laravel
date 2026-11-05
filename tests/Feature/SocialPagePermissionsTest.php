<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\RoleProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Facebook e Instagram dejaron de colgar de `view empresa`: cada página
 * (hub, comentarios y mensajes) tiene su propio permiso de lectura, mientras
 * que publicar/responder/borrar siguen exigiendo `edit empresa`.
 */
class SocialPagePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $viewer;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $this->org = Organization::factory()->create(['name' => 'Empresa Redes']);

        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->admin->assignRole('Admin');

        // Sólo podía ver la empresa bajo el modelo anterior.
        $this->viewer = User::factory()->create(['organization_id' => $this->org->id]);
        $this->viewer->assignRole('Employee');
        $this->viewer->givePermissionTo([
            'view facebook',
            'view facebook comments',
            'view facebook messages',
            'view instagram',
            'view instagram comments',
            'view instagram messages',
        ]);

        $this->employee = User::factory()->create(['organization_id' => $this->org->id]);
        $this->employee->assignRole('Employee');
        $this->employee->givePermissionTo('view empresa');
    }

    private const PAGES = [
        '/facebook',
        '/facebook/comments',
        '/facebook/messages',
        '/instagram',
        '/instagram/comments',
        '/instagram/messages',
    ];

    public function test_admin_role_includes_the_new_social_permissions(): void
    {
        $expected = [
            'view facebook',
            'view facebook comments',
            'view facebook messages',
            'view instagram',
            'view instagram comments',
            'view instagram messages',
        ];

        foreach ($expected as $permission) {
            $this->assertTrue(
                $this->admin->hasPermissionTo($permission),
                "El rol Admin debería tener el permiso [{$permission}]."
            );
        }

        $this->assertContains('view facebook', app(RoleProvisioningService::class)->permissions());
    }

    public function test_view_empresa_alone_no_longer_grants_access_to_social_pages(): void
    {
        foreach (self::PAGES as $url) {
            $this->actingAs($this->employee)
                ->get($url)
                ->assertForbidden();
        }
    }

    public function test_social_permissions_grant_access_page_by_page(): void
    {
        foreach (self::PAGES as $url) {
            $this->actingAs($this->viewer)
                ->get($url)
                ->assertOk();
        }
    }

    public function test_page_permissions_are_independent(): void
    {
        $commentsOnly = User::factory()->create(['organization_id' => $this->org->id]);
        $commentsOnly->assignRole('Employee');
        $commentsOnly->givePermissionTo('view facebook comments');

        $this->actingAs($commentsOnly)->get('/facebook/comments')->assertOk();
        $this->actingAs($commentsOnly)->get('/facebook')->assertForbidden();
        $this->actingAs($commentsOnly)->get('/facebook/messages')->assertForbidden();
    }

    public function test_write_actions_still_require_edit_empresa(): void
    {
        $this->actingAs($this->viewer)
            ->post('/facebook/publish', ['message' => 'Hola'])
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->post('/instagram/comments/reply', ['comment_id' => '123_456', 'message' => 'Hola'])
            ->assertForbidden();

        $editor = User::factory()->create(['organization_id' => $this->org->id]);
        $editor->assignRole('Employee');
        $editor->givePermissionTo(['view facebook', 'edit empresa']);

        // Pasa el middleware y falla en la validación (302), nunca con 403.
        $this->actingAs($editor)
            ->post('/facebook/publish', [])
            ->assertRedirect();
    }
}
