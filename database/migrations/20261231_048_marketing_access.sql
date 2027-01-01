-- Acesso para quem cuida do marketing, muitas vezes uma empresa contratada: vê o início e a tela Redes e anúncios.
-- Pedidos, clientes, pagamentos e listas de e-mail continuam fora.
INSERT INTO access_permissions (name,slug,group_name,description) VALUES
('Redes e anúncios','shop.social','Loja','Perfis, pixels, códigos de anúncio e conta do Instagram')
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO access_roles (name,slug,level,description) VALUES
('Marketing','marketing',20,'Redes, pixels e anúncios, sem ver pedidos nem clientes')
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug='shop.social' WHERE r.slug IN ('developer','super_admin','client_admin');
INSERT IGNORE INTO access_role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM access_roles r JOIN access_permissions p ON p.slug IN ('studio.access','dashboard.view','shop.social') WHERE r.slug='marketing';
-- Quem tinha uma exceção em Integrações, onde estes campos ficavam, mantém o mesmo acesso.
INSERT IGNORE INTO access_user_overrides (user_id,permission_id,effect,assigned_by)
SELECT o.user_id,n.id,o.effect,o.assigned_by FROM access_user_overrides o JOIN access_permissions p ON p.id=o.permission_id AND p.slug='shop.integrations' JOIN access_permissions n ON n.slug='shop.social';
