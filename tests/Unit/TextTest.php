<?php

declare(strict_types=1);

namespace LojaTests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    #[DataProvider('titles')]
    public function testSlugKeepsTheLettersOfAccentedTitles(string $title, string $slug): void
    {
        self::assertSame($slug, str_slug($title));
    }

    public static function titles(): array
    {
        return [
            ['Página teste', 'pagina-teste'],
            ['Trocas & devoluções: até 30 dias!', 'trocas-devolucoes-ate-30-dias'],
            ['  "Rolê"  do São João — 2026 ', 'role-do-sao-joao-2026'],
            ['pagina-teste', 'pagina-teste'],
            ['🛹', ''],
        ];
    }
}
