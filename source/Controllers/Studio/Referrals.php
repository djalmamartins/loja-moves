<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Db;
use Source\Services\Shop\Money;
use Source\Services\Shop\Referrals as Service;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** Indique e ganhe: ajustes e acompanhamento. */
class Referrals extends Shop
{
    private const PAGE = '/painel/loja/indicacoes';

    public function screen(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                match ($data['action']) {
                    'save' => $this->saveRules($data),
                    'refuse' => $this->refuse((int)($data['id'] ?? 0)),
                    default => throw new ShopException('Ação desconhecida.'),
                };
                return ['redirect' => url(self::PAGE)];
            });
            return;
        }
        $totals = Service::totals();
        $pager = $this->pagination(self::PAGE, (int)$totals->total);
        echo $this->view->render('components/loja/referrals', $this->viewData('Indique e ganhe', 'loja-indicacoes', $user, [
            'rules' => Service::rules(), 'totals' => $totals, 'referrals' => Service::rows($pager->limit(), $pager->offset()), 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    private function saveRules(array $data): void
    {
        $values = [];
        foreach (['friend' => 'O desconto de quem chega', 'reward' => 'O crédito de quem indica'] as $side => $name) {
            $type = ($data["{$side}_type"] ?? '') === 'fixed' ? 'fixed' : 'percent';
            $value = Money::parse($this->text($data, "{$side}_value", 20)) ?? 0;
            if ($value <= 0 || ($type === 'percent' && $value > 9000)) {
                throw new ShopException("{$name} precisa ser maior que zero" . ($type === 'percent' ? ' e ir até 90%.' : '.'));
            }
            $values["referral.{$side}_type"] = $type;
            $values["referral.{$side}_value"] = Money::decimal($value);
        }
        $typed = $this->text($data, 'min_total', 20);
        $minimum = Money::parse($typed) ?? 0;
        if ($minimum < 0 || ($typed !== '' && Money::parse($typed) === null)) {
            throw new ShopException('A compra mínima não é válida.');
        }
        // Com valores em reais, uma compra pequena sairia de graça ou daria prejuízo.
        $fixed = ($values['referral.friend_type'] === 'fixed' ? Money::cents($values['referral.friend_value']) : 0) + ($values['referral.reward_type'] === 'fixed' ? Money::cents($values['referral.reward_value']) : 0);
        if ($fixed && $minimum <= $fixed) {
            throw new ShopException('Com valores em reais, a compra mínima precisa passar de ' . Money::format($fixed) . ', que é a soma do que você dá.');
        }
        $days = $this->text($data, 'valid_days', 5);
        if (!ctype_digit($days) || (int)$days < 1 || (int)$days > 730) {
            throw new ShopException('A validade do crédito vai de 1 a 730 dias.');
        }
        $values += ['referral.min_total' => $minimum ? Money::decimal($minimum) : '', 'referral.valid_days' => $days, 'referral.buyers_only' => empty($data['buyers']) ? '0' : '1', Service::ON => empty($data['enabled']) ? '0' : '1'];
        Db::transaction(static function () use ($values): void {
            foreach ($values as $name => $value) {
                Store::set($name, $value);
            }
        });
        Audit::record('update', 'shop_settings', null, [], $values);
        $this->message->success('Indique e ganhe salvo.')->flash();
    }

    private function refuse(int $id): void
    {
        Service::refuse($id);
        Audit::record('update', 'shop_referrals', $id, [], ['status' => 'cancelled']);
        $this->message->success('Crédito cancelado. O pedido de quem comprou não muda.')->flash();
    }
}
