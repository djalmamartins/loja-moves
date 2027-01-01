<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Channel\Channel;
use Source\Services\Shop\Channel\MercadoLivre;
use Source\Support\AppLogger;

/** Marketplaces ligados à loja, todos sobre o mesmo estoque. */
final class Channels
{
    public const LABELS = ['site' => 'Loja', 'conversa' => 'Venda pela conversa', 'mercadolivre' => 'Mercado Livre', 'shopee' => 'Shopee', 'tiktokshop' => 'TikTok Shop'];
    /** Vendas da própria loja, sem marketplace no meio. */
    public const OWN = ['site', 'conversa'];

    public static function get(string $name): Channel
    {
        return match ($name) {
            'mercadolivre' => new MercadoLivre(),
            default => throw new ShopException('Canal desconhecido.'),
        };
    }

    /** Preço no canal que preserva o valor líquido da loja, dada a comissão e o custo fixo por venda. */
    public static function suggestedPrice(int $storePrice, string $channel): int
    {
        $percent = min(90.0, max(0.0, (float)str_replace(',', '.', (string)Store::setting("channel.{$channel}.fee_percent", '0'))));
        $fixed = Money::parse(Store::setting("channel.{$channel}.fee_fixed")) ?? 0;
        return (int)ceil(($storePrice + $fixed) / (1 - $percent / 100));
    }

    public static function publish(int $listingId): void
    {
        $listing = Db::one('SELECT * FROM shop_channel_listings WHERE id=:id', ['id' => $listingId]);
        if (!$listing || $listing->external_id) {
            return;
        }
        [$product, $variant] = self::target((int)$listing->variant_id);
        // O pedido de anúncio espera na fila: nesse meio tempo o produto pode ter saído de venda ou passado a ser só do conjunto.
        if ($product->status !== 'active') {
            Db::update('shop_channel_listings', $listingId, ['status' => 'error', 'error' => $product->status === 'set' ? 'Esta peça só é vendida no conjunto, por isso não foi anunciada.' : 'O produto não está à venda na loja, por isso não foi anunciado.']);
            return;
        }
        try {
            $result = self::get($listing->channel)->publish($listing, $product, $variant);
        } catch (\Throwable $exception) {
            // Anúncio recusado é problema de cadastro: mostrar no painel resolve mais que repetir.
            Db::update('shop_channel_listings', $listingId, ['status' => 'error', 'error' => mb_substr($exception->getMessage(), 0, 500)]);
            return;
        }
        Db::update('shop_channel_listings', $listingId, $result + ['status' => 'active', 'error' => null, 'synced_at' => date('Y-m-d H:i:s')]);
    }

    public static function syncVariant(int $variantId): void
    {
        foreach (Db::all('SELECT * FROM shop_channel_listings WHERE variant_id=:v AND external_id IS NOT NULL', ['v' => $variantId]) as $listing) {
            [$product, $variant] = self::target($variantId);
            $available = $product->status === 'active' && $variant->active ? $variant->available : 0;
            try {
                self::get($listing->channel)->sync($listing, $available, Money::cents($listing->price));
                Db::update('shop_channel_listings', (int)$listing->id, ['status' => $available ? 'active' : 'paused', 'error' => null, 'synced_at' => date('Y-m-d H:i:s')]);
            } catch (\Throwable $exception) {
                Db::update('shop_channel_listings', (int)$listing->id, ['error' => mb_substr($exception->getMessage(), 0, 500)]);
                throw $exception;
            }
        }
    }

    public static function importOrder(string $channel, string $externalId): ?int
    {
        if ($existing = Db::value('SELECT id FROM shop_orders WHERE channel=:c AND external_id=:e', ['c' => $channel, 'e' => $externalId])) {
            return (int)$existing;
        }
        $remote = self::get($channel)->order($externalId);
        if (!$remote || !$remote['items']) {
            return null;
        }
        return Db::transaction(static function () use ($channel, $externalId, $remote): int {
            $subtotal = array_sum(array_map(static fn(array $item): int => $item['unit'] * $item['quantity'], $remote['items']));
            $id = Db::insert('shop_orders', array_diff_key($remote, ['items' => 1]) + [
                'public_token' => bin2hex(random_bytes(20)), 'channel' => $channel, 'external_id' => $externalId, 'status' => 'paid', 'paid_at' => date('Y-m-d H:i:s'),
                'subtotal' => Money::decimal($subtotal), 'total' => Money::decimal($subtotal), 'shipping_label' => self::LABELS[$channel],
            ]);
            $number = Orders::number($id);
            Db::update('shop_orders', $id, ['number' => $number]);
            $quantities = [];
            foreach ($remote['items'] as $item) {
                $variant = Db::one(
                    'SELECT v.id, v.product_id, v.options_json FROM shop_channel_listings l JOIN shop_variants v ON v.id=l.variant_id WHERE l.channel=:c AND l.external_id=:e',
                    ['c' => $channel, 'e' => $item['external_id']]
                );
                Db::insert('shop_order_items', [
                    'order_id' => $id, 'variant_id' => $variant->id ?? null, 'product_id' => $variant->product_id ?? null, 'name' => mb_substr($item['name'], 0, 180),
                    'sku' => $item['sku'], 'options_label' => $variant ? Catalog::optionsLabel($variant->options_json) : null, 'quantity' => $item['quantity'],
                    'unit_price' => Money::decimal($item['unit']), 'total' => Money::decimal($item['unit'] * $item['quantity']),
                ]);
                if ($variant) {
                    $quantities[(int)$variant->id] = ($quantities[(int)$variant->id] ?? 0) + $item['quantity'];
                }
            }
            Orders::event($id, 'paid', 'Venda recebida do ' . self::LABELS[$channel] . '.');
            if ($quantities && !Stock::take($quantities, $number)) {
                // A venda já aconteceu lá fora, então a baixa entra mesmo sem saldo e o lojista é avisado.
                Stock::take($quantities, $number, 'sale', true);
                Orders::event($id, 'attention', 'Venda do marketplace sem estoque suficiente na loja. Reponha ou combine com o cliente.', null, false);
                AppLogger::log('warning', "Pedido {$number} vendido sem estoque", ['event_type' => 'oversold', 'order' => $number], 'shop');
            }
            return $id;
        });
    }

    /** @return array{0:object,1:object} */
    private static function target(int $variantId): array
    {
        $productId = Db::value('SELECT product_id FROM shop_variants WHERE id=:id', ['id' => $variantId]);
        $product = $productId ? Catalog::productById((int)$productId) : null;
        foreach ($product->variants ?? [] as $variant) {
            if ((int)$variant->id === $variantId) {
                return [$product, $variant];
            }
        }
        throw new \RuntimeException("Variação {$variantId} não encontrada.");
    }
}
