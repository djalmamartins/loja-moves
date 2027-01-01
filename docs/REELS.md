# Reels

Vídeos em pé que tocam na loja e levam ao produto. Ficam em **Loja virtual, Reels**. Depois de atualizar o código, aplique as migrações 017, 058, 059 e 060.

## No painel

- **Novo vídeo**: em pé (9:16, de preferência 1080 × 1920), MP4 ou MOV em H.264, até 100 MB e 3 minutos. A loja guarda até 30.
- **Envio**: o arquivo vai em pedaços de 1 MB, então não depende do limite de envio do PHP. Se a conexão cair, tenta de novo sozinho e depois mostra **Continuar o envio**. Ao fechar a página, basta escolher o mesmo arquivo em até dois dias.
- **Capa**: sai de um dos primeiros quadros. Dá para parar o vídeo em outro ponto e usar aquele quadro, ou enviar uma imagem. Sem capa, vale a foto do produto.
- **Produto, título, ordem e situação**: tudo opcional, menos a capa ou o produto para publicar.
- **Outros produtos no mesmo vídeo**: até cinco no total. A loja mostra o principal no cartão e, na tela cheia, um botão com a lista de todos. O vídeo também aparece na página de cada um, se essa opção estiver ligada. Produto fora da loja some da lista; se for o principal, o próximo assume.
- **Mostrar na página inicial**: aparece enquanto a página não mostra os Reels. Usa a seção de vídeos em pé que já existe ou cria uma depois da primeira vitrine. Se houver um rascunho aberto, entra nele e espera a publicação.

Vídeo do iPhone em HEVC é recusado, porque muitos navegadores não o tocam: em Ajustes, Câmera, Formatos, escolha **Mais compatível**.

## Na loja

A seção **Reels e vídeos** da página inicial e das landing pages mostra os dez primeiros publicados. Sem nenhum, ela não aparece.

- É um carrossel: o vídeo do centro é maior, e a fileira desliza até o próximo, sem ponto final. Anda pelas setas, pelas bolinhas, arrastando com o dedo ou o mouse e pelo teclado. O toque num vídeo do lado o traz para o centro. Com um vídeo só, não há setas.
- Nenhum vídeo é pedido antes de a seção chegar à tela. Só o do centro toca; os outros mostram a capa. Na página de vídeos tocam o mais perto do meio no celular e os três mais perto no computador.
- **Som**: tudo começa no mudo, na página e na tela cheia, inclusive vídeos do YouTube e do Vimeo. O botão de alto-falante libera. Na página vale só para aquele vídeo; na tela cheia segue de um vídeo ao outro até fechar. Vídeo sem áudio não mostra o botão.
- O toque no vídeo do centro abre a tela cheia. O vídeo se repete até a pessoa passar ao próximo, arrastando, pela roda do mouse, pelas setas ou pelos botões.
- Quem pediu menos movimento ou economia de dados vê só as capas e toca se quiser. Um botão no vídeo do centro pausa e volta a tocar.
- Vídeo que não carrega deixa a capa no lugar.

A mesma seção ainda aceita endereços do YouTube, do Vimeo e de arquivos `.mp4`: escolha **De endereços que eu escrevo**.

## Mais opções

Começam desligadas. Liga-se no fim da tela Reels.

- **Página do produto**: mostra os vídeos ligados àquele produto, depois da descrição. Produto sem vídeo não muda.
- **Comprar dentro do vídeo**: na tela cheia, o cliente escolhe as opções e põe no carrinho sem sair. Preço e estoque vêm do servidor na hora. Não vale em layouts de orçamento nem quando o preço é só para revendedor.
- **Bolinhas por tema**: escreva o mesmo tema (até 24 letras) nos vídeos que andam juntos. Acima da fileira aparece uma bolinha para cada tema, com a capa do primeiro vídeo, e o toque abre a tela cheia só com os vídeos dele. Entram todos os publicados, não só os dez da fileira.
- **Página só de vídeos**: todos os publicados em `/reels`, em grade. Entra no mapa do site e, em Menus, aparece como o destino Vídeos. Desligada ou sem vídeo, o endereço não existe.
- **Passar sozinho**: o carrossel vai para o próximo quando o vídeo do centro termina ou chega ao tempo máximo, de 3 a 60 segundos. Espera enquanto o mouse está em cima, para de vez quando a pessoa mexe e não funciona para quem pediu menos movimento.
- **Números de cada vídeo**: a lista mostra os últimos 30 dias. **Vistos** conta quem abriu a tela cheia por mais de 2 segundos; tocar sozinho na página não conta. **Cliques** são toques num produto do vídeo. **Vendas** são pedidos pagos de quem clicou e comprou aquele produto na mesma visita, pelo valor dos produtos, sem frete nem desconto de cupom. Ficam só as somas por dia; o caminho do clique até a compra vive na sessão. Conta a partir de quando a opção é ligada.

## Por dentro

`Reels` guarda e confere, `Mp4` lê o índice do arquivo sem depender de programa no servidor, e as tabelas são `shop_reels`, `shop_reel_products`, `shop_reel_days` e `shop_reel_sales`. O envio pela metade fica em `temp/reels`, fora do alcance do navegador; o pronto vai para `medias/reels`, na pasta da própria loja, e só sai no endereço dela. O servidor web precisa poder criar essas pastas.
