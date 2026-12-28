# Vender mais

Tudo começa desligado, menos as avaliações e o avise-me, que só aparecem quando fazem sentido.

| Recurso | Onde ligar | Como funciona |
| --- | --- | --- |
| Desconto no Pix | Integrações > Pagamento | Até 50%, sobre os produtos. Só aparece se a loja aceitar Pix |
| Parcelas sem juros | Integrações > Pagamento | Aparece ao lado do preço, com parcela mínima. Só com o Mercado Pago ligado. O juro sai do valor que a loja recebe |
| Kits e compre junto | Promoções | De 2 a 6 produtos. Página própria em `/kits` e bloco na página de cada produto. Some quando uma peça esgota |
| Desconto progressivo | Promoções | Por quantidade ou valor, na loja toda ou numa categoria. O carrinho diz quanto falta para o próximo desconto |
| Avaliações | Avaliações | Só quem recebeu o pedido avalia, uma vez por produto. Aparece depois de aprovada. O e-mail pedindo avaliação é opcional |
| Avise-me quando chegar | Sempre ligado | Formulário na opção esgotada. O e-mail sai quando o estoque volta |
| Lembrete de carrinho | Carrinhos e avisos | Um e-mail por pessoa a cada sete dias, para quem deixou o e-mail no fechamento. Cupom opcional |
| Google Analytics e Meta | Integrações > Medição | Só mede quem aceitar os cookies |

## Contas

Kit e desconto progressivo não somam: vale o maior. O cupom incide sobre o que sobra e o Pix sobre o que sobra do cupom. O frete não entra em nenhum. O frete grátis olha o total antes do desconto do Pix.

## Antes de ligar

- **Privacidade:** numa loja já instalada, o texto da página Privacidade não muda sozinho. Antes de ligar o lembrete ou a medição, edite a página para falar deles. O texto novo está em `config/lojas/loja-da-tribo.php`.
- **E-mails:** o lembrete, o avise-me e o pedido de avaliação dependem do processo de segundo plano e do envio de e-mail configurado.
- **Loja já instalada:** rode `php service/commands/database-migrate.php apply` para criar as tabelas da migração 007.

## Ofertas com data e hora

Em **Ofertas e brindes**. Cada promoção tem começo, fim, porcentagem e alcance: loja toda, uma categoria (com as que ficam dentro dela) ou produtos escolhidos.

- O preço cadastrado não muda. A vitrine, o carrinho e o XML de produtos calculam o preço na hora, então a oferta começa e termina no minuto certo mesmo com o worker parado.
- O desconto parte do preço cheio, e o cliente paga o menor entre o cadastrado e o da oferta. Duas ofertas no mesmo produto não somam: vale a maior.
- Quem já fechou o pedido mantém o preço. Quem está com o carrinho aberto quando a oferta acaba vê o novo total antes de fechar.
- O painel de produtos e a alteração em lote mostram sempre o preço cadastrado. Anúncios do Mercado Livre não mudam.

O desconto progressivo também aceita começo e fim.

## Brinde por valor

Conta o valor dos produtos com os descontos, sem frete. Vai um brinde por pedido, o de maior valor atingido que tenha estoque. Ele entra no pedido por R$ 0,00, reserva e baixa estoque como os outros itens, pesa no frete e volta ao estoque no cancelamento. Um produto em rascunho pode ser brinde sem aparecer na loja.

## Sugestões

"Combina com" aparece na página do produto, no aviso de item adicionado e no carrinho. A ordem é: o que a loja escolheu no cadastro do produto, o que outros clientes levaram junto no último ano, produtos da mesma categoria e destaques. Só entra o que tem estoque.
