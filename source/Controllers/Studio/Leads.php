<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Controllers\Web\Leads as Front;
use Source\Models\User;
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Csv;
use Source\Services\Shop\Db;
use Source\Services\Shop\Mail\Senders;
use Source\Services\Shop\MailCampaigns;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wheels;
use Source\Support\Audit;

/** Roletas, contatos e campanhas de e-mail no painel. */
class Leads extends Marketing
{
    public function wheels(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->wheelAction($data));
            return;
        }
        echo $this->view->render('components/loja/wheels', $this->viewData('Roleta de descontos', 'loja-roletas', $user, ['wheels' => Wheels::all()]));
    }

    private function wheelAction(array $data): array
    {
        $home = '/painel/loja/roletas';
        if ($data['action'] === 'create') {
            $id = Wheels::create($this->text($data, 'name', 80), $this->text($data, 'mode', 10));
            Audit::record('create', 'shop_wheels', $id);
            $this->message->success('Criada e desligada. Ajuste os cupons e ligue quando estiver pronta.')->flash();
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
                if ($upload = $preview ? null : $this->uploadedImage('image_file', 'roleta')) {
                    $data['image'] = $upload;
                }
                [$next, $prizes] = Wheels::read($wheel, $data, $period);
                if ($preview) {
                    return ['html' => (new Front())->preview(clone $next, array_map(static fn(object $p): object => clone $p, $prizes)), 'problems' => Wheels::problems($next, $prizes), 'warnings' => Wheels::warnings($next, $prizes), 'look' => Wheels::look($next)];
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
            'wheel' => $wheel, 'prizes' => $prizes, 'problems' => Wheels::problems($wheel, $prizes), 'warnings' => Wheels::warnings($wheel, $prizes), 'results' => Wheels::results((int)$wheel->id), 'look' => Wheels::look($wheel), 'out' => Wheels::out(), 'destinations' => Site::destinations(),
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

    public function campaignList(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                if ($data['action'] === 'confirm') {
                    $asked = Contacts::askAll();
                    Audit::record('update', 'shop_subscribers', 0, [], ['confirmacao' => $asked]);
                    $this->message->success($asked ? 'Os pedidos de confirmação vão sair aos poucos.' : 'Todos já receberam o pedido.')->flash();
                    return ['redirect' => url('/painel/loja/campanhas')];
                }
                $id = MailCampaigns::create($this->text($data, 'name', 80));
                Audit::record('create', 'shop_mail_campaigns', $id);
                return ['redirect' => url("/painel/loja/campanha/{$id}")];
            });
            return;
        }
        echo $this->view->render('components/loja/mail-campaigns', $this->viewData('Campanhas de e-mail', 'loja-campanhas', $user, [
            'campaigns' => MailCampaigns::all(), 'real' => Senders::current()->real(), 'people' => MailCampaigns::count('all'), 'unconfirmed' => MailCampaigns::unconfirmed(), 'left' => MailCampaigns::left(),
        ]));
    }

    public function campaign(array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->campaignAction($data, $user));
            return;
        }
        $campaign = MailCampaigns::find((int)$data['id']);
        if (!$campaign) {
            redirect('/painel/loja/campanhas');
        }
        $draft = $campaign->status === 'draft';
        echo $this->view->render('components/loja/mail-campaign', $this->viewData($campaign->name, 'loja-campanhas', $user, [
            'campaign' => $campaign, 'draft' => $draft, 'problems' => $draft ? MailCampaigns::problems($campaign) : [], 'warnings' => $draft ? MailCampaigns::warnings($campaign) : [], 'results' => $campaign->started_at ? MailCampaigns::results($campaign) : null,
            'html' => $draft ? '' : MailCampaigns::preview($campaign), 'counts' => $draft ? array_map(MailCampaigns::count(...), array_combine(array_keys(MailCampaigns::AUDIENCES), array_keys(MailCampaigns::AUDIENCES))) : [],
            'coupons' => $draft ? Db::all('SELECT code FROM shop_coupons WHERE active=1 AND wheel_id IS NULL AND referrer_id IS NULL AND (ends_at IS NULL OR ends_at>NOW()) AND (max_uses IS NULL OR used<max_uses) ORDER BY id DESC LIMIT 100') : [],
            'destinations' => $draft ? Site::destinations() : [], 'real' => Senders::current()->real(),
        ]));
    }

    private function campaignAction(array $data, User $user): array
    {
        $campaign = MailCampaigns::find((int)($data['id'] ?? 0)) ?? throw new ShopException('Esta campanha não existe mais. Atualize a página.');
        $here = ['redirect' => url("/painel/loja/campanha/{$campaign->id}")];
        $done = function (string $said, string $action = 'update') use ($campaign, $data): void {
            Audit::record($action, 'shop_mail_campaigns', (int)$campaign->id, [], ['acao' => $data['action']]);
            $this->message->success($said)->flash();
        };
        if (in_array($data['action'], ['preview', 'save', 'test', 'send'], true)) {
            if ($upload = $data['action'] === 'preview' ? null : $this->uploadedImage('image_file', 'campanha')) {
                $data['image'] = $upload;
            }
            $next = MailCampaigns::read($campaign, $data);
            if ($data['action'] === 'preview') {
                return ['html' => MailCampaigns::preview($next), 'problems' => MailCampaigns::problems($next), 'warnings' => MailCampaigns::warnings($next)];
            }
            MailCampaigns::save($next);
            $real = Senders::current()->real();
            if ($data['action'] === 'test') {
                try {
                    MailCampaigns::test($next, $user->email);
                } catch (ShopException $exception) {
                    throw $exception;
                } catch (\RuntimeException) {
                    throw new ShopException('O provedor não aceitou o teste. Confira os dados do envio.');
                }
                $done($real ? "Teste enviado para {$user->email}." : 'Teste simulado. Com o provedor ligado, ele iria para ' . $user->email . '.');
            } elseif ($data['action'] === 'send') {
                [$at] = $this->period(['starts_at' => $data['send_at'] ?? '']);
                MailCampaigns::schedule($next, $at);
                $done($at ? 'Campanha agendada para ' . date_fmt($at, 'd/m/Y H:i') . '.' : 'A campanha começa a sair em instantes.');
            } else {
                $done('Rascunho salvo.');
            }
            return $here;
        }
        switch ($data['action']) {
            case 'cancel':
                MailCampaigns::cancel($campaign);
                $done($campaign->status === 'scheduled' ? 'Agendamento cancelado. A campanha voltou a ser rascunho.' : 'Campanha cancelada. O que faltava não sai mais.');
                return $here;
            case 'pause':
            case 'resume':
                MailCampaigns::pause($campaign, $data['action'] === 'pause');
                $done($data['action'] === 'pause' ? 'Campanha pausada.' : 'Campanha retomada.');
                return $here;
            case 'copy':
                $id = MailCampaigns::copy($campaign);
                $done('Cópia criada como rascunho.', 'create');
                return ['redirect' => url("/painel/loja/campanha/{$id}")];
            case 'delete':
                MailCampaigns::remove($campaign);
                $done('Rascunho excluído.', 'delete');
                return ['redirect' => url('/painel/loja/campanhas')];
        }
        throw new ShopException('Ação desconhecida.');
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
