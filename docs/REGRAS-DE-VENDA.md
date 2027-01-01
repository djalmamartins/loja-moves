# Regras de venda e acesso ao painel

Tudo começa desligado. Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 011) antes de abrir o painel.

## Cashback

Em **Promoções, Regras de venda**. Uma porcentagem do que o cliente pagou pelos produtos vira saldo para a próxima compra. O frete e o cashback usado não contam.

- A porcentagem que vale é a do momento da compra. O crédito nasce quando o pedido é pago, espera os dias de liberação e depois vence no prazo escolhido.
- O cliente usa o saldo no carrinho, com a conta aberta. Sai primeiro o crédito que vence antes.
- Pedido cancelado ou reembolsado perde o cashback dele e devolve o que tinha usado. Se o cashback já foi gasto em outra compra, a loja não cobra de volta.
- Devolvendo só uma parte das peças, vale a conta de [Trocas e devoluções](TROCAS-E-DEVOLUCOES.md). O vale de uma devolução entra no mesmo saldo, e o [vale-presente](VALE-PRESENTE.md) também.
- Quem comprou sem conta recebe ao criar a conta pela página do pedido, ou na conta que tem o mesmo e-mail e o mesmo documento.

## Limites de compra

Pedido mínimo em valor e em peças, máximo de peças, valor aceito em cada forma de pagamento e estados sem entrega ficam em **Regras de venda**. O mínimo e o máximo de um produto ficam no cadastro dele e somam todas as variações. O carrinho explica o que falta, e o pedido é conferido de novo no fechamento.

Um estado marcado ainda pode retirar no local. O desconto no Pix some quando o Pix não é aceito naquele valor.

## Atacado

Em **Clientes, Atacado**. O cliente cria a conta, manda os dados da empresa em `/atacado` e espera a aprovação.

- **Varejo e atacado**: todos veem o preço da loja, e o revendedor aprovado vê o dele.
- **Só atacado**: sem aprovação, a loja mostra os produtos sem preço e não vende. O catálogo do Google Merchant fica vazio.
- O preço vem da coluna **Atacado** de cada variação ou, sem ela, do desconto geral. O revendedor paga sempre o menor preço entre o de atacado e o da loja.
- Kits, desconto progressivo, cupons, brindes e cashback não valem no atacado. O Pix continua valendo.
- O mínimo do atacado é próprio, e o máximo de peças do varejo não se aplica.

A loja confere só se o CNPJ foi digitado certo, inclusive os novos, com letras. A situação da empresa precisa ser vista na Receita Federal.

## Login em duas etapas

No menu da sua foto, **Login em duas etapas**. Depois da senha, o painel pede o código de um aplicativo autenticador. Ao ligar, guarde os oito códigos de reserva: cada um entra uma vez.

Quem cuida dos usuários e das configurações pode exigir a etapa de todos e desligar a de quem perdeu o celular. Sem ninguém para ajudar, use o servidor:

```
php service/commands/two-step-off.php pessoa@exemplo.com
```

A chave fica cifrada com a `APP_KEY`. Se ela mudar, a etapa precisa ser desligada por esse comando e configurada de novo. A conta do cliente na loja não pede o código; só o painel pede.
