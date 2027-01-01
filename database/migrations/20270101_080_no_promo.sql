-- Categoria ou produto que não participa de nenhuma promoção. Cada pedido guarda quanto dele conta para o cashback.
ALTER TABLE shop_categories ADD no_promo TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_products ADD no_promo TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_orders ADD cashback_share DECIMAL(7,6) NOT NULL DEFAULT 1;
