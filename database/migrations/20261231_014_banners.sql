-- Banners em três lugares, com data para entrar e sair. Os destaques que já existem continuam no carrossel da página inicial.
ALTER TABLE slides
  ADD COLUMN place VARCHAR(20) NOT NULL DEFAULT 'home', ADD COLUMN category_id INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN show_text TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN starts_at DATETIME NULL, ADD COLUMN ends_at DATETIME NULL, ADD KEY idx_slides_place (place, status, sort_order);
