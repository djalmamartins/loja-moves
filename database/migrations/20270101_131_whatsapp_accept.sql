-- O aceite de cada compra. O telefone só entra no carrinho de quem marcou que quer o lembrete.
ALTER TABLE shop_orders ADD COLUMN whatsapp TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'o cliente pediu avisos deste pedido';
ALTER TABLE shop_carts ADD COLUMN phone VARCHAR(20) NULL, ADD KEY idx_shop_cart_phone (phone, updated_at);
