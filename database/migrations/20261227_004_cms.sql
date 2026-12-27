-- Conteúdo do site gerido pelo CMS: ordem dos destaques e descrição das páginas para buscadores.

ALTER TABLE slides ADD sort_order INT NOT NULL DEFAULT 0 AFTER position;
UPDATE slides s JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY post_at DESC, id) place FROM slides) o ON o.id=s.id SET s.sort_order=o.place;

ALTER TABLE pages ADD description VARCHAR(255) NULL AFTER uri;

UPDATE notifications_categories SET title='Painel' WHERE uri='studio';
UPDATE notifications SET link=REPLACE(link, '/studio/', '/painel/') WHERE link LIKE '%/studio/%';
