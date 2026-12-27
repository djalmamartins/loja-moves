-- Imagem própria do destaque para o celular. Sem ela, a loja recorta a imagem grande.

ALTER TABLE slides ADD cover_mobile VARCHAR(255) NULL AFTER cover;
