-- O que recebeu desconto em cada pedido, para a devolução dividir igual mesmo se a loja mudar as promoções depois.
ALTER TABLE shop_order_items ADD promo TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE shop_orders ADD pix_promo TINYINT(1) NOT NULL DEFAULT 0;
