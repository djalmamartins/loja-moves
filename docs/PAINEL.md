# Menu do painel e clientes

Sem migração. Depois de atualizar o código, basta recarregar o painel.

## Menu

O menu lateral é separado em **Gestão**, **Canais de venda** e **Geral**, e só um grupo fica aberto por vez. No alto, o cartão com o nome da loja abre a vitrine em outra aba. O grupo da tela atual já vem aberto. Os endereços das telas são os mesmos de antes.

| Linha | Telas |
| --- | --- |
| Início | abre direto |
| Análises | Relatórios, Visitas, Buscas |
| Vendas | Resumo de vendas, Pedidos, Vender pela conversa, Separação e saída |
| Produtos | Produtos, Categorias, Marcas, Sugestão de tamanho, Etiquetas de produto, Saída avulsa, Avaliações |
| Clientes | Clientes, Atacado |
| Promoções | Promoções, Ofertas com data, Metas e brindes, Cupons, Regras de venda |
| Marketing | Redes e anúncios, Carrinhos e avisos, Avisos no WhatsApp, Roleta de descontos, Contatos, Campanhas de e-mail, Textos dos e-mails |
| Loja virtual | Visual da loja, Visual do checkout, Banners, Página inicial, Menus, Páginas internas, Notícias, Perguntas frequentes, Imagens |
| Marketplaces | Mercado Livre, Shopee e TikTok Shop |
| Pagamentos | abre direto |
| Entregas | abre direto |
| Integrações | conta do Mercado Livre |
| Configurações | Dados da loja, Usuários, Endereços antigos, Avisos, Registros |

**Configurações**, **Atendimento** e a conta de quem entrou ficam presos embaixo.

Cada pessoa vê só as telas que já podia abrir. Um grupo sem nenhuma tela liberada não aparece. Com o menu recolhido, clicar num ícone abre o menu naquele grupo.

Para incluir uma tela, acrescente uma linha em `source/Support/PanelMenu.php`.

## Cores

O painel tem fundo cinza-claro, cartões brancos e uma cor de destaque. Elas ficam em `config/cms.php`. O destaque é a cor da marca, `$color` no começo do arquivo: pinta também o ícone, o painel da Moves, o site de vendas e os e-mails da Moveshop. Trocar essa linha basta; as fotos do painel no site de vendas, em `container/central/assets/site/painel/`, são imagens e precisam ser refeitas. O fundo é `panel_canvas` e o menu, `panel_menu`. Os outros tons são calculados a partir delas, no claro e no escuro. Verde, amarelo e vermelho ficam reservados para situação. As cores da loja não entram aqui.

## Atendimento

Reúne os contatos de quem fornece o painel. Eles ficam no `.env` da instalação, nas linhas que começam com `SUPPORT_`, para não irem ao repositório. O que estiver vazio não aparece.

## Clientes

Em **Clientes, Clientes**. Mostra quem criou conta e quem comprou sem conta, com compras pagas, total gasto e última compra. Dá para buscar por nome, e-mail, CPF ou telefone, filtrar, ordenar e baixar a planilha.

- Quem comprou sem conta é reconhecido pelo e-mail do pedido. Se a pessoa cria a conta depois, tudo se junta na ficha da conta.
- Pedido cancelado ou reembolsado aparece na ficha, mas não soma no total gasto.
- Pedido de marketplace sem e-mail fica só em **Vendas, Pedidos**.
- A permissão é a mesma de Usuários, **Gerenciar usuários**, porque a tela mostra dados pessoais.

**Usuários** passou a listar só a equipe: quem tem um perfil acima de "Usuário" ou alguma permissão liberada individualmente. Uma compra feita por alguém da equipe aparece em Pedidos, e não em Clientes.
