<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** O giro: chances de agora, sorteio no servidor, cupom do prêmio e as travas contra repetição. */
final class WheelSpin
{
    /** Sem 0, O, 1, I e L, que se confundem ao digitar. */
    private const LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    /** Onde o texto da fatia começa, contado do centro. A roleta tem raio 200 e a ponta do ponteiro chega a 172. */
    public const TEXT = 162;
    /** Muita gente divide o mesmo endereço no celular, então o limite por conexão é folgado. */
    private const PER_CONNECTION = 20;

    /**
     * Fatias que podem sair agora, com a chance real de cada uma. É daqui que saem o desenho, as regras e o sorteio.
     *
     * Prêmio esgotado deixa a roleta, e a chance dele passa para "sem prêmio". Se não houver essa fatia, ela se divide
     * entre os que sobraram. Sem nenhum prêmio, a lista volta vazia: não se oferece um giro que só pode perder.
     *
     * @param ?list<object> $prizes fatias ainda não gravadas, na prévia do painel
     * @return list<object>
     */
    public static function odds(object $wheel, ?array $prizes = null): array
    {
        $open = array_values(array_filter($prizes ?? Wheels::prizes((int)$wheel->id), static fn(object $p): bool => (int)$p->chance > 0 && match ($p->kind) {
            'none' => true, 'gift' => $p->variant_id && self::giftsLeft((int)$p->variant_id) > 0, default => true,
        } && ($p->quantity === null || (int)$p->won < (int)$p->quantity)));
        if (!array_filter($open, static fn(object $p): bool => $p->kind !== 'none')) {
            return [];
        }
        $blank = array_values(array_filter($open, static fn(object $p): bool => $p->kind === 'none')) ?: $open;
        $base = array_sum(array_map(static fn(object $p): int => (int)$p->chance, $blank));
        $spare = $left = max(0, 10000 - array_sum(array_map(static fn(object $p): int => (int)$p->chance, $open)));
        foreach ($blank as $n => $prize) {
            $share = $n === count($blank) - 1 ? $left : intdiv($spare * (int)$prize->chance, $base);
            $prize->chance = (int)$prize->chance + $share;
            $left -= $share;
        }
        return $open;
    }

    /** Estoque livre do brinde, já sem os que foram ganhos e ainda podem ser usados. */
    public static function giftsLeft(int $variantId): int
    {
        return (int)Db::value(
            "SELECT CAST(v.stock AS SIGNED)-v.reserved-(SELECT COUNT(*) FROM shop_coupons k WHERE k.gift_variant_id=v.id AND k.active=1 AND k.used=0 AND k.ends_at>NOW()) FROM shop_variants v WHERE v.id=:v AND v.active=1",
            ['v' => $variantId]
        );
    }

