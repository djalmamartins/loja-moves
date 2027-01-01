<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Models\Auth;

/**
 * Roletas de cupons e cupons de boas-vindas, como o lojista monta. O giro fica em WheelSpin.
 *
 * "draw" sorteia entre as fatias; "same" dá o mesmo cupom a todos, sem sorte envolvida. Os dois pedem o
 * e-mail antes. Cada prêmio vira um cupom de uso único, preso ao e-mail de quem ganhou.
 */
final class Wheels
{
    public const MODES = ['draw' => 'Roleta de cupons', 'same' => 'Cupom igual para todos'];
    public const KINDS = ['percent' => 'Desconto %', 'fixed' => 'Desconto R$', 'free_shipping' => 'Frete grátis', 'gift' => 'Brinde', 'none' => 'Sem desconto'];
    public const TRIGGERS = ['time' => 'Depois de alguns segundos', 'scroll' => 'Depois de rolar metade da página', 'exit' => 'Ao levar o mouse para fora da página', 'button' => 'Só por um botão no canto'];
    public const PLACES = ['all' => 'Páginas de produtos e conteúdo', 'home' => 'Só na página inicial', 'shop' => 'Só em produtos e categorias'];
    public const REPEATS = [0 => 'Uma vez só', 7 => 'Uma vez a cada 7 dias', 30 => 'Uma vez a cada 30 dias', 90 => 'Uma vez a cada 90 dias'];
    /** De quantos em quantos dias o pop-up volta para quem ainda não participou. 0 é toda visita. */
    public const AGAIN = [0 => 'Em toda visita', 1 => 'Uma vez por dia', 3 => 'A cada 3 dias', 7 => 'A cada 7 dias', 30 => 'A cada 30 dias', 365 => 'Uma vez só'];
    /** O que acontece com quem já participou. As chaves são as de REPEATS. */
    public const AFTER = [0 => 'Não aparece mais', 7 => 'Volta depois de 7 dias', 30 => 'Volta depois de 30 dias', 90 => 'Volta depois de 90 dias'];
    public const SIDES = ['left' => 'À esquerda', 'right' => 'À direita', 'top' => 'Em cima'];
    public const CORNERS = ['' => 'Iguais aos da loja', 'square' => 'Retos', 'soft' => 'Suaves', 'round' => 'Bem redondos'];
    /** Cores que o lojista troca. A cor de cada fatia fica na própria fatia. */
    public const COLORS = [
        'back' => ['Fundo', 'Janela da roleta'], 'ink' => ['Textos', 'Título e textos'], 'button' => ['Botão', 'Girar e Ver produtos'], 'button_ink' => ['Texto do botão', ''],
        'rim' => ['Borda e ponteiro', 'Volta da roleta'], 'hub' => ['Centro', 'Círculo do meio'], 'seam' => ['Linhas', 'Entre as fatias'], 'veil' => ['Atrás da janela', 'Escurece a loja'],
    ];
    public const SLICES = 12;
    /** A partir daqui, o painel avisa que o desconto é alto. */
    public const HIGH = 30.0;

    private const DEFAULTS = [
        'title' => '', 'text' => '', 'button' => '', 'lose' => 'Não foi desta vez. Obrigado por participar!', 'rules' => '', 'permit' => '', 'checked' => false, 'ask_name' => false,
        'trigger' => 'time', 'delay' => 15, 'where' => 'all', 'again' => 1, 'repeat' => 0,
        'won' => 'Você ganhou', 'go' => 'Ver produtos', 'go_link' => '/loja', 'tab' => '', 'colors' => [], 'image' => '', 'side' => 'left', 'corners' => '',
    ];

    /** @return list<object> */
    public static function all(): array
    {
        return array_map(self::open(...), Db::all(
            'SELECT w.*, (SELECT COUNT(*) FROM shop_wheel_spins s WHERE s.wheel_id=w.id) spins, (SELECT COUNT(*) FROM shop_wheel_spins s WHERE s.wheel_id=w.id AND s.coupon_code IS NOT NULL) won,
                    (SELECT COUNT(*) FROM shop_coupons k WHERE k.wheel_id=w.id AND k.used>0) used FROM shop_wheels w ORDER BY w.active DESC, w.id DESC'
        ));
    }

