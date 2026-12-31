-- Link de primeiro acesso ao painel da Moves: guarda só o embaralhado, vale uma vez e tem prazo.
ALTER TABLE platform_admins ADD link_hash CHAR(64) CHARACTER SET ascii NULL, ADD link_until DATETIME NULL, ADD UNIQUE KEY uq_admins_link (link_hash);
