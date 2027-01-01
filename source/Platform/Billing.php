<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Mensalidades. Roda dentro de "moveshop.php atender": fala com o Mercado Pago, anota os pagamentos, avisa quem atrasou,
 * fecha a loja depois da tolerância e a reabre quando o pagamento entra.
 *
 * O aviso do Mercado Pago só diz que algo mudou. O que vale é a consulta feita daqui, com a conta da Moves.
 */
final class Billing
{
    private const TRIES = 8;

    private static int $swept = 0;

    public static function serve(PDO $pdo, Provisioner $shops): bool
    {
        if (time() - self::$swept >= 60) {
            self::$swept = time();
            self::reopen($pdo, $shops);
            self::late($pdo, $shops);
        }
        $token = $pdo->query("SELECT value FROM platform_secrets WHERE name='mp_token'")->fetchColumn();
        if (!$token) {
            return false;
        }
        $bank = new MercadoPago(Vault::open($token));
        return self::subscriptions($pdo, $bank, $shops) || self::notices($pdo, $bank, $shops) || self::check($pdo, $bank, $shops);
    }

    /** Endereço em que o lojista cuida da mensalidade. Vale por alguns dias e só para a loja dele. */
    public static function link(string $slug, int $days): string
    {
        $until = time() + $days * 86400;
        return Env::get('PLATFORM_SCHEME', 'https') . '://' . Central::signupHost() . "/assinatura/{$slug}.{$until}." . self::sign($slug, $until);
    }

    public static function opens(string $token): ?string
    {
        return preg_match('/^([a-z0-9-]{3,40})\.(\d{10})\.([0-9a-f]{64})$/D', $token, $match) && (int)$match[2] >= time() && hash_equals(self::sign($match[1], (int)$match[2]), $match[3]) ? $match[1] : null;
    }

    private static function sign(string $slug, int $until): string
    {
        return hash_hmac('sha256', "assinatura|{$slug}|{$until}", Env::get('PLATFORM_KEY'));
    }

    /** Leva ao Mercado Pago o que o lojista pediu na tela: assinar, trocar de plano ou cancelar. */
    private static function subscriptions(PDO $pdo, MercadoPago $bank, Provisioner $shops): bool
    {
        $row = $pdo->query("SELECT s.*, t.slug, t.name shop, p.name plan, n.name next_plan, COALESCE(s.next_price, n.price) next_price, COALESCE(s.next_extra_space, s.extra_space) next_extra_space, COALESCE(s.next_extra_price, s.extra_price) next_extra_price FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id JOIN plans p ON p.id=s.plan_id LEFT JOIN plans n ON n.id=s.next_plan_id, platform_settings g"
            . " WHERE (s.status IN ('changing','cancelling') OR (s.status='new' AND g.billing_on=1)) AND (s.next_at IS NULL OR s.next_at<=NOW()) ORDER BY s.id LIMIT 1")->fetch();
        if (!$row) {
            return false;
        }
        $id = (int)$row->id;
        try {
            if ($row->status === 'new') {
                // Quem está em teste ou já pagou o mês só é cobrado no dia seguinte.
                $until = $pdo->query('SELECT GREATEST(COALESCE(trial_ends_on, CURDATE() - INTERVAL 1 DAY), COALESCE(paid_until, CURDATE() - INTERVAL 1 DAY), CURDATE() - INTERVAL 1 DAY) + INTERVAL 1 DAY FROM tenants WHERE id=' . (int)$row->tenant_id)->fetchColumn();
                $made = $bank->subscribe("sub-{$id}", self::reason($row->plan, $row->shop, (int)$row->extra_space), $row->payer_email, $row->price, $until > date('Y-m-d') ? $until : null, self::link($row->slug, 1));
                if (empty($made['id']) || !preg_match('~^https://[^\s"<>]+$~', (string)($made['init_point'] ?? ''))) {
                    throw new \RuntimeException('Mercado Pago criou a assinatura sem o endereço de pagamento.');
                }
                $pdo->prepare("UPDATE subscriptions SET status='pending', external_id=?, link=?, starts_on=?, tries=0, next_at=NULL, message=NULL, checked_at=NOW() WHERE id=? AND status='new'")->execute([$made['id'], $made['init_point'], $until, $id]);
            } elseif ($row->status === 'changing') {
                $bank->price($row->external_id, $row->next_price, self::reason($row->next_plan, $row->shop, (int)$row->next_extra_space));
                $pdo->prepare("UPDATE subscriptions SET status='active', plan_id=next_plan_id, next_plan_id=NULL, price=?, extra_space=?, extra_price=?, tries=0, next_at=NULL, message=NULL WHERE id=?")->execute([$row->next_price, $row->next_extra_space, $row->next_extra_price, $id]);
                $shops->actor = 'assinatura';
                $shops->plan($row->slug, (int)$row->next_plan_id);
                $shops->space($row->slug, (int)$row->next_extra_space);
                if ($row->next_plan_id !== $row->plan_id) {
                    $shops->note($row->slug, 'plan', $row->next_plan);
                }
                if ((int)$row->next_extra_space !== (int)$row->extra_space) {
                    $shops->note($row->slug, 'space', $row->next_extra_space ? Disk::space((int)$row->next_extra_space) : 'Sem espaço extra');
                }
            } else {
                if ($row->external_id && ($bank->subscription($row->external_id)['status'] ?? '') !== 'cancelled') {
                    $bank->cancel($row->external_id);
                }
                self::cancelled($pdo, $shops, $row);
            }
        } catch (\Throwable $exception) {
            fwrite(STDERR, "Assinatura {$id}: {$exception->getMessage()}\n");
            $over = $row->tries + 1 >= self::TRIES || ($exception instanceof MercadoPagoException && $exception->refused());
            // Cancelamento nunca é dado como encerrado sem o Mercado Pago confirmar: seguiria cobrando.
            $status = match (true) {
                !$over || $row->status === 'cancelling' => $row->status,
                $row->status === 'new' => 'failed',
                default => 'active',
            };
            $pdo->prepare("UPDATE subscriptions SET next_plan_id=IF(status='changing' AND ?='active', NULL, next_plan_id), status=?, message=?, tries=LEAST(tries+1, 20), next_at=DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id=?")->execute([$status, $status, mb_substr($exception->getMessage(), 0, 500), 2 ** min(8, $row->tries), $id]);
        }
        return true;
    }

