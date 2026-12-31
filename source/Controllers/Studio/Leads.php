<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Controllers\Web\Leads as Front;
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Csv;
use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Wheels;
use Source\Support\Audit;

/** Roletas, presentes e a lista de contatos no painel. */
class Leads extends Marketing
{
    public function wheels(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->wheelAction($data));
            return;
        }
        echo $this->view->render('components/loja/wheels', $this->viewData('Roleta e presentes', 'loja-roletas', $user, ['wheels' => Wheels::all()]));
    }

    private function wheelAction(array $data): array
    {
        $home = '/painel/loja/roletas';
        if ($data['action'] === 'create') {
            $id = Wheels::create($this->text($data, 'name', 80), $this->text($data, 'mode', 10));
            Audit::record('create', 'shop_wheels', $id);
            $this->message->success('Criada e desligada. Ajuste os prêmios e ligue quando estiver pronta.')->flash();
            return ['redirect' => url("/painel/loja/roleta/{$id}")];
        }
        $wheel = $this->wheelById($data);
        switch ($data['action']) {
            case 'on':
            case 'off':
                Wheels::turn($wheel, $data['action'] === 'on');
                Audit::record('update', 'shop_wheels', (int)$wheel->id, ['active' => (int)$wheel->active], ['active' => (int)($data['action'] === 'on')]);
                $this->message->success($data['action'] === 'on' ? "\"{$wheel->name}\" está ligada." : "\"{$wheel->name}\" foi desligada. Os cupons já ganhos continuam valendo.")->flash();
                return ['redirect' => url(empty($data['back']) ? $home : "/painel/loja/roleta/{$wheel->id}")];
            case 'delete':
                Wheels::remove($wheel);
                Audit::record('delete', 'shop_wheels', (int)$wheel->id);
                $this->message->success('Excluída.')->flash();
                return ['redirect' => url($home)];
        }
        throw new ShopException('Ação desconhecida.');
    }

    public function wheel(array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $wheel = $this->wheelById($data);
                $preview = $data['action'] === 'preview';
                try {
                    $period = $this->period($data);
                } catch (ShopException $exception) {
                    // A prévia não trava enquanto a data está pela metade.
                    $period = $preview ? [null, null] : throw $exception;
                }
                [$next, $prizes] = Wheels::read($wheel, $data, $period);
                if ($preview) {
                    return ['html' => (new Front())->preview(clone $next, array_map(static fn(object $p): object => clone $p, $prizes)), 'problems' => Wheels::problems($next, $prizes), 'warnings' => Wheels::warnings($next, $prizes)];
                }
                Wheels::save($next, $prizes);
                Audit::record('update', 'shop_wheels', (int)$wheel->id, [], ['mode' => $wheel->mode, 'settings' => $next->settings, 'prizes' => array_map(static fn(object $p): array => [$p->label, $p->kind, $p->value, $p->chance, $p->quantity], $prizes)]);
                $this->message->success($next->active ? 'Salvo. A loja já mudou.' : 'Salvo. Ligue quando estiver pronta.')->flash();
                return ['redirect' => url("/painel/loja/roleta/{$wheel->id}")];
            });
            return;
        }
        $wheel = Wheels::find((int)$data['id']);
        if (!$wheel) {
            redirect('/painel/loja/roletas');
        }
        $prizes = Wheels::prizes((int)$wheel->id);
        echo $this->view->render('components/loja/wheel', $this->viewData($wheel->name, 'loja-roletas', $user, [
            'wheel' => $wheel, 'prizes' => $prizes, 'problems' => Wheels::problems($wheel, $prizes), 'warnings' => Wheels::warnings($wheel, $prizes), 'results' => Wheels::results((int)$wheel->id),
            'variants' => Db::all("SELECT v.id, v.sku, v.options_json, p.name, p.status FROM shop_variants v JOIN shop_products p ON p.id=v.product_id WHERE v.active=1 AND p.status<>'archived' ORDER BY p.name, v.position, v.id"),
        ]));
    }

    private function wheelById(array $data): object
    {
        return Wheels::find((int)($data['id'] ?? 0)) ?? throw new ShopException('Esta roleta não existe mais. Atualize a página.');
    }

    public function contacts(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $id = (int)($data['contact_id'] ?? 0);
                match ($data['action']) {
                    'leave' => Contacts::leave($id, 'Pedido atendido pela loja'), 'delete' => Contacts::erase($id), default => throw new ShopException('Ação desconhecida.'),
                };
                Audit::record($data['action'] === 'delete' ? 'delete' : 'update', 'shop_subscribers', $id);
                return ['reload' => true];
            });
            return;
        }
        $filters = Contacts::clean($_GET);
        $totals = Contacts::totals($filters);
        $pager = $this->pagination('/painel/loja/novidades', (int)$totals->contacts);
        echo $this->view->render('components/loja/contacts', $this->viewData('Contatos', 'loja-novidades', $user, [
            'contacts' => Contacts::rows($filters, $pager->limit(), $pager->offset()), 'filters' => $filters, 'totals' => $totals, 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    public function contactsFile(): void
    {
        $this->guard('shop.marketing');
        $filters = Contacts::clean($_GET);
        // A busca pode ser um e-mail: o registro guarda só que houve busca.
        Audit::record('export', 'shop_subscribers', 0, [], ['com_busca' => $filters['q'] !== ''] + array_diff_key($filters, ['q' => 1]));
        Csv::send('contatos-' . date('Y-m-d') . '.csv', Contacts::export($filters));
    }
}
