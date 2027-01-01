-- Políticas da loja: a página que segue o modelo guarda qual é. O texto que a loja tinha escrito fica guardado para poder voltar.
ALTER TABLE pages ADD COLUMN template VARCHAR(20) NULL AFTER uri, ADD COLUMN own_content MEDIUMTEXT NULL AFTER content, ADD UNIQUE KEY uq_pages_template (template);

-- A página que ainda tem o texto com que a loja nasceu passa a seguir o modelo. Quem mudou uma letra continua com o próprio texto.
-- As lojas que já prometiam troca de tamanho em 30 dias continuam prometendo.
INSERT INTO shop_settings (name, value) SELECT 'returns.size_days', '30' FROM pages WHERE uri='trocas-e-devolucoes' AND MD5(content) IN ('a0a4da24f41bd21db4142de4f8b1e140', '7e53d45b0f5f3fa3d7375a851ef29b74')
  ON DUPLICATE KEY UPDATE value=shop_settings.value;
UPDATE pages SET template='trocas' WHERE uri='trocas-e-devolucoes' AND MD5(content) IN
  ('a0a4da24f41bd21db4142de4f8b1e140', '7e53d45b0f5f3fa3d7375a851ef29b74', '9e82131d162542fce459a84f219a0402', 'ad2f10b8761797e39bb5a05a6e8c27f1');
UPDATE pages SET template='termos' WHERE uri='termos' AND MD5(content) IN ('406de827e87b4299358a928a2d541004', 'c3f5b6b01f06375b363bac7da4aaccc0', 'f584d04008caece30f4aa95470da2988');
UPDATE pages SET template='privacidade', title=IF(title='Privacidade', 'Política de privacidade', title) WHERE uri='privacidade' AND MD5(content) IN
  ('0516d3ad5226c66cf88b65e92324acda', '0a7414cf09bdbe858c1f28b3110aad8f', '3655ed33aa6d742ef4a69251301d1502', '45e88dcdcb3e9728221eeea632af51ab', '5125f120c008255300155b906f8e176e', '68ae02de28d2d5d24cd46d79e45ca6e0',
   'aefc016f4809cee0e64b58059b3669a5', 'b3243627f8d5ffbc976ed00fcecfc9a9', 'cb3c4392486dfb24e58f81dcf2a01434', 'de619984d082de62989c87d5564d2330', 'f427ddbf5a8c5e8d68b5f59f92cb897e', 'fcee1e5b7772ba5a45ddc170e6d9e195');
INSERT INTO pages (title, uri, template, content, status) SELECT 'Política de cookies', 'cookies', 'cookies', '', 'post' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM pages WHERE uri='cookies');
