<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Logo provisório de uma loja nova: o nome escrito e a inicial num quadro. O lojista troca em Visual da loja. */
final class Nameplate
{
    /** Grava os arquivos em images/marca e os põe como logo da loja. Não mexe num logo que já foi escolhido. */
    public static function hang(string $name): void
    {
        $brand = (array)json_decode((string)Store::stored('site.brand'), true);
        if (isset($brand['logo'])) {
            return;
        }
        $folder = dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/images/marca';
        if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
            throw new \RuntimeException('Não foi possível criar a pasta do logo.');
        }
        $theme = Store::profile('brand.theme');
        $files = ['logo' => self::word($name, $theme['primary']), 'logo_dark' => self::word($name, '#ffffff'), 'symbol' => self::letter($name, $theme['primary'])];
        foreach ($files as $key => $svg) {
            file_put_contents("{$folder}/{$key}.svg", $svg);
            $brand[$key] = "images/marca/{$key}.svg";
        }
        Store::set('site.brand', json_encode($brand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function word(string $name, string $color): string
    {
        // Um logo não carrega fonte da página. textLength segura a largura em qualquer fonte do aparelho.
        $width = 0.0;
        foreach (mb_str_split($name) as $letter) {
            $width += match (true) {
                (bool)preg_match('/[mwMW@]/u', $letter) => 26,
                (bool)preg_match('/[\p{Lu}\d&]/u', $letter) => 20.5,
                (bool)preg_match("/[ijltfrI.,:;'! -]/u", $letter) => 10,
                default => 16.5,
            };
        }
        $width = (int)ceil($width);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="40" viewBox="0 0 ' . $width . ' 40"><text x="0" y="29" textLength="' . $width . '" lengthAdjust="spacingAndGlyphs" font-family="Helvetica, Arial, sans-serif" font-size="29" font-weight="700" fill="' . $color . '">' . self::escape($name) . '</text></svg>';
    }

    private static function letter(string $name, string $color): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="' . $color . '"/><text x="32" y="44" text-anchor="middle" font-family="Helvetica, Arial, sans-serif" font-size="34" font-weight="700" fill="' . Site::ink($color) . '">' . self::escape(mb_strtoupper(mb_substr($name, 0, 1))) . '</text></svg>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
