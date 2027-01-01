-- Venda pela conversa: o lojista monta o pedido no painel e manda um link, ou registra o que já recebeu.
-- O link usa um carrinho próprio. agreed_total é o valor dos produtos combinado com o cliente, que não sobe enquanto o link vale.
-- held diz que as peças do carrinho já estão reservadas no estoque.
ALTER TABLE shop_carts ADD COLUMN agreed_total DECIMAL(12,2) NULL, ADD COLUMN held TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE shop_orders ADD COLUMN manual_discount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER promo_label,
  ADD COLUMN sale_origin VARCHAR(20) NULL AFTER channel, ADD COLUMN created_by INT UNSIGNED NULL AFTER sale_origin;
CREATE TABLE shop_sale_links (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, token CHAR(40) NOT NULL, form_key CHAR(32) NOT NULL,
  status ENUM('open','ordered','cancelled','expired') NOT NULL DEFAULT 'open', origin VARCHAR(20) NOT NULL,
  cart_id INT UNSIGNED NULL, order_id INT UNSIGNED NULL, user_id INT UNSIGNED NULL COMMENT 'conta do cliente', created_by INT UNSIGNED NULL,
  customer_json TEXT NOT NULL, items_json TEXT NOT NULL COMMENT 'peças como estavam ao criar', delivery VARCHAR(20) NOT NULL, quote_json VARCHAR(500) NULL,
  products_total DECIMAL(12,2) NOT NULL, manual_discount DECIMAL(12,2) NOT NULL DEFAULT 0, message VARCHAR(500) NULL COMMENT 'o cliente vê', note VARCHAR(500) NULL COMMENT 'só a equipe vê',
  expires_at DATETIME NOT NULL, opened_at DATETIME NULL, closed_at DATETIME NULL, closed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_sale_token (token), UNIQUE KEY uq_shop_sale_form (form_key), KEY idx_shop_sale_status (status, expires_at), KEY idx_shop_sale_author (created_by, id), KEY idx_shop_sale_cart (cart_id), KEY idx_shop_sale_order (order_id),
  CONSTRAINT fk_shop_sale_cart FOREIGN KEY (cart_id) REFERENCES shop_carts (id) ON DELETE SET NULL,
  CONSTRAINT fk_shop_sale_order FOREIGN KEY (order_id) REFERENCES shop_orders (id) ON DELETE SET NULL,
  CONSTRAINT fk_shop_sale_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO access_permissions (name,slug,group_name,description) VALUES
('Vender pela conversa','shop.sales','Loja','Montar pedido, mandar link de pagamento e registrar venda recebida por fora'),
('Vender sem limite de desconto','shop.sales.free','Loja','Passar do desconto máximo, combinar o valor do frete e mudar o limite da loja')
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO access_roles (name,slug,level,description) VALUES
('Vendas','sales',20,'Monta pedidos e vê só as próprias vendas, até o limite de desconto da loja')
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug IN ('shop.sales','shop.sales.free') WHERE r.slug IN ('developer','super_admin','client_admin');
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug='shop.sales' WHERE r.slug IN ('manager','operator');
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug IN ('studio.access','dashboard.view','shop.sales') WHERE r.slug='sales';
-- Quem foi impedido de mexer em pedidos continua impedido de criar um.
INSERT IGNORE INTO access_user_overrides (user_id,permission_id,effect,assigned_by)
SELECT o.user_id,n.id,o.effect,o.assigned_by FROM access_user_overrides o JOIN access_permissions p ON p.id=o.permission_id AND p.slug='shop.orders' JOIN access_permissions n ON n.slug='shop.sales' WHERE o.effect='deny';
