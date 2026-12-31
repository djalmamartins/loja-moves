<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Cores e organização da tela Finalizar compra. Campo vazio segue o visual da loja. */
final class CheckoutLook
{
    /** campo => nome e explicação */
    public const COLORS = [
        'background' => ['Fundo da página', 'Atrás dos campos'],
        'panel' => ['Fundo do resumo', 'A caixa Seu pedido'],
        'title' => ['Títulos', 'Seus dados, Entrega, Pagamento'],
        'button' => ['Botão e escolhas', 'Fazer pedido e a opção marcada'],
    ];
    public const DEFAULTS = ['background' => '', 'panel' => '', 'title' => '', 'button' => '', 'header' => 'store', 'button_text' => '', 'message' => '', 'note' => true, 'preselect' => false, 'payments' => []];

    /** O que está no ar, ou o da prévia. */
    public static function current(): array
    {
        return self::complete((array)Store::profile('checkout', []));
    }

    public static function complete(array $data): array
    {
        return array_intersect_key($data, self::DEFAULTS) + self::DEFAULTS;
    }

    /** @return array só o que é diferente do padrão */
    public static function read(array $data): array
    {
        $theme = Store::profile('brand.theme');
        $look = [];
        foreach (self::COLORS as $key => [$label]) {
            $color = is_string($data[$key] ?? null) ? strtolower(trim($data[$key])) : '';
            if ($color !== '' && !preg_match('/^#[0-9a-f]{6}$/', $color)) {
                throw new ShopException("A cor em \"{$label}\" precisa estar no formato #RRGGBB.");
            }
            $look[$key] = $color;
        }
        foreach (['background', 'panel'] as $key) {
            if ($look[$key] !== '' && min(Site::contrast($look[$key], $theme['ink']), Site::contrast($look[$key], $theme['muted'])) < 4.5) {
                throw new ShopException('Os textos ficariam difíceis de ler. Escolha um tom mais claro em "' . self::COLORS[$key][0] . '".');
            }
        }
        $background = $look['background'] ?: $theme['paper'];
        $panel = $look['panel'] ?: $theme['wash'];
        if ($look['title'] !== '' && min(Site::contrast($look['title'], $background), Site::contrast($look['title'], $panel)) < 4.5) {
            throw new ShopException('Os títulos ficariam apagados sobre o fundo. Escolha uma cor mais escura.');
        }
        $look['header'] = ($data['header'] ?? '') === 'simple' ? 'simple' : 'store';
        $look['button_text'] = Site::text($data['button_text'] ?? '', 30);
        $look['message'] = Site::text($data['message'] ?? '', 160);
        $look['note'] = !empty($data['note']);
        $look['preselect'] = !empty($data['preselect']);
        $known = array_keys(Payments::options());
        $chosen = array_values(array_intersect(array_unique(array_filter((array)($data['payments'] ?? []), 'is_string')), $known));
        $look['payments'] = $chosen === $known ? [] : $chosen;
        return array_filter($look, static fn(mixed $value, string $key): bool => $value !== self::DEFAULTS[$key], ARRAY_FILTER_USE_BOTH);
    }

    /** Formas de pagamento na ordem escolhida. As novas, que ainda não têm lugar, vão para o fim. */
    public static function sort(array $payments, array $look): array
    {
        $order = array_filter($look['payments'], static fn(string $key): bool => isset($payments[$key]));
        return array_replace(array_flip($order), $payments);
    }

    /** Variáveis de cor para a tela, só das que foram trocadas. */
    public static function css(array $look): string
    {
        $css = '';
        if ($look['background'] !== '') {
            $css .= "body{background:{$look['background']}}";
        }
        if ($look['panel'] !== '') {
            $css .= ".checkout .summary{background:{$look['panel']}}";
        }
        if ($look['title'] !== '') {
            $css .= ".checkout h1,.checkout h2{color:{$look['title']}}";
        }
        if ($look['button'] !== '') {
            $text = Site::ink($look['button']);
            $hover = Site::darken($look['button'], 0.82);
            $css .= ".checkout{--primary:{$look['button']};--primary-dark:{$hover};--on-primary:{$text}}";
        }
        return $css;
    }
}
