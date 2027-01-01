-- Quantos textos de produto a IA escreve por mês em cada plano. Zero deixa o plano sem a IA.
ALTER TABLE plans ADD ai_products INT UNSIGNED NOT NULL DEFAULT 0 AFTER max_team;
UPDATE plans SET ai_products=CASE name WHEN 'Essencial' THEN 30 WHEN 'Profissional' THEN 200 WHEN 'Avançado' THEN 1000 ELSE 0 END;