    private static function notices(PDO $pdo, MercadoPago $bank, Provisioner $shops): bool
    {
        $notice = $pdo->query('SELECT * FROM billing_notices WHERE next_at IS NULL OR next_at<=NOW() ORDER BY id LIMIT 1')->fetch();
        if (!$notice) {
            return false;
        }
        try {
            $id = $notice->topic === 'subscription_authorized_payment' ? (string)($bank->charge($notice->external_id)['preapproval_id'] ?? '') : $notice->external_id;
            $row = self::find($pdo, 's.external_id=?', $id);
            if ($row) {
                self::sync($pdo, $bank, $shops, $row);
            }
            $done = true;
        } catch (\Throwable $exception) {
            fwrite(STDERR, "Aviso do Mercado Pago {$notice->id}: {$exception->getMessage()}\n");
            // Perder um aviso não perde o pagamento: toda assinatura é conferida de hora em hora.
            $done = $notice->tries + 1 >= self::TRIES || ($exception instanceof MercadoPagoException && $exception->refused());
        }
        $done ? $pdo->exec('DELETE FROM billing_notices WHERE id=' . (int)$notice->id)
            : $pdo->prepare('UPDATE billing_notices SET tries=tries+1, next_at=DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id=?')->execute([2 ** $notice->tries, $notice->id]);
        return true;
    }

    /** Confere uma assinatura que ninguém confere há uma hora. */
    private static function check(PDO $pdo, MercadoPago $bank, Provisioner $shops): bool
    {
        $row = self::find($pdo, "s.status IN ('pending','active') AND s.external_id IS NOT NULL AND (s.checked_at IS NULL OR s.checked_at<DATE_SUB(NOW(), INTERVAL ? HOUR)) ORDER BY s.checked_at LIMIT 1", '1');
        if (!$row) {
            return false;
        }
        $pdo->exec('UPDATE subscriptions SET checked_at=NOW() WHERE id=' . (int)$row->id);
        try {
            self::sync($pdo, $bank, $shops, $row);
        } catch (\Throwable $exception) {
            fwrite(STDERR, "Assinatura {$row->id}: {$exception->getMessage()}\n");
        }
        return true;
    }

    private static function find(PDO $pdo, string $where, string $value): ?object
    {
        $row = $pdo->prepare("SELECT s.*, t.slug, t.name shop, p.name plan FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id JOIN plans p ON p.id=s.plan_id WHERE {$where}");
        $row->execute([$value]);
        return $row->fetch() ?: null;
    }

