<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Consents;
use Source\Services\Shop\Db;
use Source\Services\Shop\Policies as Texts;
use Source\Services\Shop\Requests;
use Source\Services\Shop\ShopException;
use Source\Support\Audit;

/** Políticas da loja, escolhas de cookies e pedidos sobre dados pessoais. */
class Policies extends Shop
{
    public function screen(?array $data): void
    {
        $user = $this->guard('pages.manage');
        if (!empty($data['action'])) {
            $this->respond((array)$data, function () use ($data): array {
                $template = $this->text($data, 'template', 20);
                switch ($data['action']) {
                    case 'save':
                        $before = Texts::settings();
                        Texts::save(!empty($data['hygiene']), $this->text($data, 'email', 190), $this->text($data, 'officer', 120));
                        Audit::record('update', 'shop_settings', null, $before, Texts::settings());
                        $this->message->success('Salvo. As páginas que seguem o modelo já mudaram.')->flash();
                        break;
                    case 'adopt':
                        $page = Texts::adopt($template);
                        Audit::record('update', 'pages', $page->id, [], ['template' => $template]);
                        $this->message->success('A página agora segue o modelo.' . ($page->own_content !== null ? ' O texto anterior ficou guardado.' : ''))->flash();
                        break;
                    case 'back':
                        Texts::giveBack($template);
                        Audit::record('update', 'pages', null, ['template' => $template], ['template' => null]);
                        $this->message->success('O texto anterior voltou.')->flash();
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                return ['reload' => true];
            });
            return;
        }
        $record = $this->text($_GET, 'registro', 40);
        echo $this->view->render('components/loja/policies', $this->viewData('Políticas', 'loja-politicas', $user, [
            'pages' => Texts::pages(), 'rules' => Texts::settings(), 'missing' => Texts::missing(), 'services' => Consents::services(),
            'totals' => Consents::totals(), 'record' => $record, 'history' => $record !== '' ? Consents::history($record) : [],
            'stored' => (string)\Source\Services\Shop\Store::setting('policies.email'),
        ]));
    }

    public function requests(?array $data): void
    {
        $user = $this->guard('users.manage');
        if (!empty($data['action'])) {
            $this->respond((array)$data, function () use ($data, $user): array {
                if ($data['action'] !== 'answer') {
                    throw new ShopException('Ação desconhecida.');
                }
                $request = Requests::answer((int)($data['id'] ?? 0), $this->text($data, 'answer', 1500), (int)$user->id);
                Audit::record('update', 'shop_requests', $request->id, ['closed_at' => null], ['closed_at' => date('Y-m-d H:i:s')]);
                $this->message->success('Resposta enviada por e-mail.')->flash();
                return ['reload' => true];
            });
            return;
        }
        $closed = ($_GET['situacao'] ?? '') === 'respondidas';
        $where = $closed ? 'closed_at IS NOT NULL' : 'closed_at IS NULL';
        $pager = $this->pagination('/painel/loja/dados-pessoais', (int)Db::value("SELECT COUNT(*) FROM shop_requests WHERE {$where}"));
        echo $this->view->render('components/loja/requests', $this->viewData('Dados pessoais', 'loja-dados', $user, [
            'closed' => $closed, 'waiting' => Requests::waiting(), 'pager' => $pager,
            'requests' => Db::all("SELECT * FROM shop_requests WHERE {$where} ORDER BY " . ($closed ? 'closed_at DESC' : 'due_at, id') . ' LIMIT ' . (int)$pager->limit() . ' OFFSET ' . (int)$pager->offset()),
        ]));
    }
}
