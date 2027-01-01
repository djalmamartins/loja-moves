-- O vale é forma de pagamento: o pedido guarda quanto dele pagou os produtos e quanto pagou a entrega.
ALTER TABLE shop_orders
  ADD voucher TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'compra de um vale-presente',
  ADD voucher_products DECIMAL(12,2) NOT NULL DEFAULT 0 COMMENT 'parte de credit_used paga com vale', ADD voucher_shipping DECIMAL(12,2) NOT NULL DEFAULT 0;
-- O que voltou ao saldo num cancelamento, para um pagamento atrasado poder usar os mesmos vales.
ALTER TABLE shop_credit_uses ADD returned DECIMAL(12,2) NOT NULL DEFAULT 0;
