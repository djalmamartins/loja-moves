# Integrações

No painel: **Pagamentos** para o Mercado Pago e o Pix, **Entregas** para o Melhor Envio e o frete, **Integrações** para o Bling e o Mercado Livre e **Marketing > Redes e anúncios** para o Instagram e os pixels. As credenciais são guardadas cifradas.

## Situação de cada uma

| Integração | Testado aqui | Falta |
| --- | --- | --- |
| Pix na chave da loja | Código e QR Code gerados, compra completa no navegador | Pagar um valor baixo com a chave real. A confirmação é manual |
| Google Analytics 4 e pixel da Meta | O que sai do navegador, com os serviços simulados | Ver os eventos no DebugView do Google e no Gerenciador de Eventos da Meta |
| Mercado Pago | Respostas simuladas, assinatura do webhook, reembolso | Compra com credenciais de teste e depois uma real |
| Melhor Envio: Jadlog e outras | Cotação, compra, impressão, cancelamento e rastreio com respostas simuladas | O mesmo caminho com token do ambiente de testes |
| Mercado Livre | Respostas simuladas de anúncio, estoque e pedido | Conectar uma conta, publicar um anúncio de teste e receber uma venda |
| Instagram | Conexão, busca, renovação e desconexão com respostas simuladas. Ver [INSTAGRAM.md](INSTAGRAM.md) | Criar o aplicativo na Meta e conectar uma conta de teste |
| Bling | Conexão, produtos, estoque, pedidos, reembolso e nota fiscal com respostas simuladas. Ver [BLING.md](BLING.md) | Conectar uma conta de teste e emitir uma nota em homologação |
| Consulta de CEP | Falha tratada: o cliente digita o endereço | Conferir o preenchimento automático com internet liberada |

Nenhuma chamada foi feita às contas reais desses serviços. O conector do Mercado Livre foi escrito sem acesso à documentação durante o desenvolvimento e é o que mais precisa de conferência.

## Mercado Pago

1. Em **Suas integrações**, crie um aplicativo e copie o access token.
2. Cadastre o webhook do evento **Order** com `https://sua-loja/webhooks/mercadopago` e copie a assinatura secreta.
3. Preencha os dois no painel e ligue o meio de pagamento.

As **parcelas sem juros** do painel vão no pagamento por cartão (`interest_free`, de 2 até o número que a loja mostrou). O formato veio do exemplo do SDK oficial e ainda não foi testado numa conta. Confira numa compra de teste se o Mercado Pago mostra as mesmas parcelas que a loja.

## Medição

Em **Marketing > Redes e anúncios**, informe os códigos do Google, da Meta, do TikTok e do Pinterest. Ver [REDES-E-ANUNCIOS.md](REDES-E-ANUNCIOS.md). O aviso de cookies aparece sozinho. Eventos: ver o produto, colocar no carrinho, começar o fechamento e comprar. A compra conta uma vez, quando o pagamento está confirmado e o cliente vê a página do pedido. Quem recusa os cookies ou não volta à página não é contado, então o total do Google fica abaixo do painel.

## Melhor Envio

1. Crie a conta e gere o token. O ambiente de testes (`sandbox.melhorenvio.com.br`) tem conta e token próprios: comece por ele e marque a opção no painel.
2. Preencha o CEP de origem e o CNPJ ou CPF em **Entregas**, e o endereço, o telefone e o e-mail da loja em **Configurações**. A etiqueta usa todos.
3. Marque as transportadoras. A Loja da Tribo começa com Jadlog .Package (econômica) e .Com (expressa).
4. Peso e medidas de cada variação definem o preço, então cadastre os do pacote pronto.

### Etiqueta

No pedido pago, **Preparar etiqueta** mostra o preço sem gastar nada. **Comprar** pede confirmação e usa o saldo do Melhor Envio. Depois é só imprimir e postar.

- A compra só acontece por essa confirmação, e com o preço que apareceu na tela. Se ele mudou, a loja avisa e não compra.
- Se a resposta da compra não chegar, a etiqueta fica em "Confirmando a compra" e a loja consulta o Melhor Envio, sem comprar de novo.
- O link de impressão abre só para quem está conectado na conta do Melhor Envio, porque a etiqueta traz dados do cliente.
- O processo de segundo plano consulta a situação a cada 30 minutos. A postagem passa o pedido para enviado, com e-mail e rastreio ao cliente, e a entrega o conclui.
- Com a chave da NF-e, o envio é comercial e exige CNPJ e inscrição estadual. Sem ela, sai com declaração de conteúdo, que tem indenização menor e não é aceita por toda transportadora em todos os estados.
- Jadlog .Package Centralizado, LATAM, Azul e Buslog pedem a escolha de uma agência. A loja cota esses serviços, mas a etiqueta sai no site do Melhor Envio.

## Mercado Livre

1. Crie um aplicativo no portal de desenvolvedores, com o endereço de retorno `https://sua-loja/painel/loja/canais/mercadolivre/retorno` e as notificações de pedidos em `https://sua-loja/webhooks/mercadolivre`.
2. Preencha o ID e a chave no painel e conecte a conta em **Mercado Livre**.
3. Informe a comissão para a loja sugerir o preço do anúncio.

Webhooks não chegam em `loja.lab`, que só existe na sua máquina. Para testá-los, use um endereço público com HTTPS.

## O que ainda não existe

- Emissão de NF-e pela própria loja. Ela sai pelo Bling conectado ou é feita no emissor do lojista e registrada no pedido. Ver [BLING.md](BLING.md).
- Shopee, Amazon e Magalu. A estrutura de canais está pronta para recebê-los.
- Disparo de campanhas. A lista de novidades sai em CSV para a ferramenta de envio.
- Contrato direto com os Correios. Eles entram pelo Melhor Envio.
- Contrato direto com a Jadlog. Um conector próprio implementa `Shipping/LabelCarrier`, sem mudar pedido nem painel.

## Checklist de produção

- [ ] `APP_ENV=production`, HTTPS e `APP_URL` com o domínio final
- [ ] `APP_KEY` guardada fora do servidor: sem ela, as credenciais precisam ser cadastradas de novo
- [ ] Processo `service/workers/shop.php --loop` sempre ativo
- [ ] SMTP configurado e e-mail de pedido recebido
- [ ] Backup diário do banco e de `storage/images`
- [ ] CNPJ, endereço e canais de atendimento preenchidos
- [ ] Textos de troca, privacidade e termos revisados por um profissional
- [ ] Uma compra real, do pagamento ao reembolso
