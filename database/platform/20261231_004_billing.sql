-- Planos com limites, mensalidade pelo Mercado Pago e o que acontece com quem atrasa.

ALTER TABLE plans ADD max_products INT UNSIGNED NULL AFTER price, ADD max_team INT UNSIGNED NULL AFTER max_products;

-- Pontos de partida, para a Moves trocar pelo painel. Só entram onde ainda não há plano nenhum.
INSERT INTO plans (name, price, max_products, max_team, description)
SELECT * FROM (SELECT 'Essencial' name, 59.00 price, 100 max_products, 2 max_team, 'Para começar a vender' description
  UNION ALL SELECT 'Profissional', 149.00, 1000, 5, 'Para quem já vende todo dia'
  UNION ALL SELECT 'Avançado', 349.00, NULL, NULL, 'Para catálogo grande e equipe') first
WHERE NOT EXISTS (SELECT 1 FROM plans);
UPDATE platform_settings SET trial_days=14 WHERE trial_days IS NULL;

-- Desligada até a Moves ligar: ninguém é cobrado nem suspenso por atraso.
ALTER TABLE platform_settings ADD billing_on TINYINT(1) NOT NULL DEFAULT 0, ADD grace_days SMALLINT UNSIGNED NOT NULL DEFAULT 7;

-- Chaves da conta da Moves, cifradas. O painel grava e não consegue ler de volta.
CREATE TABLE platform_secrets (
  name VARCHAR(40) CHARACTER SET ascii NOT NULL PRIMARY KEY, value TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- paid_until é o último dia pago; vazio e fora de teste, a loja não é cobrada. late_since é o dia do primeiro aviso de atraso.
-- closed_by diz por que fechou: só o que fechou sozinho reabre sozinho quando o pagamento entra.
ALTER TABLE tenants ADD paid_until DATE NULL AFTER trial_notice, ADD late_since DATE NULL AFTER paid_until, ADD closed_by ENUM('team','trial','late') NULL AFTER late_since;
UPDATE tenants SET closed_by=IF(trial_ends_on<CURDATE(), 'trial', 'team') WHERE status='suspended';

CREATE TABLE subscriptions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL, plan_id INT UNSIGNED NOT NULL, next_plan_id INT UNSIGNED NULL,
  price DECIMAL(10,2) NOT NULL, payer_email VARCHAR(190) NOT NULL,
  status ENUM('new','pending','active','changing','cancelling','cancelled','failed') NOT NULL DEFAULT 'new',
  external_id VARCHAR(80) NULL, link VARCHAR(500) NULL, starts_on DATE NULL, message VARCHAR(500) NULL,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0, next_at DATETIME NULL, checked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- Uma assinatura viva por loja, garantida pelo banco: duas seriam duas cobranças.
  live INT UNSIGNED AS (IF(status IN ('cancelled','failed'), NULL, tenant_id)) STORED,
  UNIQUE KEY uq_subscriptions_live (live), UNIQUE KEY uq_subscriptions_external (external_id), KEY idx_subscriptions_status (status, next_at), KEY idx_subscriptions_tenant (tenant_id, id),
  CONSTRAINT fk_subscriptions_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id), CONSTRAINT fk_subscriptions_plan FOREIGN KEY (plan_id) REFERENCES plans (id), CONSTRAINT fk_subscriptions_next FOREIGN KEY (next_plan_id) REFERENCES plans (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT UNSIGNED NOT NULL, subscription_id INT UNSIGNED NULL, external_id VARCHAR(80) NULL,
  amount DECIMAL(10,2) NOT NULL, status ENUM('pending','paid','refused','refunded') NOT NULL, due_on DATE NOT NULL, covers_until DATE NULL, actor VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invoices_external (external_id), KEY idx_invoices_tenant (tenant_id, due_on),
  CONSTRAINT fk_invoices_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id), CONSTRAINT fk_invoices_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos do Mercado Pago: só dizem que há algo a conferir.
CREATE TABLE billing_notices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  topic VARCHAR(40) NOT NULL, external_id VARCHAR(80) NOT NULL, tries TINYINT UNSIGNED NOT NULL DEFAULT 0, next_at DATETIME NULL,
  UNIQUE KEY uq_notices (topic, external_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
