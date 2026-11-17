<?php

namespace App\Services\Integrations;

use App\Models\IntegrationCredential;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Prueba una credencial guardada contra el proveedor real.
 *
 * Los valores que faltan en la fila se completan con el respaldo del .env y
 * los defaults del catálogo, para que "Probar" funcione también cuando sólo
 * se guardó una parte (p. ej. el Voice ID con la clave en el .env).
 */
class IntegrationCredentialTester
{
    private const TIMEOUT = 15;

    public function __construct(protected IntegrationKeyResolver $resolver) {}

    /**
     * @return array{status: string, message: string, error: ?string}
     */
    public function run(IntegrationCredential $credential): array
    {
        try {
            $this->dispatch($credential->provider, $this->values($credential));

            return [
                'status' => IntegrationCredential::STATUS_OK,
                'message' => 'La credencial funciona correctamente.',
                'error' => null,
            ];
        } catch (Throwable $e) {
            report($e);

            $rateLimited = $e instanceof IntegrationTestException && $e->status === 429;

            return [
                'status' => $rateLimited
                    ? IntegrationCredential::STATUS_RATE_LIMIT
                    : IntegrationCredential::STATUS_INVALID,
                'message' => $rateLimited
                    ? 'La credencial responde pero alcanzó el límite de uso del proveedor. Inténtalo más tarde.'
                    : 'La credencial no funciona: '.$e->getMessage(),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function dispatch(string $provider, array $values): void
    {
        match ($provider) {
            'youtube' => $this->testYouTube($values),
            'facebook' => $this->testFacebook($values),
            'elevenlabs' => $this->testElevenLabs($values),
            'deepl' => $this->testDeepL($values),
            default => throw new IntegrationTestException('Este proveedor todavía no tiene una prueba disponible.'),
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function values(IntegrationCredential $credential): array
    {
        $values = [];

        foreach (array_keys(IntegrationCredential::fieldsFor($credential->provider)) as $field) {
            $values[$field] = $credential->value($field)
                ?? $this->resolver->envValue($credential->provider, $field)
                ?? $this->resolver->defaultValue($credential->provider, $field);
        }

        return $values;
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function testYouTube(array $values): void
    {
        $key = $this->required($values, 'api_key', 'Falta la API Key de YouTube.');

        $response = Http::timeout(self::TIMEOUT)->acceptJson()->get('https://www.googleapis.com/youtube/v3/videos', [
            'part' => 'id',
            'id' => 'dQw4w9WgXcQ',
            'key' => $key,
        ]);

        $this->ensure($response, 'YouTube');
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function testFacebook(array $values): void
    {
        $appId = $this->required($values, 'app_id', 'Falta el App ID de Facebook.');
        $appSecret = $this->required($values, 'app_secret', 'Falta el App Secret de Facebook.');

        $version = (string) config('services.facebook.graph_version', 'v22.0');

        $response = Http::timeout(self::TIMEOUT)->acceptJson()->get(
            "https://graph.facebook.com/{$version}/oauth/access_token",
            [
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'grant_type' => 'client_credentials',
            ]
        );

        $this->ensure($response, 'Facebook');

        if (! $response->json('access_token')) {
            throw new IntegrationTestException('Facebook no devolvió un token de aplicación.', $response->status());
        }
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function testElevenLabs(array $values): void
    {
        $key = $this->required($values, 'api_key', 'Falta la API Key de ElevenLabs.');
        $voiceId = $this->required($values, 'voice_id', 'Falta el Voice ID de ElevenLabs.');

        $user = Http::timeout(self::TIMEOUT)->acceptJson()
            ->withHeaders(['xi-api-key' => $key])
            ->get('https://api.elevenlabs.io/v1/user');

        $this->ensure($user, 'ElevenLabs');

        $voice = Http::timeout(self::TIMEOUT)->acceptJson()
            ->withHeaders(['xi-api-key' => $key])
            ->get("https://api.elevenlabs.io/v1/voices/{$voiceId}");

        $this->ensure($voice, 'ElevenLabs (Voice ID)');
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function testDeepL(array $values): void
    {
        $key = $this->required($values, 'api_key', 'Falta la API Key de DeepL.');

        $base = str_ends_with($key, ':fx')
            ? 'https://api-free.deepl.com'
            : 'https://api.deepl.com';

        $response = Http::timeout(self::TIMEOUT)->acceptJson()
            ->withHeaders(['Authorization' => 'DeepL-Auth-Key '.$key])
            ->get("{$base}/v2/usage");

        $this->ensure($response, 'DeepL');
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function required(array $values, string $field, string $message): string
    {
        $value = trim((string) ($values[$field] ?? ''));

        if ($value === '') {
            throw new IntegrationTestException($message);
        }

        return $value;
    }

    private function ensure(Response $response, string $context): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('error.message')
            ?? $response->json('message')
            ?? $response->json('detail.message')
            ?? $response->json('detail')
            ?? $response->body();

        $message = is_array($message) ? json_encode($message) : trim((string) $message);

        if ($message === '') {
            $message = 'HTTP '.$response->status();
        }

        throw new IntegrationTestException("{$context}: {$message}", $response->status());
    }
}
