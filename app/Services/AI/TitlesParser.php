<?php

namespace App\Services\AI;

class TitlesParser
{
    public function parse(string $rawTitles): array
    {
        $titles = [];
        $section = 'titles';

        foreach (explode("\n", $rawTitles) as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            $heading = $this->heading($line);
            if ($heading !== null) {
                $section = $heading;

                continue;
            }

            if ($section !== 'titles') {
                continue;
            }

            $value = $this->cleanItem($line);
            if ($value !== '') {
                $titles[] = $value;
            }
        }

        return array_values(array_unique(array_slice($titles, 0, 10)));
    }

    private function heading(string $line): ?string
    {
        if (mb_strlen($line) > 40) {
            return null;
        }

        $normalized = mb_strtolower(trim($line, " \t.*_#-"));
        $normalized = preg_replace('/^\d+[\.\)]\s*/u', '', $normalized) ?? $normalized;
        $normalized = str_replace(
            ['á', 'é', 'í', 'ó', 'ú'],
            ['a', 'e', 'i', 'o', 'u'],
            $normalized
        );
        $normalized = preg_replace('/[^a-z\s]/', '', $normalized) ?? '';
        $normalized = trim(preg_replace('/\s+/', ' ', $normalized) ?? '');

        if (in_array($normalized, ['titulo', 'titulos', 'titulo sugerido', 'titulos sugeridos'], true)) {
            return 'titles';
        }

        if (str_contains($normalized, 'thumbnail')) {
            return 'thumbnails';
        }

        return null;
    }

    private function cleanItem(string $value): string
    {
        $value = preg_replace('/^\s*(?:\d+[\.\)]|[-*•])\s*/u', '', $value) ?? $value;
        $value = preg_replace('/\*\*(.*?)\*\*/', '$1', $value) ?? $value;

        return trim($value, " \t.*");
    }
}