    /** Traz do Mercado Pago a situação da assinatura e as cobranças dela. Pode repetir à vontade. */
    private static function sync(PDO $pdo, MercadoPago $bank, Provisioner $shops, object $row): void
    {
        $now = $bank->subscription($row->external_id);
        if (($now['external_reference'] ?? '') !== "sub-{$row->id}") {
            throw new \RuntimeException('A assinatura consultada não é desta loja.');
        }
        $pdo->exec('UPDATE subscriptions SET checked_at=NOW() WHERE id=' . (int)$row->id);
        $shops->actor = 'assinatura';
        if (($now['status'] ?? '') === 'authorized' && $row->status === 'pending') {
            $pdo->exec("UPDATE subscriptions SET status='active', link=NULL WHERE id=" . (int)$row->id . " AND status='pending'");
            $pdo->prepare('UPDATE tenants SET plan_id=?, extra_space=?, trial_ends_on=NULL, late_since=NULL, paid_until=GREATEST(COALESCE(paid_until, CURDATE()), CURDATE(), ? - INTERVAL 1 DAY) WHERE id=?')->execute([$row->plan_id, $row->extra_space, $row->starts_on, $row->tenant_id]);
            $shops->note($row->slug, 'subscribed', $row->plan);
            $first = $row->starts_on > date('Y-m-d') ? 'A primeira cobrança é em ' . self::day($row->starts_on) . '.' : 'A primeira cobrança sai hoje.';
            self::tell($pdo, $row, "Assinatura confirmada: {$row->shop}", ["Plano {$row->plan}" . ($row->extra_space ? ' com mais ' . Disk::space((int)$row->extra_space) . ' de espaço' : '') . ', R$ ' . number_format((float)$row->price, 2, ',', '.') . ' por mês, pelo Mercado Pago.', $first]);
        }
        foreach ($bank->charges($row->external_id) as $charge) {
            self::record($pdo, $shops, $row, $charge);
        }
        if (($now['status'] ?? '') === 'cancelled') {
            self::cancelled($pdo, $shops, $row);
        }
        self::reopen($pdo, $shops);
    }

