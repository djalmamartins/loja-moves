<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Quanto cada vídeo foi visto, clicado e vendeu. Só soma: não guarda quem assistiu. O caminho do clique até a compra
 * fica na sessão da visita e some com ela.
 */
final class ReelNumbers
{
    public const DAYS = 30;

    public static function on(): bool
    {
        return Store::enabled('reels.numbers');
    }

    public static function view(int $reel): void
    {
        self::add($reel, 'views');
    }

    /**
     * Um toque num produto do vídeo.
     *
     * @param array<int,int> $path produto => vídeo, nesta visita
     * @return array<int,int> o caminho atualizado; vale o último vídeo tocado
     */
    public static function click(int $reel, int $product, array $path): array
    {
        $known = Db::value("SELECT 1 FROM shop_reels r WHERE r.id=:r AND r.status='post' AND (r.product_id=:p OR EXISTS (SELECT 1 FROM shop_reel_products x WHERE x.reel_id=r.id AND x.product_id=:q))", ['r' => $reel, 'p' => $product, 'q' => $product]);
        if (!$known) {
            return $path;
        }
        self::add($reel, 'clicks');
        unset($path[$product]);
        return array_slice($path + [$product => $reel], -30, null, true);
    }

    /** Liga o pedido aos vídeos de onde os produtos vieram. @param array<int,int> $path */
    public static function sold(int $orderId, array $path): void
    {
        $totals = [];
        foreach (Orders::items($orderId) as $item) {
            $reel = (int)($path[(int)$item->product_id] ?? 0);
            if ($reel) {
                $totals[$reel] = ($totals[$reel] ?? 0) + Money::cents($item->total);
            }
        }
        foreach ($totals as $reel => $total) {
            // O vídeo pode ter sido excluído entre o clique e a compra.
            Db::run('INSERT IGNORE INTO shop_reel_sales (order_id, reel_id, total) SELECT :o, id, :t FROM shop_reels WHERE id=:r', ['o' => $orderId, 't' => Money::decimal($total), 'r' => $reel]);
        }
    }

    /** @return array<int,object> vídeo => views, clicks, orders e total em centavos, dos últimos dias; só pedido pago conta */
    public static function read(): array
    {
        $since = date('Y-m-d', strtotime('-' . (self::DAYS - 1) . ' days'));
        $numbers = [];
        foreach (Db::all('SELECT reel_id, SUM(views) views, SUM(clicks) clicks FROM shop_reel_days WHERE day>=:d GROUP BY reel_id', ['d' => $since]) as $row) {
            $numbers[(int)$row->reel_id] = (object)['views' => (int)$row->views, 'clicks' => (int)$row->clicks, 'orders' => 0, 'total' => 0];
        }
        foreach (Db::all("SELECT s.reel_id, COUNT(*) orders, SUM(s.total) total FROM shop_reel_sales s JOIN shop_orders o ON o.id=s.order_id WHERE o.status IN ('paid','processing','shipped','delivered') AND o.created_at>=:d GROUP BY s.reel_id", ['d' => $since]) as $row) {
            $numbers[(int)$row->reel_id] ??= (object)['views' => 0, 'clicks' => 0];
            $numbers[(int)$row->reel_id]->orders = (int)$row->orders;
            $numbers[(int)$row->reel_id]->total = Money::cents($row->total);
        }
        return $numbers;
    }

    /** @param 'views'|'clicks' $what */
    private static function add(int $reel, string $what): void
    {
        Db::run("INSERT INTO shop_reel_days (reel_id, day, {$what}) SELECT id, :d, 1 FROM shop_reels WHERE id=:r AND status='post' ON DUPLICATE KEY UPDATE {$what}={$what}+1", ['d' => date('Y-m-d'), 'r' => $reel]);
    }
}
