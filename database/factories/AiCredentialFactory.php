<?php

namespace Database\Factories;

use App\Models\AiCredential;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiCredential>
 */
class AiCredentialFactory extends Factory
{
    protected $model = AiCredential::class;

    public function definition(): array
    {
        $key = 'AIza'.Str::random(35);

        return [
            'organization_id' => Organization::factory(),
            'owner_type' => AiCredential::OWNER_ORGANIZATION,
            'owner_id' => 0,
            'provider' => 'gemini',
            'slot' => 1,
            'label' => null,
            'key_encrypted' => $key,
            'key_hint' => AiCredential::hintFor($key),
            'is_active' => true,
            'last_status' => AiCredential::STATUS_UNTESTED,
            'created_by' => null,
        ];
    }

    public function forUser(User $user, int $slot = 1): static
    {
        return $this->state(fn () => [
            'organization_id' => $user->organization_id,
            'owner_type' => AiCredential::OWNER_USER,
            'owner_id' => $user->id,
            'slot' => $slot,
            'created_by' => $user->id,
        ]);
    }

    public function forOrganization(Organization $organization, int $slot = 1): static
    {
        return $this->state(fn () => [
            'organization_id' => $organization->id,
            'owner_type' => AiCredential::OWNER_ORGANIZATION,
            'owner_id' => 0,
            'slot' => $slot,
        ]);
    }
}
