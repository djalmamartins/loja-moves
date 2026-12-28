-- Etiquetas de envio compradas pelo painel. Uma cancelada fica no histórico e libera o pedido para outra.
-- cart: no carrinho da transportadora, sem custo. buying: compra pedida e ainda sem resposta certa.

CREATE TABLE shop_shipments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, provider VARCHAR(40) NOT NULL,
  sandbox TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'feita no ambiente de testes da transportadora',
  external_id VARCHAR(80) NOT NULL, protocol VARCHAR(80) NULL, service VARCHAR(80) NOT NULL, label VARCHAR(160) NOT NULL,
  status ENUM('cart','buying','paid','generated','posted','delivered','undelivered','cancelled') NOT NULL DEFAULT 'cart',
  price DECIMAL(12,2) NOT NULL, invoice_key CHAR(44) NULL, tracking_code VARCHAR(80) NULL, tracking_url VARCHAR(255) NULL,
  bought_at DATETIME NULL, checked_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_shipment_external (provider, external_id), KEY idx_shop_shipment_order (order_id), KEY idx_shop_shipment_check (status, checked_at),
  CONSTRAINT fk_shop_shipment_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
