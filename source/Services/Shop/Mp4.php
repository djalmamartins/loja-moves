<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Lê o índice de um MP4 ou MOV, sem depender de programa instalado no servidor: tamanho, duração e codificação.
 * O arquivo é dividido em caixas, cada uma com tamanho (4 bytes) e nome (4 bytes).
 */
final class Mp4
{
    /** O índice de um vídeo curto tem poucos KB. Acima disto, o arquivo não é um vídeo comum. */
    private const INDEX_MAX = 16777216;

    /** @return ?array{codec:string,profile:int,width:int,height:int,seconds:float,sound:bool} null quando não é um vídeo inteiro */
    public static function read(string $path): ?array
    {
        $file = @fopen($path, 'rb');
        if (!$file) {
            return null;
        }
        try {
            $end = (int)fstat($file)['size'];
            $at = 0;
            $index = null;
            $media = $type = false;
            while ($at + 8 <= $end) {
                fseek($file, $at);
                $head = (string)fread($file, 16);
                $size = self::int($head, 0);
                $name = substr($head, 4, 4);
                $skip = 8;
                if ($size === 1) {
                    $size = strlen($head) === 16 ? (int)unpack('J', $head, 8)[1] : 0;
                    $skip = 16;
                } elseif ($size === 0) {
                    $size = $end - $at;
                }
                // Caixa maior que o arquivo: envio cortado no meio, ou não é um vídeo.
                if ($size < $skip || $size > $end - $at) {
                    return null;
                }
                if ($name === 'moov') {
                    if ($size > self::INDEX_MAX) {
                        return null;
                    }
                    fseek($file, $at + $skip);
                    $index = $size > $skip ? (string)stream_get_contents($file, $size - $skip) : '';
                }
                $type = $type || $name === 'ftyp';
                $media = $media || $name === 'mdat';
                $at += $size;
            }
            return $index !== null && $media && $type ? self::track($index) : null;
        } finally {
            fclose($file);
        }
    }

    private static function track(string $index): ?array
    {
        $head = self::boxes($index)['mvhd'][0] ?? '';
        $long = ord($head[0] ?? "\0") === 1;
        if (strlen($head) < ($long ? 32 : 20)) {
            return null;
        }
        $scale = self::int($head, $long ? 20 : 12);
        $length = $long ? (int)unpack('J', $head, 24)[1] : self::int($head, 16);
        $tracks = self::boxes($index)['trak'] ?? [];
        $sound = (bool)array_filter($tracks, static fn(string $track): bool => substr(self::boxes(self::boxes($track)['mdia'][0] ?? '')['hdlr'][0] ?? '', 8, 4) === 'soun');
        foreach ($tracks as $track) {
            $parts = self::boxes($track);
            $media = self::boxes($parts['mdia'][0] ?? '');
            if (substr($media['hdlr'][0] ?? '', 8, 4) !== 'vide') {
                continue;
            }
            $table = self::boxes(self::boxes($media['minf'][0] ?? '')['stbl'][0] ?? '');
            $entry = substr($table['stsd'][0] ?? '', 8);
            $place = $parts['tkhd'][0] ?? '';
            // A matriz diz se o celular gravou deitado e manda girar na hora de mostrar.
            $matrix = ord($place[0] ?? "\0") === 1 ? 52 : 40;
            if (strlen($entry) < 86 || strlen($place) < $matrix + 44) {
                return null;
            }
            $width = self::int($place, $matrix + 36) >> 16;
            $height = self::int($place, $matrix + 40) >> 16;
            if (self::int($place, $matrix) === 0 && self::int($place, $matrix + 4) !== 0) {
                [$width, $height] = [$height, $width];
            }
            $config = self::boxes(substr($entry, 86, max(0, self::int($entry, 0) - 86)))['avcC'][0] ?? '';
            return ['codec' => substr($entry, 4, 4), 'profile' => ord($config[1] ?? "\0"), 'width' => $width, 'height' => $height, 'seconds' => $scale ? $length / $scale : 0.0, 'sound' => $sound];
        }
        return null;
    }

    /** @return array<string,list<string>> nome => conteúdos */
    private static function boxes(string $bytes): array
    {
        $boxes = [];
        for ($at = 0, $end = strlen($bytes); $at + 8 <= $end; $at += $size) {
            $size = self::int($bytes, $at) ?: $end - $at;
            if ($size < 8 || $size > $end - $at) {
                break;
            }
            $boxes[substr($bytes, $at + 4, 4)][] = substr($bytes, $at + 8, $size - 8);
        }
        return $boxes;
    }

    private static function int(string $bytes, int $at): int
    {
        return strlen($bytes) >= $at + 4 ? (int)unpack('N', $bytes, $at)[1] : 0;
    }
}
