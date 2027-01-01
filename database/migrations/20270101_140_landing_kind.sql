-- Tipo da landing page: 'collection' é a página de uma coleção, que a seção Coleções reúne. Vazio é uma página comum.
ALTER TABLE shop_landings ADD COLUMN kind VARCHAR(12) NOT NULL DEFAULT '' AFTER name;
