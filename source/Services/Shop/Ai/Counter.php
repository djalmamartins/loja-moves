<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Money;
use Source\Services\Shop\Orders;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Wholesale;

/** O balcão: o que o atendente pode consultar. Tudo é só leitura, e só o que o próprio cliente veria na loja. */
final class Counter
{
    private const FOUND = 6;

    /** @var array<int,array{name:string,price:string,url:string,image:?string}> */
    private array $cards = [];
    /** Tudo o que foi respondido nesta vez, para conferir a resposta da IA. */
    private string $said = '';
    public ?string $handoff = null;

    public function __construct(private readonly ?string $email)
    {
    }

    /** @return list<Tool> */
    public function tools(): array
    {
        $text = ['type' => 'string'];
        return [
            new Tool('buscar_produtos', 'Procura produtos à venda por palavras do nome, da marca ou da descrição. Use para qualquer pergunta sobre o que a loja vende. Procure pelo tipo do produto, em poucas palavras, como "vestido preto".', [
                'busca' => $text, 'preco_maximo' => ['type' => 'number', 'description' => 'Em reais. Zero quando o cliente não disse.'],
            ], $this->said(fn(array $in): array => $this->search((string)$in['busca'], (float)$in['preco_maximo']))),
            new Tool('ver_produto', 'Mostra descrição, ficha, tabela de medidas, preço e o que tem em estoque de um produto. Use antes de falar de tamanho, medida, material ou estoque.', [
                'produto' => ['type' => 'integer', 'description' => 'O id que veio na busca.'],
            ], $this->said(fn(array $in): array => $this->product((int)$in['produto']))),
            new Tool('calcular_frete', 'Calcula entrega e prazo para um CEP. Peça o CEP antes, se o cliente não disse.', [
                'cep' => $text, 'produto' => ['type' => 'integer', 'description' => 'O id do produto. Zero usa o carrinho do cliente.'],
            ], $this->said(fn(array $in): array => $this->freight((string)$in['cep'], (int)$in['produto']))),
            new Tool('ver_pedido', 'Mostra a situação de um pedido. Precisa do número do pedido, e o cliente precisa ter escrito nesta conversa o e-mail da compra. Você vê o e-mail como [e-mail]; a loja confere o verdadeiro.', [
                'numero' => $text,
            ], $this->said(fn(array $in): array => $this->order((string)$in['numero']))),
            new Tool('chamar_pessoa', 'Passa a conversa para uma pessoa da loja. Use quando o cliente pedir, quando a resposta não estiver nos dados, e em cancelamento, troca já em andamento, devolução de dinheiro, reclamação ou negociação de preço.', [
                'motivo' => ['type' => 'string', 'description' => 'Resumo em uma frase para a loja, sem dados pessoais.'],
            ], function (array $in): array {
                $this->handoff = mb_substr(Privacy::mask(trim(strip_tags((string)$in['motivo']))), 0, 160) ?: 'O cliente pediu uma pessoa';
                return ['ok' => 'Embaixo da sua resposta aparecem as formas de falar com a loja. Avise que é só escolher uma.'];
            }),
        ];
    }

    public function facts(): string
    {
        return $this->said;
    }

    /** Os produtos que a resposta cita, para mostrar com foto e link. */
    public function cards(string $reply): array
    {
        $named = array_filter($this->cards, static fn(array $card): bool => mb_stripos($reply, $card['name']) !== false);
        return array_slice(array_values($named), 0, 3);
    }

    private function said(\Closure $run): \Closure
    {
        return function (array $in) use ($run): array {
            $result = $run($in);
            $this->said .= "\n" . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return $result;
        };
    }

