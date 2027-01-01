<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\WhatsApp\Contacts;
use Source\Services\Shop\WhatsApp\Meta;
use Source\Services\Shop\WhatsApp\Notices;
use Source\Services\Shop\WhatsApp\Senders;
use Source\Services\Shop\WhatsApp\Texts;
use Source\Support\Audit;

/** Avisos automáticos pelo WhatsApp: o que sai, quando, para quem e o que aconteceu. */
class WhatsApp extends Shop
{
    private const PAGE = '/painel/loja/whatsapp';
    /** Ações que mexem na conta da Meta ou fazem mensagem sair de verdade. */
    private const ACCOUNT = ['connect', 'disconnect', 'submit', 'refresh', 'real'];

    public function screen(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        $manages = $user->can('shop.integrations');
        if (!empty($data['action'])) {
            $this->respond((array)$data, function () use ($data, $manages): array {
                $action = is_string($data['action']) ? $data['action'] : '';
                if (in_array($action, self::ACCOUNT, true) && !($manages && Senders::allowed())) {
                    throw new ShopException('Só quem cuida das integrações pode mudar o envio de verdade, depois que a Moveshop liberar.');
                }
                $this->message->success($this->act($action, $data))->flash();
                Audit::record('update', 'shop_settings', null, [], ['section' => 'whatsapp', 'acao' => $action]);
                return ['redirect' => url(self::PAGE)];
            });
            return;
        }
        $moment = is_string($_GET['aviso'] ?? null) && isset(Texts::ALL[$_GET['aviso']]) ? $_GET['aviso'] : '';
        $status = is_string($_GET['situacao'] ?? null) && isset(Notices::LABELS[$_GET['situacao']]) ? $_GET['situacao'] : '';
        $pager = $this->pagination(self::PAGE, Notices::count($moment, $status));
        echo $this->view->render('components/loja/whatsapp', $this->viewData('Avisos no WhatsApp', 'loja-whatsapp', $user, [
            'real' => Senders::current()->real(), 'allowed' => Senders::allowed(), 'manages' => $manages, 'account' => Meta::status(), 'asking' => Contacts::questions() !== [],
            'used' => Notices::used(), 'limit' => Notices::limit(), 'cost' => Notices::cost(), 'accepted' => Contacts::totals(), 'moment' => $moment, 'status' => $status,
            'notices' => Notices::rows($moment, $status, $pager->limit(), $pager->offset()), 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    /** @return string o que dizer a quem salvou */
    private function act(string $action, array $data): string
    {
        switch ($action) {
            case 'notices':
                foreach (Notices::SWITCHES as $moment) {
                    Store::set("whatsapp.{$moment}.enabled", empty($data[$moment]) ? '0' : '1');
                }
                return 'Avisos salvos.';
            case 'rules':
                $this->saveRules($data);
                return 'Regras salvas.';
            case 'leave':
            case 'erase':
                $phone = Contacts::phone($this->text($data, 'phone', 20)) ?? throw new ShopException('Digite o celular com DDD.');
                $contact = Contacts::find($phone) ?? throw new ShopException('Este número não autorizou nenhum aviso.');
                $action === 'leave' ? Contacts::leave((int)$contact->id, 'panel') : Contacts::erase((int)$contact->id);
                return $action === 'leave' ? 'Pronto. Este número não recebe mais avisos.' : 'Número, autorizações e mensagens apagados.';
            case 'connect':
                $heard = Meta::connect(array_map(fn(string $field): string => $this->text($data, $field, 600), array_combine(array_keys(Meta::FIELDS), array_keys(Meta::FIELDS))));
                return 'Número conectado. Agora mande os textos para aprovação.' . ($heard ? '' : ' Atenção: a Meta não aceitou o endereço de retorno, então a loja ainda não sabe quem respondeu SAIR.');
            case 'submit':
                Meta::submit();
                return 'Textos enviados para a Meta. A aprovação costuma levar de minutos a um dia.';
            case 'refresh':
                Meta::refresh();
                return 'Situação atualizada.';
            case 'disconnect':
                Meta::disconnect();
                return 'Número desconectado. O envio voltou a ser simulado.';
            case 'real':
                if (!empty($data['on'])) {
                    $this->requireReady();
                }
                Store::set(Senders::REAL, empty($data['on']) ? '0' : '1');
                return empty($data['on']) ? 'O envio voltou a ser simulado.' : 'Envio de verdade ligado. A partir de agora os clientes recebem.';
        }
        throw new ShopException('Ação desconhecida.');
    }

    private function saveRules(array $data): void
    {
        $limits = ['whatsapp.from' => [7, 20], 'whatsapp.until' => [8, 22], 'whatsapp.pix.minutes' => [10, 1440], 'whatsapp.cart.hours' => [1, 72], 'whatsapp.monthly' => [0, Senders::ceiling()]];
        $values = [];
        foreach ($limits as $name => [$least, $most]) {
            $typed = $this->text($data, str_replace(['whatsapp.', '.'], ['', '_'], $name), 6);
            if (!ctype_digit($typed) || (int)$typed < $least || (int)$typed > $most) {
                throw new ShopException(match ($name) {
                    'whatsapp.from', 'whatsapp.until' => 'Escolha o horário.',
                    'whatsapp.pix.minutes' => 'A espera do Pix vai de 10 minutos a 1.440, que é um dia.',
                    'whatsapp.cart.hours' => 'A espera do carrinho vai de 1 a 72 horas.',
                    default => 'O limite do mês vai de 0 a ' . number_format($most, 0, ',', '.') . ' avisos.',
                });
            }
            $values[$name] = (int)$typed;
        }
        if ($values['whatsapp.from'] >= $values['whatsapp.until']) {
            throw new ShopException('O fim do horário precisa ser depois do começo.');
        }
        foreach ($values + ['whatsapp.sunday' => empty($data['sunday']) ? 0 : 1] as $name => $value) {
            Store::set($name, (string)$value);
        }
    }

    private function requireReady(): void
    {
        if (!Meta::connected()) {
            throw new ShopException('Conecte o número da loja primeiro.');
        }
        Meta::refresh();
        foreach (array_keys(Texts::ALL) as $moment) {
            if (Notices::enabled($moment) && !Meta::approved($moment)) {
                throw new ShopException('A Meta ainda não aprovou o texto "' . Texts::ALL[$moment][0] . '". Espere a aprovação ou desligue esse aviso.');
            }
        }
    }
}
