-- Contatos: de onde cada um veio e se autorizou receber campanha. Quem já estava na lista entrou pelo cadastro de novidades, que diz isso ao lado do botão.
ALTER TABLE shop_subscribers
  ADD COLUMN origin VARCHAR(20) NOT NULL DEFAULT 'newsletter' COMMENT 'newsletter, wheel ou page', ADD COLUMN origin_label VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN marketing TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN consent_at DATETIME NULL, ADD COLUMN left_at DATETIME NULL,
  ADD KEY idx_shop_subscriber_marketing (marketing, id);
UPDATE shop_subscribers SET marketing=1, consent_at=created_at;

-- Cada autorização e cada saída, com o texto que a pessoa leu.
CREATE TABLE shop_contact_consents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, contact_id INT UNSIGNED NOT NULL, granted TINYINT(1) NOT NULL, origin VARCHAR(20) NOT NULL, origin_label VARCHAR(120) NOT NULL DEFAULT '',
  notice VARCHAR(400) NOT NULL DEFAULT '', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_shop_consent_contact (contact_id, id),
  CONSTRAINT fk_shop_consent_contact FOREIGN KEY (contact_id) REFERENCES shop_subscribers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