    private function search(string $typed, float $max): array
    {
        $words = array_slice(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(Privacy::mask($typed)), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        $limit = $max > 0 && !self::hidesPrices() ? ['max' => (int)round($max * 100)] : [];
        $short = array_map(static fn(string $word): string => mb_strlen($word) > 3 ? rtrim($word, 's') : $word, $words);
        $found = [];
        // Primeiro com todas as palavras; se nada servir, com cada uma.
        foreach ([implode(' ', $short), ...(count($short) > 1 ? array_filter($short, static fn(string $word): bool => mb_strlen($word) > 3) : [])] as $search) {
            if ($found = Catalog::listing(['search' => $search] + $limit, 'novidades', self::FOUND)['items']) {
                break;
            }
        }
        if (!$found) {
            return ['produtos' => [], 'aviso' => 'Nenhum produto encontrado. Não diga que a loja tem algo parecido sem procurar de novo.'];
        }
        return ['produtos' => array_map(fn(object $item): array => array_diff_key($this->describe(Catalog::productById((int)$item->id, true)), ['descricao' => 1, 'ficha' => 1, 'medidas' => 1]), $found)];
    }

    private function product(int $id): array
    {
        $product = Catalog::productById($id, true);
        if (!$product || $product->status !== 'active') {
            throw new ShopException('Este produto não está à venda.');
        }
        return $this->describe($product);
    }

    private function describe(object $product): array
    {
        $prices = array_map(static fn(object $variant): int => Money::cents($variant->price), $product->variants);
        $price = self::hidesPrices() ? 'sob consulta com a loja' : ($prices ? (min($prices) === max($prices) ? '' : 'a partir de ') . Money::format(min($prices)) : 'sem preço');
        $image = $product->images[0]->path ?? null;
        $this->cards[(int)$product->id] = ['name' => $product->name, 'price' => self::hidesPrices() ? '' : $price, 'url' => url("/produto/{$product->slug}"), 'image' => $image ? image($image, 160, 160) : null];
        $variants = [];
        foreach (array_slice($product->variants, 0, 40) as $variant) {
            $variants[] = ['opcao' => Catalog::optionsLabel($variant->options) ?: 'única', 'tem' => $variant->available > 0] + (min($prices) === max($prices) || self::hidesPrices() ? [] : ['preco' => Money::format(Money::cents($variant->price))]);
        }
        $plain = static fn(?string $html): string => mb_substr(trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string)$html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 2500);
        return array_filter(['id' => (int)$product->id, 'nome' => $product->name, 'resumo' => (string)$product->subtitle, 'marca' => (string)$product->brand, 'preco' => $price, 'opcoes' => $variants, 'descricao' => $plain($product->description), 'ficha' => $product->attributes, 'medidas' => $product->size_chart]);
    }

    private function freight(string $zipcode, int $productId): array
    {
        if (self::hidesPrices()) {
            throw new ShopException('Nesta loja a entrega é combinada com uma pessoa.');
        }
        if (RateLimit::exceeded('freight', 60, 600)) {
            throw new ShopException('Muitas consultas de frete. Peça para tentar daqui a alguns minutos.');
        }
        $zipcode = Freight::zipcode($zipcode);
        $variants = $productId ? Catalog::productById($productId, true)?->variants ?? [] : [];
        $summary = $productId ? ($variants ? Cart::preview((int)$variants[0]->id) : null) : Cart::current()->summary();
        if (!$summary?->items) {
            throw new ShopException($productId ? 'Produto não encontrado.' : 'O carrinho está vazio. Pergunte para qual produto é o frete.');
        }
        $quotes = Freight::quotes($zipcode, $summary);
        return $quotes ? ['para' => Freight::state($zipcode), 'opcoes' => array_map(static fn(object $quote): array => ['entrega' => $quote->label, 'preco' => $quote->price ? Money::format($quote->price) : 'Grátis', 'prazo' => $quote->deadline()], $quotes)] : ['aviso' => 'A loja não entrega nesse CEP.'];
    }

    private function order(string $number): array
    {
        if ($this->email === null) {
            throw new ShopException('Falta o e-mail da compra. Peça ao cliente.');
        }
        if (RateLimit::exceeded('track', 10, 900)) {
            throw new ShopException('Muitas tentativas. Peça para tentar daqui a 15 minutos.');
        }
        $order = Db::one('SELECT * FROM shop_orders WHERE number=:n AND customer_email=:e', ['n' => mb_strtoupper(trim($number)), 'e' => $this->email]);
        if (!$order) {
            throw new ShopException('Não há pedido com esse número e esse e-mail. Peça para conferir os dois.');
        }
        $day = static fn(?string $date): string => $date ? date('d/m/Y', strtotime($date)) : '';
        return array_filter([
            'pedido' => $order->number, 'situacao' => Orders::LABELS[$order->status] ?? $order->status, 'feito_em' => $day($order->created_at), 'pago_em' => $day($order->paid_at), 'enviado_em' => $day($order->shipped_at), 'entregue_em' => $day($order->delivered_at),
            'entrega' => (string)$order->shipping_label, 'prazo_informado_na_compra' => $order->shipping_days ? "{$order->shipping_days} dias úteis" : '', 'rastreio' => (string)$order->tracking_code,
            'itens' => array_map(static fn(object $item): string => "{$item->quantity} x {$item->name}", Orders::items((int)$order->id)),
        ]);
    }

    private static function hidesPrices(): bool
    {
        return Wholesale::hidden() || Layouts::quotes();
    }
}
