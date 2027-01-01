<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Services\Shop\Mail\Senders;

/**
 * Quem deixou o e-mail na loja: cadastro de novidades, roleta e páginas de captação.
 *
 * Estar na lista não autoriza campanha. Só "marketing" autoriza, e cada autorização ou saída fica
 * registrada com o texto que a pessoa leu.
 */
final class Contacts
{
    public const ORIGINS = ['newsletter' => 'Cadastro de novidades', 'wheel' => 'Roleta ou cupom', 'page' => 'Página de captação', 'import' => 'Outra plataforma'];
    public const SITUATIONS = ['autorizou' => 'Pode receber campanha', 'sem' => 'Não autorizou', 'saiu' => 'Pediu para sair'];
    public const PRIZES = ['ganhou' => 'Ganhou cupom', 'usou' => 'Usou o cupom', 'nada' => 'Sem cupom'];

    /** O texto da caixa de aceite. É o mesmo que fica no registro. */
    public static function notice(): string
    {
        return 'Quero receber ofertas e novidades de ' . CONF_SITE_NAME . ' por e-mail. Posso sair quando quiser.';
    }

    public static function email(mixed $typed): string
    {
        $email = is_string($typed) ? mb_strtolower(trim($typed)) : '';
        if (!is_email($email) || strlen($email) > 190) {
            throw new ShopException('Confira o e-mail digitado.');
        }
        return $email;
    }

    /** @param ?string $notice texto aceito, ou null quando a pessoa não autorizou campanha. Não autorizar agora não desfaz uma autorização antiga. */
    public static function join(string $email, string $name, string $origin, string $label, ?string $notice): int
    {
        return Db::transaction(static function () use ($email, $name, $origin, $label, $notice): int {
            Db::run(
                'INSERT INTO shop_subscribers (email, name, origin, origin_label) VALUES (:e, :n, :o, :l) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id), name=IF(name=\'\', VALUES(name), name)',
                ['e' => $email, 'n' => $name, 'o' => $origin, 'l' => mb_substr($label, 0, 120)]
            );
            $contact = Db::one('SELECT id, marketing FROM shop_subscribers WHERE email=:e', ['e' => $email]);
            if ($notice !== null && !$contact->marketing) {
                Db::run('UPDATE shop_subscribers SET marketing=1, consent_at=NOW(), left_at=NULL, confirm_due=IF(confirmed_at IS NULL, :d, 0) WHERE id=:id', ['d' => (int)Senders::current()->real(), 'id' => $contact->id]);
                self::log((int)$contact->id, true, $origin, $label, $notice);
            }
            return (int)$contact->id;
        });
    }

    /**
     * Traz da loja anterior quem já tinha autorizado. Quem já está aqui não muda, porque pode ter saído da lista.
     * Nenhum e-mail sai por causa disso: a confirmação é pedida em Campanhas, quando alguém quiser.
     *
     * @return array{0:int,1:bool} contato e se é novo
     */
    public static function bring(string $email, string $name, string $label, string $notice): array
    {
        return Db::transaction(static function () use ($email, $name, $label, $notice): array {
            $email = self::email($email);
            if ($id = Db::value('SELECT id FROM shop_subscribers WHERE email=:e', ['e' => $email])) {
                return [(int)$id, false];
            }
            $id = Db::insert('shop_subscribers', ['email' => $email, 'name' => $name, 'origin' => 'import', 'origin_label' => mb_substr($label, 0, 120), 'marketing' => 1, 'consent_at' => date('Y-m-d H:i:s')]);
            self::log($id, true, 'import', $label, $notice);
            return [$id, true];
        });
    }

    public static function leave(int $id, string $label): void
    {
        Db::transaction(static function () use ($id, $label): void {
            if (Db::run('UPDATE shop_subscribers SET marketing=0, left_at=NOW() WHERE id=:id AND marketing=1', ['id' => $id])->rowCount()) {
                self::log($id, false, 'exit', $label, '');
            }
        });
    }

    private static function log(int $id, bool $granted, string $origin, string $label, string $notice): void
    {
        Db::insert('shop_contact_consents', ['contact_id' => $id, 'granted' => (int)$granted, 'origin' => $origin, 'origin_label' => mb_substr($label, 0, 120), 'notice' => mb_substr($notice, 0, 400)]);
    }

    /** Apaga a pessoa a pedido dela. Fica só um código que não mostra o e-mail, para ela não participar de novo da mesma roleta. */
    public static function erase(int $id): void
    {
        Db::transaction(static function () use ($id): void {
            $email = Db::value('SELECT email FROM shop_subscribers WHERE id=:id', ['id' => $id]);
            if ($email === null) {
                return;
            }
            Db::run('UPDATE shop_coupons SET active=0, email=\'\' WHERE email=:e', ['e' => $email]);
            Db::run('UPDATE shop_wheel_spins SET email=NULL WHERE email=:e', ['e' => $email]);
            Db::run('DELETE FROM shop_subscribers WHERE id=:id', ['id' => $id]);
        });
    }

    /** Link de saída que vai em toda campanha. Traz só o número do contato, assinado. */
    public static function exitToken(object $contact): string
    {
        return $contact->id . '-' . hash_hmac('sha256', "contato|{$contact->id}|{$contact->email}", (string)getenv('APP_KEY'));
    }

