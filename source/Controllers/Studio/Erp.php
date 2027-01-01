<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Core\Session;
use Source\Services\Shop\Erp\Bling;
use Source\Services\Shop\Erp\Sales;
use Source\Services\Shop\Erp\Sync;
use Source\Services\Shop\Invoices;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** ERP do lojista: conta, escolhas da sincronização e nota fiscal dos pedidos. */
class Erp extends Studio
{
    private const SCREEN = '/painel/loja/integracoes/bling';

    public function bling(?array $data): void
    {
        $user = $this->guard('shop.integrations');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $this->act((string)$data['action'], $data);
                Audit::record('update', 'shop_settings', null, [], ['section' => 'bling', 'acao' => $data['action']]);
                return ['redirect' => url(self::SCREEN)];
            });
            return;
        }
        $account = Secrets::get('bling');
        echo $this->view->render('components/loja/bling', $this->viewData('Bling', 'loja-integracoes', $user, [
            'connected' => (new Bling())->connected(), 'hasApp' => !empty($account['client_id']) && !empty($account['client_secret']), 'company' => $account['company'] ?? '',
            'deposits' => $account['deposits'] ?? [], 'deposit' => $account['deposit'] ?? '', 'channels' => $account['channels'] ?? [], 'status' => Sync::status(),
        ]));
    }

    private function act(string $action, array $data): void
    {
        switch ($action) {
            case 'app':
                Secrets::exchange('bling', function (array $current) use ($data): array {
                    foreach (['client_id', 'client_secret'] as $field) {
                        // Campo vazio mantém o valor salvo, que nunca volta para a tela.
                        if (($value = trim((string)($data[$field] ?? ''))) !== '') {
                            $current[$field] = mb_substr($value, 0, 200);
                        }
                    }
                    return $current;
                });
                $this->message->success('Aplicativo salvo. Agora conecte a conta.')->flash();
                return;
            case 'sync':
                $this->requireAccount();
                $account = Secrets::get('bling');
                foreach (['deposit' => 'deposits', 'channel' => 'channels'] as $field => $list) {
                    $value = $this->text($data, $field, 30);
                    if ($value !== '' && !isset($account[$list][$value])) {
                        throw new ShopException('A lista do Bling mudou. Atualize as listas e escolha de novo.');
                    }
                    $moved = $field === 'deposit' && (string)Store::setting('erp.bling.deposit') !== $value;
                    Store::set("erp.bling.{$field}", $value);
                    $moved && Sync::recheck();
                }
                if (($data['source'] ?? '') === 'loja' && !empty($data['enabled']) && Store::enabled('erp.sales.enabled')) {
                    throw new ShopException('A loja recebe vendas da Shopee ou do TikTok Shop, e isso pede o estoque controlado no Bling. Desligue os canais antes de mudar.');
                }
                if (($channel = $this->text($data, 'channel', 30)) !== '' && in_array($channel, Sales::chosen(), true)) {
                    throw new ShopException('Este canal do Bling já é o da Shopee ou do TikTok Shop. Escolha outro para as vendas da loja.');
                }
                foreach (['prices', 'marketplaces'] as $field) {
                    Store::set("erp.{$field}", empty($data[$field]) ? '0' : '1');
                }
                if (empty($data['enabled'])) {
                    Store::set('erp.enabled', '0');
                    $this->message->success('Sincronização desligada. Nada mais é enviado ao Bling.')->flash();
                    return;
                }
                if (!in_array($data['source'] ?? '', ['loja', 'erp'], true)) {
                    throw new ShopException('Escolha onde o estoque é controlado.');
                }
                Sync::start($data['source']);
                $this->message->success('Sincronização ligada. A primeira conferência começa em até um minuto.')->flash();
                return;
            case 'lists':
                $this->requireAccount();
                $this->reach(static fn() => (new Bling())->describe());
                $this->message->success('Listas atualizadas.')->flash();
                return;
            case 'import':
                $this->requireAccount();
                Jobs::push('erp.import', ['page' => 1], 'erp.import');
                $this->message->success('Os produtos novos do Bling entram como rascunho em alguns minutos.')->flash();
                return;
            case 'retry':
                foreach (Sync::status()['orders'] as $order) {
                    Sync::queue((int)$order->id);
                }
                Sync::recheck();
                $this->message->success('Tudo o que deu erro voltou para a fila.')->flash();
                return;
            case 'disconnect':
                Store::set('erp.enabled', '0');
                Sales::stop();
                Bling::disconnect();
                Sync::problem('');
                $this->message->success('Bling desconectado. O que já foi enviado continua lá.')->flash();
                return;
        }
        throw new ShopException('Ação desconhecida.');
    }

    /** Shopee e TikTok Shop, recebidos pelo Bling. */
    public function sales(?array $data): void
    {
        $user = $this->guard('shop.integrations');
        $screen = url('/painel/loja/canais/bling');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $screen): array {
                $this->requireAccount();
                switch ($data['action']) {
                    case 'save':
                        Store::set('erp.sales.ship', empty($data['ship']) ? '0' : '1');
                        if (empty($data['enabled'])) {
                            Sales::stop();
                            $this->message->success('Recebimento desligado. Os pedidos que já entraram continuam aqui.')->flash();
                            break;
                        }
                        $list = Secrets::get('bling')['channels'] ?? [];
                        $channels = [];
                        foreach (array_keys(Sales::PLACES) as $place) {
                            $channels[$place] = $this->text($data, $place, 30);
                            if ($channels[$place] !== '' && !isset($list[$channels[$place]])) {
                                throw new ShopException('A lista do Bling mudou. Atualize os canais e escolha de novo.');
                            }
                        }
                        Sales::start($channels);
                        $this->message->success('Recebimento ligado. Entram as vendas pagas a partir de hoje.')->flash();
                        break;
                    case 'lists':
                        $this->reach(static fn() => (new Bling())->describe());
                        $this->message->success('Canais atualizados.')->flash();
                        break;
                    case 'export':
                        $count = Sync::export();
                        $this->message->success($count ? 'Os produtos que faltam seguem para o Bling em alguns minutos.' : 'Nenhum produto para levar.')->flash();
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                Audit::record('update', 'shop_settings', null, [], ['section' => 'canais-bling', 'acao' => $data['action']]);
                return ['redirect' => $screen];
            });
            return;
        }
        echo $this->view->render('components/loja/erp-sales', $this->viewData('Shopee e TikTok Shop', 'loja-canais-bling', $user, [
            'connected' => (new Bling())->connected(), 'channels' => Secrets::get('bling')['channels'] ?? [], 'sync' => Sync::status(), 'sales' => Sales::status(),
        ]));
    }

    public function blingConnect(): void
    {
        $this->guard('shop.integrations');
        $state = bin2hex(random_bytes(16));
        try {
            $address = Bling::authorizationUrl($state);
        } catch (ShopException $exception) {
            $this->message->warning($exception->getMessage())->flash();
            redirect(self::SCREEN);
            return;
        }
        (new Session())->set('bling_state', $state);
        header('Location: ' . $address);
    }

    public function blingReturn(): void
    {
        $this->guard('shop.integrations');
        $session = new Session();
        $expected = (string)$session->bling_state;
        $session->unset('bling_state');
        $given = static fn(string $name): string => is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
        if ($expected === '' || !hash_equals($expected, $given('state')) || $given('code') === '') {
            $this->message->warning('O Bling não foi conectado. Quando quiser, tente de novo.')->flash();
        } else {
            try {
                (new Bling())->connect($given('code'));
                Sync::problem('');
                Audit::record('update', 'shop_settings', null, [], ['section' => 'bling', 'acao' => 'conectar']);
                $this->message->success('Bling conectado. Escolha abaixo o que sincronizar.')->flash();
            } catch (\RuntimeException $exception) {
                $this->message->error($exception->getMessage())->flash();
            }
        }
        redirect(self::SCREEN);
    }

    /** Nota fiscal de um pedido, na tela do pedido. */
    public function invoice(array $data): void
    {
        $user = $this->guard('shop.orders');
        $order = Orders::find((int)($data['id'] ?? 0));
        if (!$order) {
            redirect('/painel/loja/pedidos');
            return;
        }
        $id = (int)$order->id;
        $this->respond($data, function () use ($data, $id, $user): array {
            switch ($data['action'] ?? '') {
                case 'save':
                    Invoices::save($id, $this->text($data, 'number', 20), $this->text($data, 'key', 80), $this->files(), (int)$user->id);
                    $this->message->success('Nota fiscal guardada no pedido.')->flash();
                    break;
                case 'remove':
                    Invoices::remove($id, (int)$user->id);
                    break;
                case 'issue':
                    $this->message->success(Sync::issue($id))->flash();
                    break;
                case 'send':
                    Sync::queue($id);
                    $this->message->success('O pedido voltou para a fila e segue para o Bling em até um minuto.')->flash();
                    break;
                case 'skip':
                    Sync::skip($id);
                    break;
                case 'refresh':
                    $this->reach(static fn() => Sync::refresh($id));
                    break;
                default:
                    throw new ShopException('Ação desconhecida.');
            }
            Audit::record('update', 'shop_orders', $id, [], ['nota' => $data['action']]);
            return ['redirect' => url("/painel/loja/pedido/{$id}#nota")];
        });
    }

    public function invoiceFile(array $data): void
    {
        $this->guard('shop.orders');
        $order = Orders::find((int)($data['id'] ?? 0));
        if (!$order || !Invoices::send($order, (string)($data['kind'] ?? ''))) {
            redirect('/painel/loja/pedidos');
        }
    }

    /** @return array<string,string> */
    private function files(): array
    {
        $files = [];
        foreach (array_keys(Invoices::TYPES) as $kind) {
            $file = $_FILES[$kind] ?? null;
            if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 3145728) {
                throw new ShopException('O arquivo não chegou inteiro. Cada um pode ter até 3 MB.');
            }
            $files[$kind] = (string)file_get_contents($file['tmp_name']);
        }
        return $files;
    }

    private function requireAccount(): void
    {
        if (!(new Bling())->connected()) {
            throw new ShopException('Conecte primeiro a conta do Bling.');
        }
    }

    /** Conversa com o ERP a pedido da pessoa, com o motivo da falha na tela. */
    private function reach(callable $work): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            throw new ShopException($exception->getMessage());
        }
    }
}
