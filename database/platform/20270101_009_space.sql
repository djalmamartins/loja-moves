-- Espaço em disco por plano, em MB. Vazio não limita.
ALTER TABLE plans ADD max_space INT UNSIGNED NULL AFTER max_team;
-- Pontos de partida, para a Moves trocar pelo painel: 2, 10 e 30 GB.
UPDATE plans SET max_space=CASE name WHEN 'Essencial' THEN 2048 WHEN 'Profissional' THEN 10240 WHEN 'Avançado' THEN 30720 END;

-- O pacote que o lojista compra quando o espaço do plano acaba: tamanho, em MB, e preço por mês.
ALTER TABLE platform_settings ADD pack_space INT UNSIGNED NOT NULL DEFAULT 10240, ADD pack_price DECIMAL(10,2) NOT NULL DEFAULT 19.90;

-- extra_space é o contratado na assinatura, e gift_space, o que a Moves liberou por conta dela, os dois em MB.
-- space_used é o que conta para o plano, e space_total, tudo o que a loja ocupa no servidor, os dois em bytes.
-- space_notice é o último aviso enviado: 80 ou 100 por cento.
ALTER TABLE tenants ADD extra_space INT UNSIGNED NOT NULL DEFAULT 0, ADD gift_space INT UNSIGNED NOT NULL DEFAULT 0,
  ADD space_used BIGINT UNSIGNED NULL, ADD space_total BIGINT UNSIGNED NULL, ADD space_at DATETIME NULL, ADD space_notice TINYINT UNSIGNED NOT NULL DEFAULT 0;

-- price continua sendo o valor cheio. extra_price é a parte dele que paga o espaço. Os next_ guardam o que o lojista aceitou na tela.
ALTER TABLE subscriptions ADD extra_space INT UNSIGNED NOT NULL DEFAULT 0 AFTER price, ADD extra_price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER extra_space,
  ADD next_price DECIMAL(10,2) NULL AFTER next_plan_id, ADD next_extra_space INT UNSIGNED NULL AFTER next_price, ADD next_extra_price DECIMAL(10,2) NULL AFTER next_extra_space;
