-- Quantas conversas por mês o atendente com IA responde em cada plano. Zero deixa o plano sem o atendente.
ALTER TABLE plans ADD ai_chats INT UNSIGNED NOT NULL DEFAULT 0 AFTER ai_products;
UPDATE plans SET ai_chats=CASE name WHEN 'Essencial' THEN 30 WHEN 'Profissional' THEN 150 WHEN 'Avançado' THEN 500 ELSE 0 END;
