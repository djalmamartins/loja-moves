-- Venda feita num canal ligado ao ERP do lojista, como Shopee e TikTok Shop. O ERP já baixou as peças, então a loja não mexe no estoque por ela.
ALTER TABLE shop_orders ADD COLUMN stock_elsewhere TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'a baixa e a volta das peças acontecem no ERP' AFTER external_id;
-- 1: levar ao ERP se faltar lá. 2: cadastro já pedido ao ERP, falta gravar o saldo.
ALTER TABLE shop_erp_products ADD COLUMN seed TINYINT NOT NULL DEFAULT 0 COMMENT 'produto que a loja está levando ao ERP' AFTER price;