    public static function find(int $id, bool $lock = false): ?object
    {
        $row = $id > 0 ? Db::one('SELECT * FROM shop_wheels WHERE id=:id' . ($lock ? ' FOR UPDATE' : ''), ['id' => $id]) : null;
        return $row ? self::open($row) : null;
    }

    private static function open(object $row): object
    {
        $row->settings = (object)(array_intersect_key(json_decode((string)$row->settings, true) ?: [], self::DEFAULTS) + self::DEFAULTS);
        // Antes era um número livre de dias. Vale a opção mais próxima, sem aparecer mais do que a loja pediu.
        $row->settings->again = min(array_filter(array_keys(self::AGAIN), static fn(int $days): bool => $days >= (int)$row->settings->again));
        $row->state = Campaigns::state($row);
        // Uma roleta de demonstração não entra no ar sozinha quando a loja passa a ser de verdade.
        if (in_array($row->state, ['running', 'waiting'], true) && !self::cleared($row)) {
            $row->state = 'off';
        }
        return $row;
    }

    /** Instalação de desenvolvimento e demonstração. Uma loja publicada usa APP_ENV=production, que também é o que vale sem essa linha. */
    public static function demo(?bool $pretend = null): bool
    {
        static $forced = null;
        if (func_num_args()) {
            $forced = $pretend;
        }
        return $forced ?? CONF_APP_ENV === 'local';
    }

    /** O valor que sai ao acaso foi conferido, ou não precisa ser. */
    private static function cleared(object $wheel): bool
    {
        return $wheel->mode === 'same' || $wheel->settings->checked || $wheel->settings->permit !== '' || self::demo();
    }

    /** @return list<object> */
    public static function prizes(int $wheelId): array
    {
        return Db::all('SELECT p.*, CONCAT(v.sku) sku, x.name gift FROM shop_wheel_prizes p LEFT JOIN shop_variants v ON v.id=p.variant_id LEFT JOIN shop_products x ON x.id=v.product_id WHERE p.wheel_id=:w ORDER BY p.position, p.id', ['w' => $wheelId]);
    }

    /** O pop-up desta página, ou null. Compra, pedido e conta nunca têm pop-up. */
    public static function popup(string $path): ?object
    {
        if (Layouts::sale() !== 'cart' || Wholesale::active() || Wholesale::hidden() || preg_match('~^/(carrinho|finalizar|pedido|conta|rastrear|atacado|lembretes|contato|ops|p/)~', $path)) {
            return null;
        }
        $row = Db::one('SELECT * FROM shop_wheels WHERE active=1 AND popup=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>NOW()) ORDER BY id DESC LIMIT 1');
        $wheel = $row ? self::open($row) : null;
        $here = $wheel && match ($wheel->settings->where) {
            'home' => $path === '/', 'shop' => (bool)preg_match('~^/(loja|ofertas|categoria/|produto/|kits?\b|marcas)~', $path), default => true,
        };
        return $here && !WheelSpin::mine((int)$wheel->id) && !WheelSpin::played($wheel, Auth::user()?->email) && WheelSpin::odds($wheel) ? $wheel : null;
    }

