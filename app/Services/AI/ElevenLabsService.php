<?php

namespace App\Services\AI;

use App\Services\Integrations\IntegrationKeyResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ElevenLabsService
{
    private const API_URL = 'https://api.elevenlabs.io/v1/text-to-speech';

    private const DEFAULT_MODEL_ID = 'eleven_multilingual_v2';

    private const DEFAULT_OUTPUT_FORMAT = 'mp3_44100_128';

    private const REQUEST_TIMEOUT = 90;

    public function __construct(protected IntegrationKeyResolver $keys) {}

    public function generateAudio(string $script): Response
    {
        $apiKey = $this->keys->value('elevenlabs', 'api_key');
        $voiceId = $this->keys->value('elevenlabs', 'voice_id');
        $modelId = $this->keys->value('elevenlabs', 'model_id') ?? self::DEFAULT_MODEL_ID;

        if (! $apiKey || ! $voiceId) {
            throw new \RuntimeException('Falta configurar la API Key y el Voice ID de ElevenLabs. Añádelos en Claves de API (/settings/keys).');
        }

        $url = self::API_URL."/{$voiceId}?output_format=".self::DEFAULT_OUTPUT_FORMAT;

        $response = Http::timeout(self::REQUEST_TIMEOUT)
            ->withHeaders([
                'xi-api-key' => $apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'audio/mpeg',
            ])
            ->withOptions(['stream' => true])
            ->post($url, [
                'text' => trim($script),
                'model_id' => $modelId,
            ]);

        if ($response->failed()) {
            $detail = $response->body();
            throw new \RuntimeException(
                'ElevenLabs devolvió un error al generar el audio. '.($detail ?: $response->status())
            );
        }

        if (empty($response->body())) {
            throw new \RuntimeException('ElevenLabs devolvió un audio vacío.');
        }

        return $response;
    }
}
