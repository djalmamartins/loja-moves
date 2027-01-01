# Vale-presente

O cliente paga um valor agora e outra pessoa gasta depois. Começa **desligado**. Liga em **Vendas > Vales-presente > Ligar a venda**. Para aparecer no menu ou no rodapé, escolha o destino **Vale-presente** em Menus.

## O caminho

1. **Compra**, em `/vale-presente`: valor pronto ou livre, nome de quem ganha, recado e para onde vai o e-mail (quem ganha ou quem compra). Não pede endereço e não passa pelo carrinho.
2. **Pagamento**: o mesmo dos pedidos. O código só nasce quando o pagamento é aprovado, e o pedido fica entregue na hora.
3. **Presente**: o e-mail leva o código e o link `/vale/{chave}`, com o cartão, copiar, imprimir e **Usar agora**.
4. **Uso**: no carrinho, no campo do vale. O campo do cupom também reconhece um vale. Cada compra leva até 5.
5. **Painel**: lista, saldo, compras pagas, mandar de novo, dar prazo e cancelar o que resta. O código inteiro nunca aparece no painel, só o final.

## É pagamento, não desconto

| Regra | Como fica |
| --- | --- |
| Metas, brindes, frete grátis, valor mínimo | Contam o preço dos produtos, antes do vale |
| "Não participa de promoções" | O vale paga esses produtos também |
| Cashback da compra | A parte paga com vale conta, porque é dinheiro do cliente |
| Entrega | O vale paga, depois dos produtos |
| Desconto no Pix | Só sobre o que falta pagar |
| Nota no Bling | Sai pelo valor da venda, sem descontar o vale |
| Indique e ganhe | Pagar com vale não muda o crédito. Comprar um vale não conta como primeira compra nem libera o link de indicação |
| Comprar um vale | Não usa cupom, não conta para meta, brinde, Pix com desconto nem cashback |

O saldo é um só, em `shop_credits`. O **vale de uma devolução** e o **vale-presente** são tratados do mesmo jeito. O cashback e o crédito de indicação são saldo dado pela loja: entram primeiro e pagam só produtos.

Quem compra com a conta aberta guarda na conta o que sobrar. A partir daí, o código só vale nela. Sem conta, o saldo continua no código.

## Quando algo volta

- **Compra cancelada ou devolvida**: a parte do vale volta para ele, com a entrega quando o pedido inteiro volta. Se o vale venceu, ganha mais 30 dias.
- **Quem comprou o vale desiste**: no prazo de arrependimento, se nada foi usado, recebe tudo e o vale é cancelado. Enquanto o pedido de desistência está aberto, o código não funciona.
- **Vale já usado em parte**: a loja pode cancelar o que resta na tela do vale e registrar como devolveu o dinheiro.
- **Estorno feito no provedor com o vale já usado**: o resto do saldo é cancelado e a loja recebe um aviso no pedido.

## Segurança

- Código com 16 letras e números sorteados. O banco guarda só um resumo e uma cópia cifrada com a `APP_KEY`. **Trocar a `APP_KEY` impede de mostrar e reenviar os códigos.** O e-mail do presente fica na fila com o código só até ser enviado.
- 15 tentativas a cada 10 minutos por conexão.
- Duas compras ao mesmo tempo com o mesmo código: a primeira usa, a segunda é avisada. Testado com seis ao mesmo tempo.
- A página do pedido só mostra o código a quem acabou de comprar naquele navegador ou está na conta da compra. Os outros podem só reenviar para os e-mails da compra.
- Mandar para outro e-mail cria um código novo, e o antigo deixa de valer.

## Validade e lei

Não encontramos uma lei federal que fixe um prazo para vale-presente. O que vale é o Código de Defesa do Consumidor: informação clara antes da compra (artigos 6º, III, e 31), nada que dê vantagem exagerada à loja (artigos 39, V, e 51, IV) e 7 dias para desistir de compra pela internet (artigo 49). Pode haver lei do estado ou da cidade.

A regra da loja, escrita a partir disso:

- **Sem prazo**, que é o padrão e o mais seguro.
- Se a loja quiser um prazo, o mínimo é de **12 meses**. Ele aparece antes da compra, no e-mail, no cartão e nos termos.
- Mudar o prazo não muda os vales já vendidos.
- O saldo que sobra de uma compra não se perde.
- O vale não vira dinheiro, fora da desistência de quem comprou.
- A loja pode dar mais prazo a um vale vencido.

**Confirme com um advogado antes de usar um prazo, e com o contador como emitir a nota na venda do vale e na dos produtos.**

## Limites

- Na venda pela conversa (`/comprar`), o vale ainda não pode ser usado.
- O vale de outra loja da plataforma não funciona: cada loja tem os seus.
- Não há data marcada para enviar o presente: ele sai quando o pagamento é aprovado.
- E-mail de verdade depende do provedor de e-mail da loja.

## Por dentro

`Vouchers` cuida da compra, do código, da página e do painel; `Credits` do saldo; `Orders::place` confere e gasta dentro da mesma trava do pedido. Tabelas `shop_vouchers` e `shop_cart_vouchers` (migração 125). `shop_orders.voucher` marca a compra de um vale; `voucher_products` e `voucher_shipping`, quanto de cada pedido foi pago com vale (126).
