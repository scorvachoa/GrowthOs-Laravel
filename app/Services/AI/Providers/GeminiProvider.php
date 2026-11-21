<?php

namespace App\Services\AI\Providers;

use App\Services\AI\Contracts\AiProvider;
use App\Services\AI\ModelUnavailableException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider implements AiProvider
{
    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    public function id(): string
    {
        return 'gemini';
    }

    public function label(): string
    {
        return (string) config('ai.providers.gemini.label', 'Google Gemini');
    }

    public function model(): string
    {
        return (string) config('ai.providers.gemini.model', 'gemini-3.8-flash');
    }

    public function generate(string $prompt, string $apiKey, int $timeout, ?string $model = null): string
    {
        $model = $this->sanitizeModel($model ?? $this->model());

        $response = Http::timeout($timeout)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
            ])
            ->post(self::BASE_URL.'/models/'.$model.':generateContent', [
                'contents' => [
                    ['parts' => [['text' => $prompt]]],
                ],
                'generationConfig' => [
                    'temperature' => 0.85,
                    'topP' => 0.95,
                    'maxOutputTokens' => 4096,
                ],
            ]);

        if ($response->failed()) {
            // Logueamos el body completo para diagnóstico, pero NUNCA lo incluimos
            // en la excepción: el mensaje llega al cliente y filtraría el prompt,
            // IDs de proyecto internos, etc. El status sí se conserva porque
            // isRateLimitError() lo usa para clasificar 429/retry.
            Log::warning('Gemini API error', [
                'status' => $response->status(),
                'model' => $model,
                'body' => mb_substr($response->body(), 0, 2000),
            ]);

            // 404: el modelo ya no existe para esta clave. 503: el modelo está
            // saturado. En ambos casos GeminiService prueba el modelo de respaldo.
            if (in_array($response->status(), [404, 503], true)) {
                throw new ModelUnavailableException(
                    $model,
                    $response->status() === 404
                        ? "El modelo de Gemini «{$model}» ya no está disponible. Elige otro modelo en Claves de API (/settings/keys)."
                        : "El modelo de Gemini «{$model}» está saturado en este momento (503)."
                );
            }

            throw new \RuntimeException('Gemini API error ('.$response->status().')');
        }

        $text = $response->json('candidates.0.content.parts.0.text');

        if ($text === null || trim((string) $text) === '') {
            throw new \RuntimeException('Gemini devolvió una respuesta vacía.');
        }

        return trim((string) $text);
    }

    /**
     * Sólo nombres de modelo válidos: el modelo viene de la base de datos y se
     * interpola en la URL, así que se filtra defensivamente.
     */
    private function sanitizeModel(string $model): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '', $model);

        return $clean !== '' ? $clean : $this->model();
    }

    /**
     * Lista los modelos disponibles: no consume tokens y valida la clave.
     */
    public function validateKey(string $apiKey): void
    {
        $response = Http::timeout(10)
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->get(self::BASE_URL.'/models', ['pageSize' => 1]);

        if ($response->failed()) {
            Log::warning('Gemini key validation failed', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 1000),
            ]);

            throw new \RuntimeException('Gemini API error ('.$response->status().')');
        }
    }
}
