<?php

namespace App\Console\Commands;

use App\Models\AiCredential;
use App\Models\Organization;
use App\Services\AI\AiProviderRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ImportEnvKeys extends Command
{
    protected $signature = 'ai:import-env-keys
        {organization : ID de la empresa destino}
        {--provider=gemini : Proveedor a importar}
        {--dry-run : Muestra lo que se importaría sin guardar nada}';

    protected $description = 'Copia las claves del .env a los huecos de la empresa (importación puntual; en runtime sólo cuenta la base de datos)';

    public function handle(): int
    {
        $organizationId = (int) $this->argument('organization');
        $provider = (string) $this->option('provider');

        $organization = Organization::query()->find($organizationId);

        if (! $organization) {
            $this->error("No existe la empresa #{$organizationId}.");

            return Command::FAILURE;
        }

        $path = config("ai.providers.{$provider}.env_keys");

        if (! $path) {
            $this->error("El proveedor \"{$provider}\" no tiene una ruta de .env configurada para importar.");

            return Command::FAILURE;
        }

        $keys = collect(Arr::wrap(config($path)))
            ->map(fn ($key) => trim((string) $key))
            ->filter()
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            $this->info("No hay claves de {$provider} en el .env.");

            return Command::SUCCESS;
        }

        $maxSlots = (int) config('ai.max_keys_per_provider', 5);
        $prefixHint = AiProviderRegistry::prefixHint($provider);
        $dryRun = (bool) $this->option('dry-run');
        $imported = 0;
        $skipped = 0;

        foreach ($keys as $index => $key) {
            $slot = $index + 1;

            if ($slot > $maxSlots) {
                $this->warn("Se ignoran las claves restantes: el tope es {$maxSlots} por proveedor.");

                break;
            }

            if (! AiProviderRegistry::acceptsKey($provider, $key)) {
                $this->warn("Hueco {$slot}: la clave no empieza con \"{$prefixHint}\", se omite.");
                $skipped++;

                continue;
            }

            $occupied = AiCredential::query()
                ->withoutGlobalScope('organization')
                ->where('organization_id', $organization->id)
                ->where('owner_type', AiCredential::OWNER_ORGANIZATION)
                ->where('owner_id', 0)
                ->where('provider', $provider)
                ->where('slot', $slot)
                ->exists();

            if ($occupied) {
                $this->line("Hueco {$slot}: ya tiene una clave de la empresa, se omite.");
                $skipped++;

                continue;
            }

            if ($dryRun) {
                $this->line("Hueco {$slot}: se importaría ".AiCredential::hintFor($key).'.');
                $imported++;

                continue;
            }

            DB::transaction(function () use ($organization, $provider, $slot, $key) {
                AiCredential::create([
                    'organization_id' => $organization->id,
                    'owner_type' => AiCredential::OWNER_ORGANIZATION,
                    'owner_id' => 0,
                    'provider' => $provider,
                    'slot' => $slot,
                    'label' => 'Importada del .env',
                    'key_encrypted' => $key,
                    'key_hint' => AiCredential::hintFor($key),
                    'is_active' => true,
                    'created_by' => null,
                ]);
            });

            $this->info("Hueco {$slot}: importada ".AiCredential::hintFor($key).'.');
            $imported++;
        }

        $verb = $dryRun ? 'se importarían' : 'importadas';

        $this->info("Empresa #{$organization->id} ({$organization->name}): {$imported} claves {$verb}, {$skipped} omitidas.");

        return Command::SUCCESS;
    }
}
