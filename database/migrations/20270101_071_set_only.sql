-- "set" é a peça à venda só dentro do conjunto: não aparece sozinha na loja, na busca nem nos marketplaces.
ALTER TABLE shop_products MODIFY status ENUM('draft','active','archived','set') NOT NULL DEFAULT 'draft';
