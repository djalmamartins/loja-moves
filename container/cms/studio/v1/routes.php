<?php

$route->namespace("Source\\Controllers\\Studio");
$route->group("/painel");

$route->get("/", "Studio:root");
$route->get("/login", "Studio:login");
$route->post("/login", "Studio:login");
$route->get("/sair", "Studio:logout");
$route->get("/logoff", "Studio:logout");

$route->get("/login/codigo", "Security:code");
$route->post("/login/codigo", "Security:code");
$route->get("/seguranca", "Security:settings");
$route->post("/seguranca", "Security:settings");

$route->get("/mensalidade", "Studio:billing");
$route->get("/espaco", "Studio:space");
$route->get("/dash", "Studio:dash");
$route->post("/dash", "Studio:dash");
$route->get("/atendimento", "Support:home");
$route->get("/buscar", "Studio:search");
$route->get("/blog/home", "Studio:posts");
$route->post("/blog/home", "Studio:posts");
$route->get("/blog/home/p/{page}", "Studio:posts");
$route->get("/blog/post", "Studio:post");
$route->post("/blog/post", "Studio:post");
$route->get("/blog/post/{id}", "Studio:post");
$route->post("/blog/post/{id}", "Studio:post");
$route->post("/blog/image", "Studio:postImage");
$route->get("/notifications/count", "Studio:notificationsCount");
$route->get("/notifications/list", "Studio:notificationsList");
$route->get("/notifications/read/{id}", "Studio:notificationRead");
$route->post("/notifications/action/{id}", "Studio:notificationAction");
$route->get("/notifications", "Studio:notificationCenter");
$route->post("/notifications/message", "Studio:notificationCompose");
$route->post("/notifications/mail-queue", "Studio:mailQueueAction");
$route->post("/notifications/read-all", "Studio:notificationsMarkAll");
$route->get("/blog/categories", "Studio:categories");
$route->get("/blog/category", "Studio:category");
$route->post("/blog/category", "Studio:category");
$route->get("/blog/category/{id}", "Studio:category");
$route->post("/blog/category/{id}", "Studio:category");

$route->get("/pages", "Studio:pages");
$route->get("/page", "Studio:page");
$route->post("/page", "Studio:page");
$route->get("/page/{id}", "Studio:page");
$route->post("/page/{id}", "Studio:page");
$route->get("/media", "Studio:media");
$route->post("/media", "Studio:media");
$route->get("/media/p/{page}", "Studio:media");
$route->get("/media/library", "Studio:mediaLibrary");
$route->post("/media/editor", "Studio:editorImage");
$route->get("/users", "Studio:users");
$route->get("/users/p/{page}", "Studio:users");
$route->get("/user", "Studio:userForm");
$route->post("/user", "Studio:userForm");
$route->get("/user/{id}", "Studio:userForm");
$route->post("/user/{id}", "Studio:userForm");
$route->get("/faqs", "Studio:faqs");
$route->post("/faqs", "Studio:faqs");
$route->get("/slides", "Banners:index");
$route->post("/slides", "Banners:index");
$route->get("/slide", "Banners:edit");
$route->post("/slide", "Banners:edit");
$route->get("/slide/{id}", "Banners:edit");
$route->post("/slide/{id}", "Banners:edit");
$route->get("/reels", "Reels:index");
$route->post("/reels", "Reels:index");
$route->post("/reels/envio", "Reels:upload");
$route->get("/reel", "Reels:edit");
$route->post("/reel", "Reels:edit");
$route->get("/reel/{id}", "Reels:edit");
$route->post("/reel/{id}", "Reels:edit");
$route->get("/reports", "Studio:reports");
$route->get("/versions", "Studio:versions");
$route->post("/versions", "Studio:versions");
$route->get("/system-logs", "Studio:systemLogs");
$route->get("/system-logs/p/{page}", "Studio:systemLogs");
$route->post("/system-logs/action/{id}", "Studio:systemLogAction");
$route->get("/settings", "Studio:settings");
$route->post("/settings", "Studio:settings");

$route->get("/ops/{errcode}", "Studio:error");

