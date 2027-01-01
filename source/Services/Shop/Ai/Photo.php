<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Prepara a foto para a IA: menor e regravada, o que tira o local e os outros dados que o celular guarda nela. */
final class Photo
{
    private const SIDE = 1024;
    private const PIXELS = 50_000_000;

    /** O JPEG pronto, ou null quando o arquivo não é uma foto que dê para abrir. */
    public static function prepare(string $file): ?string
    {
        $info = is_file($file) ? @getimagesize($file) : false;
        if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::PIXELS || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }
        $source = @imagecreatefromstring((string)file_get_contents($file));
        if (!$source) {
            return null;
        }
        $scale = min(1, self::SIDE / max($info[0], $info[1]));
        $width = max(1, (int)round($info[0] * $scale));
        $height = max(1, (int)round($info[1] * $scale));
        $photo = imagecreatetruecolor($width, $height);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
        imagecopyresampled($photo, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        ob_start();
        imagejpeg($photo, null, 85);
        return (string)ob_get_clean() ?: null;
    }
}
