<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\Contacts;
use Source\Services\Shop\Db;
use Source\Services\Shop\MailCampaigns;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Wheels;
use Source\Services\Shop\WheelSpin;

/** Roleta, cadastro das páginas de captação e saída da lista. */
class Leads extends Base
{
    /** O miolo do pop-up. A loja só pede isto na hora de mostrar, então a página não carrega nada antes. */
    public function wheel(array $data): void
    {
        $this->privatePage();
        $wheel = Wheels::find((int)$data['id']);
        $odds = $wheel && $wheel->state === 'running' && !WheelSpin::mine((int)$wheel->id) && !WheelSpin::played($wheel, $this->customer()?->email) ? WheelSpin::odds($wheel) : [];
        if (!$odds) {
            http_response_code(204);
            return;
        }
        echo $this->view->render('components/wheel/box', ['wheel' => $wheel, 'odds' => $odds]);
    }

    /** O que o lojista está montando, para a prévia do painel. @param list<object> $prizes */
    public function preview(object $wheel, array $prizes): string
    {
        $wheel->active = 1;
        return $this->view->render('components/wheel/preview', ['wheel' => $wheel, 'odds' => WheelSpin::odds($wheel, $prizes)]);
    }

    public function spin(array $data): void
    {
        $this->submit($data, static fn(): array => ['won' => WheelSpin::play((int)$data['id'], $data['email'] ?? '', Site::text($data['name'] ?? '', 80), !empty($data['marketing']))]);
    }

    /** Cadastro sem roleta. A lista só serve para campanha, então aqui o aceite é obrigatório. */
    public function join(?array $data): void
    {
        $this->submit($data, static function () use ($data): array {
            if (RateLimit::exceeded('newsletter', 10, 3600)) {
                throw new ShopException('Muitas tentativas. Espere um pouco e tente de novo.');
            }
            $email = Contacts::email($data['email'] ?? '');
            if (empty($data['marketing'])) {
                throw new ShopException('Marque a caixa para entrar na lista.');
            }
            $page = is_scalar($data['page'] ?? null) ? Db::value('SELECT name FROM shop_landings WHERE id=:id', ['id' => (int)$data['page']]) : null;
            Contacts::join($email, Site::text($data['name'] ?? '', 80), 'page', $page ?? 'Página inicial', Contacts::notice());
            return ['joined' => true];
        });
    }

    /** Sair pede um clique: programas de e-mail abrem os links sozinhos. */
    public function leave(array $data): void
    {
        $contact = Contacts::byToken((string)$data['token']);
        $send = is_scalar($_GET['e'] ?? null) ? (int)$_GET['e'] : 0;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $leave = static function (string $how) use ($contact, $send): void {
                $id = (int)($contact ?? throw new ShopException('Este link não é válido.'))->id;
                Contacts::leave($id, $how);
                MailCampaigns::exited($send, $id);
            };
            // O botão do Gmail chama direto, sem sessão. O link assinado já diz quem é.
            if (($_POST['List-Unsubscribe'] ?? '') === 'One-Click') {
                http_response_code($contact ? 200 : 404);
                $contact && $leave('Botão do programa de e-mail');
                return;
            }
            $this->submit($data, static function () use ($leave): array {
                $leave('Link de saída');
                return ['success' => 'Pronto. Você não recebe mais campanhas da loja.'];
            });
            return;
        }
        $this->privatePage();
        if (!$contact) {
            $this->error(['errcode' => '404']);
            return;
        }
        $this->page('leave', ['title' => 'Sair da lista', 'index' => false], ['token' => (string)$data['token'], 'send' => $send]);
    }

    /** Confirmar também pede um clique, pelo mesmo motivo. */
    public function confirm(array $data): void
    {
        $token = (string)$data['token'];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->submit($data, static fn(): array => Contacts::confirm($token, true) ? ['success' => 'E-mail confirmado. Obrigado!'] : throw new ShopException('Este link não é válido.'));
            return;
        }
        $this->privatePage();
        if (!Contacts::confirm($token, false)) {
            $this->error(['errcode' => '404']);
            return;
        }
        $this->page('confirm', ['title' => 'Confirmar e-mail', 'index' => false], ['token' => $token]);
    }

    /** Clique num link de campanha. */
    public function click(array $data): void
    {
        $this->privatePage();
        $target = MailCampaigns::clicked((string)$data['token'], is_string($_GET['para'] ?? null) ? $_GET['para'] : '');
        header('Location: ' . ($target ?? url('/')), true, 302);
    }
}
