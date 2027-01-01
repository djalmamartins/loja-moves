# Avisos no WhatsApp

Em **Marketing, Avisos no WhatsApp**, a loja liga mensagens que saem sozinhas. O envio nasce **simulado**: cada aviso passa por todas as regras e aparece no painel com o texto e a hora, mas ninguém recebe nada e nada é cobrado.

| Aviso | Quando sai | Categoria na Meta |
| --- | --- | --- |
| Pix pendente | 30 minutos depois, se o pedido no Pix continua sem pagamento | Utilidade |
| Pagamento aprovado | Quando o pagamento é confirmado | Utilidade |
| Pedido enviado, com rastreio, ou pronto para retirar | Quando o pedido muda de situação | Utilidade |
| Carrinho esquecido | 4 horas depois da última mudança no carrinho | Marketing |

Todos começam desligados. Venda de marketplace não gera aviso. Os textos são fixos porque a Meta aprova cada um antes do uso.

## Quem recebe

- Só quem marca a caixa no fechamento. São duas caixas, nenhuma vem marcada: uma para o andamento do pedido, outra para o lembrete do carrinho, que é oferta. O link de pagamento da [venda pela conversa](VENDA-PELA-CONVERSA.md) mostra só a do pedido.
- Cada autorização e cada saída ficam guardadas com a data e o texto lido.
- Para sair: responder SAIR, usar **Parar lembretes** na mensagem do carrinho, **Parar avisos** na página do pedido, ou pedir à loja, que para ou apaga o número no painel.
- Numa loja publicada com envio simulado, as caixas não aparecem: a loja não promete o que não vai mandar.

## Regras

- Das 9h às 20h, no horário de Brasília. O que nasce fora espera a próxima abertura. O lembrete do carrinho não sai no domingo. A loja muda o horário entre 7h e 22h.
- Cada aviso do pedido sai uma vez. O lembrete, no máximo um por pessoa a cada 7 dias.
- Até 300 avisos por mês, ajustável até `WHATSAPP_MONTHLY`.
- Antes de sair, tudo é conferido de novo: se o Pix foi pago, a compra terminou ou a pessoa saiu, o aviso não vai.
- Quando o lembrete do carrinho vai de verdade pelo WhatsApp, o do e-mail não é mandado.
- Se não dá para saber se a mensagem saiu, ela não é repetida.
- As mensagens ficam guardadas por 180 dias.

## Quanto custa

A Meta cobra por mensagem entregue, direto da loja. Valores por mensagem para o Brasil, conferidos em 01/01/2027 em duas fontes de terceiros que concordam; a tabela oficial em reais não pôde ser aberta. **Confira na Meta antes de ligar.** Impostos não estão incluídos.

| Categoria | Preço |
| --- | --- |
| Utilidade (Pix, pagamento, envio) | R$ 0,0350 |
| Marketing (carrinho) | R$ 0,3217 |

Exemplo: 100 pedidos com três avisos cada e 50 lembretes dão R$ 10,50 + R$ 16,09 = R$ 26,59. A Meta pode mudar a categoria de um texto, e o preço muda junto; o painel avisa. Os valores do painel ficam em `config/whatsapp.php`.

## Ligar de verdade: a parte da Moves, uma vez

Há dois caminhos. Comece pelo primeiro.

**Testar numa loja própria**, sem passar pela análise para clientes:

1. Criar a empresa no [Meta Business](https://business.facebook.com) e um aplicativo em [developers.facebook.com](https://developers.facebook.com/apps) com o caso de uso WhatsApp.
2. Registrar um número para a loja. Se ele já é usado no aplicativo comum do WhatsApp, leia antes "Antes de escolher o número", abaixo.
3. Pôr a forma de pagamento na conta do WhatsApp, em **reais**. A Meta informa que, de 01/07/2027 em diante, não entrega mensagens de contas do Brasil em outra moeda.
4. Criar um usuário do sistema com acesso ao aplicativo e à conta do WhatsApp, e gerar o token com `whatsapp_business_messaging` e `whatsapp_business_management`.
5. No servidor, com endereço público e https, pôr `WHATSAPP_DRIVER=meta` no `.env` e reiniciar os processos.

**Oferecer a outros lojistas**, o cadastro como [provedor de tecnologia](https://developers.facebook.com/documentation/business-messaging/whatsapp/solution-providers/get-started-for-tech-providers):

1. Verificar a empresa, com CNPJ e site.
2. Pedir a análise do aplicativo, com ícone, política de privacidade e dois vídeos: uma mensagem enviada e recebida, e a criação de um texto.
3. Pedir o acesso avançado às duas permissões acima.
4. Falta construir a conexão por botão (Embedded Signup). Até lá, cada loja preenche os dados à mão.

## Ligar de verdade: a parte de cada loja

1. Em **Envio de verdade**, conectar: identificação do número, identificação da conta do WhatsApp, token e chave secreta do aplicativo. Ficam cifrados e não voltam para a tela.
2. **Mandar textos para aprovação** e esperar a Meta aprovar.
3. **Ligar envio de verdade**. Loja no período de teste grátis continua simulada.

Aviso que foi simulado nunca vira mensagem real. **Voltar a simular** desliga na hora.

## Antes de escolher o número

- Resposta de cliente só é lida para saber se é um pedido de saída. Ela não aparece no painel, e um número ligado só à API não mostra conversas no celular. O uso do mesmo número nos dois lugares (coexistência) depende do Embedded Signup.
- O nome e o endereço da loja fazem parte dos textos. Se um deles mudar, os textos precisam ser aprovados de novo.

## O que não foi testado

Nada foi enviado à Meta de verdade: não há conta. O envio, a aprovação dos textos e os avisos de entrega foram testados com respostas imitadas. O formato dos botões nas mensagens (o endereço e o "Parar lembretes") não pôde ser conferido na documentação e é o primeiro ponto a olhar no teste real.

## Para quem programa

`source/Services/Shop/WhatsApp/`: `Notices` decide e guarda na fila, `Contacts` cuida dos aceites, `Senders` escolhe entre `Simulated` e `Meta`, e `Texts` tem as mensagens. A fila anda em `service/workers/shop.php`. A Meta responde em `/webhooks/whatsapp`, só com assinatura válida.

Documentação da Meta: [preços](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing), [categorias](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization), [aceite](https://developers.facebook.com/documentation/business-messaging/whatsapp/getting-opt-in) e [códigos de erro](https://developers.facebook.com/documentation/business-messaging/whatsapp/support/error-codes/).
