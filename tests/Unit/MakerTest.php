<?php

declare(strict_types=1);

namespace LojaTests\Unit;

use PHPUnit\Framework\TestCase;

/** A assinatura da plataforma no rodapé: igual em todos os layouts, desenhada na própria página. */
final class MakerTest extends TestCase
{
    public function testSignatureIsDrawnInThePageAndOpensInAnotherTab(): void
    {
        ob_start();
        require dirname(__DIR__, 2) . '/container/web/loja/v1/components/partials/maker.php';
        $html = (string)ob_get_clean();
        self::assertStringContainsString('href="https://moves.com.br" target="_blank" rel="noopener"', $html);
        self::assertStringContainsString('aria-label="Desenvolvido com amor pela Moves. Abre em outra aba"', $html);
        self::assertStringContainsString('class="maker__logo" viewBox="6 12 762 93"', $html);
        self::assertSame(1, substr_count($html, 'http'), 'Só o endereço da Moves: nenhum arquivo nem rastreador de fora.');
    }

    public function testEveryFooterUsesTheSameSignature(): void
    {
        $root = dirname(__DIR__, 2) . '/container/web/loja';
        foreach ([...glob("{$root}/v1/components/partials/footer.php"), ...glob("{$root}/layouts/*/components/partials/footer.php")] as $footer) {
            self::assertSame(1, substr_count((string)file_get_contents($footer), "insert('components/partials/maker')"), $footer);
        }
    }
}
