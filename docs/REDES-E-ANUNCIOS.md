# Redes e anúncios

Em **Marketing > Redes e anúncios**, cada loja preenche os perfis e os códigos que usa. Tudo entra sozinho em qualquer layout, e o que ficar vazio não aparece. Cada campo diz onde achar o código, confere o formato e mostra a situação.

| Campo | Onde entra |
|---|---|
| Instagram, Facebook, TikTok, YouTube, Pinterest, LinkedIn | Rodapé. O arroba do Instagram também vai para a seção **Instagram e fotos** |
| WhatsApp | Topo, rodapé, botões de conversa e item de menu do WhatsApp |
| X | Endereços da loja compartilhados no X |
| Google Analytics, Google Ads, pixel da Meta, pixel do TikTok, tag do Pinterest, Google Tag Manager | Páginas da loja, depois do aceite de cookies |
| Domínio no Google e na Meta | Metatag em todas as páginas |

O painel pede só o identificador. Programa colado é recusado. Na verificação do domínio dá para colar a metatag inteira: a loja guarda só o código.

"Ativo" quer dizer que o código tem o formato certo e já está na loja. Quem confirma que os dados chegam é o painel de cada serviço.

## O que é contado

| Momento | Analytics e Tag Manager | Meta e TikTok | Pinterest | Google Ads |
|---|---|---|---|---|
| Produto aberto | `view_item` | `ViewContent` | `pagevisit` | |
| Produto no carrinho | `add_to_cart` | `AddToCart` | `addtocart` | |
| Começo do fechamento | `begin_checkout` (só Analytics) | `InitiateCheckout` | `initiatecheckout` | |
| Compra paga | `purchase` (só Analytics) | `Purchase` | `checkout` | Conversão com o rótulo |

- A compra conta uma vez por navegador, quando o pagamento está confirmado e o cliente abre o pedido. O número do pedido vai junto, para o serviço também descartar repetição.
- Nas páginas com dados do cliente, a Meta e o Pinterest recebem só o aviso do evento, por imagem. O TikTok não aceita imagem: ele roda na página vazia `/medicao`, sem o endereço do pedido e sem os campos do formulário.
- O **Tag Manager** não entra no fechamento, na conta nem no pedido, porque um contêiner pode ler a página inteira. Não repita nele os serviços preenchidos na tela, ou a visita e o carrinho contam duas vezes. Só quem tem **Configurar integrações** troca esse campo.
- No Google Ads, use a conversão do rótulo ou a importada do Analytics, não as duas.

## Quem pode mexer

O perfil **Marketing**, em Configurações > Usuários, serve para uma pessoa ou empresa contratada. Ele abre o Início, só com as visitas, e a tela Redes e anúncios. Não vê pedidos, clientes, listas de e-mail nem pagamentos. Para deixar editar também a página inicial e os banners, libere **Gerenciar destaques** nas permissões da pessoa. O acesso conta no limite de pessoas do plano.

## Loja já instalada

Rode a migração 048 (`moveshop.php atualizar` na plataforma). O que já estava em Configurações e em Integrações continua valendo e aparece na tela nova. O texto da página Privacidade não muda sozinho: antes de ligar um serviço novo, veja se ela fala dele.

Formatos conferidos em 31/12/2026: [Google Ads](https://support.google.com/google-ads/answer/7548399), [Tag Manager](https://developers.google.com/tag-platform/tag-manager/datalayer), [TikTok](https://ads.tiktok.com/help/article/standard-events-parameters), [Pinterest](https://help.pinterest.com/en/business/article/add-event-codes). Os testes usam respostas simuladas; nenhuma conta real foi usada.
