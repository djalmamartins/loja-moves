-- Ponto da foto que nunca é cortado, em % da largura e da altura, no computador e no celular. Vazio: o do layout.
-- fit: como a arte ocupa o topo quando a loja escolhe uma altura: 'auto', 'cover' (preenche) ou 'whole' (inteira, com o fundo dela em volta).
ALTER TABLE slides
  ADD COLUMN focus VARCHAR(7) NULL AFTER cover_mobile, ADD COLUMN focus_mobile VARCHAR(7) NULL AFTER focus, ADD COLUMN fit VARCHAR(5) NOT NULL DEFAULT 'auto' AFTER focus_mobile;
