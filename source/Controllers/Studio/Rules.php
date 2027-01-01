<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Db;
use Source\Services\Shop\Money;
use Source\Services\Shop\Payments;
use Source\Services\Shop\PurchaseRules;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wholesale;
use Source\Support\Audit;

/** Regras de venda: cashback, limites de compra e atacado. */
class Rules extends Shop
{
    public const STATES = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    public function rules(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                match ($data['action']) {
                    'cashback' => $this->saveCashback($data),
                    'limits' => $this->saveLimits($data),
                    default => throw new ShopException('Ação desconhecida.'),
                };
                Audit::record('update', 'shop_settings', null, [], ['rules' => $data['action']]);
                $this->message->success('Regras salvas.')->flash();
                return ['redirect' => url('/painel/loja/regras')];
            });
            return;
        }
        echo $this->view->render('components/loja/rules', $this->viewData('Regras de venda', 'loja-regras', $user, [
            'payments' => Payments::options(), 'limits' => PurchaseRules::payments(), 'blocked' => PurchaseRules::blockedStates(),
            'totals' => Db::one("SELECT COALESCE(SUM(IF(cancelled=0 AND expires_at>NOW(),amount-used,0)),0) open, COALESCE(SUM(used),0) used, COALESCE(SUM(IF(cancelled=0 AND expires_at<=NOW(),amount-used,0)),0) expired FROM shop_credits WHERE source='cashback'"),
        ]));
    }

    public function wholesale(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                switch ($data['action']) {
                    case 'settings':
                        $this->saveWholesale($data);
                        $this->message->success('Atacado salvo.')->flash();
                        break;
                    case 'approved':
                    case 'rejected':
                        Wholesale::decide((int)($data['id'] ?? 0), $data['action']);
                        Audit::record('update', 'shop_resellers', (int)($data['id'] ?? 0), [], ['status' => $data['action']]);
                        $this->message->success('Pronto. O cliente recebe um e-mail.')->flash();
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                return ['redirect' => url('/painel/loja/atacado')];
            });
            return;
        }
        $pager = $this->pagination('/painel/loja/atacado', (int)Db::value('SELECT COUNT(*) FROM shop_resellers'));
        echo $this->view->render('components/loja/wholesale', $this->viewData('Atacado', 'loja-atacado', $user, [
            'mode' => Wholesale::mode(), 'pager' => $pager,
            'requests' => Db::all("SELECT r.*, u.first_name, u.last_name, u.email, u.phone_cell FROM shop_resellers r JOIN users u ON u.id=r.user_id ORDER BY (r.status='pending') DESC, r.created_at DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}"),
        ]));
    }

    private function saveCashback(array $data): void
    {
        $percent = $this->percentage($data, 'percent', 50);
        $enabled = !empty($data['enabled']);
        if ($enabled && $percent === '') {
            throw new ShopException('Informe quanto da compra volta para o cliente.');
        }
        $this->store(['cashback.enabled' => $enabled ? '1' : '0', 'cashback.percent' => $percent, 'cashback.wait_days' => $this->count($data, 'wait_days', 90), 'cashback.valid_days' => $this->count($data, 'valid_days', 730)]);
    }

    private function saveLimits(array $data): void
    {
        $least = $this->count($data, 'min_items', 999);
        $most = $this->count($data, 'max_items', 999);
        if ($least !== '' && $most !== '' && (int)$least > (int)$most) {
            throw new ShopException('O mínimo de peças não pode passar do máximo.');
        }
        $payments = PurchaseRules::payments();
        foreach (array_keys(Payments::options()) as $key) {
            $typed = (array)(((array)($data['payment'] ?? []))[$key] ?? []);
            $rule = [];
            foreach (['min', 'max'] as $side) {
                if (($value = $this->money($typed, $side)) !== '') {
                    $rule[$side] = Money::cents($value);
                }
            }
            if (isset($rule['min'], $rule['max']) && $rule['min'] > $rule['max']) {
                throw new ShopException('Em cada forma de pagamento, o valor mínimo não pode passar do máximo.');
            }
            unset($payments[$key]);
            if ($rule) {
                $payments[$key] = $rule;
            }
        }
        $states = array_values(array_intersect(self::STATES, (array)($data['states'] ?? [])));
        $this->store([
            'rules.min_total' => $this->money($data, 'min_total'), 'rules.min_items' => $least, 'rules.max_items' => $most,
            'rules.states_blocked' => implode(',', $states), 'rules.payments' => $payments ? json_encode($payments, JSON_THROW_ON_ERROR) : '',
        ]);
    }

    private function saveWholesale(array $data): void
    {
        $mode = isset(Wholesale::MODES[$data['mode'] ?? '']) ? $data['mode'] : 'off';
        $values = ['wholesale.mode' => $mode, 'wholesale.percent' => $this->percentage($data, 'percent', 90), 'wholesale.min_total' => $this->money($data, 'min_total'), 'wholesale.min_items' => $this->count($data, 'min_items', 9999)];
        $this->store($values);
        Audit::record('update', 'shop_settings', null, [], $values);
    }

    private function store(array $values): void
    {
        foreach ($values as $name => $value) {
            Store::set($name, $value);
        }
    }

    /** Vazio desliga a regra. Texto que não é número é recusado, em vez de virar zero. */
    private function money(array $data, string $key): string
    {
        $typed = $this->text($data, $key, 20);
        $cents = Money::parse($typed);
        if ($typed !== '' && ($cents === null || $cents < 0)) {
            throw new ShopException("O valor {$typed} não é válido.");
        }
        return $cents ? Money::decimal($cents) : '';
    }

    private function percentage(array $data, string $key, int $limit): string
    {
        $value = $this->money($data, $key);
        if ((float)$value > $limit) {
            throw new ShopException("A porcentagem vai até {$limit}%.");
        }
        return $value;
    }

    private function count(array $data, string $key, int $limit): string
    {
        $typed = $this->text($data, $key, 10);
        if ($typed !== '' && (!ctype_digit($typed) || (int)$typed > $limit)) {
            throw new ShopException("Use um número inteiro de 0 a {$limit}.");
        }
        return $typed;
    }
}
