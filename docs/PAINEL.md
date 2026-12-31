# Menu do painel e clientes

Sem migração. Depois de atualizar o código, basta recarregar o painel.

## Menu

O menu lateral tem dez linhas, e só um grupo fica aberto por vez. O grupo da tela atual já vem aberto, e **Configurações** fica preso embaixo. Os endereços das telas são os mesmos de antes.

| Linha | Telas |
| --- | --- |
| Início | abre direto |
| Análises | Relatórios, Visitas, Buscas |
| Vendas | Resumo de vendas, Pedidos, Carrinhos e avisos |
| Produtos | Produtos, Categorias, Avaliações |
| Clientes | Clientes, Lista de e-mails, Atacado |
| Promoções | Promoções, Ofertas e brindes, Cupons, Regras de venda |
| Loja virtual | Aparência, Página inicial, Destaques, Menus, Páginas, Blog, Perguntas frequentes, Imagens |
| Marketplaces | Mercado Livre |
| Integrações | abre direto |
| Configurações | Dados da loja, Usuários, Textos dos e-mails, Endereços antigos, Avisos, Registros |

Cada pessoa vê só as telas que já podia abrir. Um grupo sem nenhuma tela liberada não aparece. Com o menu recolhido, clicar num ícone abre o menu naquele grupo.

Para incluir uma tela, acrescente uma linha em `source/Support/PanelMenu.php`.

## Clientes

Em **Clientes, Clientes**. Mostra quem criou conta e quem comprou sem conta, com compras pagas, total gasto e última compra. Dá para buscar por nome, e-mail, CPF ou telefone, filtrar, ordenar e baixar a planilha.

- Quem comprou sem conta é reconhecido pelo e-mail do pedido. Se a pessoa cria a conta depois, tudo se junta na ficha da conta.
- Pedido cancelado ou reembolsado aparece na ficha, mas não soma no total gasto.
- Pedido de marketplace sem e-mail fica só em **Vendas, Pedidos**.
- A permissão é a mesma de Usuários, **Gerenciar usuários**, porque a tela mostra dados pessoais.

**Usuários** passou a listar só a equipe: quem tem um perfil acima de "Usuário" ou alguma permissão liberada individualmente. Uma compra feita por alguém da equipe aparece em Pedidos, e não em Clientes.