    public static function create(string $name, string $mode): int
    {
        $name = Site::text($name, 80);
        if ($name === '') {
            throw new ShopException('Dê um nome, como Roleta de boas-vindas.');
        }
        $mode = isset(self::MODES[$mode]) ? $mode : 'same';
        $theme = Store::profile('brand.theme', []);
        $colors = [$theme['primary'] ?? '#1f3a5f', $theme['accent'] ?? '#ffb020'];
        $start = $mode === 'same' ? [['10% de desconto', 'percent', '10.00', 10000]]
            : [['5% de desconto', 'percent', '5.00', 3500], ['10% de desconto', 'percent', '10.00', 2000], ['7% de desconto', 'percent', '7.00', 1500], ['Frete grátis', 'free_shipping', '0.00', 1500], ['12% de desconto', 'percent', '12.00', 1000], ['15% de desconto', 'percent', '15.00', 500]];
        $texts = $mode === 'same' ? ['title' => 'Um cupom para a sua compra', 'text' => 'Deixe seu e-mail e receba o cupom na hora.', 'button' => 'Quero meu cupom'] : ['title' => 'Gire e ganhe desconto', 'text' => 'Todo giro vale um cupom. Deixe seu e-mail e descubra o seu.', 'button' => 'Girar'];
        return Db::transaction(static function () use ($name, $mode, $start, $texts, $colors): int {
            $id = Db::insert('shop_wheels', ['name' => $name, 'mode' => $mode, 'settings' => self::encode($texts + self::DEFAULTS), 'updated_at' => date('Y-m-d H:i:s')]);
            foreach ($start as $n => [$label, $kind, $value, $chance]) {
                Db::insert('shop_wheel_prizes', ['wheel_id' => $id, 'position' => $n, 'label' => $label, 'kind' => $kind, 'value' => $value, 'chance' => $chance, 'color' => $colors[$n % 2]]);
            }
            return $id;
        });
    }

    /**
     * Lê o formulário do editor. Devolve a roleta e as fatias como ficariam, sem gravar.
     *
     * @param array{0:?string,1:?string} $period
     * @return array{0:object,1:list<object>}
     */
    public static function read(object $wheel, array $input, array $period): array
    {
        $text = static fn(string $key, int $limit): string => Site::text($input[$key] ?? '', $limit);
        $pick = static fn(string $key, array $known): mixed => is_scalar($input[$key] ?? null) && isset($known[$input[$key]]) ? $input[$key] : self::DEFAULTS[$key];
        $next = clone $wheel;
        $next->name = $text('name', 80) ?: $wheel->name;
        $next->popup = empty($input['popup']) ? 0 : 1;
        [$next->starts_at, $next->ends_at] = $period;
        $next->settings = (object)[
            'title' => $text('title', 60), 'text' => $text('text', 160), 'button' => $text('button', 30), 'lose' => $text('lose', 120) ?: self::DEFAULTS['lose'], 'rules' => $text('rules', 1000),
            'permit' => $text('permit', 60), 'checked' => !empty($input['checked']), 'ask_name' => !empty($input['ask_name']), 'trigger' => $pick('trigger', self::TRIGGERS), 'where' => $pick('where', self::PLACES),
            'delay' => max(5, min(120, (int)$text('delay', 4) ?: self::DEFAULTS['delay'])), 'again' => (int)$pick('again', self::AGAIN), 'repeat' => (int)$pick('repeat', self::REPEATS),
            'won' => $text('won', 60) ?: self::DEFAULTS['won'], 'go' => $text('go', 30) ?: self::DEFAULTS['go'], 'go_link' => $text('go_link', 255) ?: self::DEFAULTS['go_link'], 'tab' => $text('tab', 30),
            'colors' => array_filter(array_map(static fn(mixed $hex): string => is_string($hex) && preg_match('/^#[0-9a-f]{6}$/i', trim($hex)) ? strtolower(trim($hex)) : '', array_intersect_key((array)($input['colors'] ?? []), self::COLORS))),
            'image' => Site::keepImage($input['image'] ?? null) ?? '', 'side' => $pick('side', self::SIDES), 'corners' => $pick('corners', self::CORNERS),
        ];
        $next->state = Campaigns::state($next);
        $prizes = [];
        foreach (array_slice(array_values(array_filter((array)($input['prizes'] ?? []), 'is_array')), 0, $wheel->mode === 'same' ? 1 : self::SLICES) as $n => $row) {
            $prizes[] = self::prize($row, $n, $wheel->mode);
        }
        return [$next, $prizes];
    }

