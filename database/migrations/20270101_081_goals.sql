-- Metas da compra: brinde com número certo de pedidos, desconto em reais e a conta das vagas em cada pedido.
ALTER TABLE shop_gifts ADD max_orders INT UNSIGNED NULL, ADD used INT UNSIGNED NOT NULL DEFAULT 0, ADD together TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_discount_tiers ADD amount DECIMAL(12,2) NULL AFTER percent;

-- Sem chave estrangeira: o pedido continua sabendo de qual promoção veio o brinde, mesmo se ela for excluída.
ALTER TABLE shop_order_items ADD gift_id INT UNSIGNED NULL, ADD KEY idx_shop_order_item_gift (gift_id);