/** SITES E MÓDULOS */
$route->post("/trocar-site", "Panel:change");
$route->get("/sites", "Panel:sites");
$route->get("/modulos", "Panel:modules");
$route->post("/modulos", "Panel:modules");
foreach (["/site-novo", "/sites/{id}"] as $path) {
    $route->get($path, "Panel:site");
    $route->post($path, "Panel:site");
}
$route->get("/historico", "Panel:history");
$route->get("/historico/p/{page}", "Panel:history");

/** MINHA EMPRESA */
foreach (["negocio" => "finance", "comercial" => "commercial", "rh" => "people"] as $path => $action) {
    $route->get("/{$path}", "Company:{$action}");
    $route->post("/{$path}", "Company:{$action}");
}

/** SITE */
$route->group("/painel/site");
$route->get("/inicio/previa", "Site:homePreview");
$route->get("/landing-pages/{id}/previa", "Site:landingPreview");
$route->get("/menus/previa", "Site:menuPreview");
$route->get("/layouts/previa/{slug}", "Site:layoutPreview");
$route->get("/checkout/previa", "Site:checkoutPreview");
$route->get("/aparencia/{id}/previa", "Site:lookPreview");
foreach (["inicio" => "home", "menus" => "menus", "aparencia" => "looks", "checkout" => "checkout", "layouts" => "layouts", "aparencia/{id}" => "look", "landing-pages" => "landings", "landing-pages/{id}" => "landing"] as $path => $action) {
    $route->get("/{$path}", "Site:{$action}");
    $route->post("/{$path}", "Site:{$action}");
}