    public static function byToken(string $token): ?object
    {
        $contact = preg_match('/^(\d{1,10})-[a-f0-9]{64}$/', $token, $part) ? Db::one('SELECT * FROM shop_subscribers WHERE id=:id', ['id' => (int)$part[1]]) : null;
        return $contact && hash_equals(self::exitToken($contact), $token) ? $contact : null;
    }

    /** Prova que o e-mail é da pessoa. É outro código, para o link de saída não servir de confirmação. */
    public static function confirmToken(object $contact): string
    {
        return $contact->id . '-' . hash_hmac('sha256', "confirma|{$contact->id}|{$contact->email}", (string)getenv('APP_KEY'));
    }

    public static function confirm(string $token, bool $save): bool
    {
        $contact = preg_match('/^(\d{1,10})-[a-f0-9]{64}$/', $token, $part) ? Db::one('SELECT * FROM shop_subscribers WHERE id=:id AND marketing=1', ['id' => (int)$part[1]]) : null;
        if (!$contact || !hash_equals(self::confirmToken($contact), $token)) {
            return false;
        }
        if ($save) {
            Db::run('UPDATE shop_subscribers SET confirmed_at=COALESCE(confirmed_at, NOW()), confirm_due=0 WHERE id=:id', ['id' => $contact->id]);
        }
        return true;
    }

    /** Põe na fila o pedido de confirmação de quem nunca recebeu um. */
    public static function askAll(): int
    {
        if (!Senders::current()->real()) {
            throw new ShopException('O envio está simulado. O pedido de confirmação só sai com um provedor de e-mail ligado.');
        }
        return Db::run('UPDATE shop_subscribers SET confirm_due=1 WHERE marketing=1 AND confirmed_at IS NULL AND confirm_sent_at IS NULL AND blocked_at IS NULL AND confirm_due=0')->rowCount();
    }

    /** O endereço devolveu ou a pessoa reclamou: não recebe mais campanha. O provedor escolhido avisa por aqui. */
    public static function block(int $id, string $reason): void
    {
        Db::run('UPDATE shop_subscribers SET blocked_at=NOW(), blocked_reason=:r WHERE id=:id AND blocked_at IS NULL', ['r' => $reason, 'id' => $id]);
    }

    /** @return array{q:string,origem:string,situacao:string,premio:string} */
    public static function clean(array $input): array
    {
        $pick = static fn(string $key, array $known): string => is_string($input[$key] ?? null) && isset($known[$input[$key]]) ? $input[$key] : '';
        return ['q' => Site::text($input['q'] ?? '', 100), 'origem' => $pick('origem', self::ORIGINS), 'situacao' => $pick('situacao', self::SITUATIONS), 'premio' => $pick('premio', self::PRIZES)];
    }

    public static function totals(array $filters): object
    {
        [$from, $params] = self::query($filters);
        return Db::one("SELECT COUNT(*) contacts, COALESCE(SUM(c.marketing),0) allowed FROM {$from}", $params);
    }

    /** @return list<object> */
    public static function rows(array $filters, int $limit, int $offset): array
    {
        [$from, $params] = self::query($filters);
        return Db::all("SELECT c.*, s.label prize, s.kind prize_kind, s.coupon_code, s.created_at spun_at, k.used coupon_used, k.ends_at coupon_ends FROM {$from} ORDER BY c.id DESC LIMIT {$limit} OFFSET {$offset}", $params);
    }

    /** @return \Generator<list<mixed>> */
    public static function export(array $filters): \Generator
    {
        $day = static fn(?string $date): string => $date ? date('d/m/Y H:i', strtotime($date)) : '';
        yield ['E-mail', 'Nome', 'Origem', 'Onde', 'Cadastro', 'Pode receber campanha', 'Autorizou em', 'Saiu em', 'Desconto', 'Cupom', 'Usou o cupom'];
        for ($offset = 0; $rows = self::rows($filters, 500, $offset); $offset += 500) {
            foreach ($rows as $c) {
                yield [$c->email, $c->name, self::ORIGINS[$c->origin] ?? $c->origin, $c->origin_label, $day($c->created_at), $c->marketing ? 'Sim' : 'Não', $c->marketing ? $day($c->consent_at) : '', $day($c->left_at),
                    (string)$c->prize, (string)$c->coupon_code, $c->coupon_code ? ($c->coupon_used ? 'Sim' : 'Não') : ''];
            }
        }
    }

    /** @return array{0:string,1:array<string,string>} */
    private static function query(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if ($filters['q'] !== '') {
            $where[] = '(c.email LIKE :q OR c.name LIKE :q)';
            $params['q'] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        if ($filters['origem'] !== '') {
            $where[] = 'c.origin=:o';
            $params['o'] = $filters['origem'];
        }
        $where[] = match ($filters['situacao']) {
            'autorizou' => 'c.marketing=1', 'saiu' => 'c.marketing=0 AND c.left_at IS NOT NULL', 'sem' => 'c.marketing=0 AND c.left_at IS NULL', default => '1=1',
        };
        $where[] = match ($filters['premio']) {
            'ganhou' => 's.coupon_code IS NOT NULL', 'usou' => 'k.used>0', 'nada' => 's.coupon_code IS NULL', default => '1=1',
        };
        // O último giro da pessoa, em qualquer roleta.
        return ['shop_subscribers c LEFT JOIN shop_wheel_spins s ON s.id=(SELECT MAX(x.id) FROM shop_wheel_spins x WHERE x.email=c.email) LEFT JOIN shop_coupons k ON k.code=s.coupon_code WHERE ' . implode(' AND ', $where), $params];
    }
}
