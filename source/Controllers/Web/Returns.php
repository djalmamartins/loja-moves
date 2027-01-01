<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\Credits;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\Returns as Service;
use Source\Services\Shop\ShopException;

/** Troca e devolução na página do pedido. Como ela, abre pela chave do endereço, com ou sem conta. */
class Returns extends Base
{
    public function form(array $data): void
    {
        $this->privatePage();
        $order = Orders::byToken((string)$data['token']);
        if (!$order) {
            $this->error(['errcode' => '404']);
            return;
        }
        $left = Service::left($order);
        $reasons = Service::reasons($order);
        $items = array_filter(Orders::items((int)$order->id), static fn(object $i): bool => isset($left[(int)$i->id]));
        $this->page('return', ['title' => "Trocar ou devolver, pedido {$order->number}", 'index' => false], [
            'order' => $order, 'items' => $items, 'left' => $left, 'blocked' => Service::blocked($order), 'unsent' => Service::unsent($order), 'reasons' => $reasons,
            'allowed' => array_map(static fn(string $reason): array => array_keys(Service::resolutions($order, $reason)), array_combine(array_keys($reasons), array_keys($reasons))),
            'swaps' => Service::unsent($order) ? [] : array_map(static fn(object $i): array => Service::swaps($i, true), array_column($items, null, 'id')),
        ]);
    }

    /** A conta ao lado do formulário, refeita a cada escolha. */
    public function quote(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $order = $this->order($data);
            [$reason, $resolution, $pieces] = Service::check($order, $data = self::merge($data));
            $quote = Service::quote($order, $reason, $resolution, $pieces);
            $rows = array_map(static fn(object $line): array => [
                "{$line->quantity}× {$line->item->name}", $resolution === 'exchange' ? 'Troca' : ($line->item->gift ? 'Brinde' : Money::format($line->money + $line->credit)),
                $line->item->gift ? 'volta junto com a peça' : ($resolution !== 'exchange' && $line->price !== $line->money + $line->credit ? 'de ' . Money::format($line->price) . ', com os descontos da compra' : ''),
            ], $quote->lines);
            if ($quote->shipping) {
                $rows[] = ['Frete da entrega', Money::format($quote->shipping), ''];
            }
            $total = $quote->money + $quote->shipping;
            return [
                'rows' => $rows,
                'total' => $resolution === 'exchange' ? null : [$resolution === 'credit' ? 'Vale na loja' : 'Você recebe', Money::format($total)],
                'notes' => array_values(array_filter([
                    $quote->credit ? Money::format($quote->credit) . ' voltam para o seu saldo na loja, porque foi assim que você pagou.' : '',
                    $quote->unsent ? '' : ($quote->freight_by === 'store' ? 'A volta da peça é por conta da loja.' : 'Nesta troca, a volta da peça é por sua conta.'),
                    $resolution === 'exchange' ? 'A troca não tem diferença de preço.' : '',
                ])),
            ];
        });
    }

    public function request(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $order = $this->order($data);
            if (RateLimit::exceeded('return', 10, 3600, $order->public_token)) {
                throw new ShopException('Muitos pedidos seguidos. Tente de novo daqui a uma hora.');
            }
            Service::request($order, self::merge($data), self::photos());
            return ['redirect' => url("/pedido/{$order->public_token}?pedida=1#trocas")];
        });
    }

    /** O que o cliente faz depois: avisa que mandou a peça ou cancela. */
    public function change(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $return = $this->mine($this->order($data), $data);
            match ($data['action'] ?? '') {
                'posted' => Service::posted((int)$return->id, strip_tags(is_string($data['tracking_code'] ?? null) ? $data['tracking_code'] : '')),
                'cancel' => Service::cancel((int)$return->id),
                default => throw new ShopException('Ação desconhecida.'),
            };
            return ['reload' => true];
        });
    }

    public function photo(array $data): void
    {
        $order = Orders::byToken((string)$data['token']);
        $return = $order ? Service::find((int)$data['id']) : null;
        if (!$return || (int)$return->order_id !== (int)$order->id || !Service::sendPhoto((int)$return->id, (int)$data['photo'])) {
            $this->error(['errcode' => '404']);
        }
    }

    /** O vale de uma compra feita sem entrar vai para a conta aberta. Ter o endereço do pedido prova a compra. */
    public function claim(array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $order = $this->order($data);
            $customer = $this->customer() ?? throw new ShopException('Entre na sua conta primeiro.');
            if (!Credits::unclaimed((int)$order->id)) {
                throw new ShopException('Este vale já está em uma conta.');
            }
            Credits::claim((int)$order->id, (int)$customer->id);
            return ['redirect' => url('/conta')];
        });
    }

    private function order(array $data): object
    {
        return Orders::byToken((string)$data['token']) ?? throw new ShopException('Pedido não encontrado.');
    }

    private function mine(object $order, array $data): object
    {
        $return = Service::find((int)$data['id']);
        return $return && (int)$return->order_id === (int)$order->id ? $return : throw new ShopException('Devolução não encontrada.');
    }

    /** A peça vem marcada em "pieces" e, quando há mais de uma unidade, a quantidade vem em "quantity". */
    private static function merge(array $data): array
    {
        $pieces = is_array($data['pieces'] ?? null) ? $data['pieces'] : [];
        foreach ($pieces as $id => $one) {
            $pieces[$id] = is_scalar($data['quantity'][$id] ?? null) ? (int)$data['quantity'][$id] : $one;
        }
        return ['pieces' => $pieces] + $data;
    }

    /** @return list<string> */
    private static function photos(): array
    {
        $photos = [];
        foreach ((array)($_FILES['photos']['error'] ?? []) as $i => $error) {
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $path = (string)$_FILES['photos']['tmp_name'][$i];
            if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($path)) {
                throw new ShopException('Uma das fotos não chegou inteira. Tente com uma foto menor.');
            }
            $photos[] = (string)file_get_contents($path);
        }
        return $photos;
    }
}
