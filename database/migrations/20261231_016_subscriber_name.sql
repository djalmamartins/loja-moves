-- Nome de quem entra na lista de novidades, nos layouts que perguntam.
ALTER TABLE shop_subscribers ADD COLUMN name VARCHAR(80) NOT NULL DEFAULT '' AFTER email;