/** LOJA */
$route->namespace("Source\\Controllers\\Studio");
$route->group("/painel/loja");
$route->get("/", "Shop:home");
$route->get("/produtos", "Shop:products");
foreach (["pedidos" => "orders", "pedidos/planilha.csv" => "ordersFile", "relatorios" => "salesReports", "relatorios/{table}.csv" => "reportFile"] as $path => $action) {
    $route->get("/{$path}", "Operations:{$action}");
}
$route->get("/produtos/lote", "Operations:bulk");
$route->post("/produtos/lote", "Operations:bulk");
$route->post("/importar/envio", "Importing:upload");
$route->get("/importar/modelo.xlsx", "Importing:templateSheet");
$route->get("/importar/modelo.csv", "Importing:templateText");
$route->get("/importar/{id}/avisos.csv", "Importing:report");
foreach (["importar" => "index", "importar/{id}" => "review"] as $path => $action) {
    $route->get("/{$path}", "Importing:{$action}");
    $route->post("/{$path}", "Importing:{$action}");
}
$route->post("/produtos/texto", "Ai:product");
$route->get("/conversas", "Ai:chats");
$route->post("/conversas", "Ai:chats");
$route->get("/pedido/{id}/etiqueta", "Shop:label");
foreach (["saidas/separacao.pdf" => "pickList", "saidas/romaneio.pdf" => "manifest", "saidas/enderecos.pdf" => "addresses", "saidas/etiquetas" => "carrierLabels", "produtos/etiquetas.pdf" => "productLabels", "produtos/buscar.json" => "lookup"] as $path => $action) {
    $route->get("/{$path}", "Dispatching:{$action}");
}
foreach (["saidas" => "queue", "pedido/{id}/conferir" => "check", "produtos/etiquetas" => "labels", "estoque/saida" => "exits"] as $path => $action) {
    $route->get("/{$path}", "Dispatching:{$action}");
    $route->post("/{$path}", "Dispatching:{$action}");
}
$route->get("/vales", "Vouchers:list");
foreach (["vales/regras" => "settings", "vale/{id}" => "one"] as $path => $action) {
    $route->get("/{$path}", "Vouchers:{$action}");
    $route->post("/{$path}", "Vouchers:{$action}");
}
foreach (["venda/produtos.json" => "findProducts", "venda/clientes.json" => "findCustomers"] as $path => $action) {
    $route->get("/{$path}", "Sales:{$action}");
}
$route->post("/venda/conta.json", "Sales:preview");
foreach (["vendas" => "links", "venda" => "create", "venda/{id}" => "link"] as $path => $action) {
    $route->get("/{$path}", "Sales:{$action}");
    $route->post("/{$path}", "Sales:{$action}");
}
$route->get("/trocas", "Returns:list");
$route->get("/troca/{id}/foto/{photo}", "Returns:photo");
foreach (["trocas/regras" => "settings", "troca/{id}" => "one"] as $path => $action) {
    $route->get("/{$path}", "Returns:{$action}");
    $route->post("/{$path}", "Returns:{$action}");
}
$route->get("/novidades/lista.csv", "Leads:contactsFile");
foreach (["novidades" => "contacts", "roletas" => "wheels", "roleta/{id}" => "wheel", "campanhas" => "campaignList", "campanha/{id}" => "campaign"] as $path => $action) {
    $route->get("/{$path}", "Leads:{$action}");
    $route->post("/{$path}", "Leads:{$action}");
}
foreach (["produto" => "product", "produto/{id}" => "product", "categorias" => "shopCategories", "marcas" => "shopBrands", "pedido/{id}" => "order", "cupons" => "coupons", "integracoes" => "integrations", "pagamentos" => "payments", "entregas" => "deliveries", "canais" => "channels"] as $path => $action) {
    $route->get("/{$path}", "Shop:{$action}");
    $route->post("/{$path}", "Shop:{$action}");
}
foreach (["clientes" => "customers", "clientes/planilha.csv" => "customersFile", "cliente/{ref}" => "customer"] as $path => $action) {
    $route->get("/{$path}", "Customers:{$action}");
}
$route->post("/cliente/{ref}", "Customers:customer");
$route->get("/emails/previa/{type}", "Care:mailPreview");
$route->get("/tamanhos", "Sizes:screen");
$route->post("/tamanhos", "Sizes:screen");
$route->get("/indicacoes", "Referrals:screen");
$route->post("/indicacoes", "Referrals:screen");
$route->get("/metas", "Rewards:screen");
$route->post("/metas", "Rewards:screen");
foreach (["regras" => "rules", "atacado" => "wholesale"] as $path => $action) {
    $route->get("/{$path}", "Rules:{$action}");
    $route->post("/{$path}", "Rules:{$action}");
}
foreach (["buscas" => "searches", "enderecos" => "redirects", "emails" => "mails"] as $path => $action) {
    $route->get("/{$path}", "Care:{$action}");
    $route->post("/{$path}", "Care:{$action}");
}
foreach (["promocoes" => "promotions", "ofertas" => "campaigns", "avaliacoes" => "reviews", "carrinhos" => "carts"] as $path => $action) {
    $route->get("/{$path}", "Marketing:{$action}");
    $route->post("/{$path}", "Marketing:{$action}");
}
$route->get("/canais/mercadolivre/conectar", "Shop:mercadoLivreConnect");
$route->get("/canais/mercadolivre/retorno", "Shop:mercadoLivreReturn");
$route->get("/canais/bling", "Erp:sales");
$route->post("/canais/bling", "Erp:sales");
$route->get("/integracoes/bling", "Erp:bling");
$route->post("/integracoes/bling", "Erp:bling");
$route->get("/integracoes/bling/conectar", "Erp:blingConnect");
$route->get("/integracoes/bling/retorno", "Erp:blingReturn");
$route->post("/pedido/{id}/nota", "Erp:invoice");
$route->get("/pedido/{id}/nota/{kind}", "Erp:invoiceFile");
foreach (["politicas" => "screen", "dados-pessoais" => "requests"] as $path => $action) {
    $route->get("/{$path}", "Policies:{$action}");
    $route->post("/{$path}", "Policies:{$action}");
}
$route->get("/whatsapp", "WhatsApp:screen");
$route->post("/whatsapp", "WhatsApp:screen");
$route->get("/redes", "Networks:screen");
$route->post("/redes", "Networks:screen");
$route->get("/instagram/conectar", "Instagram:connect");
$route->get("/instagram/retorno", "Instagram:back");
$route->post("/instagram", "Instagram:save");
$route->group("");
