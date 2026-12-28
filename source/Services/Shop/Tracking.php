<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Google Analytics 4 e pixel da Meta. Nada carrega antes de o visitante aceitar. */
final class Tracking
{
    public const FORMATS = ['analytics.ga4' => '/^G-[A-Z0-9]{4,20}$/', 'analytics.meta_pixel' => '/^\d{10,20}$/'];

    /** Endereços que levam a chave de um pedido ou de uma conta: a parte secreta nunca sai da loja. */
    private const SECRET = ['/pedido' => '/pedido', '/conta/nova-senha' => '/conta/nova-senha', '/carrinho/retomar' => '/carrinho', '/lembretes' => '/lembretes'];

    /** @return array{ga4:string,pixel:string} */
    public static function ids(): array
    {
        $id = static fn(string $name): string => preg_match(self::FORMATS[$name], (string)Store::setting($name)) ? (string)Store::setting($name) : '';
        return ['ga4' => $id('analytics.ga4'), 'pixel' => $id('analytics.meta_pixel')];
    }

    public static function active(): bool
    {
        return array_filter(self::ids()) !== [];
    }

    public static function publicPath(string $path): string
    {
        foreach (self::SECRET as $prefix => $public) {
            if (str_starts_with($path, "{$prefix}/")) {
                return $public;
            }
        }
        return $path;
    }

    public static function secret(string $path): bool
    {
        return self::publicPath($path) !== $path;
    }

    /** O código é o mesmo SKU do feed do Google Merchant, para os anúncios casarem com o catálogo. */
    public static function item(string $sku, string $name, int $cents, int $quantity = 1, string $option = ''): array
    {
        return array_filter(['item_id' => $sku, 'item_name' => $name, 'item_variant' => $option, 'price' => $cents / 100, 'quantity' => $quantity], static fn(mixed $v): bool => $v !== '');
    }

    public static function event(string $name, int $cents, array $items, array $extra = []): array
    {
        return ['name' => $name, 'data' => $extra + ['currency' => 'BRL', 'value' => $cents / 100, 'items' => $items]];
    }

    /** Uma compra conta quando o pagamento é confirmado. A tela guarda o número para não repetir. */
    public static function purchase(object $order, array $items): ?array
    {
        if (!in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true) || strtotime((string)$order->paid_at) < strtotime('-7 days')) {
            return null;
        }
        return self::event('purchase', Money::cents($order->total), array_map(
            static fn(object $i): array => self::item((string)$i->sku, $i->name, Money::cents($i->unit_price), (int)$i->quantity, (string)$i->options_label),
            $items
        ), array_filter(['transaction_id' => $order->number, 'shipping' => (float)$order->shipping, 'coupon' => $order->coupon_code]));
    }
}
