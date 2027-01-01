<?php

$route->namespace("Source\\Controllers\\Web");

/** VITRINE */
$route->group("");
$route->get("/", "Store:home");
$route->get("/loja", "Store:listing");
$route->get("/ofertas", "Store:offers");
$route->get("/kits", "Store:kits");
$route->get("/kit/{slug}", "Store:kit");
$route->get("/marcas", "Store:brands");
$route->get("/favoritos", "Store:favorites");
$route->get("/favoritos/itens", "Store:favoriteItems");
$route->post("/novidades", "Store:subscribe");
$route->post("/avise-me", "Store:alert");
$route->get("/roleta/{id}", "Leads:wheel");
$route->post("/roleta/{id}", "Leads:spin");
$route->post("/contato", "Leads:join");
$route->get("/contato/sair/{token}", "Leads:leave");
$route->post("/contato/sair/{token}", "Leads:leave");
$route->get("/contato/confirmar/{token}", "Leads:confirm");
$route->post("/contato/confirmar/{token}", "Leads:confirm");
$route->get("/email/{token}", "Leads:click");
$route->get("/categoria/{slug}", "Store:listing");
$route->get("/produto/{slug}", "Store:product");
$route->get("/compra-rapida", "Store:quickBuy");
$route->get("/reels", "Store:reels");
$route->get("/reels/produto/{slug}", "Store:reelProduct");
$route->post("/reels/numeros", "Store:reelNumber");
$route->get("/especial/{slug}", "Store:landing");
$route->get("/ajuda", "Store:help");
$route->get("/diario", "Store:journal");
$route->get("/diario/{uri}", "Store:article");
$route->get("/p/{uri}", "Store:content");
$route->get("/sitemap.xml", "Store:sitemap");
$route->get("/robots.txt", "Store:robots");
$route->get("/feed/produtos.xml", "Store:feed");
$route->get("/medicao", "Shopping:measure");
$route->get("/meus-dados", "Privacy:request");
$route->post("/meus-dados", "Privacy:request");
$route->post("/cookies/escolha", "Privacy:choose");
$route->get("/ops/{errcode}", "Store:error");

/** COMPRA */
$route->get("/carrinho", "Shopping:cart");
$route->post("/carrinho/adicionar", "Shopping:add");
$route->post("/carrinho/kit", "Shopping:addKit");
$route->post("/carrinho/contato", "Shopping:remember");
$route->get("/carrinho/retomar/{token}", "Shopping:recover");
$route->get("/carrinho/whatsapp/{token}", "Shopping:recoverWhatsapp");
$route->get("/lembretes/{token}", "Shopping:optout");
$route->post("/lembretes/{token}", "Shopping:optout");
$route->post("/carrinho/atualizar", "Shopping:update");
$route->post("/carrinho/cupom", "Shopping:coupon");
$route->post("/carrinho/cashback", "Shopping:credit");
$route->post("/carrinho/vale", "Gifts:apply");
$route->get("/vale-presente", "Gifts:buy");
$route->post("/vale-presente", "Gifts:order");
$route->get("/vale/{key}", "Gifts:gift");
$route->post("/frete", "Shopping:freight");
$route->get("/cep/{zipcode}", "Shopping:address");
$route->get("/finalizar", "Shopping:checkout");
$route->post("/finalizar", "Shopping:place");

/** VENDA PELA CONVERSA */
$route->get("/comprar/{token}", "SaleLink:show");
$route->post("/comprar/{token}", "SaleLink:order");
$route->post("/comprar/{token}/frete", "SaleLink:quotes");

/** ATENDENTE */
$route->get("/atendente", "Attendant:open");
$route->post("/atendente", "Attendant:message");
$route->post("/atendente/pessoa", "Attendant:person");

/** PEDIDO */
$route->get("/rastrear", "Purchases:track");
$route->post("/rastrear", "Purchases:track");
$route->get("/pedido/{token}", "Purchases:show");
$route->get("/pedido/{token}/status", "Purchases:status");
$route->get("/pedido/{token}/nota/{kind}", "Purchases:invoice");
$route->post("/pedido/{token}/pagar", "Purchases:pay");
$route->post("/pedido/{token}/demonstracao", "Purchases:demo");
$route->post("/pedido/{token}/avaliar", "Purchases:review");
$route->post("/pedido/{token}/whatsapp", "Purchases:silence");
$route->post("/pedido/{token}/conta", "Purchases:register");
$route->post("/pedido/{token}/presente", "Gifts:send");
$route->get("/pedido/{token}/troca", "Returns:form");
$route->post("/pedido/{token}/troca", "Returns:request");
$route->post("/pedido/{token}/troca/conta", "Returns:quote");
$route->post("/pedido/{token}/vale", "Returns:claim");
$route->post("/pedido/{token}/troca/{id}", "Returns:change");
$route->get("/pedido/{token}/troca/{id}/foto/{photo}", "Returns:photo");

/** CONTA */
$route->get("/conta", "Account:home");
$route->post("/conta", "Account:update");
$route->get("/indique", "Referrals:home");
$route->get("/indique/{code}", "Referrals:arrive");
$route->get("/atacado", "Account:reseller");
$route->post("/atacado", "Account:reseller");
$route->get("/conta/entrar", "Account:login");
$route->post("/conta/entrar", "Account:login");
$route->post("/conta/criar", "Account:register");
$route->post("/conta/sair", "Account:logout");
$route->get("/conta/esqueci", "Account:forgot");
$route->post("/conta/esqueci", "Account:forgot");
$route->get("/conta/nova-senha/{code}", "Account:reset");
$route->post("/conta/nova-senha/{code}", "Account:reset");

/** AVISOS DOS PROVEDORES */
$route->post("/webhooks/mercadopago", "Webhooks:mercadoPago");
$route->post("/webhooks/asaas", "Webhooks:asaas");
$route->post("/webhooks/mercadolivre", "Webhooks:mercadoLivre");
$route->post("/webhooks/bling", "Webhooks:bling");
$route->get("/webhooks/whatsapp", "Webhooks:whatsappCheck");
$route->post("/webhooks/whatsapp", "Webhooks:whatsapp");
