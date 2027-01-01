-- O vale da devolução usa o mesmo saldo do cashback. Um pedido passa a poder ter o cashback dele e mais um vale por devolução.
ALTER TABLE shop_credits
  ADD COLUMN source VARCHAR(40) NOT NULL DEFAULT 'cashback' COMMENT 'cashback ou o número da devolução' AFTER order_id,
  ADD UNIQUE KEY uq_shop_credit_source (order_id, source),
  DROP INDEX uq_shop_credit_order;
