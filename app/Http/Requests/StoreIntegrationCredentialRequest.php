<?php

namespace App\Http\Requests;

use App\Models\IntegrationCredential;
use App\Services\Integrations\IntegrationKeyResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Guarda (o actualiza) las credenciales de una integración.
 *
 * Es un upsert: una sola fila por empresa + propietario + proveedor. En una
 * fila existente los campos vacíos se conservan (los secretos nunca se
 * devuelven, así que dejar el input en blanco significa "no lo cambies").
 *
 * Un campo `required` sólo es obligatorio si no hay valor efectivo en ninguna
 * fuente: fila propia, fila de la empresa, respaldo del .env o default.
 */
class StoreIntegrationCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $provider = (string) $this->input('provider');

        if (! array_key_exists($provider, (array) config('integrations.providers'))) {
            return false;
        }

        $ability = $this->input('scope') === 'company' ? 'manageCompany' : 'manageOwn';

        return $this->user()->can($ability, [IntegrationCredential::class, $provider]);
    }

    public function rules(): array
    {
        $provider = (string) $this->input('provider');
        $config = (array) config("integrations.providers.{$provider}", []);

        $rules = [
            'scope' => ['required', Rule::in(['user', 'company'])],
            'provider' => ['required', 'string', Rule::in(array_keys((array) config('integrations.providers')))],
        ];

        // La empresa del panel de /company puede venir explícita cuando un
        // Super Admin administra una empresa distinta de la activa.
        if ($this->user()?->hasRole('Super Admin')) {
            $rules['organization_id'] = ['nullable', 'integer', Rule::exists('organizations', 'id')];
        }

        foreach ((array) ($config['fields'] ?? []) as $field => $meta) {
            $rules[$field] = array_merge(['nullable'], (array) ($meta['rules'] ?? ['string', 'max:255']));
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $provider = (string) $this->input('provider');
        $fields = array_keys((array) config("integrations.providers.{$provider}.fields", []));
        $merged = [];

        foreach ($fields as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $merged[$field] = trim($value);
            }
        }

        $this->merge($merged);
    }

    public function after(): array
    {
        return [
            function ($validator) {
                $provider = (string) $this->input('provider');
                $fields = (array) config("integrations.providers.{$provider}.fields", []);
                $label = (string) config("integrations.providers.{$provider}.label", $provider);

                foreach ($fields as $field => $meta) {
                    $value = trim((string) $this->input($field, ''));
                    $prefix = (string) ($meta['prefix'] ?? '');

                    if ($value !== '' && $prefix !== '' && ! str_starts_with($value, $prefix)) {
                        $validator->errors()->add(
                            $field,
                            "El campo \"{$meta['label']}\" de {$label} debe empezar con \"{$prefix}\"."
                        );

                        continue;
                    }

                    if (
                        $value === ''
                        && ($meta['required'] ?? false)
                        && ! $this->hasEffectiveValue($provider, $field)
                    ) {
                        $validator->errors()->add($field, "Pega el valor de \"{$meta['label']}\".");
                    }
                }
            },
        ];
    }

    /**
     * ¿El campo ya tiene un valor utilizable en la fila propia, la de la
     * empresa, el .env o el catálogo?
     */
    private function hasEffectiveValue(string $provider, string $field): bool
    {
        $user = Auth::user();
        $organizationId = $this->resolvedOrganizationId();

        if (! $user || ! $organizationId) {
            return false;
        }

        $isCompany = $this->input('scope') === 'company';

        $ownRow = $this->row(
            $organizationId,
            $provider,
            $isCompany ? IntegrationCredential::OWNER_ORGANIZATION : IntegrationCredential::OWNER_USER,
            $isCompany ? 0 : (int) $user->getKey()
        );

        if ($this->rowValue($ownRow, $field) !== null) {
            return true;
        }

        if (! $isCompany) {
            $companyRow = $this->row($organizationId, $provider, IntegrationCredential::OWNER_ORGANIZATION, 0);

            if ($this->rowValue($companyRow, $field) !== null) {
                return true;
            }
        }

        $resolver = app(IntegrationKeyResolver::class);

        return $resolver->envValue($provider, $field) !== null
            || $resolver->defaultValue($provider, $field) !== null;
    }

    /**
     * Empresa objetivo: la indicada por un Super Admin o la activa. Un SA con
     * empresa activa sólo puede escribir en ella (misma regla que las policies).
     */
    public function resolvedOrganizationId(): ?int
    {
        $user = $this->user();

        if (! $user) {
            return null;
        }

        $requested = $this->input('organization_id');

        if ($requested === null || $requested === '') {
            return $user->activeOrganizationId();
        }

        if (! $user->hasRole('Super Admin')) {
            return $user->activeOrganizationId();
        }

        $active = $user->activeOrganizationId();

        if ($active && (int) $active !== (int) $requested) {
            return null;
        }

        return (int) $requested;
    }

    private function row(int $organizationId, string $provider, string $ownerType, int $ownerId): ?IntegrationCredential
    {
        return IntegrationCredential::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->where('provider', $provider)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->first();
    }

    private function rowValue(?IntegrationCredential $row, string $field): ?string
    {
        if (! $row) {
            return null;
        }

        try {
            return $row->value($field);
        } catch (DecryptException $e) {
            report($e);

            return null;
        }
    }
}
