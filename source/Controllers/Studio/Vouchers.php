<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Vouchers as Service;
use Source\Support\Audit;

/** Vales-presente no painel. O código inteiro nunca aparece aqui: quem trabalha na loja não consegue gastar o vale de um cliente. */
class Vouchers extends Shop
{
    private const PAGE = '/painel/loja/vales';

    public function list(): void
    {
        $user = $this->guard('shop.orders');
        $tab = isset(Service::LABELS[$_GET['aba'] ?? '']) ? (string)$_GET['aba'] : '';
        $search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
        $pager = $this->pagination(self::PAGE, Service::count($tab, $search));
        echo $this->view->render('components/loja/vouchers', $this->viewData('Vales-presente', 'loja-vales', $user, [
            'tab' => $tab, 'search' => $search, 'totals' => Service::totals(), 'vouchers' => Service::rows($tab, $search, $pager->limit(), $pager->offset()), 'paginator' => $pager->render('studio-pagination'),
            'counts' => array_map(Service::count(...), array_combine($keys = ['', ...array_keys(Service::LABELS)], $keys)),
        ]));
    }

    public function one(array $data): void
    {
        $user = $this->guard('shop.orders');
        $id = (int)($data['id'] ?? 0);
        $voucher = Service::find($id);
        if (!$voucher) {
            redirect(self::PAGE);
            return;
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $id, $voucher, $user): array {
                $userId = (int)$user->id;
                $note = match ($data['action']) {
                    'send' => $this->send($voucher, $this->text($data, 'email', 190), $userId),
                    'extend' => $this->extend($id, $this->text($data, 'until', 10), $userId),
                    'close' => Money::format(Service::close($id, $this->text($data, 'note', 255), $this->text($data, 'paid', 20), $userId)) . ' cancelados. O vale não pode mais ser usado.',
                    default => throw new ShopException('Ação desconhecida.'),
                };
                Audit::record('update', 'shop_vouchers', $id, [], ['action' => $data['action']]);
                $this->message->success($note)->flash();
                return ['redirect' => url("/painel/loja/vale/{$id}")];
            });
            return;
        }
        echo $this->view->render('components/loja/voucher', $this->viewData('Vale-presente', 'loja-vales', $user, [
            'voucher' => $voucher, 'status' => Service::status($voucher), 'left' => Service::left($voucher), 'uses' => Service::uses($voucher), 'events' => Orders::events((int)$voucher->order_id, false),
        ]));
    }

    private function send(object $voucher, string $email, int $userId): string
    {
        $sent = Service::send($voucher, $email);
        $changed = $sent->code_hash !== $voucher->code_hash;
        Orders::event((int)$voucher->order_id, 'voucher', $changed ? 'O vale-presente foi mandado para outro e-mail, com um código novo. O antigo deixou de valer.' : 'O vale-presente foi mandado de novo.', $userId, false);
        return $changed ? 'Mandado para o novo e-mail, com um código novo. O antigo não vale mais.' : 'Mandado de novo.';
    }

    private function extend(int $id, string $day, int $userId): string
    {
        Service::extend($id, $day, $userId);
        return 'Validade mudada.';
    }

    public function settings(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $texts = array_map(fn(string $key): string => $this->text($data, $key, 200), array_combine($keys = ['values', 'min', 'max', 'months'], $keys));
                Service::saveRules(['enabled' => !empty($data['enabled']), 'free' => !empty($data['free'])] + $texts);
                Audit::record('update', 'shop_settings', null, [], ['rules' => 'voucher']);
                $this->message->success('Vale-presente salvo.')->flash();
                return ['redirect' => url(self::PAGE . '/regras')];
            });
            return;
        }
        echo $this->view->render('components/loja/voucher-rules', $this->viewData('Regras do vale-presente', 'loja-vales', $user, ['rules' => Service::rules()]));
    }
}
