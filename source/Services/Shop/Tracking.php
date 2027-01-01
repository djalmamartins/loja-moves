<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/**
 * Códigos de medição e de anúncios: só o identificador de cada serviço, nunca um programa colado. Nada carrega antes de o visitante aceitar.
 */
final class Tracking
{
    /** Nome, exemplo, onde achar, chave na página e formato. */
    public const FIELDS = [
        'analytics.ga4' => ['Google Analytics', 'G-XXXXXXXXXX', 'No Analytics: Administrador, Fluxos de dados, ID da métrica.', 'ga4', '/^G-[A-Z0-9]{4,20}$/'],
        'ads.google' => ['Google Ads', 'AW-123456789', 'No Google Ads: Metas, Conversões, a conversão de compra, Configurar tag. É o ID de conversão.', 'ads', '/^AW-\d{6,15}$/'],
        'ads.google_label' => ['Rótulo da conversão de compra', 'AbC-D_efGhIjKlMnOp', 'Fica junto do ID de conversão. Sem ele, o Google Ads não conta as vendas.', 'ads_label', '/^[A-Za-z0-9_-]{8,40}$/'],
        'analytics.gtm' => ['Google Tag Manager', 'GTM-XXXXXXX', 'No Tag Manager, ao lado do nome do contêiner.', 'gtm', '/^GTM-[A-Z0-9]{4,12}$/'],
        'analytics.meta_pixel' => ['Pixel da Meta', 'Só os números', 'No Gerenciador de Eventos da Meta: Conjuntos de dados, Configurações, ID.', 'pixel', '/^\d{10,20}$/'],
        'ads.tiktok' => ['Pixel do TikTok', 'C1A2B3C4D5E6F7G8H9I0', 'No TikTok Ads: Ferramentas, Eventos, Web. É o ID do pixel.', 'tiktok', '/^[A-Z0-9]{16,24}$/'],
        'ads.pinterest' => ['Tag do Pinterest', '2612345678901', 'No Pinterest Ads: Conversões, Tag do Pinterest. São só números.', 'pinterest', '/^\d{10,16}$/'],
        'verify.google' => ['Domínio no Google', 'O código dentro de content=', 'No Search Console ou no Merchant Center: verificar por tag HTML. Pode colar a tag inteira.', '', '/^[A-Za-z0-9_-]{20,100}$/'],
        'verify.meta' => ['Domínio na Meta', 'O código dentro de content=', 'Nas Configurações do negócio: Segurança da marca, Domínios, metatag. Pode colar a tag inteira.', '', '/^[a-z0-9]{20,64}$/'],
    ];

    /** Medição desligada, para as prévias do painel. */
    public const NONE = ['ga4' => '', 'ads' => '', 'ads_label' => '', 'gtm' => '', 'pixel' => '', 'tiktok' => '', 'pinterest' => ''];

    /** Endereços que levam a chave de um pedido ou de uma conta: a parte secreta nunca sai da loja. */
    private const SECRET = ['/pedido' => '/pedido', '/comprar' => '/comprar', '/vale' => '/vale', '/conta/nova-senha' => '/conta/nova-senha', '/carrinho/retomar' => '/carrinho', '/lembretes' => '/lembretes', '/contato/sair' => '/contato', '/contato/confirmar' => '/contato', '/indique' => '/indique'];

    /** O código salvo, ou vazio quando não está no formato. */
    public static function code(string $name): string
    {
        $value = (string)Store::setting($name);
        return preg_match(self::FIELDS[$name][4], $value) ? $value : '';
    }

    /** @return array<string,string> as chaves de NONE */
    public static function ids(): array
    {
        $ids = self::NONE;
        foreach (self::FIELDS as $name => [, , , $key]) {
            if ($key !== '') {
                $ids[$key] = self::code($name);
            }
        }
        // O rótulo sozinho não mede nada.
        return $ids['ads'] === '' ? ['ads_label' => ''] + $ids : $ids;
    }

    /** @param array<string,mixed>|null $ids os da página; sem eles, os da loja */
    public static function active(?array $ids = null): bool
    {
        return array_filter(array_intersect_key($ids ?? self::ids(), self::NONE)) !== [];
    }

    /** @return array<string,string> nome da metatag e código, para provar ao Google e à Meta de quem é o domínio */
    public static function verifications(): array
    {
        return array_filter(['google-site-verification' => self::code('verify.google'), 'facebook-domain-verification' => self::code('verify.meta')]);
    }

    /**
     * Situação do campo na tela: o estado e o texto.
     *
     * @return array{0:string,1:string}
     */
    public static function state(string $name): array
    {
        $partner = ['ads.google' => 'ads.google_label', 'ads.google_label' => 'ads.google'][$name] ?? null;
        return match (true) {
            self::code($name) === '' => ['', 'Falta preencher'],
            $partner !== null && self::code($partner) === '' => ['pending', $name === 'ads.google' ? 'Falta o rótulo' : 'Falta o ID do Google Ads'],
            default => ['active', 'Ativo'],
        };
    }

    /** O identificador limpo, ou null quando não serve. Aceita a metatag inteira e tira dela só o código. */
    public static function normalize(string $name, string $value): ?string
    {
        $value = trim($value);
        if (str_starts_with($name, 'verify.')) {
            if (preg_match('/\bcontent\s*=\s*["\']([^"\']+)["\']/i', $value, $tag)) {
                $value = trim($tag[1]);
            }
            $value = (string)preg_replace('/^(?:google-site-verification|facebook-domain-verification)=/', '', $value);
        } elseif ($name === 'ads.google_label') {
            $value = (string)preg_replace('~^AW-\d+/~i', '', $value);
        } else {
            $value = strtoupper((string)preg_replace('/\s+/', '', $value));
            if ($name === 'ads.google') {
                $value = (string)preg_replace('~^(?:AW-)?(\d+)(?:/.*)?$~', 'AW-$1', $value);
            }
        }
        return preg_match(self::FIELDS[$name][4], $value) ? $value : null;
    }

    /**
     * Grava só os campos enviados. Vazio desliga o serviço. Um campo errado não deixa gravar nenhum.
     *
     * @param array<string,string> $values
     */
    public static function save(array $values): void
    {
        foreach (self::check($values) as $name => $value) {
            Store::set($name, $value);
        }
    }

    /** @return array<string,string> os valores limpos */
    public static function check(array $values): array
    {
        $ready = [];
        foreach (array_intersect_key($values, self::FIELDS) as $name => $value) {
            $ready[$name] = trim($value) === '' ? '' : self::normalize($name, $value) ?? throw new ShopException('Confira o campo ' . self::FIELDS[$name][0] . '. ' . self::FIELDS[$name][2]);
        }
        return $ready;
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
        ), array_filter(['transaction_id' => $order->number, 'shipping' => (float)$order->shipping, 'coupon' => Db::value('SELECT 1 FROM shop_referrals WHERE order_id=:o', ['o' => $order->id]) ? Referrals::SOURCE : $order->coupon_code])); // o código de quem indicou leva o nome da pessoa
    }
}
