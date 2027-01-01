# Vender pela conversa

Para a venda que se fecha no WhatsApp, no Instagram, no telefone ou no balcão. Fica em **Vendas > Vender pela conversa**; o botão **Novo pedido** também aparece em Pedidos.

## Montar o pedido

1. **Produtos**: busque por nome, SKU ou código de barras (o leitor digita e confirma sozinho). Num conjunto, escolha a opção de cada parte.
2. **Cliente**: busque quem já comprou ou escreva o que souber. O que faltar, o cliente completa no link. Para venda de balcão, pode ficar em branco.
3. **Entrega**: o cliente escolhe no link, retirada na loja, frete calculado agora pelo CEP ou um valor combinado.
4. **Desconto**: em % ou em R$, sobre o que sobra depois das promoções da loja.
5. **Recado**, que o cliente lê, e **anotação**, que só a equipe vê.

O total ao lado vem do servidor, com as mesmas contas do fechamento da loja: preços, atacado, conjuntos, promoções, brinde e desconto no Pix. Cupom e cashback não entram nessas vendas.

## Mandar o link

O pedido vira um link em `/comprar/...`, com a mensagem pronta. A loja não envia nada sozinha: **Abrir no WhatsApp** abre a conversa com o texto, e a pessoa confere e manda. Para o Instagram, copie e cole.

- **Prazo**: de 2 horas a 7 dias. Depois disso, quem abre vê o aviso para pedir outro.
- **Reserva**: marcada, tira as peças da venda até o fim do prazo. Se o link vencer ou for cancelado, elas voltam sozinhas. Desmarcada, as peças continuam à venda e podem acabar antes.
- **Preço**: o valor combinado não sobe enquanto o link vale. Se uma promoção deixar mais barato, o cliente paga o menor.
- **Uma compra por link**: depois de confirmado, o mesmo endereço leva ao pedido. Para vender de novo, use **Fazer outro igual**.

O pedido só existe quando o cliente confirma. Daí em diante segue como os outros: pagamento, prazo para pagar, separação, nota e rastreio, no canal "Venda pela conversa".

O CPF que a loja já tem nunca aparece inteiro no link, só os dois últimos números.

## Já recebi

Registra a venda paga por fora: Pix direto, dinheiro, maquininha, transferência ou outro meio. O estoque baixa na hora, e o pedido guarda quem lançou. No Pix direto entra o desconto do Pix da loja. Com **O cliente já levou**, o pedido fica como entregue.

O sistema não confere esse dinheiro: vale a palavra de quem registrou. Devolução também é feita por fora.

## Quem pode o quê

| Permissão | O que libera | Vem ligada em |
| --- | --- | --- |
| Vender pela conversa (`shop.sales`) | Montar, mandar link, registrar e cancelar | Administradores, Gerente, Operador e Vendas |
| Vender sem limite de desconto (`shop.sales.free`) | Passar do limite, combinar o valor do frete e mudar o limite | Administradores |

O **desconto máximo** começa em 10% e muda na própria tela. Quem não tem acesso a Pedidos, como o perfil **Vendas**, vê só as próprias vendas e não busca clientes.

## Para quem desenvolve

`SaleLinks` guarda o link em `shop_sale_links`, com um carrinho próprio em `shop_carts`. Nada recalcula preço: `Cart::summary()` faz as contas e `Orders::place(..., $link)` cria o pedido. `shop_carts.agreed_total` é o valor combinado e `shop_carts.held` diz que as peças já estão reservadas. `service/workers/shop.php` vence os links; abrir um link vencido também o encerra. A chave do formulário é única, então enviar duas vezes não vende duas vezes. Testes em `tests/Integration/SaleLinkTest.php`.
