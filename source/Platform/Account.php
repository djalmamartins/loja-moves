<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Support\MercadoPagoSignature;

/**
 * Onde o lojista cuida da mensalidade, no mesmo endereço do cadastro, e onde o Mercado Pago avisa das cobranças.
 *
 * Quem chega vem com um endereço assinado, tirado do painel da loja ou de um e-mail. A tela só anota o que foi pedido.
 */
final class Account extends Site
{
    protected function connect(): PDO
    {
        return Central::account();
    }

    protected function route(string $path, bool $post): void
    {
        if ($path === '/webhooks/mercadopago') {
            $post ? $this->notice() : http_response_code(405);
            return;
        }
        $settings = $this->rows('SELECT contact, billing_on, pack_space, pack_price FROM platform_settings')[0];
        $common = ['settings' => $settings, 'wide' => false];
        preg_match('~^/assinatura/([a-z0-9.-]+?)(/estado)?$~D', $path, $match);
        $slug = Billing::opens($match[1] ?? '');
        $shop = $slug ? $this->rows('SELECT t.id, t.slug, t.name, t.owner_email, t.status, t.plan_id, t.trial_ends_on, t.paid_until, t.late_since, t.closed_by, t.extra_space, t.gift_space, p.max_space FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id WHERE t.slug=?', [$slug])[0] ?? null : null;
        if (!$shop) {
            http_response_code(404);
            $this->screen('public', 'said', ['title' => 'Este link não vale mais', 'text' => 'Abra a mensalidade de novo pelo painel da loja ou pelo último e-mail.', 'back' => false] + $common);
            return;
        }
        $live = $this->rows("SELECT * FROM subscriptions WHERE tenant_id=? AND status NOT IN ('cancelled','failed')", [$shop->id])[0] ?? null;
        if (!empty($match[2])) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => self::mark($live)]);
            return;
        }
        $used = Disk::measure(Disk::folder($shop->slug))['used'];
        $error = null;
        if ($post) {
            try {
                Attempts::limit($this->pdo, "assinatura|{$shop->id}", 20, 60);
                $this->input('action') === 'cancel' ? $this->cancel($live) : $this->choose($shop, $live, $settings, $used);
                $this->go("/assinatura/{$match[1]}");
            } catch (PlatformException $exception) {
                http_response_code(422);
                $error = $exception->getMessage();
            }
        }
        $failed = $live ? null : ($this->rows("SELECT id FROM subscriptions WHERE tenant_id=? AND status='failed' AND id=(SELECT MAX(id) FROM subscriptions WHERE tenant_id=?)", [$shop->id, $shop->id])[0] ?? null);
        $this->screen('public', 'account', [
            'title' => 'Mensalidade', 'shop' => $shop, 'live' => $live, 'failed' => $failed, 'error' => $error, 'mark' => self::mark($live), 'used' => $used, 'extras' => Disk::extras($settings, $live),
            'plans' => $this->rows('SELECT id, name, price, description, max_products, max_team, max_space, active FROM plans WHERE active=1 OR id=? ORDER BY price, name', [(int)$shop->plan_id]),
            'invoices' => $this->rows('SELECT amount, status, due_on FROM invoices WHERE tenant_id=? ORDER BY due_on DESC, id DESC LIMIT 12', [$shop->id]),
        ] + $common);
    }

    private static function mark(?object $live): string
    {
        return $live ? "{$live->id}{$live->status}" : '';
    }

    private function choose(object $shop, ?object $live, object $settings, int $used): void
    {
        if (!$settings->billing_on) {
            throw new PlatformException('A contratação pela página ainda não está aberta.');
        }
        if ($shop->status === Tenant::SUSPENDED && $shop->closed_by === 'team') {
            throw new PlatformException('Esta loja foi suspensa pela equipe. Fale com a gente antes de contratar.');
        }
        $plan = $this->rows('SELECT id, name, price, max_space FROM plans WHERE id=? AND active=1', [(int)$this->input('plan')])[0] ?? throw new PlatformException('Escolha um plano.');
        $email = mb_strtolower(trim($this->input('email')));
        if (!$live && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PlatformException('Informe o e-mail da sua conta no Mercado Pago.');
        }
        // Num plano sem limite não há o que comprar. Sem o campo, fica o que já estava contratado.
        $extras = Disk::extras($settings, $live);
        $extra = $plan->max_space === null ? 0 : ($this->input('extra') === '' ? (int)($live->extra_space ?? 0) : (int)$this->input('extra'));
        $cost = $extras[$extra] ?? throw new PlatformException('Escolha o espaço de novo. O tamanho do pacote mudou.');
        $limit = Disk::limit($plan->max_space, $extra, $shop->gift_space);
        // Diminuir com a loja cheia deixaria os arquivos aqui sem ninguém pagar por eles.
        if ($limit !== null && $used > $limit * Disk::MB) {
            throw new PlatformException('A loja usa ' . Disk::size($used) . ', e esta escolha tem ' . Disk::space($limit) . '. Apague arquivos no painel da loja ou escolha mais espaço.');
        }
        // Quem fica no mesmo plano continua com o preço que contratou.
        $base = $live && (int)$live->plan_id === (int)$plan->id ? (float)$live->price - (float)$live->extra_price : (float)$plan->price;
        $price = number_format($base + (float)$cost, 2, '.', '');
        if (!$live) {
            try {
                $this->write('INSERT INTO subscriptions (tenant_id, plan_id, price, extra_space, extra_price, payer_email) VALUES (?, ?, ?, ?, ?, ?)', [$shop->id, $plan->id, $price, $extra, $cost, $email]);
            } catch (\PDOException $exception) {
                // Clique duplo: o banco só aceita uma assinatura viva por loja.
                if ((int)($exception->errorInfo[1] ?? 0) !== 1062) {
                    throw $exception;
                }
            }
            return;
        }
        if ((int)$live->plan_id === (int)$plan->id && (int)$live->extra_space === $extra && $live->status !== 'cancelling') {
            return;
        }
        [$status, $busy] = match ($live->status) {
            'active' => ['changing', false],
            'pending' => ['cancelling', false],
            default => ['', true],
        };
        if ($busy) {
            throw new PlatformException('O pedido anterior ainda está andando. Espere um instante.');
        }
        $this->write('UPDATE subscriptions SET status=?, next_plan_id=?, next_price=?, next_extra_space=?, next_extra_price=?, tries=0, next_at=NULL WHERE id=? AND status=?', [$status, $plan->id, $price, $extra, $cost, $live->id, $live->status]);
    }

    private function cancel(?object $live): void
    {
        if (!$live || $live->status === 'cancelling') {
            return;
        }
        $this->write("UPDATE subscriptions SET status='cancelling', next_plan_id=NULL, tries=0, next_at=NULL WHERE id=? AND status IN ('new','pending','active','changing')", [$live->id]);
    }

    private function notice(): void
    {
        $body = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
        // O PHP troca o ponto por sublinhado ao ler ?data.id=.
        $signed = $this->query('data_id');
        $secret = $this->rows("SELECT value FROM platform_secrets WHERE name='mp_secret'")[0]->value ?? null;
        if (!$secret || !MercadoPagoSignature::valid(Vault::open($secret), (string)($_SERVER['HTTP_X_SIGNATURE'] ?? ''), (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''), $signed)) {
            http_response_code(401);
            return;
        }
        $topic = $this->query('type') ?: (is_string($body['type'] ?? null) ? $body['type'] : '');
        if (in_array($topic, ['subscription_preapproval', 'subscription_authorized_payment'], true) && preg_match('/^[A-Za-z0-9_-]{1,80}$/', $signed)) {
            $this->write('INSERT IGNORE INTO billing_notices (topic, external_id) VALUES (?, ?)', [$topic, $signed]);
        }
        http_response_code(200);
    }
}