    /** @return array{prize:int,wins:bool,label:string,text:string,code:string,until:string} */
    public static function play(int $wheelId, mixed $typedEmail, string $name, bool $marketing): array
    {
        $email = Contacts::email($typedEmail);
        if (RateLimit::exceeded("roleta-{$wheelId}", self::PER_CONNECTION, 86400) || RateLimit::exceeded('roleta-email', 6, 3600, $email)) {
            throw new ShopException('Muitas tentativas a partir desta conexão. Tente de novo amanhã.');
        }
        $token = bin2hex(random_bytes(32));
        $result = Db::transaction(static function () use ($wheelId, $email, $name, $marketing, $token): array {
            // A trava na roleta deixa um giro por vez: a última unidade de um prêmio sai uma vez só.
            $wheel = Wheels::find($wheelId, true);
            if (!$wheel || $wheel->state !== 'running') {
                throw new ShopException('Esta promoção não está no ar.');
            }
            $person = self::person($email);
            if (self::mine($wheelId) || self::played($wheel, $email)) {
                throw new ShopException($wheel->settings->repeat ? 'Você já participou. ' . Wheels::REPEATS[$wheel->settings->repeat] . ' por pessoa.' : 'Você já participou. É uma vez por pessoa.');
            }
            $odds = self::odds($wheel) ?: throw new ShopException('Os cupons acabaram. Obrigado pelo interesse!');
            $prize = self::draw($odds);
            $code = $prize->kind === 'none' ? null : self::coupon($wheel, $prize, $email);
            Db::run('UPDATE shop_wheel_prizes SET won=won+1 WHERE id=:id', ['id' => $prize->id]);
            Db::insert('shop_wheel_spins', ['wheel_id' => $wheelId, 'prize_id' => $prize->id, 'label' => $prize->label, 'kind' => $prize->kind, 'email' => $email, 'person_hash' => $person, 'token_hash' => hash('sha256', $token), 'coupon_code' => $code]);
            Contacts::join($email, $name, 'wheel', $wheel->name, $marketing ? Contacts::notice() : null);
            return self::answer($wheel, $prize, $code);
        });
        $_COOKIE["roleta_{$wheelId}"] = $token;
        if (!headers_sent()) {
            setcookie("roleta_{$wheelId}", $token, ['expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => str_starts_with(url(), 'https://')]);
        }
        return $result;
    }

    /** @param list<object> $odds */
    private static function draw(array $odds): object
    {
        $point = random_int(1, array_sum(array_map(static fn(object $p): int => (int)$p->chance, $odds)));
        foreach ($odds as $prize) {
            if (($point -= (int)$prize->chance) <= 0) {
                return $prize;
            }
        }
        return end($odds);
    }

    private static function coupon(object $wheel, object $prize, string $email): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= ($i === 4 ? '-' : '') . self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
        } while (Db::value('SELECT 1 FROM shop_coupons WHERE code=:c', ['c' => $code]));
        Db::insert('shop_coupons', [
            'code' => $code, 'type' => $prize->kind, 'value' => $prize->value, 'min_subtotal' => $prize->min_subtotal, 'ends_at' => date('Y-m-d 23:59:59', strtotime("+{$prize->days} days")),
            'max_uses' => 1, 'max_per_customer' => 1, 'email' => $email, 'wheel_id' => $wheel->id, 'gift_variant_id' => $prize->kind === 'gift' ? $prize->variant_id : null,
        ]);
        return $code;
    }

    private static function answer(object $wheel, object $prize, ?string $code): array
    {
        return [
            'prize' => (int)$prize->id, 'wins' => $code !== null, 'label' => $code !== null ? $prize->label : $wheel->settings->lose, 'text' => $code !== null ? Wheels::terms($prize) : '', 'code' => (string)$code,
            'until' => $code !== null ? date('d/m/Y', strtotime("+{$prize->days} days")) : '',
        ];
    }

