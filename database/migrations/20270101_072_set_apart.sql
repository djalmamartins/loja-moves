-- A escolha de vender cada parte também separada, guardada no conjunto: num rascunho, a situação das peças não diz qual foi.
ALTER TABLE shop_bundles ADD COLUMN apart TINYINT(1) NOT NULL DEFAULT 1 AFTER match_option;
UPDATE shop_bundles b SET b.apart=0 WHERE b.whole=1 AND EXISTS (SELECT 1 FROM shop_bundle_items i JOIN shop_products p ON p.id=i.product_id AND p.status='set' WHERE i.bundle_id=b.id);
