# Integrações

Tudo se cadastra em **Painel > Integrações**. As credenciais são guardadas cifradas.

## Situação de cada uma

| Integração | Testado aqui | Falta |
| --- | --- | --- |
| Pix na chave da loja | Código e QR Code gerados, compra completa no navegador | Pagar um valor baixo com a chave real. A confirmação é manual |
| Mercado Pago | Respostas simuladas, assinatura do webhook, reembolso | Compra com credenciais de teste e depois uma real |
| Melhor Envio | Respostas simuladas | Cotação com token do ambiente de testes |
| Mercado Livre | Respostas simuladas de anúncio, estoque e pedido | Conectar uma conta, publicar um anúncio de teste e receber uma venda |
| Consulta de CEP | Falha tratada: o cliente digita o endereço | Conferir o preenchimento automático com internet liberada |

Nenhuma chamada foi feita às contas reais desses serviços. O conector do Mercado Livre foi escrito sem acesso à documentação durante o desenvolvimento e é o que mais precisa de conferência.

## Mercado Pago

1. Em **Suas integrações**, crie um aplicativo e copie o access token.
2. Cadastre o webhook do evento **Order** com `https://sua-loja/webhooks/mercadopago` e copie a assinatura secreta.
3. Preencha os dois no painel e ligue o meio de pagamento.

## Melhor Envio

Gere o token, informe o CEP de origem e o documento do remetente. Peso e medidas de cada variação definem o preço, então cadastre os do pacote pronto.

## Mercado Livre

1. Crie um aplicativo no portal de desenvolvedores, com o endereço de retorno `https://sua-loja/painel/loja/canais/mercadolivre/retorno` e as notificações de pedidos em `https://sua-loja/webhooks/mercadolivre`.
2. Preencha o ID e a chave no painel e conecte a conta em **Mercado Livre**.
3. Informe a comissão para a loja sugerir o preço do anúncio.

Webhooks não chegam em `loja.lab`, que só existe na sua máquina. Para testá-los, use um endereço público com HTTPS.

## O que ainda não existe

- Emissão de NF-e. O painel avisa antes do envio e o produto já guarda o NCM.
- Compra e impressão de etiqueta pelo painel. Hoje a loja cota o frete e guarda o código de rastreio.
- Shopee, Amazon e Magalu. A estrutura de canais está pronta para recebê-los.
- Disparo de campanhas. A lista de novidades sai em CSV para a ferramenta de envio.
- Contrato direto com os Correios. Eles entram pelo Melhor Envio.

## Checklist de produção

- [ ] `APP_ENV=production`, HTTPS e `APP_URL` com o domínio final
- [ ] `APP_KEY` guardada fora do servidor: sem ela, as credenciais precisam ser cadastradas de novo
- [ ] Processo `service/workers/shop.php --loop` sempre ativo
- [ ] SMTP configurado e e-mail de pedido recebido
- [ ] Backup diário do banco e de `storage/images`
- [ ] CNPJ, endereço e canais de atendimento preenchidos
- [ ] Textos de troca, privacidade e termos revisados por um profissional
- [ ] Uma compra real, do pagamento ao reembolso
