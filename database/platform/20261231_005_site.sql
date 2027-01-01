-- Site de vendas da Moveshop: o que ele mostra e quem deixou contato.

-- Cada gravação do painel é uma versão inteira; a mais nova é a que está no site. Sem nenhuma, vale config/site.php.
CREATE TABLE site_versions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  content MEDIUMTEXT NOT NULL, summary VARCHAR(120) NOT NULL, actor VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('store','setup','partner') NOT NULL, status ENUM('new','talking','won','lost') NOT NULL DEFAULT 'new',
  name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(20) NULL,
  model VARCHAR(60) NULL, plan VARCHAR(80) NULL, message VARCHAR(1000) NULL,
  note VARCHAR(1000) NULL, actor VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL,
  KEY idx_leads_status (status, id), KEY idx_leads_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
