<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Core\Session;
use Source\Services\Shop\Instagram as Account;
use Source\Services\Shop\ShopException;
use Source\Support\Audit;

/** Conta do Instagram da loja: conectar, atualizar, trocar e desconectar. A tela fica em Integrações. */
class Instagram extends Studio
{
    private const SCREEN = '/painel/loja/integracoes#instagram';

    public function connect(): void
    {
        $this->guard('shop.integrations');
        $state = Account::newState();
        try {
            $address = Account::authorizationUrl($state);
        } catch (ShopException $exception) {
            $this->message->warning($exception->getMessage())->flash();
            redirect(self::SCREEN);
            return;
        }
        (new Session())->set('instagram_state', $state);
        header('Location: ' . $address);
    }

    public function back(): void
    {
        $this->guard('shop.integrations');
        $session = new Session();
        $expected = (string)$session->instagram_state;
        $session->unset('instagram_state');
        $given = static fn(string $name): string => is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
        if ($expected === '' || !hash_equals($expected, $given('state')) || $given('code') === '') {
            $this->message->warning('O Instagram não foi conectado. Quando quiser, tente de novo.')->flash();
        } else {
            try {
                Account::connect($given('code'));
                Audit::record('update', 'shop_settings', null, [], ['section' => 'instagram', 'acao' => 'conectar']);
                $this->message->success('Instagram conectado como @' . Account::status()['username'] . '.')->flash();
            } catch (ShopException $exception) {
                $this->message->warning($exception->getMessage())->flash();
            } catch (\RuntimeException $exception) {
                \Source\Support\AppLogger::log('warning', 'Instagram: ' . $exception->getMessage(), ['event_type' => 'instagram_connect_failed'], 'shop');
                $this->message->error('O Instagram recusou a conexão. Tente de novo em alguns minutos.')->flash();
            }
        }
        redirect(self::SCREEN);
    }

    public function save(?array $data): void
    {
        $this->guard('shop.integrations');
        $this->respond((array)$data, function () use ($data): array {
            switch ($data['action'] ?? '') {
                case 'sync':
                    Account::sync() ? $this->message->success('Fotos atualizadas.')->flash() : $this->message->warning(Account::status()['error'] ?: 'Conecte a conta primeiro.')->flash();
                    break;
                case 'account':
                    Account::choose($this->text($data, 'account', 30));
                    $this->message->success('Conta trocada.')->flash();
                    break;
                case 'disconnect':
                    Account::disconnect();
                    $this->message->success('Instagram desconectado. A página voltou para as fotos escolhidas no painel.')->flash();
                    break;
                default:
                    throw new ShopException('Ação desconhecida.');
            }
            Audit::record('update', 'shop_settings', null, [], ['section' => 'instagram', 'acao' => $data['action']]);
            return ['reload' => true];
        });
    }
}
