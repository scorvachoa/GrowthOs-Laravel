<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreIntegrationCredentialRequest;
use App\Models\IntegrationCredential;
use App\Services\Integrations\IntegrationCredentialTester;
use App\Services\Integrations\IntegrationKeyResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * CRUD de credenciales de integraciones externas desde el panel unificado.
 *
 * Una fila por empresa + propietario + proveedor. Los campos vacíos se
 * conservan, así que reemplazar una clave no obliga a reescribir las demás.
 */
class IntegrationCredentialController extends Controller
{
    public function __construct(protected IntegrationKeyResolver $resolver) {}

    public function store(StoreIntegrationCredentialRequest $request)
    {
        $user = Auth::user();
        $organizationId = $request->resolvedOrganizationId();
        abort_if(! $organizationId, 403);

        $data = $request->validated();
        $provider = (string) $data['provider'];
        $isCompany = $data['scope'] === 'company';

        $ownerType = $isCompany
            ? IntegrationCredential::OWNER_ORGANIZATION
            : IntegrationCredential::OWNER_USER;
        $ownerId = $isCompany ? 0 : (int) $user->getKey();

        $row = IntegrationCredential::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->where('provider', $provider)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->first();

        $credentials = $this->storedValues($row);
        $changed = false;

        foreach (IntegrationCredential::fieldsFor($provider) as $field => $meta) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = trim((string) ($data[$field] ?? ''));

            // Vacío = conservar el valor actual (los secretos no se muestran).
            if ($value === '') {
                continue;
            }

            if (($credentials[$field] ?? null) !== $value) {
                $credentials[$field] = $value;
                $changed = true;
            }
        }

        if (! $changed && $row) {
            return back()->with('info', 'No hubo cambios en las credenciales.');
        }

        if ($row) {
            $row->forceFill([
                'credentials' => $credentials,
                'last_status' => IntegrationCredential::STATUS_UNTESTED,
                'last_error' => null,
                'last_checked_at' => null,
            ])->save();
        } else {
            IntegrationCredential::create([
                'organization_id' => $organizationId,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'provider' => $provider,
                'credentials' => $credentials,
                'created_by' => $user->getKey(),
            ]);
        }

        $this->resolver->flush();

        return back()->with('success', $isCompany
            ? 'Credenciales de la empresa guardadas.'
            : 'Tus credenciales se guardaron correctamente.');
    }

    public function destroy(IntegrationCredential $credential)
    {
        $this->authorize('delete', $credential);

        $credential->delete();
        $this->resolver->flush();

        return back()->with('success', 'Credencial eliminada.');
    }

    public function test(IntegrationCredential $credential, IntegrationCredentialTester $tester)
    {
        $this->authorize('update', $credential);

        $result = $tester->run($credential);

        $credential->forceFill([
            'last_status' => $result['status'],
            'last_error' => $result['error'],
            'last_checked_at' => now(),
        ])->saveQuietly();

        $this->resolver->flush();

        return back()->with(
            $result['status'] === IntegrationCredential::STATUS_OK ? 'success' : 'error',
            $result['message']
        );
    }

    /**
     * @return array<string, string>
     */
    private function storedValues(?IntegrationCredential $row): array
    {
        if (! $row) {
            return [];
        }

        try {
            return array_filter((array) $row->credentials, fn ($value) => is_string($value) && trim($value) !== '');
        } catch (DecryptException $e) {
            report($e);

            throw ValidationException::withMessages([
                'credentials' => 'No se pudo leer la credencial guardada (la APP_KEY cambió). Vuelve a escribir todos los campos.',
            ]);
        }
    }
}
