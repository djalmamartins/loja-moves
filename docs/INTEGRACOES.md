# Integrações

No painel: **Pagamentos** para o Mercado Pago, o Asaas e o Pix, **Entregas** para o Melhor Envio e o frete, **Integrações** para o Bling e o Mercado Livre e **Marketing > Redes e anúncios** para o Instagram e os pixels. As credenciais são guardadas cifradas.

## Situação de cada uma

| Integração | Testado aqui | Falta |
| --- | --- | --- |
| Pix na chave da loja | Código e QR Code gerados, compra completa no navegador | Pagar um valor baixo com a chave real. A confirmação é manual |
| Google Analytics 4 e pixel da Meta | O que sai do navegador, com os serviços simulados | Ver os eventos no DebugView do Google e no Gerenciador de Eventos da Meta |
| Mercado Pago | Respostas simuladas, assinatura do webhook, reembolso | Compra com credenciais de teste e depois uma real |
| Asaas | Pix, boleto, cartão parcelado, aviso, devolução e cancelamento com respostas simuladas | Compra com chave do ambiente de testes e depois uma real |
| Melhor Envio: Jadlog e outras | Cotação, compra, impressão, cancelamento e rastreio com respostas simuladas | O mesmo caminho com token do ambiente de testes |
| Mercado Livre | Respostas simuladas de anúncio, estoque e pedido | Conectar uma conta, publicar um anúncio de teste e receber uma venda |
| Instagram | Conexão, busca, renovação e desconexão com respostas simuladas. Ver [INSTAGRAM.md](INSTAGRAM.md) | Criar o aplicativo na Meta e conectar uma conta de teste |
| Bling | Conexão, produtos, estoque, pedidos, reembolso e nota fiscal com respostas simuladas. Ver [BLING.md](BLING.md) | Conectar uma conta de teste e emitir uma nota em homologação |
| Shopee e TikTok Shop | Entrada, cancelamento, estoque e envio de produtos pelo Bling, com respostas simuladas. Ver [SHOPEE-E-TIKTOK.md](SHOPEE-E-TIKTOK.md) | Conectar um Bling com os dois canais e fazer uma venda barata em cada um |
| Consulta de CEP | Falha tratada: o cliente digita o endereço | Conferir o preenchimento automático com internet liberada |

Nenhuma chamada foi feita às contas reais desses serviços. O conector do Mercado Livre foi escrito sem acesso à documentação durante o desenvolvimento e é o que mais precisa de conferência.

## Mercado Pago

1. Em **Suas integrações**, crie um aplicativo e copie o access token.
2. Cadastre o webhook do evento **Order** com `https://sua-loja/webhooks/mercadopago` e copie a assinatura secreta.
3. Preencha os dois no painel e ligue o meio de pagamento.

As **parcelas sem juros** do painel vão no pagamento por cartão (`interest_free`, de 2 até o número que a loja mostrou). O formato veio do exemplo do SDK oficial e ainda não foi testado numa conta. Confira numa compra de teste se o Mercado Pago mostra as mesmas parcelas que a loja.

## Asaas

Opcional, com a conta do próprio lojista. Substitui o Mercado Pago: os dois não ficam ligados juntos, para o cliente não ver Pix e cartão repetidos. Escrito a partir de [docs.asaas.com](https://docs.asaas.com), consultado em 31/12/2026.

1. Abra a conta. Para testar, use o [ambiente de testes](https://sandbox.asaas.com), que tem conta e chave próprias. A loja reconhece a chave de testes sozinha e avisa na tela.
2. Cadastre uma chave Pix na conta do Asaas, ou o Pix não é gerado.
3. Em **Integrações**, no Asaas, gere a chave de API. Cole em **Pagamentos**, ligue e salve.

Ao salvar, a loja cadastra na conta o endereço dos avisos (`https://sua-loja/webhooks/asaas`) com uma senha sorteada só para ela. Se não conseguir, avisa e consulta a cada 30 minutos.

- **Pix**: o código aparece na página do pedido e a confirmação é automática.
- **Boleto**: abre a fatura do Asaas. O vencimento é o prazo do pedido, e as peças ficam reservadas por mais quatro dias úteis, enquanto o banco compensa. Aumente **Horas para pagar** se vender muito no boleto.
- **Cartão**: abre a página do Asaas, e nenhum dado de cartão passa pela loja. O cliente parcela até o número de parcelas **sem juros** da loja, e o custo é do lojista. Parcelamento com juros para o cliente não foi incluído.
- **Devolução**: automática no Pix e no cartão. No boleto, o lojista devolve por fora, porque o Asaas pede os dados bancários do cliente.
- Um pedido cancelado, ou pago de outra forma, tem a cobrança aberta apagada no Asaas em alguns minutos.
- Contestação de cartão não muda o pedido: acompanhe no Asaas.
- O Asaas emite nota de serviço, e não de produto. Para a nota do pedido, ver [BLING.md](BLING.md).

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

## WhatsApp

Avisos automáticos pela API oficial da Meta, simulados até serem ligados no servidor e na loja. Ver [WHATSAPP.md](WHATSAPP.md).

## CNPJ com letras

Desde julho de 2026 um CNPJ novo pode ter letras nas 12 primeiras posições. Os dois últimos são sempre números, e os CNPJs antigos não mudam ([Receita Federal](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/perguntas-e-respostas/cnpj/cnpj-alfanumerico.pdf)). A loja aceita os dois e envia sem pontos, com letras maiúsculas.

| Serviço | O que ele informa, consultado em 01/01/2027 |
| --- | --- |
| Bling | [Aceita](https://ajuda.bling.com.br/hc/pt-br/articles/40642498366103-CNPJ-Alfanum%C3%A9rico-Entenda-o-que-muda-e-como-o-Bling-est%C3%A1-preparado) em cadastros e notas. Não fala da API |
| Asaas | [Diz que já atualizou os sistemas](https://blog.asaas.com/release/mudancas-no-cnpj-alfanumerico/). O campo da API é texto, mas a documentação não fala de letras |
| Melhor Envio | [Aceita](https://centraldeajuda.melhorenvio.com.br/hc/pt-br/articles/52468112969876-Novo-CNPJ-Alfanum%C3%A9rico-o-que-%C3%A9-e-como-funciona-no-Melhor-Envio) em cadastros e etiquetas, com as transportadoras dele. Não fala da API |
| Mercado Pago | Sem confirmação na documentação lida. Teste antes de depender dele |

Nenhum foi testado com uma conta real.

## O que ainda não existe

- Emissão de NF-e pela própria loja. Ela sai pelo Bling conectado ou é feita no emissor do lojista e registrada no pedido. Ver [BLING.md](BLING.md).
- Shopee e TikTok Shop sem o Bling. Pelo Bling, ver [SHOPEE-E-TIKTOK.md](SHOPEE-E-TIKTOK.md).
- Amazon e Magalu. A estrutura de canais está pronta para recebê-los.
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
- [ ] Registros de acesso do servidor guardados por 6 meses; ver [como fazer](PLATAFORMA.md#registros-de-acesso)
- [ ] Textos de troca, privacidade e termos revisados por um profissional
- [ ] Uma compra real, do pagamento ao reembolso
