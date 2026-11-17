<?php

namespace Database\Factories;

use App\Models\IntegrationCredential;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IntegrationCredential>
 */
class IntegrationCredentialFactory extends Factory
{
    protected $model = IntegrationCredential::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'owner_type' => IntegrationCredential::OWNER_ORGANIZATION,
            'owner_id' => 0,
            'provider' => 'youtube',
            'credentials' => ['api_key' => 'AIzaSyFactoryKey1234567890abcdefghij'],
        ];
    }

    public function forOrganization(Organization $organization, string $provider = 'youtube', array $credentials = []): static
    {
        return $this->state(fn () => [
            'organization_id' => $organization->id,
            'owner_type' => IntegrationCredential::OWNER_ORGANIZATION,
            'owner_id' => 0,
            'provider' => $provider,
            'credentials' => $credentials ?: ['api_key' => 'AIzaSyCompanyKey1234567890abcdefghij'],
        ]);
    }

    public function forUser(User $user, string $provider = 'elevenlabs', array $credentials = []): static
    {
        return $this->state(fn () => [
            'organization_id' => $user->organization_id,
            'owner_type' => IntegrationCredential::OWNER_USER,
            'owner_id' => $user->id,
            'provider' => $provider,
            'credentials' => $credentials ?: ['api_key' => 'xi-user-key-1234567890abcdefghij'],
        ]);
    }
}