    /** O giro que este navegador já fez, dentro do prazo de repetição. */
    public static function mine(int $wheelId): ?object
    {
        $token = $_COOKIE["roleta_{$wheelId}"] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token) || !($wheel = Wheels::find($wheelId))) {
            return null;
        }
        return Db::one('SELECT * FROM shop_wheel_spins WHERE wheel_id=:w AND token_hash=:t' . self::window($wheel), ['w' => $wheelId, 't' => hash('sha256', $token)]);
    }

    /** Se este e-mail já participou dentro do prazo. Serve para não mostrar de novo a quem entrou na conta em outro aparelho. */
    public static function played(object $wheel, ?string $email): bool
    {
        return $email && str_contains($email, '@') && Db::value('SELECT 1 FROM shop_wheel_spins WHERE wheel_id=:w AND person_hash=:p' . self::window($wheel) . ' LIMIT 1', ['w' => $wheel->id, 'p' => self::person(mb_strtolower(trim($email)))]);
    }

    /** Cupom ganho neste navegador que ainda dá para usar, para o carrinho lembrar. */
    public static function waiting(): ?object
    {
        foreach (preg_filter('/^roleta_(\d{1,9})$/', '$1', array_map('strval', array_keys($_COOKIE))) as $wheelId) {
            $spin = self::mine((int)$wheelId);
            $coupon = $spin?->coupon_code ? Db::one('SELECT * FROM shop_coupons WHERE code=:c AND active=1 AND used=0 AND ends_at>NOW()', ['c' => $spin->coupon_code]) : null;
            if ($coupon) {
                $coupon->label = $spin->label;
                return $coupon;
            }
        }
        return null;
    }

    /** No fechamento do pedido, o cupom precisa ser do mesmo e-mail, e cada CPF usa um prêmio por prazo. */
    public static function claim(object $coupon, string $email, ?string $document): void
    {
        if (mb_strtolower(trim($email)) !== $coupon->email) {
            throw new ShopException('Este cupom só vale para o e-mail que ganhou o desconto. Use o mesmo e-mail na compra.');
        }
        // Dois pedidos ao mesmo tempo com o mesmo CPF esperam um pelo outro.
        $wheel = Wheels::find((int)$coupon->wheel_id, true);
        if ($wheel && $document && Db::value(
            "SELECT 1 FROM shop_orders o JOIN shop_coupons k ON k.code=o.coupon_code WHERE k.wheel_id=:w AND o.customer_document=:d AND o.status NOT IN ('cancelled','refunded')" . self::window($wheel, 'o.') . ' LIMIT 1',
            ['w' => $wheel->id, 'd' => $document]
        )) {
            throw new ShopException('Este CPF já usou um cupom desta promoção.');
        }
    }

    private static function window(object $wheel, string $table = ''): string
    {
        return $wheel->settings->repeat ? " AND {$table}created_at>DATE_SUB(NOW(), INTERVAL " . (int)$wheel->settings->repeat . ' DAY)' : '';
    }

    /** A mesma caixa de entrada conta uma vez: nome+algo@ e, no Gmail, os pontos não criam outra pessoa. */
    private static function person(string $email): string
    {
        return hash_hmac('sha256', self::mailbox($email), (string)getenv('APP_KEY'));
    }

    public static function mailbox(string $email): string
    {
        [$user, $domain] = explode('@', $email, 2) + ['', ''];
        $user = strstr($user, '+', true) ?: $user;
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            [$user, $domain] = [str_replace('.', '', $user), 'gmail.com'];
        }
        return "{$user}@{$domain}";
    }

    /**
     * Desenho da roleta. Fatias do mesmo tamanho: a chance de cada uma está escrita nas regras, ao lado.
     *
     * @param list<object> $odds
     * @return list<array{id:int,path:string,color:string,ink:string,angle:float,lines:list<string>,size:float}>
     */
    public static function slices(array $odds): array
    {
        $step = 360 / max(1, count($odds));
        $point = static fn(float $angle): string => round(200 + 192 * sin(deg2rad($angle)), 2) . ' ' . round(200 - 192 * cos(deg2rad($angle)), 2);
        return array_map(static function (object $prize, int $n) use ($step, $point): array {
            $lines = explode("\n", wordwrap($prize->label, 14, "\n"));
            $longest = max(array_map('mb_strlen', $lines));
            // O texto começa depois da ponta do ponteiro e diminui até caber no comprimento e na largura da fatia, que é menor perto do centro.
            $size = min(17, 112 / ($longest * .56));
            $room = static fn(float $size): float => 2 * (self::TEXT - $longest * .56 * $size) * tan(deg2rad(min(80, $step / 2)));
            while ($size > 8 && count($lines) * $size * 1.12 > $room($size)) {
                $size -= .5;
            }
            [$r, $g, $b] = sscanf($prize->color, '#%2x%2x%2x');
            return [
                'id' => (int)$prize->id, 'color' => $prize->color, 'ink' => $r * .299 + $g * .587 + $b * .114 > 150 ? '#14161a' : '#ffffff', 'angle' => $step * ($n + .5), 'lines' => $lines, 'size' => round($size, 1),
                'path' => $step >= 360 ? 'M200 8a192 192 0 1 1 0 384a192 192 0 1 1 0-384z' : 'M200 200L' . $point($step * $n) . 'A192 192 0 ' . ($step > 180 ? 1 : 0) . ' 1 ' . $point($step * ($n + 1)) . 'z',
            ];
        }, $odds, array_keys($odds));
    }
}
