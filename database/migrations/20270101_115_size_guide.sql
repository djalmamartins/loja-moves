-- O que a tabela de medidas do produto mostra: auto deixa a loja reconhecer, body são medidas do corpo, off são da peça pronta e não geram sugestão.
ALTER TABLE shop_products ADD size_guide ENUM('auto','body','off') NOT NULL DEFAULT 'auto' AFTER size_chart_json;
