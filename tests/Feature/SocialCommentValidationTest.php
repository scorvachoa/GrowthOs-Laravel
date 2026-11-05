<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SocialConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regresión de Fase 1: comment_id / media_id se validan con regex antes de
 * tocar la Graph API. Un id con "/" o "?" se usaba para construir rutas como
 * /{comment-id}/replies y podía inyectar segmentos en la URL.
 */
class SocialCommentValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $org = Organization::factory()->create();
        $this->admin = User::factory()->create(['organization_id' => $org->id]);
        $this->admin->assignRole('Admin');

        Http::fake();
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function invalidFacebookCommentIds(): array
    {
        return [
            'path traversal' => ['../../me/accounts', ['message' => 'hola']],
            'query injection' => ['c1?fields=access_token', ['message' => 'hola']],
            'space' => ['c1 2', ['message' => 'hola']],
            'slash' => ['c1/replies', ['message' => 'hola']],
            'too long' => [str_repeat('a', 65), ['message' => 'hola']],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('invalidFacebookCommentIds')]
    public function test_facebook_reply_rejects_a_malformed_comment_id(string $commentId, array $extra): void
    {
        $this->actingAs($this->admin)
            ->postJson('/facebook/comments/reply', array_merge([
                'comment_id' => $commentId,
            ], $extra))
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_facebook_hide_rejects_a_malformed_comment_id(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/facebook/comments/hide', [
                'comment_id' => '../../me',
                'hidden' => true,
            ])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_facebook_delete_rejects_a_malformed_comment_id(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/facebook/comments/delete', [
                'comment_id' => 'c1?access_token=leak',
            ])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_instagram_hide_rejects_a_malformed_comment_id(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/instagram/comments/hide', [
                'comment_id' => '../media',
                'hidden' => true,
            ])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_instagram_delete_media_rejects_a_malformed_media_id(): void
    {
        $this->actingAs($this->admin)
            ->postJson('/instagram/media/delete', [
                'media_id' => '123?fields=id',
            ])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_valid_ids_pass_validation(): void
    {
        SocialConnection::create([
            'organization_id' => $this->admin->organization_id,
            'provider' => 'facebook',
            'page_id' => '1258598414001431',
            'page_name' => 'InkaGo',
            'access_token' => 'EAAG-test-token',
            'meta' => [],
        ]);

        Http::fake(['*' => Http::response(['id' => 'reply_1'])]);

        $this->actingAs($this->admin)
            ->post('/facebook/comments/reply', [
                'comment_id' => '1234567890_9876543210',
                'message' => 'Gracias por el comentario',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }
}
