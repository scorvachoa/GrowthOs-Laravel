<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        // En modo plataforma (Super Admin sin empresa activa) no se pueden
        // crear/editar canales: quedarían con organization_id nulo.
        if (! $this->user()->activeOrganizationId()) {
            return false;
        }

        // La ruta de actualización también es POST (/company/channels/{channel});
        // se distingue por el parámetro de ruta, no por el método HTTP.
        return $this->route('channel') !== null
            ? $this->user()->can('edit empresa')
            : $this->user()->can('create empresa');
    }

    public function rules(): array
    {
        $channel = $this->route('channel');
        $orgId = $this->user()->activeOrganizationId();

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('channels', 'name')
                    ->where(fn ($q) => $q->where('organization_id', $orgId))
                    ->ignore($channel?->id),
            ],
            'color' => ['required', 'string', 'max:20'],
            'locales' => ['required', 'array', 'min:1', 'max:9'],
            'locales.*' => ['string', 'max:5', 'alpha_dash'],
            'youtube_channel_id' => ['nullable', 'string', 'max:120'],
            'channel_url' => ['nullable', 'url', 'max:500'],
        ];
    }
}
