-- Vários sites no mesmo painel e módulos de ligar e desligar em cada um.

CREATE TABLE sites (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  kind VARCHAR(60) NOT NULL DEFAULT 'Site',
  color CHAR(7) NOT NULL DEFAULT '#7411b8',
  profile VARCHAR(60) NULL COMMENT 'Arquivo em config/lojas. Vazio usa o STORE_PROFILE da instalação.',
  title VARCHAR(160) NULL,
  description VARCHAR(255) NULL,
  phone VARCHAR(30) NULL,
  whatsapp VARCHAR(30) NULL,
  email VARCHAR(190) NULL,
  is_main TINYINT(1) NOT NULL DEFAULT 0,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_domains (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  domain VARCHAR(190) NOT NULL,
  position INT NOT NULL DEFAULT 0 COMMENT 'O primeiro é o endereço usado nos links.',
  UNIQUE KEY uq_site_domain (domain),
  CONSTRAINT fk_domain_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_modules (
  site_id INT UNSIGNED NOT NULL,
  module VARCHAR(60) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (site_id, module),
  CONSTRAINT fk_module_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Uma linha por módulo ligado. Desligar apaga só a linha, nunca os dados do módulo.';

CREATE TABLE site_settings (
  site_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  value MEDIUMTEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (site_id, name),
  CONSTRAINT fk_setting_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_contents (
  kind VARCHAR(20) NOT NULL COMMENT 'page, post, slide ou faq',
  item_id INT UNSIGNED NOT NULL,
  site_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (kind, item_id, site_id),
  KEY idx_content_site (site_id, kind),
  CONSTRAINT fk_content_site FOREIGN KEY (site_id) REFERENCES sites (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O site que já existe vira o principal, com tudo o que ele já usava.
INSERT INTO sites (id, name, kind, is_main, enabled) SELECT 1, COALESCE(NULLIF(site_name,''),'Site principal'), 'Loja virtual', 1, 1 FROM settings LIMIT 1;
INSERT INTO site_modules (site_id, module) VALUES
(1,'inicial'),(1,'destaques'),(1,'landings'),(1,'reels'),(1,'menus'),(1,'paginas'),(1,'politicas'),(1,'blog'),(1,'faq'),(1,'aparencia'),
(1,'layouts'),(1,'pedidos'),(1,'vendaconversa'),(1,'saidas'),(1,'vales'),(1,'trocas'),(1,'produtos'),(1,'categorias'),(1,'importar'),(1,'tamanhos'),
(1,'avaliacoes'),(1,'compradores'),(1,'atacado'),(1,'promocoes'),(1,'metas'),(1,'cupons'),(1,'indicacoes'),(1,'redes'),(1,'carrinhos'),(1,'avisoszap'),
(1,'roletas'),(1,'novidades'),(1,'campanhas'),(1,'checkout'),(1,'pagfrete'),(1,'canais'),(1,'bling'),(1,'atendente'),(1,'enderecos'),(1,'relatorios'),
(1,'avisos'),(1,'log');
INSERT INTO site_contents (kind, item_id, site_id) SELECT 'page', id, 1 FROM pages;
INSERT INTO site_contents (kind, item_id, site_id) SELECT 'post', id, 1 FROM posts;
INSERT INTO site_contents (kind, item_id, site_id) SELECT 'slide', id, 1 FROM slides;
INSERT INTO site_contents (kind, item_id, site_id) SELECT 'faq', id, 1 FROM faq_questions;
INSERT INTO site_settings (site_id, name, value) SELECT 1, name, value FROM shop_settings WHERE name LIKE 'site.%' OR name LIKE 'layout.%' OR name LIKE 'banners.%';
DELETE FROM shop_settings WHERE name LIKE 'site.%' OR name LIKE 'layout.%' OR name LIKE 'banners.%';

-- Página inicial, landing pages e visuais são de cada site. O que já existe é do principal.
ALTER TABLE shop_home_versions ADD site_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id, DROP KEY idx_shop_home_status, ADD KEY idx_shop_home_status (site_id, landing_id, status, id);
ALTER TABLE shop_landings ADD site_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id, ADD KEY idx_shop_landing_site (site_id, active);
ALTER TABLE shop_looks ADD site_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id, DROP KEY idx_shop_looks_area, ADD KEY idx_shop_looks_area (site_id, area, layout, is_current);

-- Dois sites podem ter o mesmo endereço, como /p/sobre. Quem confere é Source\Services\Sites\Contents.
ALTER TABLE pages DROP INDEX uq_pages_uri, ADD INDEX idx_pages_uri (uri);
ALTER TABLE posts DROP INDEX uq_posts_uri, ADD INDEX idx_posts_uri (uri);

ALTER TABLE report_access ADD site_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id, ADD INDEX idx_access_site (site_id, created_at);

INSERT INTO access_permissions (name,slug,group_name,description) VALUES
('Gerenciar sites e módulos','sites.manage','Sistema','Cadastrar sites, domínios e ligar ou desligar módulos'),
('Ver o Meu Negócio','finance.view','Minha empresa','Consultar o financeiro da empresa'),
('Alterar o Meu Negócio','finance.manage','Minha empresa','Lançar, pagar e fechar o mês'),
('Ver o Meu Comercial','crm.view','Minha empresa','Consultar contatos e vendas'),
('Alterar o Meu Comercial','crm.manage','Minha empresa','Cadastrar contatos, mover vendas e ajustar o funil'),
('Ver o Meu RH','hr.view','Minha empresa','Consultar a equipe'),
('Ver salários','hr.pay','Minha empresa','Consultar salários, custos e pagamentos da equipe'),
('Alterar o Meu RH','hr.manage','Minha empresa','Cadastrar a equipe, férias e pagamentos')
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug IN ('sites.manage','finance.view','finance.manage','crm.view','crm.manage','hr.view','hr.pay','hr.manage') WHERE r.slug IN ('developer','super_admin','client_admin');
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug IN ('crm.view','crm.manage') WHERE r.slug='manager';
