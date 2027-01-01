<?php

declare(strict_types=1);

namespace LojaTests\Browser;

use PHPUnit\Framework\TestCase;

/** A conta da sugestão de tamanho, que só existe no navegador. Precisa do Chrome, como o WidthTest. */
final class SizeTest extends TestCase
{
    public function testSuggestsOnlyWhatTheChartSays(): void
    {
        $chrome = array_values(array_filter([getenv('CHROME_BIN') ?: '', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium'], static fn(string $p): bool => $p !== '' && is_executable($p)))[0] ?? null;
        if (!$chrome) {
            self::markTestSkipped('Precisa do Chrome instalado ou de CHROME_BIN com o caminho dele.');
        }
        $row = static fn(string $key, array $min, ?array $max = null): array => ['key' => $key, 'min' => $min, 'max' => $max ?? $min];
        $swim = ['slack' => 2, 'sizes' => ['P', 'M', 'G'], 'measures' => [$row('busto', [84, 90, 96]), $row('quadril', [92, 98, 104])]];
        $shoe = ['slack' => 2, 'sizes' => ['35', '36', '37'], 'measures' => [$row('pe', [23, 23.6, 24.2])]];
        $range = ['slack' => 2, 'sizes' => ['P', 'M'], 'measures' => [$row('busto', [84, 90], [88, 94])]];
        $cases = [
            'igual à tabela' => [$swim, ['busto' => 90, 'quadril' => 98], 'one', ['M']],
            'dentro da diferença' => [$swim, ['busto' => 92], 'one', ['M']],
            'meio do caminho' => [$swim, ['busto' => 87], 'between', ['P', 'M']],
            'a medida maior decide' => [$swim, ['busto' => 84, 'quadril' => 98], 'one', ['M']],
            'uma certa e outra no meio' => [$swim, ['busto' => 90, 'quadril' => 101], 'between', ['M', 'G']],
            'distantes demais' => [$swim, ['busto' => 84, 'quadril' => 104], 'apart', []],
            'acima da tabela' => [$swim, ['busto' => 90, 'quadril' => 110], 'above', []],
            'abaixo da tabela' => [$swim, ['busto' => 70], 'below', []],
            'uma abaixo e outra no menor' => [$swim, ['busto' => 70, 'quadril' => 92], 'one', ['P']],
            'passo pequeno encolhe a diferença' => [$shoe, ['pe' => 23.6], 'one', ['36']],
            'passo pequeno no meio' => [$shoe, ['pe' => 23.3], 'between', ['35', '36']],
            'limite da faixa' => [$range, ['busto' => 88], 'one', ['P']],
            'entre duas faixas' => [$range, ['busto' => 89], 'between', ['P', 'M']],
            'passou da faixa' => [$range, ['busto' => 94.5], 'above', []],
        ];
        $folder = sys_get_temp_dir() . '/tamanho-' . bin2hex(random_bytes(6));
        mkdir($folder);
        file_put_contents("{$folder}/conta.html", '<!doctype html><meta charset="utf-8"><pre></pre><script>' . file_get_contents(dirname(__DIR__, 2) . '/container/web/loja/v1/assets/js/tamanho.js')
            . '</script><script>const cases=' . json_encode($cases) . ';document.querySelector("pre").textContent="INICIO"+btoa(unescape(encodeURIComponent(JSON.stringify(Object.fromEntries(Object.entries(cases).map(([name,[guide,values]])=>{const {state,sizes}=lojaTamanho(guide,values);return [name,[state,sizes]]}))))))+"FIM"</script>');
        $html = (string)shell_exec(escapeshellarg($chrome) . ' --headless=new --no-sandbox --disable-gpu --user-data-dir=' . escapeshellarg("{$folder}/perfil") . ' --dump-dom ' . escapeshellarg("file://{$folder}/conta.html") . ' 2>/dev/null');
        exec('rm -rf ' . escapeshellarg($folder));
        self::assertSame(1, preg_match('/<pre>INICIO(.+?)FIM/', $html, $found), 'O navegador não devolveu a conta.');
        self::assertSame(array_map(static fn(array $case): array => array_slice($case, 2), $cases), json_decode(base64_decode($found[1]), true));
    }
}
