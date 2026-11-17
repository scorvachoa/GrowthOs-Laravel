<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAiCredentialRequest;
use App\Http\Requests\UpdateAiCredentialRequest;
use App\Models\AiCredential;
use App\Services\AI\AiErrorClassifier;
use App\Services\AI\AiKeyResolver;
use App\Services\AI\AiProviderRegistry;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AiCredentialController extends Controller
{
    public function __construct(
        protected AiProviderRegistry $registry,
        protected AiKeyResolver $resolver,
    ) {}

    public function store(StoreAiCredentialRequest $request)
    {
        $user = Auth::user();
        $organizationId = $user->activeOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $request->validated();
        $isCompany = $data['scope'] === 'company';

        $ownerType = $isCompany ? AiCredential::OWNER_ORGANIZATION : AiCredential::OWNER_USER;
        $ownerId = $isCompany ? 0 : $user->getKey();

        $duplicate = AiCredential::query()
            ->where('organization_id', $organizationId)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('provider', $data['provider'])
            ->where('slot', $data['slot'])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'slot' => 'Ese hueco ya tiene una clave. Edita la existente o elige otro.',
            ]);
        }

        AiCredential::create([
            'organization_id' => $organizationId,
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
            'provider' => $data['provider'],
            'slot' => $data['slot'],
            'label' => $data['label'] ?? null,
            'key_encrypted' => $data['key'],
            'key_hint' => AiCredential::hintFor($data['key']),
            'is_active' => true,
            'created_by' => $user->getKey(),
        ]);

        $this->resolver->flush();

        return back()->with('success', $isCompany
            ? 'Clave de la empresa guardada.'
            : 'Tu clave se guardó correctamente.');
    }

    public function update(UpdateAiCredentialRequest $request, AiCredential $credential)
    {
        $data = $request->validated();

        if (! empty($data['key'])) {
            $credential->key_encrypted = $data['key'];
            $credential->key_hint = AiCredential::hintFor($data['key']);
            $credential->last_status = AiCredential::STATUS_UNTESTED;
            $credential->last_error = null;
            $credential->last_checked_at = null;
        }

        if (array_key_exists('label', $data)) {
            $credential->label = $data['label'];
        }

        if (array_key_exists('is_active', $data)) {
            $credential->is_active = (bool) $data['is_active'];
        }

        $credential->save();
        $this->resolver->flush();

        return back()->with('success', 'Clave actualizada.');
    }

    public function destroy(AiCredential $credential)
    {
        $this->authorize('delete', $credential);

        $credential->delete();
        $this->resolver->flush();

        return back()->with('success', 'Clave eliminada.');
    }

    public function test(AiCredential $credential)
    {
        $this->authorize('update', $credential);

        if (! $this->registry->isEnabled($credential->provider)) {
            return back()->with('error', 'Ese proveedor todavía no está disponible.');
        }

        try {
            $plainKey = (string) $credential->key_encrypted;
        } catch (DecryptException $e) {
            report($e);
            $this->markStatus($credential, AiCredential::STATUS_INVALID, 'No se pudo descifrar la clave. Vuelve a guardarla.');

            return back()->with('error', 'No se pudo descifrar la clave. Vuelve a guardarla.');
        }

        try {
            $this->registry->forProvider($credential->provider)->validateKey($plainKey);
            $this->markStatus($credential, AiCredential::STATUS_OK, null);

            return back()->with('success', 'La clave funciona correctamente.');
        } catch (\Throwable $e) {
            report($e);

            if (AiErrorClassifier::isRateLimit($e)) {
                $this->markStatus($credential, AiCredential::STATUS_RATE_LIMIT, $e->getMessage());

                return back()->with('error', 'La clave responde pero alcanzó el límite de uso del proveedor. Inténtalo más tarde.');
            }

            $this->markStatus($credential, AiCredential::STATUS_INVALID, $e->getMessage());

            return back()->with('error', 'La clave no es válida: '.$e->getMessage());
        }
    }

    private function markStatus(AiCredential $credential, string $status, ?string $error): void
    {
        $credential->forceFill([
            'last_status' => $status,
            'last_error' => $error,
            'last_checked_at' => now(),
        ])->saveQuietly();
    }
}
