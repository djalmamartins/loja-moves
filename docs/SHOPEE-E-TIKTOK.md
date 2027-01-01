# Shopee e TikTok Shop pelo Bling

O lojista vende nos dois canais pela conta do Bling dele, e a Moveshop recebe as vendas. Não há conexão direta com a Shopee nem com o TikTok Shop. Fica em **Marketplaces > Shopee e TikTok Shop**, começa desligado e tem o passo a passo na própria tela.

**Situação:** escrito a partir da [central de ajuda](https://ajuda.bling.com.br) e da referência do Bling (consultadas em 01/01/2027) e testado só com respostas simuladas. Os nomes dos campos da API foram conferidos também nos tipos do pacote `bling-erp-api`. Nenhuma conta real foi usada.

## Quem faz o quê

| Onde | O que |
| --- | --- |
| Moveshop | Mostra a venda com a origem certa, separa, confere, imprime a lista e conta nos relatórios |
| Bling | Estoque, nota fiscal, anúncio, preço do canal e importação dos pedidos |
| Shopee e TikTok Shop | Conversa com o cliente, cancelamento, etiqueta e dinheiro |

## O que é preciso no Bling

1. Instalar e autenticar a [Shopee](https://ajuda.bling.com.br/hc/pt-br/articles/4414396074007-Configura%C3%A7%C3%A3o-da-Shopee) e o [TikTok Shop](https://ajuda.bling.com.br/hc/pt-br/articles/31322407326103-Configura%C3%A7%C3%A3o-do-TikTok-Shop) na Central de Extensões, com a atualização de estoque ligada e o mesmo depósito da loja.
2. Ligar a importação automática de pedidos: venda paga em **Em andamento**, cancelada em **Cancelado**.
3. Ligar a [reserva de estoque](https://ajuda.bling.com.br/hc/pt-br/articles/360036512833-Como-dar-baixa-no-estoque-no-momento-que-o-pedido-for-feito-Reserva-de-estoque). É ela que tira a peça do saldo assim que o pedido entra no Bling.
4. No [Gerenciador de Transições](https://ajuda.bling.com.br/hc/pt-br/articles/360039070654-Gerenciador-de-transi%C3%A7%C3%B5es-para-situa%C3%A7%C3%B5es-de-pedidos-de-venda), lançar o estoque na passagem para Atendido. Quem já lança pela nota fiscal não precisa dos dois.
5. Usar nos anúncios o mesmo SKU da loja. O Bling [acha o produto da venda por ele](https://ajuda.bling.com.br/hc/pt-br/articles/360056426734).

## Regras

- **O estoque precisa ser controlado no Bling.** Com a loja no comando, ela gravaria o saldo dela por cima da venda do canal. A tela não deixa ligar de outro jeito, nem mudar depois sem desligar os canais.
- **A peça baixa uma vez só.** O pedido do canal entra com `stock_elsewhere=1` e não mexe em quantidade: nem na entrada, nem no cancelamento. O saldo novo é lido do Bling logo em seguida.
- **O pedido não volta ao Bling.** Ele já nasce ligado ao de lá, e a loja nunca altera, cancela ou dá baixa num pedido de canal.
- **Nada nosso chega ao cliente do canal.** Nem e-mail, nem cobrança, nem pedido de avaliação. CPF, e-mail e telefone não são copiados para a loja.
- **Só entra venda paga.** Em aberto e Em digitação contam como não pagas e aparecem em **Esperando pagamento**.
- Entram as vendas com data a partir do dia em que o canal foi ligado. A procura é a cada 5 minutos, ou na hora com o aviso de pedidos de venda do Bling (ver [BLING.md](BLING.md)).
- Cancelada no canal, a venda passa para Reembolsado e a equipe recebe o aviso de não enviar.
- Atendido no Bling não marca como enviado, a menos que o lojista peça: quem emite nota automática tem Atendido antes de o pacote sair.
- SKU desconhecido e saldo negativo aparecem em **Precisa de você**.

## Levar produtos

**Levar os que faltam** cria no Bling o que ele ainda não tem, com nome, SKU, preço, peso e o estoque daquele momento. O que já existe lá fica com o saldo de lá. Enquanto o saldo de um produto novo não é gravado, o do Bling não é lido, para o zero inicial não tirar a peça de venda.

## Limites

- **Pode haver venda acima do estoque** nos minutos entre a venda e a atualização dos saldos, que depende também do tempo do Bling e do canal. A loja avisa quando o saldo fica negativo. Para peça única, não anuncie em dois lugares.
- Cada cor e tamanho vai ao Bling como produto separado. Para um anúncio só com variações, monte no Bling ou no canal e use os mesmos SKUs.
- Fotos, descrição, categoria e anúncio não são enviados pela loja.
- A nota sai pelo Bling, e não pelo botão do pedido, porque é ele que a envia ao canal.
- Uma conta da Shopee e uma do TikTok Shop por loja.
- Pedido enviado pelo depósito da própria Shopee (fulfillment) entraria na lista de separação sem precisar. Não ligue a importação desses pedidos.
- O Bling não informa pela API se a reserva de estoque está ligada. Por isso ela está no passo a passo, e não numa conferência automática.
- A central de ajuda não diz em que planos os dois canais estão incluídos. Confirme com o Bling antes de contratar.

## Teste com uma conta real

- [ ] Conectar o Bling com os canais, atualizar a lista e ver os dois reconhecidos
- [ ] Levar um produto e conferir o saldo lá
- [ ] Fazer uma compra barata no canal, sem pagar, e ver em Esperando pagamento
- [ ] Pagar e ver o pedido na loja com o canal certo, e o estoque uma peça menor nos três lugares
- [ ] Emitir a nota no Bling e ver o número no pedido
- [ ] Mudar para Atendido e conferir que o saldo não sobe
- [ ] Cancelar outra compra e ver o aviso e a peça de volta
