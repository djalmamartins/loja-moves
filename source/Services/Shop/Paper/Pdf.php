<?php

declare(strict_types=1);

namespace Source\Services\Shop\Paper;

/**
 * PDF em milímetros, com posições exatas. PDF em vez de página da web porque o navegador muda margem e escala por conta própria.
 * As fontes padrão do PDF só têm as letras do Windows-1252, que cobre o português.
 */
class Pdf extends \FPDF
{
    protected bool $numbered = false;

    /** @param array{0:float,1:float} $size largura e altura da página */
    public function __construct(private readonly array $size, string $title)
    {
        parent::__construct($size[0] > $size[1] ? 'L' : 'P', 'mm', $size);
        $this->SetMargins(0, 0, 0);
        $this->SetAutoPageBreak(false);
        $this->cMargin = 0;
        $this->SetTitle(self::clean($title));
        $this->SetCreator('Moveshop');
        $this->SetDisplayMode('fullpage');
        $this->SetLineWidth(0.2);
    }

    public function page(): void
    {
        $this->AddPage($this->size[0] > $this->size[1] ? 'L' : 'P', $this->size);
    }

    public static function clean(string $text): string
    {
        $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: '';
        // Emojis e outros alfabetos não existem nas fontes padrão: saem em vez de virar "?".
        $before = mb_substitute_character();
        mb_substitute_character('none');
        $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        mb_substitute_character($before);
        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    public function font(float $points, bool $bold = false): self
    {
        $this->SetFont('Helvetica', $bold ? 'B' : '', $points);
        return $this;
    }

    public function gray(int $level): self
    {
        $this->SetTextColor($level);
        return $this;
    }

    /** Altura de uma linha de texto no tamanho atual, em mm. */
    public function row(): float
    {
        return $this->FontSize * 1.18;
    }

    /** Uma linha dentro da largura; o que não cabe é cortado com reticências. $y é o topo da linha. */
    public function put(float $x, float $y, float $width, string $text, string $align = 'L'): void
    {
        $text = $this->fit(self::clean($text), $width);
        $this->SetXY($x, $y);
        $this->Cell($width, $this->row(), $text, 0, 0, $align);
    }

    private function fit(string $text, float $width): string
    {
        if ($this->GetStringWidth($text) <= $width) {
            return $text;
        }
        while ($text !== '' && $this->GetStringWidth($text . "\x85") > $width) {
            $text = substr($text, 0, -1);
        }
        return rtrim($text) . "\x85";
    }

    /** Quebra em linhas pela largura. Palavra maior que a linha é partida. @return list<string> já convertidas */
    public function wrap(string $text, float $width): array
    {
        $lines = [''];
        foreach (explode(' ', self::clean($text)) as $word) {
            $last = array_key_last($lines);
            $try = $lines[$last] === '' ? $word : $lines[$last] . ' ' . $word;
            if ($this->GetStringWidth($try) <= $width) {
                $lines[$last] = $try;
                continue;
            }
            if ($lines[$last] !== '') {
                $lines[] = '';
                $last++;
            }
            while ($this->GetStringWidth($word) > $width && strlen($word) > 1) {
                $size = strlen($word) - 1;
                while ($size > 1 && $this->GetStringWidth(substr($word, 0, $size)) > $width) {
                    $size--;
                }
                $lines[$last] = substr($word, 0, $size);
                $word = substr($word, $size);
                $lines[] = '';
                $last++;
            }
            $lines[$last] = $word;
        }
        return $lines;
    }

    /** Várias linhas a partir de $y. Com $max, a última termina em reticências. @return float onde o texto acabou */
    public function block(float $x, float $y, float $width, string $text, int $max = 0): float
    {
        $lines = $this->wrap($text, $width);
        if ($max && count($lines) > $max) {
            $lines = [...array_slice($lines, 0, $max - 1), $this->fit(implode(' ', array_slice($lines, $max - 1)), $width)];
        }
        foreach ($lines as $line) {
            $this->SetXY($x, $y);
            $this->Cell($width, $this->row(), $line);
            $y += $this->row();
        }
        return $y;
    }

    /** Barras centralizadas na área, com o maior módulo que cabe. @param list<float> $modules em mm, do maior para o menor */
    public function bars(string $bits, float $x, float $y, float $width, float $height, array $modules, int $quiet = Barcode::QUIET_128): bool
    {
        foreach ($modules as $module) {
            if ((strlen($bits) + 2 * $quiet) * $module <= $width + 0.001) {
                // Encosta no ponto da impressora térmica (8 por mm), para nenhuma barra sair com borda pela metade.
                $left = round(($x + ($width - strlen($bits) * $module) / 2) * 8) / 8;
                preg_match_all('/1+/', $bits, $runs, PREG_OFFSET_CAPTURE);
                $this->SetFillColor(0);
                foreach ($runs[0] as [$run, $at]) {
                    $this->Rect($left + $at * $module, $y, strlen($run) * $module, $height, 'F');
                }
                return true;
            }
        }
        return false;
    }

    public function numbered(): self
    {
        $this->numbered = true;
        $this->AliasNbPages('#total#');
        return $this;
    }

    public function Footer(): void
    {
        if ($this->numbered) {
            $this->font(8)->gray(110);
            $text = self::clean('Página ' . $this->PageNo() . ' de');
            // O total só é conhecido no fim, então a largura é medida com o número desta página.
            $this->SetXY(($this->size[0] - $this->GetStringWidth("{$text} {$this->PageNo()}")) / 2, $this->size[1] - 12);
            $this->Cell(0, 4, "{$text} #total#");
            $this->gray(0);
        }
    }

    /** Pede ao leitor de PDF que imprima no tamanho real, sem ajustar à página. */
    protected function _putcatalog(): void
    {
        parent::_putcatalog();
        $this->_put('/ViewerPreferences <</PrintScaling /None>>');
    }

    public function send(string $filename): void
    {
        $content = $this->Output('S');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
        echo $content;
    }
}
