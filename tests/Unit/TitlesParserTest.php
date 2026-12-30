<?php

namespace Tests\Unit;

use App\Services\AI\TitlesParser;
use PHPUnit\Framework\TestCase;

class TitlesParserTest extends TestCase
{
    public function test_it_parses_only_titles_and_ignores_a_legacy_thumbnail_section(): void
    {
        $raw = <<<'RAW'
TITULOS
1. Primer título sugerido
2. Segundo título sugerido

THUMBNAILS
1. Idea de thumbnail que no debe devolverse
RAW;

        $titles = (new TitlesParser)->parse($raw);

        $this->assertSame(['Primer título sugerido', 'Segundo título sugerido'], $titles);
    }

    public function test_it_handles_plain_lines_without_a_heading_and_deduplicates(): void
    {
        $raw = "  - Título uno  \n\n**Título uno**\n2) Título dos";

        $titles = (new TitlesParser)->parse($raw);

        $this->assertSame(['Título uno', 'Título dos'], $titles);
    }
}
