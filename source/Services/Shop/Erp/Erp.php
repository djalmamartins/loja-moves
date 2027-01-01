<?php

declare(strict_types=1);

namespace Source\Services\Shop\Erp;

/**
 * Sistema de gestão do lojista. Quem decide quando chamar é Sync; aqui só se fala com o serviço.
 *
 * Uma recusa vira ErpException. Falta de resposta, limite de chamadas e erro do servidor viram RuntimeException, que a fila repete.
 */
interface Erp
{
    public function connected(): bool;

    /** @return string id do cliente, achado pelo documento ou criado. Um cadastro existente não é alterado */
    public function customer(object $order): string;

    /** O pedido já está lá? Usado antes de criar, para uma repetição não duplicar. */
    public function findOrder(object $order): ?string;

    /** @param list<array{id:?string,sku:string,name:string,quantity:int,unit:int}> $lines */
    public function createOrder(object $order, string $customerId, array $lines): string;

    /** Baixa o estoque dos itens do pedido. */
    public function takeStock(string $orderId): void;

    /** Cancela o pedido e, se a baixa foi feita, devolve o estoque. */
    public function cancelOrder(string $orderId, bool $restock): void;

    /** @return object{invoice:?string,shipped:bool,cancelled:bool,tracking:?string} */
    public function order(string $orderId): object;

    /**
     * Vendas de um canal que mudaram a partir do dia $from. waiting: ainda não paga. open: paga. done: atendida.
     *
     * @return object{items:list<object{id:string,number:string,day:string,state:'waiting'|'open'|'done'|'cancelled'}>,more:bool}
     */
    public function sales(string $channelId, string $from, int $page): object;

    /**
     * Venda inteira, com valores em centavos e o endereço nos campos customer_name e ship_* da loja.
     *
     * @return object{id:string,number:string,day:string,state:string,channel:string,items:list<array{id:?string,sku:string,name:string,quantity:int,unit:int}>,shipping:int,total:int,customer:array,invoice:?string,tracking:?string}
     */
    public function sale(string $orderId): object;

    /** Cria a nota a partir do pedido, ainda sem enviar à Sefaz. @return string id da nota */
    public function draftInvoice(string $orderId): string;

    public function sendInvoice(string $invoiceId): void;

    /** @return object{status:'draft'|'waiting'|'issued'|'cancelled'|'refused',number:string,key:string,url:?string,order:string} */
    public function invoice(string $invoiceId): object;

    /** @param list<string> $skus @return array<string,object{id:string,price:int}> por SKU em maiúsculas */
    public function products(array $skus): array;

    /** @param object $variant linha de shop_variants com product_name, brand, ncm e label @return string id do produto */
    public function createProduct(object $variant): string;

    public function setPrice(string $productId, int $cents): void;

    /** @param list<string> $productIds @return array<string,object{physical:int,available:int}> */
    public function balances(array $productIds): array;

    /** Saldo físico absoluto: repetir dá o mesmo resultado. */
    public function setBalance(string $productId, int $quantity): void;

    /** @return object{items:list<object{sku:string,name:string,price:int,gtin:string,simple:bool}>,more:bool} */
    public function catalog(int $page): object;
}
