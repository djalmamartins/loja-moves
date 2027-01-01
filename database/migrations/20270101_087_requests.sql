-- Pedidos sobre dados pessoais, com a data em que chegaram, o prazo e a resposta.
CREATE TABLE shop_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, protocol VARCHAR(20) NOT NULL, kind VARCHAR(20) NOT NULL, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL,
  message VARCHAR(1500) NOT NULL DEFAULT '', due_at DATE NOT NULL, answer VARCHAR(1500) NULL, closed_at DATETIME NULL, closed_by INT UNSIGNED NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_request_protocol (protocol), KEY idx_shop_request_open (closed_at, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
