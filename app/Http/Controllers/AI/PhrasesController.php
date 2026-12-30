<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Models\GeneratedVideo;
use App\Services\AI\AIContentService;
use App\Services\AI\AiPromptResolver;
use Illuminate\Http\Request;

class PhrasesController extends Controller
{
    public function __construct(
        protected AIContentService $ai,
        protected AiPromptResolver $prompts,
    ) {}

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'script' => ['required', 'string', 'min:10', 'max:5000'],
            'idea' => ['nullable', 'string', 'max:500'],
            'video_id' => ['nullable', 'integer', 'exists:generated_videos,id'],
            'options' => ['nullable', 'array'],
        ]);

        $idea = trim($validated['idea'] ?? '');
        $script = trim($validated['script']);
        $options = $this->prompts->sanitizeOverrides('phrases', $validated['options'] ?? []);

        try {
            $phrases = $this->ai->generatePhrases($script, $options);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'No se pudieron generar las frases con IA. Inténtalo de nuevo.'], 502);
        }

        $video = $this->resolveVideo($validated, $idea, $script, $phrases);

        return response()->json([
            'video_id' => $video->id,
            'idea' => $video->idea,
            'script' => $video->script,
            'phrases' => $phrases,
        ], 201);
    }

    public function generateWithCopy(Request $request)
    {
        $validated = $request->validate([
            'script' => ['required', 'string', 'min:10', 'max:5000'],
            'idea' => ['nullable', 'string', 'max:500'],
            'video_id' => ['nullable', 'integer', 'exists:generated_videos,id'],
            'copy_options' => ['nullable', 'array'],
            'phrases_options' => ['nullable', 'array'],
        ]);

        $idea = trim($validated['idea'] ?? '');
        $script = trim($validated['script']);
        $copyOptions = $this->prompts->sanitizeOverrides('copy', $validated['copy_options'] ?? []);
        $phrasesOptions = $this->prompts->sanitizeOverrides('phrases', $validated['phrases_options'] ?? []);

        $copy = null;
        $phrases = null;
        $copyError = null;
        $phrasesError = null;

        try {
            $copy = $this->ai->generateCopy($script, $copyOptions);
        } catch (\Throwable $e) {
            report($e);
            $copyError = 'No se pudo generar el copy. Inténtalo de nuevo.';
        }

        try {
            $phrases = $this->ai->generatePhrases($script, $phrasesOptions);
        } catch (\Throwable $e) {
            report($e);
            $phrasesError = 'No se pudieron generar las frases. Inténtalo de nuevo.';
        }

        if ($copy === null && $phrases === null) {
            return response()->json(['error' => 'No se pudo generar contenido con IA. Inténtalo de nuevo.'], 502);
        }

        $video = $this->resolveVideoWithBoth($validated, $idea, $script, $copy, $phrases);

        $response = [
            'video_id' => $video->id,
            'idea' => $video->idea,
            'script' => $video->script,
        ];

        if ($copy) {
            $response['copy'] = $copy;
        } elseif ($copyError) {
            $response['copy_error'] = $copyError;
        }

        if ($phrases) {
            $response['phrases'] = $phrases;
        } elseif ($phrasesError) {
            $response['phrases_error'] = $phrasesError;
        }

        return response()->json($response, 201);
    }

    private function resolveVideo(array $validated, string $idea, string $script, string $phrases): GeneratedVideo
    {
        if (! empty($validated['video_id'])) {
            $video = GeneratedVideo::find($validated['video_id']);
            if ($video) {
                $video->update(['video_phrases' => $phrases]);

                return $video;
            }
        }

        return GeneratedVideo::create([
            'organization_id' => auth()->user()->activeOrganizationId(),
            'idea' => $idea ?: 'Guion editado manualmente',
            'script' => $script,
            'video_phrases' => $phrases,
        ]);
    }

    private function resolveVideoWithBoth(array $validated, string $idea, string $script, ?array $copy, ?string $phrases): GeneratedVideo
    {
        $data = [
            'organization_id' => auth()->user()->activeOrganizationId(),
            'idea' => $idea ?: 'Guion editado manualmente',
            'script' => $script,
        ];

        if ($copy) {
            $data['copy_title'] = $copy['title'];
            $data['copy_description'] = $copy['description'];
            $data['copy_cta'] = $copy['cta'];
            $data['copy_hashtags'] = $copy['hashtags'];
            $data['copy_tags'] = $copy['tags'];
        }

        if ($phrases) {
            $data['video_phrases'] = $phrases;
        }

        if (! empty($validated['video_id'])) {
            $video = GeneratedVideo::find($validated['video_id']);
            if ($video) {
                $video->update($data);

                return $video;
            }
        }

        return GeneratedVideo::create($data);
    }
}
