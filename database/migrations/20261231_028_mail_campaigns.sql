-- Campanhas de e-mail. Nada é enviado sem o lojista mandar, e o provedor começa simulado.
CREATE TABLE shop_mail_campaigns (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) NOT NULL, status ENUM('draft','scheduled','sending','paused','done','cancelled') NOT NULL DEFAULT 'draft',
  subject VARCHAR(150) NOT NULL DEFAULT '', content TEXT NOT NULL, audience VARCHAR(20) NOT NULL DEFAULT 'all', simulated TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'como foi enviada',
  note VARCHAR(200) NOT NULL DEFAULT '' COMMENT 'por que parou', send_at DATETIME NULL, started_at DATETIME NULL, finished_at DATETIME NULL, updated_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_mail_campaign_status (status, send_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um envio por contato e campanha. Sem o e-mail: quem é apagado some daqui e os totais ficam.
CREATE TABLE shop_mail_sends (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, campaign_id INT UNSIGNED NOT NULL, contact_id INT UNSIGNED NULL,
  status ENUM('pending','sending','sent','failed','skipped') NOT NULL DEFAULT 'pending', simulated TINYINT(1) NOT NULL DEFAULT 1, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, next_at DATETIME NULL,
  reason VARCHAR(200) NOT NULL DEFAULT '', sent_at DATETIME NULL, clicked_at DATETIME NULL, left_at DATETIME NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_mail_send (campaign_id, contact_id), KEY idx_shop_mail_send_queue (campaign_id, status, next_at), KEY idx_shop_mail_send_contact (contact_id, sent_at), KEY idx_shop_mail_send_month (simulated, sent_at),
  CONSTRAINT fk_shop_mail_send_campaign FOREIGN KEY (campaign_id) REFERENCES shop_mail_campaigns (id) ON DELETE CASCADE,
  CONSTRAINT fk_shop_mail_send_contact FOREIGN KEY (contact_id) REFERENCES shop_subscribers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O envio real só vai para quem clicou no e-mail de confirmação, e nunca para um endereço que devolveu ou reclamou.
ALTER TABLE shop_subscribers
  ADD COLUMN confirmed_at DATETIME NULL, ADD COLUMN confirm_due TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN confirm_sent_at DATETIME NULL,
  ADD COLUMN blocked_at DATETIME NULL, ADD COLUMN blocked_reason VARCHAR(20) NOT NULL DEFAULT '', ADD KEY idx_shop_subscriber_confirm (confirm_due, id);
