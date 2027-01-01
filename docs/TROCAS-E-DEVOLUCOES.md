# Trocas e devoluções

O cliente pede na página do pedido, a loja responde no painel, e cada etapa manda um e-mail. Nenhuma tela envia dinheiro, compra etiqueta ou estorna cartão: a loja faz isso onde já faz hoje e registra aqui.

## O caminho

1. **Cliente**, em `/pedido/{chave}/troca`: marca as peças, o motivo (desistiu, tamanho ou cor, defeito, peça errada) e o que prefere (troca, vale ou dinheiro). Com defeito, pode mandar até quatro fotos. A conta aparece ao lado antes do envio.
2. **Loja**, em Vendas > Trocas e devoluções: aprova com o código de postagem digitado ou com instruções, registra a chegada, diz quantas peças voltam à venda e conclui.
3. Quem perdeu o endereço do pedido entra por `/rastrear`, com número e e-mail.

Antes de o pedido sair, o cliente pode desistir da compra inteira. O envio fica parado no painel até a loja devolver o dinheiro.

## Prazos

Ficam em Trocas e devoluções > Prazos e regras, e a política da loja lê os mesmos números. Contam do dia seguinte ao recebimento; sem data de entrega, o prazo não barra.

| Motivo | Padrão | Limite | O que pode | Quem paga a volta |
|---|---|---|---|---|
| Arrependimento | 7 dias | nunca menos de 7 | troca, vale ou dinheiro | loja |
| Defeito ou peça errada | 90 dias | nunca menos de 90 | troca, vale ou dinheiro | loja |
| Tamanho ou cor | 30 dias | zero desliga | troca ou vale | a loja escolhe |

Dentro dos dias de arrependimento, trocar o tamanho também permite dinheiro. No atacado não há arrependimento nem vale. Venda pela conversa entra como a da loja, e a marcada como Balcão não tem arrependimento, porque a lei fala de compra à distância. Compras de marketplace são resolvidas lá.

## A conta

Cada peça vale **o que foi pago por ela**. Os descontos são divididos, na proporção do preço, entre as peças que os receberam. A soma das peças é sempre o que o cliente pagou, centavo por centavo.

Exemplo: top de R$ 120 e calcinha de R$ 80 num conjunto com 10%, mais uma canga de R$ 50 e frete de R$ 20.

| Peça | Preço | Desconto do conjunto | Pago |
|---|---|---|---|
| Top | 120,00 | 12,00 | 108,00 |
| Calcinha | 80,00 | 8,00 | 72,00 |
| Canga | 50,00 | 0,00 | 50,00 |

- Devolveu só o top: recebe **R$ 108,00**. A calcinha continua por R$ 72,00; o desconto dela não é cobrado de volta.
- Devolveu depois o resto: recebe R$ 122,00 das peças e os R$ 20,00 do frete. As duas somam os R$ 250,00 pagos.

| Situação | Regra |
|---|---|
| Cupom e Pix | Divididos entre as peças. |
| Desconto combinado na conversa | Dividido entre todas as peças, na proporção do que cada uma custou. |
| Peça fora das promoções | Não recebeu desconto, então volta pelo preço cheio. O pedido guarda isso no dia da compra. |
| Cashback ou vale usado | Volta para o saldo, na parte da peça. Nunca vira dinheiro. A entrega paga com vale volta para o vale. |
| Cashback que a peça geraria | Deixa de valer. O que já foi gasto não é cobrado. |
| Brinde | Volta junto se o que ficou não chega ao valor mínimo dele. Em defeito ou erro da loja, só se tudo voltar. |
| Frete da ida | Volta quando o pedido inteiro volta, mesmo em dois pedidos. |
| Vale | Entra no mesmo saldo do cashback, com prazo próprio (365 dias, no mínimo 90). |
| Acerto da loja | Pode somar, como o frete gasto pelo cliente. No prazo de arrependimento não pode tirar. |

## Estoque e dinheiro

- A troca reserva a nova opção na aprovação e baixa na conclusão.
- Peça com defeito começa com zero unidades voltando à venda.
- Se todas as peças voltam em dinheiro, o pedido vira Reembolsado. Se volta uma parte, o pedido continua valendo e o relatório de vendas mostra o devolvido à parte, sem descontar das vendas.
- O botão Reembolsar do pedido fica bloqueado quando há devolução de peças, para não devolver duas vezes.
- Devolução parcial de Mercado Pago ou Asaas é feita no site deles e registrada aqui.
- Se o Bling controla o estoque, a entrada precisa ser registrada lá também.

## Cuidados

- As fotos são refeitas em JPEG, sem a localização que o celular grava, e só abrem pelo endereço do pedido ou no painel. Elas ficam no banco.
- A chave Pix do cliente é apagada quando a devolução termina.
- Com devolução aberta, a conta do cliente não pode ser apagada. Ao apagar depois, as fotos e o recado somem; peças e valores ficam com o pedido.
- Desistência dentro do prazo não pode ser recusada no pedido. Depois da chegada, a loja pode contestar o que recebeu.

## Para um advogado conferir

1. O frete da ida não volta na devolução parcial por arrependimento. A lei fala em devolver os valores pagos e não trata da parte.
2. O brinde voltar junto quando o que ficou não chega ao mínimo.
3. Os 90 dias são o prazo legal de produto durável. Defeito escondido conta de quando aparece, e por isso o site manda falar com a loja depois do prazo.

## No código

`Returns` cuida das etapas, `ReturnMath` da divisão, `ReturnRules` dos prazos e `Credits` do vale. Tabelas `shop_returns`, `shop_return_items` e `shop_return_photos` (migração 110); `shop_credits.source` separa cashback de vale (111); `shop_order_items.promo` e `shop_orders.pix_promo` guardam quem recebeu desconto (112).
