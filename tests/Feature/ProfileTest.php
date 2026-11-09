<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_profile_page_shares_the_selected_avatar(): void
    {
        $user = User::factory()->create();
        $user->settings = ['avatar' => 'fox'];
        $user->save();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('avatar', 'fox'));
    }

    public function test_avatar_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => 'actor-chaplin-comedy',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertSame('actor-chaplin-comedy', $user->fresh()->settings['avatar']);
    }

    public function test_avatar_can_be_reset_to_the_initials(): void
    {
        $user = User::factory()->create();
        $user->settings = ['avatar' => 'cat'];
        $user->save();

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => null,
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->settings['avatar']);
    }

    public function test_invalid_avatar_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => '../actor-chaplin',
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->settings['avatar'] ?? null);
    }

    public function test_updating_the_profile_keeps_the_avatar_and_other_settings(): void
    {
        $user = User::factory()->create();
        $user->settings = ['avatar' => 'lion', 'use_blocks' => false];
        $user->save();

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => 'Nuevo Nombre',
                'email' => $user->email,
            ])
            ->assertSessionHasNoErrors();

        $settings = $user->fresh()->settings;

        $this->assertSame('lion', $settings['avatar']);
        $this->assertFalse($settings['use_blocks']);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
