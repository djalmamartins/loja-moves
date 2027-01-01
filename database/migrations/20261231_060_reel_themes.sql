-- Tema do vídeo, para as bolinhas acima da fileira.
ALTER TABLE shop_reels ADD COLUMN theme VARCHAR(24) NOT NULL DEFAULT '' AFTER title;
