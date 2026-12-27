-- Estrutura base do Organic Code usada pela loja: usuários, conteúdo, configurações e registros.
-- O dump original do Organic Code nunca foi versionado; estas tabelas foram derivadas dos models.

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(120) NOT NULL, last_name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL, document VARCHAR(20) NOT NULL, password VARCHAR(255) NOT NULL,
  level INT NOT NULL DEFAULT 1, forget VARCHAR(255) NULL, genre VARCHAR(20) NULL, datebirth DATE NULL,
  phone_cell VARCHAR(20) NULL, photo VARCHAR(255) NULL, status VARCHAR(20) NOT NULL DEFAULT 'registered',
  privacy VARCHAR(20) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email), UNIQUE KEY uq_users_document (document)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_address (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, users_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NULL, code VARCHAR(9) NOT NULL, city VARCHAR(255) NOT NULL, state CHAR(2) NOT NULL,
  district VARCHAR(255) NOT NULL, street VARCHAR(255) NOT NULL, number VARCHAR(255) NOT NULL, complement VARCHAR(255) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'main',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_address_user (users_id), CONSTRAINT fk_address_user FOREIGN KEY (users_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, mode INT NULL DEFAULT 1,
  site_name VARCHAR(255) NULL,
  site_title VARCHAR(255) NULL,
  site_desc TEXT NULL,
  site_photo VARCHAR(255) NULL,
  site_logo_svg VARCHAR(255) NULL,
  site_icon VARCHAR(255) NULL,
  site_favicon VARCHAR(255) NULL,
  site_lang VARCHAR(255) NULL,
  site_domain VARCHAR(255) NULL,
  site_domain_ssl VARCHAR(255) NULL,
  site_domain_off VARCHAR(255) NULL,
  site_street VARCHAR(255) NULL,
  site_phone VARCHAR(255) NULL,
  site_whatsapp VARCHAR(255) NULL,
  site_number VARCHAR(255) NULL,
  site_complement VARCHAR(255) NULL,
  site_city VARCHAR(255) NULL,
  site_state VARCHAR(255) NULL,
  site_code VARCHAR(255) NULL,
  site_district VARCHAR(255) NULL,
  view_theme VARCHAR(255) NULL,
  view_support VARCHAR(255) NULL,
  view_app VARCHAR(255) NULL,
  view_erp VARCHAR(255) NULL,
  view_admin VARCHAR(255) NULL,
  view_mail VARCHAR(255) NULL,
  view_upkeep VARCHAR(255) NULL,
  upload_dir VARCHAR(255) NULL,
  upload_image VARCHAR(255) NULL,
  upload_file VARCHAR(255) NULL,
  upload_media VARCHAR(255) NULL,
  image_cache VARCHAR(255) NULL,
  image_size VARCHAR(255) NULL,
  image_jpg VARCHAR(255) NULL,
  image_png VARCHAR(255) NULL,
  mail_host VARCHAR(255) NULL,
  mail_port VARCHAR(255) NULL,
  mail_user VARCHAR(255) NULL,
  mail_pass VARCHAR(255) NULL,
  mail_name VARCHAR(255) NULL,
  mail_address VARCHAR(255) NULL,
  mail_suport VARCHAR(255) NULL,
  mail_lang VARCHAR(255) NULL,
  mail_html VARCHAR(255) NULL,
  mail_auth VARCHAR(255) NULL,
  mail_secure VARCHAR(255) NULL,
  mail_charset VARCHAR(255) NULL,
  pay_mode VARCHAR(255) NULL,
  pay_live VARCHAR(255) NULL,
  pay_test VARCHAR(255) NULL,
  pay_back VARCHAR(255) NULL,
  social_tw_creator VARCHAR(255) NULL,
  social_tw_publisher VARCHAR(255) NULL,
  social_fb_app VARCHAR(255) NULL,
  social_fb_page VARCHAR(255) NULL,
  social_fb_author VARCHAR(255) NULL,
  social_google_page VARCHAR(255) NULL,
  social_google_author VARCHAR(255) NULL,
  social_instagram_page VARCHAR(255) NULL,
  social_youtube_page VARCHAR(255) NULL,
  social_linkedin_page VARCHAR(255) NULL,
  timezone_set VARCHAR(255) NULL,
  access_studio TINYINT(1) NOT NULL DEFAULT 1, access_erp TINYINT(1) NOT NULL DEFAULT 0, access_app TINYINT(1) NOT NULL DEFAULT 0,
  access_site TINYINT(1) NOT NULL DEFAULT 1, access_support TINYINT(1) NOT NULL DEFAULT 0
) ROW_FORMAT=DYNAMIC ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, uri VARCHAR(255) NOT NULL,
  description TEXT NOT NULL, cover VARCHAR(255) NULL, type VARCHAR(20) NOT NULL DEFAULT 'post',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_categories_uri (uri)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  author INT UNSIGNED NULL,
  title VARCHAR(255) NOT NULL,
  uri VARCHAR(255) NOT NULL,
  content MEDIUMTEXT NOT NULL,
  cover VARCHAR(255) NULL,
  video VARCHAR(50) NULL,
  views INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  post_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL,
  UNIQUE KEY uq_pages_uri (uri), KEY idx_pages_status (status, post_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE posts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  author INT UNSIGNED NULL,
  category INT UNSIGNED NULL,
  subtitle VARCHAR(500) NOT NULL,
  title VARCHAR(255) NOT NULL,
  uri VARCHAR(255) NOT NULL,
  content MEDIUMTEXT NOT NULL,
  cover VARCHAR(255) NULL,
  video VARCHAR(50) NULL,
  views INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  post_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL,
  UNIQUE KEY uq_posts_uri (uri), KEY idx_posts_status (status, post_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE slides (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  author INT UNSIGNED NULL,
  category INT UNSIGNED NULL,
  subtitle VARCHAR(500) NULL,
  link VARCHAR(255) NULL,
  button VARCHAR(60) NULL,
  position VARCHAR(10) NOT NULL DEFAULT 'left',
  title VARCHAR(255) NOT NULL,
  uri VARCHAR(255) NOT NULL,
  content MEDIUMTEXT NOT NULL,
  cover VARCHAR(255) NULL,
  video VARCHAR(50) NULL,
  views INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  post_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL,
  UNIQUE KEY uq_slides_uri (uri), KEY idx_slides_status (status, post_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faq_channels (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, channel VARCHAR(255) NOT NULL, description VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faq_questions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, channel_id INT UNSIGNED NOT NULL, question VARCHAR(255) NOT NULL,
  response TEXT NOT NULL, support_link VARCHAR(255) NULL, order_by INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_question_channel FOREIGN KEY (channel_id) REFERENCES faq_channels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, uri VARCHAR(255) NOT NULL,
  description VARCHAR(255) NOT NULL, type VARCHAR(20) NOT NULL, cover VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, message_id INT UNSIGNED NULL, source_log_id INT UNSIGNED NULL,
  users_id INT UNSIGNED NULL, category INT UNSIGNED NULL, image VARCHAR(255) NOT NULL, title VARCHAR(255) NOT NULL, body TEXT NULL,
  severity VARCHAR(20) NOT NULL DEFAULT 'info', link VARCHAR(255) NOT NULL, view TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME NULL, expires_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_notifications_user (users_id, view)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notification_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, sender_id INT UNSIGNED NULL, title VARCHAR(255) NOT NULL, body TEXT NOT NULL,
  audience VARCHAR(30) NOT NULL DEFAULT 'all', target_user_id INT UNSIGNED NULL, severity VARCHAR(20) NOT NULL DEFAULT 'info',
  delivery_channels VARCHAR(20) NOT NULL DEFAULT 'system', link VARCHAR(255) NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft',
  scheduled_at DATETIME NULL, expires_at DATETIME NULL, delivered_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_messages_status (status, scheduled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mail_queue (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, notification_message_id INT UNSIGNED NULL, source_log_id INT UNSIGNED NULL,
  users_id INT UNSIGNED NULL, subject VARCHAR(255) NOT NULL, body MEDIUMTEXT NOT NULL, attachments_json TEXT NULL,
  from_email VARCHAR(255) NOT NULL, from_name VARCHAR(255) NOT NULL, recipient_email VARCHAR(255) NOT NULL, recipient_name VARCHAR(255) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending', scheduled_at DATETIME NULL, attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 3, last_attempt_at DATETIME NULL, next_attempt_at DATETIME NULL,
  error_message VARCHAR(500) NULL, failed_at DATETIME NULL, cancelled_at DATETIME NULL, sent_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_mail_dispatch (status, scheduled_at, next_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, incident_id VARCHAR(32) NULL, request_id VARCHAR(32) NULL, users_id INT UNSIGNED NULL,
  level ENUM('debug','info','notice','warning','error','critical','alert','emergency') NOT NULL DEFAULT 'info',
  channel VARCHAR(80) NOT NULL DEFAULT 'application', event_type VARCHAR(100) NULL, code VARCHAR(100) NULL, ip VARCHAR(45) NULL,
  msg TEXT NOT NULL, exception_class VARCHAR(255) NULL, file VARCHAR(500) NULL, line INT UNSIGNED NULL, url VARCHAR(500) NULL,
  context_json LONGTEXT NULL, trace LONGTEXT NULL, user_agent VARCHAR(500) NULL, fingerprint CHAR(64) NULL,
  occurrences INT UNSIGNED NOT NULL DEFAULT 1, status ENUM('open','resolved','ignored') NOT NULL DEFAULT 'open',
  first_seen_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP, last_seen_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_by INT UNSIGNED NULL, resolved_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_log_status (level, status), KEY idx_log_channel (channel), KEY idx_log_fingerprint (fingerprint), KEY idx_log_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_session (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, users_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY idx_session_user (users_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_access (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, users INT NOT NULL DEFAULT 1, views INT NOT NULL DEFAULT 1, pages INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE report_online (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user INT UNSIGNED NULL, ip VARCHAR(50) NOT NULL, url VARCHAR(255) NOT NULL,
  agent VARCHAR(500) NOT NULL, pages INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Linha única de configurações. O instalador completa com a identidade do perfil da loja.
INSERT INTO settings (mode, site_lang, view_theme, view_support, view_app, view_erp, view_admin, view_mail, view_upkeep, site_domain_ssl,
  upload_dir, upload_image, upload_file, upload_media, image_cache, image_size, image_jpg, image_png,
  mail_host, mail_port, mail_lang, mail_html, mail_auth, mail_secure, mail_charset, timezone_set)
VALUES (1, 'pt_BR', 'loja', 'default', 'default', 'default', 'studio', 'default', 'loja', '',
  'storage', 'images', 'files', 'medias', 'storage/images/cache', '2000', '75', '5',
  '', '587', 'br', '1', '1', 'tls', 'utf-8', 'America/Sao_Paulo');
