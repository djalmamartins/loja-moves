# Indique e ganhe

Começa desligado. Em **Promoções, Indique e ganhe**, a loja escolhe o desconto de quem chega, o crédito de quem indica, a compra mínima, a validade do crédito e se só quem já comprou pode indicar. Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 120, que depende da 111).

## O caminho

1. O cliente pega o link em `/indique`, que também aparece em Minha conta. Ele copia ou abre o WhatsApp; a loja não manda nada.
2. Quem abre `/indique/{código}` vê o primeiro nome de quem indicou e o desconto, que fica guardado 30 dias no navegador e entra sozinho no carrinho ao chegar ao mínimo. Em outro aparelho, o código funciona como cupom.
3. O fechamento confere e-mail, CPF e celular. O pedido guarda o crédito prometido naquele dia.
4. O crédito entra no mesmo saldo do cashback e das devoluções.

## Quando o crédito sai

No dia seguinte ao fim do prazo de desistência, que é o de Trocas e devoluções (nunca menos de 7 dias) e conta da entrega. Se a loja não marca a entrega, o pedido conta como recebido 30 dias depois do pagamento. Uma devolução em andamento segura o crédito. Quem libera é `service/workers/shop.php`.

| Situação | O que acontece |
|---|---|
| Pedido cancelado ou reembolsado | Perde o crédito, mesmo já liberado. O que foi gasto não é cobrado de volta. A pessoa pode ser indicada de novo. |
| Devolveu só uma parte, antes da liberação | Se o que ficou não chega ao mínimo, não há crédito. Com crédito em porcentagem, vale o que ficou. |
| Devolveu só uma parte, depois da liberação | O crédito continua. |
| Pagamento depois do cancelamento | A indicação volta, a não ser que a pessoa já tenha usado outra. |
| Loja muda os valores ou desliga | Vale para as próximas compras. O que já foi prometido é pago. |
| Loja cancela o crédito no painel | É definitivo. O pedido de quem comprou não muda. |

## Regras

- O desconto é um cupom com dono: um por compra, não soma com outro cupom, não vale no atacado nem para produtos que não participam de promoções. As metas contam o valor depois dele, como com qualquer cupom.
- Não vale quando quem compra é quem indicou (conta, e-mail, CPF ou celular) nem para quem já tem compra paga com o mesmo e-mail, CPF ou conta.
- Cada CPF fica preso a uma indicação por vez, garantido pelo banco (`uq_shop_referral_friend`).
- O painel avisa quando o endereço de entrega é o mesmo de uma compra de quem indicou. Não bloqueia, porque pode ser alguém da família.
- Quem indicou vê a situação de cada compra, sem nome nem itens.
- Privacidade, cookies e termos ganham o trecho do programa enquanto ele está ligado. Página com texto próprio da loja precisa ser completada à mão.
