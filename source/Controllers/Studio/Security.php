<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;
use Source\Support\Entrance;
use Source\Support\TwoStep;

/** Segunda etapa do login do painel. */
class Security extends Studio
{
    private const PAGE = '/painel/seguranca';

    /** Pede o código depois da senha. */
    public function code(?array $data): void
    {
        $user = Auth::user();
        if (!$user || !$user->can('studio.access')) {
            redirect('/painel/login');
        }
        $id = (int)$user->id;
        if (!empty($data)) {
            $this->respond($data, function () use ($data, $id): array {
                TwoStep::check($id, $this->text($data, 'code', 20));
                return ['redirect' => url(Entrance::take())];
            });
            return;
        }
        if (TwoStep::passed($id)) {
            redirect('/painel/dash');
        }
        echo $this->view->render('components/login/code', ['head' => $this->seo->render('Código de acesso | ' . cms('name'), CONF_SITE_DESC, url('/painel/login/codigo'), themeStudio('/assets/images/' . cms('symbol'), 'default'), false)]);
    }

    public function settings(?array $data): void
    {
        // Quem ainda não configurou precisa abrir esta página mesmo quando a etapa é obrigatória.
        $user = $this->guard('studio.access', false);
        $id = (int)$user->id;
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user, $id): array {
                $session = new Session();
                switch ($data['action']) {
                    case 'start':
                        TwoStep::prepare($id, (string)$user->email, CONF_SITE_NAME);
                        $session->set('twoStepSetup', 1);
                        break;
                    case 'confirm':
                        $codes = TwoStep::confirm($id, $this->text($data, 'code', 20));
                        $session->unset('twoStepSetup')->set('twoStepCodes', implode(' ', $codes));
                        Audit::record('create', 'user_two_step', $id);
                        break;
                    case 'off':
                        if (TwoStep::required()) {
                            throw new ShopException('A segunda etapa é obrigatória neste painel.');
                        }
                        TwoStep::check($id, $this->text($data, 'code', 20));
                        TwoStep::turnOff($id);
                        Audit::record('delete', 'user_two_step', $id);
                        $this->message->success('A segunda etapa foi desligada.')->flash();
                        break;
                    case 'required':
                        $this->manager($user);
                        $on = !empty($data['required']);
                        if ($on && !TwoStep::on($id)) {
                            throw new ShopException('Ligue primeiro na sua conta, para você não ficar de fora.');
                        }
                        Store::set(TwoStep::REQUIRED, $on ? '1' : '0');
                        Audit::record('update', 'shop_settings', null, [], ['two_step_required' => $on]);
                        $this->message->success($on ? 'Agora todos precisam da segunda etapa.' : 'A segunda etapa ficou opcional.')->flash();
                        break;
                    case 'reset':
                        $this->manager($user);
                        $target = (int)($data['id'] ?? 0);
                        if ($target === $id) {
                            throw new ShopException('Para a sua conta, use o seu código.');
                        }
                        TwoStep::turnOff($target);
                        Audit::record('delete', 'user_two_step', $target);
                        $this->message->success('A pessoa entra só com a senha até configurar de novo.')->flash();
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                return ['redirect' => url(self::PAGE)];
            });
            return;
        }
        $session = new Session();
        $on = TwoStep::on($id);
        $setup = null;
        if (!$on && $session->has('twoStepSetup')) {
            $setup = TwoStep::prepare($id, (string)$user->email, CONF_SITE_NAME);
            $setup['qrcode'] = (new QRCode(new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => false, 'svgAddXmlHeader' => false, 'addQuietzone' => true])))->render($setup['uri']);
        }
        // Os códigos de reserva aparecem uma vez só.
        $codes = $session->has('twoStepCodes') ? explode(' ', (string)$session->twoStepCodes) : [];
        $session->unset('twoStepCodes');
        header('Cache-Control: private, no-store');
        $manages = $user->can('users.manage') && $user->can('settings.manage');
        echo $this->view->render('components/users/security', $this->viewData('Login em duas etapas', 'security', $user, [
            'on' => $on, 'setup' => $setup, 'codes' => $codes, 'left' => $on ? TwoStep::recoveryLeft($id) : 0, 'required' => TwoStep::required(), 'manages' => $manages,
            'people' => $manages ? Db::all('SELECT u.id, u.first_name, u.last_name, u.email, t.confirmed_at FROM user_two_step t JOIN users u ON u.id=t.user_id WHERE t.confirmed_at IS NOT NULL ORDER BY u.first_name') : [],
        ]));
    }

    private function manager(\Source\Models\User $user): void
    {
        if (!$user->can('users.manage') || !$user->can('settings.manage')) {
            throw new ShopException('Só quem cuida dos usuários e das configurações pode mudar isso.');
        }
    }
}
