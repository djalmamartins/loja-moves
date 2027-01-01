<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Db;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ReturnRules;
use Source\Services\Shop\Returns as Service;
use Source\Services\Shop\ShopException;
use Source\Support\Audit;

/** Trocas e devoluções no painel. Nenhuma ação daqui envia dinheiro nem compra etiqueta: a tela registra o que a loja fez. */
class Returns extends Shop
{
    private const DONE = [
        'approve' => 'Aprovada. O cliente recebeu o código e as instruções por e-mail.', 'posted' => 'Envio do cliente registrado.', 'receive' => 'Chegada registrada.', 'change' => 'Solução mudada. Confira a conta.',
        'refuse' => 'Recusada. O cliente recebeu o motivo por e-mail.', 'cancel' => 'Cancelada.', 'finish' => 'Concluída. O cliente foi avisado por e-mail.',
    ];

    public function list(): void
    {
        $user = $this->guard('shop.orders');
        $tab = isset(Service::LABELS[$_GET['aba'] ?? '']) || ($_GET['aba'] ?? '') === 'todas' ? (string)$_GET['aba'] : '';
        $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        [$from, $params] = Service::where($tab, $search);
        $pager = $this->pagination('/painel/loja/trocas', (int)Db::value("SELECT COUNT(*) {$from}", $params));
        echo $this->view->render('components/loja/returns', $this->viewData('Trocas e devoluções', 'loja-trocas', $user, [
            'tab' => $tab, 'search' => $search, 'counts' => Service::counts(), 'returns' => Service::rows($tab, $search, $pager->limit(), $pager->offset()), 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    public function one(array $data): void
    {
        $user = $this->guard('shop.orders');
        $id = (int)($data['id'] ?? 0);
        $return = Service::find($id);
        if (!$return) {
            redirect('/painel/loja/trocas');
            return;
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $id, $user): array {
                $userId = (int)$user->id;
                $text = fn(string $key, int $limit): string => $this->text($data, $key, $limit);
                match ($data['action']) {
                    'approve' => Service::approve($id, ['send_code' => $text('send_code', 80), 'send_until' => $text('send_until', 10), 'instructions' => $text('instructions', 1000)], $userId),
                    'posted' => Service::posted($id, $text('tracking_code', 80), $userId),
                    'receive' => Service::receive($id, is_array($data['restock'] ?? null) ? $data['restock'] : [], $userId),
                    'change' => Service::change($id, $text('resolution', 10), $userId),
                    'refuse' => Service::refuse($id, $text('refusal', 500), $userId),
                    'cancel' => Service::cancel($id, $userId),
                    'finish' => Service::finish($id, array_map(fn(string $key): string => $text($key, 255), array_combine($keys = ['adjustment', 'adjustment_note', 'paid_by', 'paid_reference', 'sent_code', 'sent_url'], $keys)), $userId),
                    default => throw new ShopException('Ação desconhecida.'),
                };
                Audit::record('update', 'shop_returns', $id, [], ['action' => $data['action']]);
                $this->message->success(self::DONE[$data['action']])->flash();
                return ['redirect' => url("/painel/loja/troca/{$id}")];
            });
            return;
        }
        $order = Orders::find((int)$return->order_id);
        echo $this->view->render('components/loja/return', $this->viewData("Devolução {$return->number}", 'loja-trocas', $user, [
            'return' => $return, 'order' => $order, 'items' => Service::items($id), 'photos' => Service::photos($id),
            'whole' => Db::value("SELECT provider FROM shop_payments WHERE order_id=:o AND status='approved' ORDER BY id DESC LIMIT 1", ['o' => $order->id]),
        ]));
    }

    public function photo(array $data): void
    {
        $this->guard('shop.orders');
        if (!Service::sendPhoto((int)$data['id'], (int)$data['photo'])) {
            http_response_code(404);
        }
    }

    public function settings(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                ReturnRules::save(array_map(fn(string $key): string => $this->text($data, $key, 1001), array_combine($keys = ['regret_days', 'defect_days', 'size_days', 'credit_days', 'size_freight', 'instructions'], $keys)));
                Audit::record('update', 'shop_settings', null, [], ['rules' => 'returns']);
                $this->message->success('Regras de troca salvas.')->flash();
                return ['redirect' => url('/painel/loja/trocas/regras')];
            });
            return;
        }
        echo $this->view->render('components/loja/return-rules', $this->viewData('Regras de troca', 'loja-trocas', $user));
    }
}
