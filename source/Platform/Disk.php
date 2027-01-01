<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Espaço em disco das lojas. Conta para o plano só o que o lojista enviou. Ficam de fora os tamanhos menores que o sistema
 * desenha de cada foto, sessões, registros e envios pela metade: ele não os escolhe nem consegue apagar.
 */
final class Disk
{
    public const MB = 1048576;
    /** A partir de quanto por cento o lojista é avisado. */
    public const NEAR = 80;
    private const FREE = ['images/cache', 'temp', 'sessions', 'logs', 'hosts'];
    /** Numa instalação de uma loja só, a pasta também guarda o que é da plataforma. */
    private const OTHERS = ['lojas', 'plataforma'];

    /** Em bytes. "total" é tudo o que a pasta ocupa no servidor. @return array{photos:int,videos:int,files:int,used:int,total:int} */
    public static function measure(string $folder): array
    {
        clearstatcache();
        $sum = ['photos' => 0, 'videos' => 0, 'files' => 0, 'used' => 0, 'total' => 0];
        if (!is_dir($folder)) {
            return $sum;
        }
        $start = strlen(rtrim($folder, '/')) + 1;
        $inside = new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator(rtrim($folder, '/'), \FilesystemIterator::SKIP_DOTS), static fn(\SplFileInfo $item): bool => !$item->isLink() && !in_array(substr($item->getPathname(), $start), self::OTHERS, true));
        foreach (new \RecursiveIteratorIterator($inside, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
            // A loja segue trabalhando: um arquivo pode sumir no meio da conta.
            $size = $file->isFile() ? (int)@filesize($file->getPathname()) : 0;
            $sum['total'] += $size;
            $path = substr($file->getPathname(), $start);
            foreach (self::FREE as $free) {
                if (str_starts_with($path, "{$free}/")) {
                    continue 2;
                }
            }
            $sum[['images' => 'photos', 'medias' => 'videos'][strstr($path, '/', true)] ?? 'files'] += $size;
            $sum['used'] += $size;
        }
        return $sum;
    }

    public static function folder(string $slug): string
    {
        return dirname(__DIR__, 2) . "/storage/lojas/{$slug}";
    }

    /** O total da loja, em MB, somando o contratado à parte. Nulo não limita. */
    public static function limit(mixed $plan, mixed $extra, mixed $gift): ?int
    {
        return $plan === null ? null : (int)$plan + (int)$extra + (int)$gift;
    }

    /** Por cento, sem passar a impressão de cheio antes da hora. */
    public static function percent(int $used, int $limit): int
    {
        return $limit < 1 ? 100 : (int)floor($used * 100 / $limit);
    }

    /** Bytes em palavras: 350 MB, 1,5 GB. */
    public static function size(int $bytes): string
    {
        $mb = $bytes / self::MB;
        if ($mb < 1000) {
            return ($bytes > 0 && $mb < 1 ? 'menos de 1' : number_format($mb, 0, ',', '.')) . ' MB';
        }
        $gb = round($mb / 1024, 1);
        return number_format($gb, fmod($gb, 1) ? 1 : 0, ',', '.') . ' GB';
    }

    /** O mesmo, a partir de MB. */
    public static function space(int $mb): string
    {
        return self::size($mb * self::MB);
    }

    /**
     * Tamanhos de espaço extra que o lojista pode escolher e quanto cada um custa por mês.
     *
     * O que ele já contratou guarda o preço de antes: crescer soma pacotes no preço de hoje, e diminuir tira a parte proporcional.
     *
     * @return array<int,string> MB => preço
     */
    public static function extras(object $settings, ?object $live): array
    {
        [$have, $cost, $pack] = [(int)($live->extra_space ?? 0), (float)($live->extra_price ?? 0), (int)$settings->pack_space];
        $options = [0 => 0.0, $have => $cost];
        for ($n = 1; $n <= 10 && $pack > 0; $n++) {
            $options[$have + $n * $pack] = $cost + $n * (float)$settings->pack_price;
        }
        for ($less = $have - $pack; $pack > 0 && $less > 0; $less -= $pack) {
            $options[$less] = $cost * $less / $have;
        }
        ksort($options);
        return array_map(static fn(float $price): string => number_format($price, 2, '.', ''), $options);
    }

    /** Mede uma loja por vez, de hora em hora, e avisa quem está perto do limite. Roda dentro de "moveshop.php atender". */
    public static function serve(PDO $pdo): bool
    {
        $shop = $pdo->query("SELECT t.id tenant_id, t.slug, t.name shop, t.status, t.extra_space, t.gift_space, t.space_notice, p.max_space FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id"
            . " WHERE t.status<>'creating' AND (t.space_at IS NULL OR t.space_at<DATE_SUB(NOW(), INTERVAL 1 HOUR)) ORDER BY t.space_at LIMIT 1")->fetch();
        if (!$shop) {
            return false;
        }
        $size = self::measure(self::folder($shop->slug));
        $limit = self::limit($shop->max_space, $shop->extra_space, $shop->gift_space);
        $percent = $limit === null ? 0 : self::percent($size['used'], $limit * self::MB);
        $level = $percent >= 100 ? 100 : ($percent >= self::NEAR ? self::NEAR : 0);
        $told = (int)$shop->space_notice;
        if ($level > $told && $shop->status === Tenant::ACTIVE && Central::signupHost() !== '') {
            $numbers = 'Sua loja usa ' . self::size($size['used']) . ' de ' . self::space($limit) . '.';
            $sent = $level === 100
                ? Billing::tell($pdo, $shop, "O espaço acabou: {$shop->shop}", [$numbers, 'A loja continua vendendo, e nada é apagado. Para enviar fotos e vídeos novos, apague o que não usa ou contrate mais espaço.'])
                : Billing::tell($pdo, $shop, "Espaço quase no fim: {$shop->shop}", [$numbers, 'Quando acabar, a loja continua vendendo, mas não recebe fotos nem vídeos novos. Dá para apagar o que não usa ou contratar mais espaço.']);
            $level = $sent ? $level : $told;
        }
        $pdo->prepare('UPDATE tenants SET space_used=?, space_total=?, space_at=NOW(), space_notice=? WHERE id=?')->execute([$size['used'], $size['total'], $level, $shop->tenant_id]);
        return true;
    }
}
