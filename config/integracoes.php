<?php

/**
 * Integrações que existem no código, para a página do site de vendas.
 *
 * "ready" é o que já foi usado de ponta a ponta. "testing" é o que só rodou com respostas simuladas, como diz
 * docs/INTEGRACOES.md. A situação muda pelo painel da Moves, em Site, Integrações, depois do teste com conta real.
 */
return [
    'pix' => ['name' => 'Pix na sua chave', 'type' => 'Pagamento', 'text' => 'QR Code e código para copiar, sem intermediário. Você confirma o recebimento no painel.', 'status' => 'ready'],
    'google-produtos' => ['name' => 'Lista de produtos para o Google', 'type' => 'Divulgação', 'text' => 'Um arquivo com os produtos da loja, no formato do Google Merchant Center.', 'status' => 'ready'],
    'whatsapp' => ['name' => 'Botão do WhatsApp', 'type' => 'Atendimento', 'text' => 'O cliente abre a conversa com a loja. Nos layouts de serviço, pede o orçamento por ali.', 'status' => 'ready'],
    'videos' => ['name' => 'Vídeos do YouTube e do Vimeo', 'type' => 'Divulgação', 'text' => 'Vídeos na página inicial, tocados dentro da loja.', 'status' => 'ready'],
    'mercado-pago' => ['name' => 'Mercado Pago', 'type' => 'Pagamento', 'text' => 'Pix, cartão e boleto com confirmação automática.', 'status' => 'testing'],
    'asaas' => ['name' => 'Asaas', 'type' => 'Pagamento', 'text' => 'Opcional, com a sua conta. Pix, boleto e cartão em parcelas sem juros.', 'status' => 'testing'],
    'melhor-envio' => ['name' => 'Melhor Envio', 'type' => 'Entrega', 'text' => 'Cotação e etiqueta de Correios, Jadlog e outras transportadoras.', 'status' => 'testing'],
    'mercado-livre' => ['name' => 'Mercado Livre', 'type' => 'Marketplace', 'text' => 'Anúncios, estoque e pedidos junto com os da loja.', 'status' => 'testing'],
    'bling' => ['name' => 'Bling', 'type' => 'Gestão', 'text' => 'Opcional, com a sua conta. Emite a nota fiscal do pedido e leva pedidos, clientes e estoque.', 'status' => 'testing'],
    'shopee-tiktok' => ['name' => 'Shopee e TikTok Shop', 'type' => 'Marketplace', 'text' => 'Pelo Bling do lojista: as vendas entram na lista de pedidos e o estoque é um só.', 'status' => 'testing'],
    'google-analytics' => ['name' => 'Google Analytics 4', 'type' => 'Medição', 'text' => 'Visitas, carrinhos e compras de quem aceitou os cookies.', 'status' => 'testing'],
    'meta-pixel' => ['name' => 'Pixel da Meta', 'type' => 'Medição', 'text' => 'Eventos da loja para os anúncios no Facebook e no Instagram.', 'status' => 'testing'],
    'google-ads' => ['name' => 'Google Ads e Tag Manager', 'type' => 'Medição', 'text' => 'Compra contada como conversão e um contêiner para as suas tags.', 'status' => 'testing'],
    'tiktok-pinterest' => ['name' => 'TikTok e Pinterest', 'type' => 'Medição', 'text' => 'Produto visto, carrinho e compra, de quem aceitou os cookies.', 'status' => 'testing'],
    'instagram' => ['name' => 'Instagram', 'type' => 'Divulgação', 'text' => 'As fotos do perfil da loja na página inicial.', 'status' => 'testing'],
];
