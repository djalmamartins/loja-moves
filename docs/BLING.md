# Bling e nota fiscal

O Bling é opcional. O lojista contrata a conta dele, direto no Bling, e conecta em **Integrações > Bling**. A Moveshop não contrata, não cobra e não vê a senha.

**Situação:** escrito a partir da referência oficial (`developer.bling.com.br`, consultada em 31/12/2026) e testado só com respostas simuladas. Nenhuma conta real foi usada. Antes de ligar numa loja que vende, faça o teste do fim desta página.

## Sem o Bling

A loja não emite nota. O lojista emite no sistema dele e registra no pedido, em **Nota fiscal**: o XML, o PDF do DANFE, a chave ou só o número. Com o XML ou a chave, número e série são preenchidos sozinhos. A chave também já aparece na etiqueta de envio, e o cliente baixa os arquivos na página do pedido.

Os arquivos ficam no banco da loja, e não na pasta de envios, porque trazem dados do cliente. Cada um pode ter até 3 MB. **Retirar** apaga o registro da loja e não cancela a nota na Sefaz.

O Asaas não resolve esta parte: ele emite só nota de serviço ([central de ajuda](https://central.ajuda.asaas.com/hc/pt-br/articles/32087783952795-O-Asaas-emite-nota-fiscal-de-servi%C3%A7o-ou-de-produto)).

## Conectar

1. No Bling, crie um aplicativo **privado** na Área do Integrador. O privado não passa por homologação.
2. No link de redirecionamento, cole o endereço que a tela mostra: `https://sua-loja/painel/loja/integracoes/bling/retorno`.
3. Marque os escopos de contatos, produtos, estoques, depósitos, pedidos de venda, notas fiscais, formas de pagamento, canais de venda e dados da empresa.
4. Copie o Client ID e o Client Secret para a tela, salve e clique em **Conectar ao Bling**.
5. Em Webhooks, cadastre `https://sua-loja/webhooks/bling` para pedidos de venda, notas fiscais e estoques. É opcional: sem ele, a loja consulta sozinha.

As credenciais ficam cifradas no banco da própria loja. Conectar não envia nada: a sincronização começa desligada.

Para emitir nota, a conta do Bling precisa de certificado digital, dados da empresa e regras fiscais preenchidos lá, e cada produto precisa do NCM.

## O que acontece com a sincronização ligada

| | O estoque é controlado na loja | O estoque é controlado no Bling |
| --- | --- | --- |
| Saldo | O Bling recebe o saldo físico da loja, e uma mudança feita lá é corrigida em até uma hora | A loja recebe o disponível do Bling, na hora com o webhook ou a cada 10 minutos |
| Preço, se marcado | Da loja para o Bling | Do Bling para a loja |
| Produto que falta | É cadastrado no Bling, um por variação | Aparece como pendência. **Trazer produtos novos** cria rascunhos dos produtos simples |

- Produtos são reconhecidos pelo **SKU**, que no Bling é o código.
- **Ao ligar, o saldo do lado escolhido substitui o do outro.** Quem vende em outros canais ligados ao Bling deve controlar o estoque no Bling. Para Shopee e TikTok Shop, ver [SHOPEE-E-TIKTOK.md](SHOPEE-E-TIKTOK.md).
- Entram os pedidos pagos depois de ligar. O cliente é procurado pelo CPF ou CNPJ; se já existir, o cadastro dele não é alterado.
- O reembolso antes do envio cancela o pedido no Bling e devolve o estoque. Se a nota já saiu, a loja não mexe e avisa: a nota é cancelada por uma pessoa.
- O brinde vai por R$ 0,01, devolvido no desconto, porque a nota não aceita item de graça.
- Vendas do Mercado Livre só vão se a opção estiver marcada. Deixe desmarcada se o Mercado Livre já estiver ligado ao Bling.

## Nota pelo Bling

No pedido pago, **Emitir nota no Bling** pede confirmação, envia o pedido se ele ainda não foi, cria a nota e manda para a Sefaz. Recusas aparecem na tela com o motivo do Bling. Nunca é automático.

Quando a nota sai, número, chave e link do DANFE entram no pedido e na página do cliente. Uma nota feita direto no Bling também aparece. Se o Bling marcar o pedido como atendido e houver código de rastreio, o pedido passa para enviado e o cliente é avisado, a menos que a etiqueta tenha sido feita pela loja.

## Por que nada entra em dobro

- Cada pedido e cada variação tem uma linha que guarda o par no Bling (`shop_erp_orders`, `shop_erp_products`), e cada passo é gravado antes do seguinte.
- Antes de criar um pedido, a loja procura pelo número dele. Uma resposta perdida não gera outro.
- O saldo é enviado como valor absoluto, e não como soma ou subtração. Enquanto uma venda não chegou ao Bling, o saldo daquela peça não é enviado.
- Quando o Bling manda no estoque, as vendas pagas que ele ainda não baixou são descontadas do saldo recebido.
- Antes de gerar uma nota, a loja confere se o pedido já tem uma.
- Falta de resposta volta para a fila. Recusa para e aparece em **Precisa de você**, com **Tentar tudo de novo**.

## Limites

- O Bling aceita 3 chamadas por segundo. Um catálogo grande leva alguns minutos na primeira vez.
- Nome, foto e descrição não são atualizados depois do cadastro.
- Produtos com variação do Bling não são trazidos: cadastre na loja com os mesmos SKUs, e estoque e preço passam a acompanhar.
- A nota usa o endereço do cadastro do cliente no Bling. Se ele já existia com outro endereço, corrija lá.
- A situação "cancelado" usa o código de fábrica do Bling (12).

## Para quem programa

`Erp/Erp.php` é o contrato, `Erp/Bling.php` fala com o serviço e `Erp/Sync.php` decide quando. Outro ERP implementa o contrato e entra em `Sync::client()`. A varredura roda no `service/workers/shop.php`; fechar a compra não depende do Bling.

## Teste com uma conta real

- [ ] Conectar uma conta de teste do Bling com dois produtos
- [ ] Ligar com o estoque na loja e conferir os dois saldos
- [ ] Fazer uma compra, pagar e ver o pedido, o cliente e a baixa no Bling
- [ ] Emitir a nota em homologação e conferir número, chave e DANFE no pedido
- [ ] Reembolsar um pedido sem nota e ver o cancelamento e o estoque de volta
- [ ] Trocar para o estoque no Bling, mudar um saldo lá e ver chegar na loja