    private static function prize(array $row, int $position, string $mode): object
    {
        $number = static fn(string $key): int => max(0, Money::parse(is_scalar($row[$key] ?? null) ? (string)$row[$key] : null) ?? 0);
        $kind = is_string($row['kind'] ?? null) && isset(self::KINDS[$row['kind']]) ? $row['kind'] : 'none';
        $wins = $kind !== 'none';
        $variant = $kind === 'gift' ? (int)($row['variant_id'] ?? 0) : 0;
        $quantity = is_scalar($row['quantity'] ?? null) ? trim((string)$row['quantity']) : '';
        return (object)[
            'id' => (int)($row['id'] ?? 0), 'position' => $position, 'label' => Site::text($row['label'] ?? '', 28), 'kind' => $kind, 'value' => Money::decimal(in_array($kind, ['percent', 'fixed'], true) ? min($number('value'), 99999999) : 0),
            'variant_id' => $variant ?: null, 'gift' => $variant ? Db::value('SELECT p.name FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.id=:v', ['v' => $variant]) : null,
            'chance' => $mode === 'same' ? 10000 : min($number('chance'), 10000), 'quantity' => $wins && $mode === 'draw' && $quantity !== '' ? max(0, min(1000000, (int)$quantity)) : null,
            'days' => max(1, min(365, (int)($row['days'] ?? 7) ?: 7)), 'min_subtotal' => Money::decimal($wins ? min($number('min_subtotal'), 99999999) : 0),
            'color' => is_string($row['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $row['color']) ? strtolower($row['color']) : '#1f3a5f', 'won' => 0,
        ];
    }

    /** @param list<object> $prizes */
    public static function save(object $wheel, array $prizes): void
    {
        if ($wheel->active && ($problems = self::problems($wheel, $prizes))) {
            throw new ShopException('Está no ar e não pode ser salva assim: ' . $problems[0]);
        }
        Db::transaction(static function () use ($wheel, $prizes): void {
            // A mesma trava do giro: ninguém gira com as fatias pela metade.
            $before = self::find((int)$wheel->id, true) ?? throw new ShopException('Esta roleta não existe mais.');
            Db::update('shop_wheels', (int)$wheel->id, ['name' => $wheel->name, 'popup' => $wheel->popup, 'starts_at' => $wheel->starts_at, 'ends_at' => $wheel->ends_at, 'settings' => self::encode((array)$wheel->settings), 'updated_at' => date('Y-m-d H:i:s')]);
            $known = array_map(static fn(object $p): int => (int)$p->id, self::prizes((int)$before->id));
            $kept = [];
            foreach ($prizes as $prize) {
                $row = array_intersect_key((array)$prize, array_flip(['position', 'label', 'kind', 'value', 'variant_id', 'chance', 'quantity', 'days', 'min_subtotal', 'color']));
                if (in_array($prize->id, $known, true) && !in_array($prize->id, $kept, true)) {
                    Db::update('shop_wheel_prizes', $prize->id, $row);
                    $kept[] = $prize->id;
                } else {
                    $kept[] = Db::insert('shop_wheel_prizes', $row + ['wheel_id' => $wheel->id]);
                }
            }
            foreach (array_diff($known, $kept) as $gone) {
                Db::run('DELETE FROM shop_wheel_prizes WHERE id=:id', ['id' => $gone]);
            }
        });
    }

    /** As cores prontas para usar: as escolhidas e, no lugar das outras, as que combinam com elas. @return array<string,string> */
    public static function look(object $wheel): array
    {
        $own = $wheel->settings->colors;
        $theme = Store::profile('brand.theme', []);
        $back = $own['back'] ?? $theme['paper'] ?? '#ffffff';
        $ink = $own['ink'] ?? (isset($own['back']) && Site::contrast($back, $theme['ink'] ?? '#141218') < 7 ? Site::ink($back) : $theme['ink'] ?? '#141218');
        $button = $own['button'] ?? $theme['primary'] ?? '#1f3a5f';
        return ['back' => $back, 'ink' => $ink, 'button' => $button, 'button_ink' => $own['button_ink'] ?? Site::ink($button), 'rim' => $own['rim'] ?? $ink, 'hub' => $own['hub'] ?? $back, 'seam' => $own['seam'] ?? $back, 'veil' => $own['veil'] ?? '#000000'];
    }

    /** O estilo da caixa. Sem nenhuma escolha fica vazio, e ela segue o visual da loja. */
    public static function style(object $wheel): string
    {
        $own = $wheel->settings->colors;
        $look = self::look($wheel);
        $css = [];
        if (isset($own['back']) || isset($own['ink'])) {
            // O texto secundário clareia só até onde ainda dá para ler.
            for ($part = .35; $part > 0 && Site::contrast($muted = Site::blend($look['ink'], $look['back'], $part), $look['back']) < 4.5; $part -= .05);
            $css += ['--paper' => $look['back'], '--ink' => $look['ink'], '--muted' => $part > 0 ? $muted : $look['ink'], '--line' => Site::blend($look['ink'], $look['back'], .8), '--wheel-error' => Site::contrast('#b3261e', $look['back']) >= 4.5 ? '#b3261e' : $look['ink']];
        }
        if (isset($own['button']) || isset($own['button_ink'])) {
            $css += ['--wheel-button' => $look['button'], '--wheel-button-ink' => $look['button_ink']];
        }
        foreach (['rim', 'hub', 'seam', 'veil'] as $key) {
            if (isset($own[$key])) {
                $css["--wheel-{$key}"] = $own[$key];
            }
        }
        if ($wheel->settings->corners !== '') {
            $css['--radius'] = ['square' => '0px', 'soft' => '10px', 'round' => '24px'][$wheel->settings->corners];
        }
        return implode(';', array_map(static fn(string $name, string $value): string => "{$name}:{$value}", array_keys($css), $css));
    }

    public static function turn(object $wheel, bool $on): void
    {
        if ($on && ($problems = self::problems($wheel, self::prizes((int)$wheel->id)))) {
            throw new ShopException('Antes de ligar: ' . $problems[0]);
        }
        Db::update('shop_wheels', (int)$wheel->id, ['active' => (int)$on, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    /** Com participantes, o histórico e os cupons dependem dela. */
    public static function remove(object $wheel): void
    {
        if (Db::value('SELECT 1 FROM shop_wheel_spins WHERE wheel_id=:w LIMIT 1', ['w' => $wheel->id])) {
            throw new ShopException('Já houve participantes. Desligue em vez de excluir, para guardar o histórico.');
        }
        Db::run('DELETE FROM shop_wheels WHERE id=:id', ['id' => $wheel->id]);
    }

    /** O que impede de ir ao ar. @param list<object> $prizes @return list<string> */
    public static function problems(object $wheel, array $prizes): array
    {
        $problems = [];
        if ($wheel->settings->title === '' || $wheel->settings->button === '') {
            $problems[] = 'escreva o título e o texto do botão.';
        }
        if (Site::href($wheel->settings->go_link) === null) {
            $problems[] = 'confira o endereço do botão depois do giro. Comece com / para páginas da loja.';
        }
        foreach ($prizes as $n => $prize) {
            $which = $wheel->mode === 'same' ? 'o cupom' : 'a fatia ' . ($n + 1);
            if ($prize->label === '') {
                $problems[] = "escreva o texto d{$which}.";
            }
            if ($prize->kind === 'percent' && ((float)$prize->value <= 0 || (float)$prize->value > 100)) {
                $problems[] = "informe o desconto d{$which}, até 100%.";
            }
            if ($prize->kind === 'fixed' && (float)$prize->value <= 0) {
                $problems[] = "informe o valor d{$which}.";
            }
            if ($prize->kind === 'gift' && !$prize->variant_id) {
                $problems[] = "escolha o produto d{$which}.";
            }
            if ((int)$prize->chance < 1) {
                $problems[] = "dê uma chance maior que zero para {$which}. Mostrar um desconto que nunca sai engana o cliente.";
            }
        }
        if ($wheel->mode === 'same') {
            if (!$prizes || in_array($prizes[0]->kind, ['none', 'gift'], true)) {
                $problems[] = 'escolha um desconto ou frete grátis. O cupom precisa valer para todos, sem depender de estoque.';
            }
            return $problems;
        }
        if (count($prizes) < 2) {
            $problems[] = 'monte pelo menos duas fatias.';
        }
        if (!array_filter($prizes, static fn(object $p): bool => $p->kind !== 'none')) {
            $problems[] = 'inclua pelo menos um cupom.';
        }
        $sum = array_sum(array_map(static fn(object $p): int => (int)$p->chance, $prizes));
        if ($sum !== 10000) {
            $problems[] = 'as chances somam ' . self::chance($sum) . '. Precisam somar 100%.';
        }
        if (!self::cleared($wheel)) {
            $problems[] = 'confirme em Regras que um advogado já conferiu a roleta. O valor do cupom sai ao acaso, e esse ponto precisa ser visto antes.';
        }
        return $problems;
    }

    /** O que o lojista precisa saber sobre o custo, sem impedir nada. @param list<object> $prizes @return list<string> */
    public static function warnings(object $wheel, array $prizes): array
    {
        $said = [];
        $percent = array_filter($prizes, static fn(object $p): bool => $p->kind === 'percent');
        $highest = $percent ? max(array_map(static fn(object $p): float => (float)$p->value, $percent)) : 0.0;
        foreach ($prizes as $prize) {
            $name = '"' . $prize->label . '"';
            if ($prize->kind === 'percent' && (float)$prize->value >= self::HIGH) {
                $said[] = "{$name} é um desconto alto." . ($prize->quantity === null && $wheel->mode === 'draw' ? ' Defina uma quantidade para limitar o custo.' : '');
            }
            if ($prize->kind === 'fixed' && Money::cents($prize->min_subtotal) < 2 * Money::cents($prize->value)) {
                $said[] = "{$name} pode cobrir metade da compra ou mais. Peça uma compra mínima maior.";
            }
            if ($prize->kind === 'gift' && $prize->variant_id && WheelSpin::giftsLeft((int)$prize->variant_id) < 1) {
                $said[] = "{$name} está sem estoque livre e não vai sair.";
            }
        }
        if ($wheel->mode === 'draw' && array_filter($prizes, static fn(object $p): bool => in_array($p->kind, ['gift', 'none'], true))) {
            $said[] = 'Com brinde ou fatia sem desconto, a roleta fica mais parecida com um sorteio de prêmios, que pode exigir autorização do Ministério da Fazenda. Só com cupons, todo mundo ganha.';
        }
        if ($wheel->mode === 'draw' && !$wheel->settings->checked && $wheel->settings->permit === '' && self::demo()) {
            $said[] = 'Nesta instalação de demonstração, a roleta liga sem a confirmação do advogado. Numa loja publicada, ela pede.';
        }
        $look = self::look($wheel);
        if (Site::contrast($look['back'], $look['ink']) < 4.5) {
            $said[] = 'O texto está difícil de ler sobre esse fundo. Escolha cores mais diferentes.';
        }
        if (Site::contrast($look['button'], $look['button_ink']) < 4.5) {
            $said[] = 'O texto do botão está difícil de ler. Escolha cores mais diferentes.';
        }
        $others = array_filter(self::otherDiscounts());
        if ($highest > 0 && $others) {
            $rest = array_reduce($others, static fn(float $left, float $p): float => $left * (1 - $p / 100), 1 - $highest / 100);
            $names = [];
            foreach ($others as $name => $value) {
                $names[] = "{$name} de até " . Promotions::percentLabel($value);
            }
            $said[] = 'O cupom soma com o que está ligado na loja: ' . implode(', ', $names) . '. Uma compra com ' . Promotions::percentLabel($highest) . ' pode sair com até ' . Promotions::percentLabel(round((1 - $rest) * 100, 1)) . ' de desconto.';
        }
        if ($wheel->popup && Db::value('SELECT 1 FROM shop_wheels WHERE id<>:id AND active=1 AND popup=1 LIMIT 1', ['id' => $wheel->id])) {
            $said[] = 'Outra roleta também aparece como pop-up. A loja mostra só a mais nova.';
        }
        return $said;
    }

    /** @return array<string,float> maior porcentagem de cada desconto que entra junto com um cupom */
    private static function otherDiscounts(): array
    {
        $now = '(starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>NOW())';
        return [
            'promoção com data' => (float)Db::value("SELECT MAX(percent) FROM shop_campaigns WHERE active=1 AND {$now}"),
            'kit ou desconto progressivo' => max((float)Db::value("SELECT MAX(percent) FROM shop_discount_tiers WHERE active=1 AND {$now}"), (float)Db::value('SELECT MAX(percent) FROM shop_bundles WHERE active=1')),
            'Pix' => Pricing::pixPercent(),
        ];
    }

    /** O que a loja deixou fora das promoções e, por isso, não ganha o desconto do cupom. @return array{names:list<string>,products:bool} */
    public static function out(): array
    {
        return [
            'names' => array_column(Db::all('SELECT name FROM shop_categories WHERE no_promo=1 AND active=1 ORDER BY position, name'), 'name'),
            'products' => (bool)Db::value("SELECT 1 FROM shop_products WHERE no_promo=1 AND status IN ('active','set') LIMIT 1"),
        ];
    }

    /** Regras mostradas ao cliente, montadas com o que está valendo agora. @param list<object> $odds saída de WheelSpin::odds() @return list<string> */
    public static function rules(object $wheel, array $odds): array
    {
        $day = static fn(string $date): string => date('d/m/Y \à\s H:i', strtotime($date));
        $draw = $wheel->mode === 'draw';
        $rules = [
            ($wheel->settings->repeat ? self::REPEATS[$wheel->settings->repeat] : 'Uma vez') . ' por pessoa. O mesmo e-mail e o mesmo CPF não valem duas vezes.',
            'O cupom só vale na compra feita com o e-mail informado aqui. Não vira dinheiro, e cada compra aceita um cupom.',
        ];
        ['names' => $names, 'products' => $products] = self::out();
        if ($names || $products) {
            $rules[] = 'O desconto não vale para ' . ($names ? 'produtos de ' . implode(', ', $names) : '') . ($names && $products ? ' nem para ' : '') . ($products ? 'produtos marcados pela loja como fora das promoções' : '') . '.';
        }
        if ($wheel->starts_at || $wheel->ends_at) {
            $rules[] = 'Vale' . ($wheel->starts_at ? ' de ' . $day($wheel->starts_at) : '') . ($wheel->ends_at ? ' até ' . $day($wheel->ends_at) : '') . '.';
        }
        if ($draw) {
            $rules[] = (in_array('none', array_column($odds, 'kind'), true) ? '' : 'Todo giro dá um cupom. ') . 'O desconto varia e sai ao acaso, com as chances abaixo. Cupom que acaba sai da roleta.';
        }
        if ($wheel->settings->permit !== '') {
            $rules[] = "Autorização do Ministério da Fazenda: {$wheel->settings->permit}.";
        }
        return $wheel->settings->rules === '' ? $rules : [...$rules, $wheel->settings->rules];
    }

    /** O que o cupom dá, com prazo e compra mínima. */
    public static function terms(object $prize): string
    {
        if ($prize->kind === 'none') {
            return 'Sem desconto.';
        }
        $what = match ($prize->kind) {
            'percent' => Promotions::percentLabel($prize->value) . ' de desconto nos produtos', 'fixed' => Money::format(Money::cents($prize->value)) . ' de desconto nos produtos',
            'free_shipping' => 'Frete grátis na entrega mais barata', default => 'Brinde: ' . ($prize->gift ?? 'produto da loja') . ', enviado junto com uma compra e enquanto houver estoque',
        };
        $minimum = Money::cents($prize->min_subtotal);
        return $what . ($minimum ? ', em compras a partir de ' . Money::format($minimum) : '') . '. Vale por ' . ((int)$prize->days === 1 ? '1 dia' : "{$prize->days} dias") . '.';
    }

    public static function chance(int $hundredths): string
    {
        return Promotions::percentLabel($hundredths / 100);
    }

    /** @return object spins, people, won, used, sales */
    public static function results(int $wheelId): object
    {
        return Db::one(
            "SELECT (SELECT COUNT(*) FROM shop_wheel_spins WHERE wheel_id=:w) spins, (SELECT COUNT(*) FROM shop_wheel_spins WHERE wheel_id=:w AND coupon_code IS NOT NULL) won,
                    COUNT(o.id) used, COALESCE(SUM(o.total),0) sales FROM shop_coupons k JOIN shop_orders o ON o.coupon_code=k.code AND o.status IN ('paid','processing','shipped','delivered') WHERE k.wheel_id=:w",
            ['w' => $wheelId]
        );
    }

    private static function encode(array $settings): string
    {
        return json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