    private static function record(PDO $pdo, Provisioner $shops, object $row, array $charge): void
    {
        $id = (string)($charge['id'] ?? '');
        $due = self::dueDay((string)($charge['debit_date'] ?? ''));
        if ($id === '' || ($charge['preapproval_id'] ?? '') !== $row->external_id || $due === null) {
            return;
        }
        $status = match ($charge['payment']['status'] ?? '') {
            'approved' => 'paid',
            'rejected' => 'refused',
            'refunded', 'charged_back' => 'refunded',
            default => 'pending',
        };
        $old = $pdo->prepare('SELECT status FROM invoices WHERE external_id=?');
        $old->execute([$id]);
        $before = $old->fetchColumn();
        if ($before === $status) {
            return;
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO invoices (tenant_id, subscription_id, external_id, amount, status, due_on, covers_until, actor) VALUES (?, ?, ?, ?, ?, ?, IF(?='paid', DATE_ADD(?, INTERVAL 1 MONTH), NULL), 'Mercado Pago') ON DUPLICATE KEY UPDATE status=VALUES(status), covers_until=VALUES(covers_until)")
                ->execute([$row->tenant_id, $row->id, $id, number_format((float)($charge['transaction_amount'] ?? 0), 2, '.', ''), $status, $due, $status, $due]);
            if ($status === 'paid') {
                $pdo->prepare('UPDATE tenants SET late_since=NULL, trial_ends_on=NULL, paid_until=GREATEST(COALESCE(paid_until, ?), DATE_ADD(?, INTERVAL 1 MONTH)) WHERE id=?')->execute([$due, $due, $row->tenant_id]);
            }
            if ($status !== 'pending') {
                $shops->note($row->slug, "invoice_{$status}", self::day($due));
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        if ($status === 'refused') {
            self::tell($pdo, $row, "O pagamento não passou: {$row->shop}", ['O cartão recusou a mensalidade de ' . self::day($due) . '.', 'O Mercado Pago pode tentar de novo sozinho. Para resolver agora, confira o cartão na sua conta do Mercado Pago ou assine de novo pela página da mensalidade.']);
        }
    }

    private static function cancelled(PDO $pdo, Provisioner $shops, object $row): void
    {
        $done = $pdo->prepare("UPDATE subscriptions SET status='cancelled', link=NULL, message=NULL WHERE id=? AND status<>'cancelled'");
        $done->execute([$row->id]);
        if (!$done->rowCount()) {
            return;
        }
        // Trocou de plano antes de confirmar o cartão: a assinatura nova entra no lugar.
        if ($row->next_plan_id) {
            $pdo->prepare('INSERT INTO subscriptions (tenant_id, plan_id, price, extra_space, extra_price, payer_email) SELECT ?, id, COALESCE(?, price), ?, ?, ? FROM plans WHERE id=?')->execute([$row->tenant_id, $row->next_price, (int)$row->next_extra_space, (float)$row->next_extra_price, $row->payer_email, $row->next_plan_id]);
            return;
        }
        // O endereço de pagamento some quando o cartão é confirmado: com ele ainda aqui, a assinatura nunca valeu.
        if ($row->starts_on && !$row->link) {
            $shops->actor = 'assinatura';
            $shops->note($row->slug, 'unsubscribed', $row->plan);
            self::tell($pdo, $row, "Assinatura cancelada: {$row->shop}", ['Não haverá novas cobranças. A loja continua no ar até o fim do período já pago.']);
        }
    }

    /** Primeiro avisa, espera a tolerância e só então fecha. Sem aviso enviado, ninguém é fechado. */
    private static function late(PDO $pdo, Provisioner $shops): void
    {
        $settings = $pdo->query('SELECT billing_on, grace_days FROM platform_settings')->fetch();
        if (!$settings->billing_on) {
            return;
        }
        $grace = (int)$settings->grace_days;
        foreach ($pdo->query("SELECT id tenant_id, slug, name shop, paid_until FROM tenants WHERE status='active' AND trial_ends_on IS NULL AND paid_until<CURDATE() AND late_since IS NULL LIMIT 50")->fetchAll() as $row) {
            $limit = self::day(date('Y-m-d', strtotime("+{$grace} days")));
            if (self::tell($pdo, $row, "Mensalidade em atraso: {$row->shop}", ['O período pago terminou em ' . self::day($row->paid_until) . '.', "Sem o pagamento, a loja sai do ar depois de {$limit}. Nada é apagado."])) {
                $pdo->exec('UPDATE tenants SET late_since=CURDATE() WHERE id=' . (int)$row->tenant_id . ' AND paid_until<CURDATE()');
                $shops->actor = 'cobrança';
                $shops->note($row->slug, 'late', self::day($row->paid_until));
            }
        }
        foreach ($pdo->query("SELECT id tenant_id, slug, name shop FROM tenants WHERE status='active' AND trial_ends_on IS NULL AND paid_until<CURDATE() AND late_since<DATE_SUB(CURDATE(), INTERVAL {$grace} DAY)")->fetchAll() as $row) {
            if ($shops->close($row->slug, 'late')) {
                self::tell($pdo, $row, "Loja fora do ar por atraso: {$row->shop}", ['A mensalidade não foi paga dentro do prazo. Nada foi apagado: assim que o pagamento entrar, a loja volta sozinha.']);
            }
        }
    }

    private static function reopen(PDO $pdo, Provisioner $shops): void
    {
        foreach ($pdo->query("SELECT slug FROM tenants WHERE status='suspended' AND closed_by IN ('trial','late') AND trial_ends_on IS NULL AND paid_until>=CURDATE()")->fetchAll() as $row) {
            $shops->actor = 'cobrança';
            $shops->status($row->slug, Tenant::ACTIVE);
        }
    }

    /** @param object $row com tenant_id e slug */
    public static function tell(PDO $pdo, object $row, string $subject, array $text): bool
    {
        $email = $pdo->prepare('SELECT owner_email FROM tenants WHERE id=?');
        $email->execute([$row->tenant_id]);
        return Mailer::attempt((string)$email->fetchColumn(), $subject, $text, 'Ver a mensalidade', self::link($row->slug, 30));
    }

    private static function reason(string $plan, string $shop, int $extra): string
    {
        return mb_substr("Moveshop {$plan}" . ($extra ? ' + ' . Disk::space($extra) : '') . ": {$shop}", 0, 120);
    }

    /** O dia da cobrança em São Paulo. O Mercado Pago manda a hora com o fuso dele, que perto da meia-noite cai em outro dia. */
    private static function dueDay(string $moment): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:T[\d:.]+(?:Z|[+-]\d{2}:?\d{2})?)?$/', $moment)) {
            return null;
        }
        $zone = new \DateTimeZone('America/Sao_Paulo');
        return (date_create_immutable($moment, $zone) ?: null)?->setTimezone($zone)->format('Y-m-d');
    }

    private static function day(string $date): string
    {
        return date('d/m/Y', strtotime($date));
    }
}
