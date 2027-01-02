# Moveshop

Plataforma de lojas virtuais da Moves: uma instalação, muitas lojas, cada uma com banco, arquivos, chaves e endereço próprios, e um painel da Moves que mostra todas. Feita sobre a base Organic Code (PHP 8.2, MariaDB, pacotes MovesCode e o painel Moveshop). A primeira loja é a Loja da Tribo.

## Versões

| Versão | O que é | Onde está |
| --- | --- | --- |
| 1, loja única | Uma instalação por loja, sem a plataforma. Só recebe correções | ramo `loja-unica` |
| 2, SaaS | Esta linha: muitas lojas numa instalação. Tudo o que é novo entra aqui | [Plataforma](docs/PLATAFORMA.md) |

Uma loja da versão 1 vem para a versão 2 com um comando, sem perder produtos, pedidos, clientes, senhas nem contas de pagamento: ver [Trazer uma loja que roda sozinha](docs/PLATAFORMA.md#trazer-uma-loja-que-roda-sozinha).

![Página inicial](docs/imagens/inicio.jpg)

## O que já funciona

- **Vitrine**: destaques, categorias, marcas, ofertas, busca, filtros, favoritos, variações por cor e tamanho com foto própria, tabela de medidas, cadastro de novidades.
- **Compra**: carrinho, frete por CEP, cupom, compra sem conta, página do pedido com rastreio, área do cliente.
- **Vender mais**: desconto no Pix, parcelas sem juros ao lado do preço, kits e compre junto, desconto progressivo, avaliações de quem comprou, avise-me quando chegar, lembrete de carrinho, ofertas com data e hora, brinde por valor ou para os primeiros pedidos, barra com o que falta para cada vantagem, sugestões no carrinho, redes sociais e pixels do Google, da Meta, do TikTok e do Pinterest [numa tela só](docs/REDES-E-ANUNCIOS.md), com aceite de cookies. Cada recurso é ligado no painel; ver [como funcionam](docs/VENDER-MAIS.md).
- **Dia a dia**: preço, estoque, situação e categoria de vários produtos de uma vez, com conferência e desfazer; relatórios de venda por período; filtros e planilhas de pedidos. Ver [como funciona](docs/DIA-A-DIA.md).
- **Trazer de outra loja**: produtos, variações, categorias, estoque e fotos pela planilha da Nuvemshop, Shopify, WooCommerce, Loja Integrada, Tray ou do nosso modelo, com conferência antes e desfazer depois. Ver [como funciona](docs/IMPORTAR-LOJA.md).
- **Separação, saída e etiquetas**: conferência com leitor de código de barras, saída com data e responsável, lista de separação, romaneio, etiqueta de produto e de endereço em PDF e saída avulsa com motivo. Ver [como funciona](docs/SAIDA-E-ETIQUETAS.md).
- **Cuidar da loja**: buscas que terminam sem produto, redirecionamento de endereços antigos e textos dos e-mails, com prévia. Ver [como funciona](docs/CUIDAR-DA-LOJA.md).
- **Trocas e devoluções**: o cliente pede na página do pedido, com fotos e a conta na hora, e a loja aprova, recebe, devolve ao estoque e conclui com troca, vale ou dinheiro. Ver [como funciona](docs/TROCAS-E-DEVOLUCOES.md).
- **Regras de venda**: cashback, atacado com aprovação de revendedores, pedido mínimo e outros limites, e login do painel em duas etapas. Tudo começa desligado; ver [como funciona](docs/REGRAS-DE-VENDA.md).
- **Vale-presente**: o cliente compra um vale com o valor e o recado que quiser, o código nasce quando o pagamento é aprovado e quem ganhou usa aos poucos no carrinho. Começa desligado; ver [como funciona](docs/VALE-PRESENTE.md).
- **Indique e ganhe**: cada cliente tem um link; quem chega por ele tem desconto na primeira compra e quem indicou ganha crédito depois do prazo de desistência. Começa desligado; ver [como funciona](docs/INDIQUE-E-GANHE.md).
- **Nota fiscal e Bling**: número, chave e arquivos da nota no pedido, e conexão opcional com o Bling do lojista para emitir a nota e manter pedidos e estoque iguais. Ver [como funciona](docs/BLING.md).
- **Editor da página inicial**: monte a página vendo a loja ao lado, com seções que podem ser adicionadas, repetidas e ordenadas, rascunho e versões anteriores. Ver [como funciona](docs/PAGINA-INICIAL.md).
- **Reels**: vídeos em pé enviados pelo painel, que tocam na página inicial, abrem em tela cheia e levam ao produto. Ver [como funciona](docs/REELS.md).
- **Landing pages**: páginas de campanha com endereço próprio, montadas com o mesmo editor, com rascunho, publicação e topo sem menu quando for o caso. Ver [como funciona](docs/LANDING-PAGES.md).
- **Roleta de descontos e contatos**: cupom em troca do e-mail, com valor que varia ou igual para todos, página de captação e lista com autorização de cada contato. Começa desligado; ver [como funciona](docs/ROLETA-E-CONTATOS.md).
- **Políticas, cookies e dados pessoais**: privacidade, cookies, trocas e termos preenchidos com os dados da loja, aviso de cookies por finalidade e pedidos de clientes sobre os próprios dados. Ver [como funciona](docs/POLITICAS.md).
- **Sugestão de tamanho**: o cliente informa as medidas do corpo e a loja indica o tamanho pela tabela do produto, também nos conjuntos. A conta é feita no aparelho dele. Ver [como funciona](docs/TAMANHOS.md).
- **Campanhas de e-mail**: montagem com prévia, público, agendamento, fila e relatório. O envio nasce simulado; ver [como funciona](docs/CAMPANHAS.md).
- **Venda pela conversa**: a equipe monta o pedido fechado no WhatsApp, no Instagram ou no balcão e manda um link de pagamento com prazo e reserva, ou registra o que já recebeu, com limite de desconto por perfil. Ver [como funciona](docs/VENDA-PELA-CONVERSA.md).
- **Avisos no WhatsApp**: Pix pendente, pagamento aprovado, envio com rastreio e carrinho esquecido, só para quem aceitou. O envio nasce simulado; ver [como funciona](docs/WHATSAPP.md).
- **Criar produto com IA**: foto e texto curto viram nome, descrição e texto do Google, para a pessoa revisar. Nasce simulado; ver [como funciona](docs/IA.md).
- **Atendente com IA**: responde no site com os produtos, o estoque, o frete e as regras da loja, e passa para uma pessoa quando não sabe. Nasce desligado e simulado; ver [como funciona](docs/IA.md#atendente-do-site).
- **Visão geral**: vendas, pedidos, visitas e conversão no Início, contra o período anterior, com a data de início à escolha. Ver [como funciona](docs/VISAO-GERAL.md).
- **Visual com prévia**: cores, letras e logo da loja e do checkout são editados ao lado da página pronta e só mudam a loja ao publicar. Dá para guardar vários visuais e trocar. Ver [como funciona](docs/VISUAL.md).
- **Banners com data**: carrossel da página inicial, faixa em todas as páginas e topo da categoria, com imagem para celular e dia para entrar e sair. Ver [como funciona](docs/BANNERS.md).
- **Layouts**: troca das telas, cores e fontes da loja com prévia, publicação e volta ao anterior. Ver [como funciona](docs/LAYOUTS.md).
- **Menu grande**: modelo de menu com todas as categorias, subcategorias em colunas, marcas e banner; no celular, sanfona. Ver [como funciona](docs/MENU-GRANDE.md).
- **Painel organizado**: menu em dez grupos, com um aberto por vez, e uma tela de clientes com compras e total gasto, separada da equipe. Ver [como funciona](docs/PAINEL.md).
- **Pagamento**: Pix na chave da loja com QR Code, Mercado Pago (Pix, cartão e boleto) e um meio de demonstração que nunca aparece em produção.
- **Entrega**: tabela própria por estado e peso, retirada no local e Melhor Envio (Correios, Jadlog e outras).
- **Mercado Livre**: conexão da conta, publicação de anúncios, estoque único com a loja e entrada dos pedidos no mesmo painel.
- **Shopee e TikTok Shop**: pelo Bling do lojista, com as vendas na lista de pedidos e estoque único. Começa desligado; ver [como funciona](docs/SHOPEE-E-TIKTOK.md).
- **Moveshop** em `/painel`: produtos, pedidos, estoque, cupons, integrações, usuários, permissões e registro de atividades.
- **Plataforma**: muitas lojas no mesmo código, cada uma com endereço, painel e banco próprios, um painel da Moves com todos os clientes, um site de vendas que a equipe edita e uma página em que o lojista cria a própria loja em teste e paga a mensalidade. Ver [como funciona](docs/PLATAFORMA.md).
- **Site editável pelo Moveshop**: ordem, textos e imagens da página inicial, banners, menus do topo (com submenus) e do rodapé, páginas, blog, perguntas frequentes, logo e cores da loja.

![Entrada do Moveshop](docs/imagens/cms-entrada.jpg)

## Instalar

A instalação da versão 2 está em [Plataforma](docs/PLATAFORMA.md#preparar): preencher o `.env`, `preparar`, criar as lojas e ligar o painel da Moves.

O que segue abaixo, até "Atualizar uma loja já instalada", monta uma loja sozinha. Serve para desenvolver e testar; para usar assim de verdade, prefira o ramo `loja-unica`.

## Instalar com Docker

```bash
git clone https://github.com/djalmamartins/loja-moves loja
cd loja
cp .env.example .env
```

No `.env`, preencha `APP_KEY` (gere com `openssl rand -hex 32`), `DB_PASS` e `DB_ROOT_PASS`. Depois:

```bash
docker compose up -d --build db app
docker compose exec app composer install --no-dev
docker compose exec app php service/commands/install.php --email=voce@loja.com --cpf=SEU_CPF --demo
docker compose up -d worker
```

O instalador cria o banco, a identidade da loja, as páginas iniciais e o administrador, e mostra a senha uma única vez. `--demo` carrega produtos de exemplo; deixe de fora numa loja real. No Linux, dê permissão de escrita em `storage/` ao usuário do servidor.

### Endereço loja.lab

`loja.lab` é o endereço local. Aponte o nome para a sua máquina no arquivo `/etc/hosts`:

```
127.0.0.1 loja.lab
```

Se a porta 80 estiver livre, use `HTTP_PORT=80` no `.env` e abra `http://loja.lab`. Se já houver um servidor na porta 80, repasse o nome para a porta do contêiner. No Apache:

```apache
<VirtualHost *:80>
    ServerName loja.lab
    ProxyPreserveHost On
    ProxyPass / http://127.0.0.1:8090/
    ProxyPassReverse / http://127.0.0.1:8090/
</VirtualHost>
```

`APP_URL` precisa ser igual ao endereço aberto no navegador.

## Instalar sem Docker

Precisa de PHP 8.2 com curl, gd, intl, mbstring, pdo_mysql e sodium, Composer e MariaDB 10.6 ou mais novo. Crie um banco vazio, preencha o `.env` com `DB_HOST=127.0.0.1` e rode:

```bash
composer install --no-dev
php service/commands/install.php --email=voce@loja.com --cpf=SEU_CPF --demo
php service/workers/shop.php --loop
```

Aponte o Apache para a pasta do projeto, com `AllowOverride All`. Só para desenvolver, `php -S localhost:8090 -t . service/router.php` também serve.

O `shop.php` precisa ficar sempre rodando: ele confirma pagamentos, sincroniza o Mercado Livre, cancela pedidos vencidos e envia e-mails, entre eles o lembrete de carrinho e o aviso de chegada. Sem `--loop`, faz uma passada e termina, para uso em cron.

## Abrir uma loja de outro nicho

1. Copie `config/lojas/loja-da-tribo.php` e mude nome, cores, textos, opções de variação e ficha do produto.
2. Coloque os logos em `container/web/loja/v1/assets/brand/<nome>/`.
3. Defina `STORE_PROFILE=<nome>` no `.env`, com um banco próprio, e rode o instalador.

`config/lojas/cafe-serra.php` é um segundo nicho pronto, usado para provar que o núcleo não depende de moda. Uma instalação pode atender uma loja ou várias, sempre com um banco por loja: ver [Várias lojas numa instalação](docs/PLATAFORMA.md). Detalhes em [docs/ARQUITETURA.md](docs/ARQUITETURA.md).

## Nome e assinatura do CMS

O Moveshop tem a mesma identidade em todas as lojas, e a marca de cada loja fica separada. Nome, versão, símbolo, logo e crédito do rodapé estão em `config/cms.php`. Trocar o nome ali muda o painel, a entrada e os e-mails. As imagens ficam em `container/cms/studio/v1/assets/images/moves/`.

A marca da loja muda em **Loja virtual > Visual da loja**, dentro do painel, sem mexer em código. Ver [como funciona](docs/VISUAL.md).

## Atualizar uma loja já instalada

```bash
git pull
composer install --no-dev
php service/commands/database-migrate.php apply
```

Faça uma cópia do banco antes. Para trocar também as imagens da demonstração pelas novas, rode `php service/commands/install.php --renovar-demo`. O comando também cria os produtos novos da demonstração e não mexe em preços, textos, pedidos nem nas fotos enviadas pelo painel. O painel saiu de `/studio` e foi para `/painel`; o endereço antigo redireciona. Quem já conectou o Mercado Livre precisa trocar o endereço de retorno no aplicativo de lá para `/painel/loja/canais/mercadolivre/retorno`.

### Loja da Tribo com o catálogo de exemplo anterior

Depois dos comandos acima, com cópia do banco e da pasta `storage`, rode uma vez:

```bash
php service/commands/trocar-demo.php
```

Ele arquiva os produtos de exemplo antigos, sem apagar, cria os novos com as cores, troca categorias, banners e página inicial e leva os endereços antigos para as categorias novas. A página de antes e o rascunho aberto ficam nas versões, em **Página inicial**. Pedidos, clientes, cupons, pagamentos, entregas e configurações não mudam. Numa loja que já passou pela troca, o mesmo comando leva só os ajustes posteriores da página inicial e das marcas. Produtos criados por você continuam à venda e aparecem listados no fim.

Preços, tamanhos, estoques, medidas, pesos e descrições dos produtos novos são exemplos. Composição e código fiscal (NCM) ficam vazios até você preencher.
A migração 20270102_160 (vários sites) mantém a loja como site principal, com os módulos de hoje ligados. Rode-a logo depois do `git pull`: até lá, o código novo não abre. A cor do painel fica em **Sites deste painel**.

O `composer install` baixa três pacotes de repositórios privados (`meu-negocio`, `meu-comercial` e `meu-rh`). O servidor precisa de um token de leitura do GitHub para eles, fora do Git.

## Vários sites e módulos

O domínio do pedido decide qual site abre; um domínio desconhecido abre o principal. Em **Módulos**, cada site liga só o que usa, e desligar não apaga dados. A lista, as dependências e os modelos ficam em `config/modulos.php`. Módulo sem rota aparece como "Em construção" e não pode ser ligado. A loja funciona só no site principal, e toda a equipe do painel vê todos os sites.

## Antes de vender de verdade

Leia [docs/INTEGRACOES.md](docs/INTEGRACOES.md). Em resumo: use `APP_ENV=production` e HTTPS, cadastre as credenciais no painel, faça uma compra real de valor baixo, revise os textos legais e tenha um emissor de nota fiscal ou conecte o Bling, porque a loja sozinha não emite NF-e.

## Testes

```bash
composer install
php tests/run.php
```

Os testes criam e apagam tabelas só em bancos com nome terminado em `_test`. Configure com `MOVESOS_TEST_DB`, `MOVESOS_TEST_DB_USER` e `MOVESOS_TEST_DB_PASS`.

`php tests/run.php --testsuite browser` abre as páginas da loja, em cada estrutura de layout, e as do painel, de 320 a 1920 px, e falha se alguma passar da largura da tela, que é o que faz aparecer a barra de rolagem embaixo. Precisa do Chrome instalado, ou de `CHROME_BIN` com o caminho dele; sem ele, só a conferência das folhas de estilo roda.

## Licenças de terceiros

Archivo, Inter, Montserrat, Road Rage e Manrope (OFL) e Ionicons (MIT), com os textos ao lado dos arquivos. As imagens de produto, categoria, campanha e galeria da Loja da Tribo foram enviadas pelo dono da loja, que informou tê-las produzido; aqui ficam só versões reduzidas para a web. A foto da pista de skate, usada em um banner e na categoria Skate, é a mesma do projeto original da Loja da Tribo: confira a licença dela antes de usar comercialmente. A logo da Tribo está em curvas, a partir da fonte Adonais, publicada para uso pessoal: o arquivo da fonte não acompanha o projeto, e a licença comercial precisa ser resolvida antes de vender ou publicar uma loja com essa logo.

## Medidas das imagens

| Imagem | Medida |
| --- | --- |
| Banner do topo, computador | 1920 × 850. Arte que já traz o texto: até 1920 × 640, aparece inteira |
| Banner do topo, celular | 1080 × 1350, com a metade de cima livre para o texto |
| Categoria | 800 × 800 |
| Marca | 1200 × 800 |
| Chamada | 1200 × 650 |
| Arte com texto no meio da página | 1920 × 640; celular 1080 × 1350 |
| Arte do rodapé (`signature_image` no perfil) | 640 de largura, fundo transparente |
| Fundo da newsletter | 1920 × 450 |
| Galeria | 800 × 800 |
| Produto | 1200 × 1200, fundo #F5F5F5 |

Prefira WebP. Textos, preços e botões ficam em HTML; a exceção são as artes que já trazem o texto: no topo, com **Texto sobre a imagem** desmarcado; no meio da página, com **A arte já traz o texto** marcado.
