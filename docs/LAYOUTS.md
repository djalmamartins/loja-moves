# Layouts da loja

Um layout troca as telas, as cores e as fontes da vitrine. Produtos, textos, menus, banners e página inicial continuam os mesmos.

No computador, o menu do topo fica sempre em uma linha, em qualquer layout. Se os itens não cabem, os espaços apertam até 12 px, depois a letra diminui até 13 px. Se ainda não couber, os mesmos itens, na mesma ordem, ficam num painel aberto pelo botão de menu. Quem mede é `menu.js`. Com poucos itens, nada muda. Com o [menu grande](MENU-GRANDE.md), os links ao lado de Todas as categorias só apertam: se não couberem, continuam quebrando a linha.

## Usar

1. Abra **Loja virtual, Layouts**.
2. Em **Ver com os meus produtos**, confira a página inicial, a lista, o produto e o carrinho, no computador e no celular. A loja ainda não mudou.
3. Clique em **Publicar na loja**.

**Voltar para...** traz o layout anterior com as cores que ele tinha. As cores editadas em Visual da loja ficam guardadas para cada layout; logo e frase da marca são da loja e acompanham a troca.

## Modelos grátis

São 44 modelos, um para cada ramo e mais o Moda praia, sobre oito estruturas de tela. Cada modelo tem cores, fontes, textos e categorias próprios. Ramos que vendem do mesmo jeito usam a mesma estrutura, então uma melhoria na estrutura chega a todos os modelos dela.

| Estrutura | Modelos | O que muda na loja |
| --- | --- | --- |
| Tecnologia | 5 | Busca grande no topo, oferta ao lado do destaque, ficha técnica aberta |
| Moda | 7 | Logo no centro, destaque de ponta a ponta, fotos em pé |
| Moda praia | 1 | Cabeçalho transparente sobre o banner, categorias em pé, vitrines em carrossel, vídeos com o do meio maior, cadastro sobre foto larga e rodapé na cor da marca |
| Mercado | 9 | Atalhos redondos, grade cheia, botão Adicionar em cada produto |
| Cardápio | 3 | Lista com descrição e foto, prato da vez em destaque, botão Pedir |
| Casa | 8 | Destaque em duas partes, categorias em mosaico, fotos grandes sem moldura |
| Peças | 4 | Produtos em linhas, com código, quantidade e compra sem abrir a página |
| Serviços | 7 | Botão Pedir orçamento, áreas de atuação e página de serviço |

![Os modelos](imagens/modelos.jpg)

Na lista do painel dá para buscar pelo ramo, como "pizzaria" ou "pneus", ou filtrar por grupo.

**Conteúdo para começar.** Ao publicar, marque **Trazer ao publicar** para a loja receber as categorias, as opções e os textos do ramo. Só entra o que ainda não existe: nada cadastrado é apagado ou trocado.

**Adicionar pela lista.** O botão compra direto quando o produto tem uma só opção e não tem quantidade mínima. Nos outros casos ele abre a página do produto.

**Modelos de serviço.** Educação vende pela loja e tem o botão de dúvida. Turismo, Serviços gerais e Imobiliário mostram o preço e pedem orçamento. Serviços financeiros, Serviços profissionais e Transporte não mostram preço em lugar nenhum, nem no arquivo de produtos para o Google. O botão de orçamento abre o WhatsApp da loja; sem número cadastrado, abre a Ajuda.

Para uma loja nova já nascer com o modelo e as categorias:

```bash
php service/commands/install.php --modelo=pet-shop --email=voce@loja.com --cpf=00000000000
```

| Grupo | Modelo | Nome no comando | Estrutura |
| --- | --- | --- | --- |
| Comida e bebida | Alimentação | `alimentacao` | Cardápio |
| Comida e bebida | Bebidas | `bebidas` | Cardápio |
| Comida e bebida | Conveniência | `conveniencia` | Cardápio |
| Comida e bebida | Supermercados | `supermercados` | Mercado |
| Comida e bebida | Produtos naturais | `produtos-naturais` | Mercado |
| Moda e beleza | Moda e vestuário | `moda` | Moda |
| Moda e beleza | Moda praia | `praia` | Moda praia |
| Moda e beleza | Calçados | `calcados` | Moda |
| Moda e beleza | Acessórios | `acessorios` | Moda |
| Moda e beleza | Beleza e estética | `beleza` | Moda |
| Moda e beleza | Infantil | `infantil` | Moda |
| Moda e beleza | Brechós | `brecho` | Moda |
| Casa e presentes | Móveis e decoração | `moveis-e-decoracao` | Casa |
| Casa e presentes | Casa e utilidades | `casa-e-utilidades` | Casa |
| Casa e presentes | Floricultura | `floricultura` | Casa |
| Casa e presentes | Presentes | `presentes` | Casa |
| Casa e presentes | Festas e eventos | `festas-e-eventos` | Casa |
| Casa e presentes | Artesanato | `artesanato` | Casa |
| Casa e presentes | Produtos religiosos | `produtos-religiosos` | Casa |
| Casa e presentes | Eletrodomésticos | `eletrodomesticos` | Tecnologia |
| Dia a dia | Saúde | `saude` | Mercado |
| Dia a dia | Pet shop | `pet-shop` | Mercado |
| Dia a dia | Papelaria | `papelaria` | Mercado |
| Dia a dia | Limpeza | `limpeza` | Mercado |
| Dia a dia | Lojas de variedades | `variedades` | Mercado |
| Tecnologia e lazer | Livraria | `livraria` | Casa |
| Tecnologia e lazer | Esportes | `esportes` | Moda |
| Tecnologia e lazer | Tecnologia | `tecnologia` | Tecnologia |
| Tecnologia e lazer | Games e entretenimento | `games` | Tecnologia |
| Tecnologia e lazer | Instrumentos musicais | `instrumentos-musicais` | Tecnologia |
| Obra, carro e indústria | Agropecuária | `agropecuaria` | Mercado |
| Obra, carro e indústria | Embalagens | `embalagens` | Mercado |
| Obra, carro e indústria | Construção | `construcao` | Peças |
| Obra, carro e indústria | Automotivo | `automotivo` | Peças |
| Obra, carro e indústria | Motociclismo | `motociclismo` | Peças |
| Obra, carro e indústria | Indústria | `industria` | Peças |
| Obra, carro e indústria | Segurança | `seguranca` | Tecnologia |
| Serviços | Serviços financeiros | `servicos-financeiros` | Serviços |
| Serviços | Serviços profissionais | `servicos-profissionais` | Serviços |
| Serviços | Educação | `educacao` | Serviços |
| Serviços | Turismo e hospedagem | `turismo` | Serviços |
| Serviços | Serviços gerais | `servicos-gerais` | Serviços |
| Serviços | Imobiliário | `imobiliario` | Serviços |
| Serviços | Transporte e logística | `transporte` | Serviços |

## Lojas de exemplo

Tecnologia, Moda e Moda praia têm uma loja de exemplo completa, com marca e produtos fictícios. Em uma instalação nova, com banco vazio, use o perfil no `.env` e carregue o catálogo:

```bash
STORE_PROFILE=demo-tecnologia   # ou demo-moda, ou demo-praia
php service/commands/install.php --demo --email=voce@loja.com --cpf=00000000000
```

![Loja de exemplo Tecnologia](imagens/layout-tecnologia.jpg)

![Loja de exemplo Moda](imagens/layout-moda.jpg)

![Loja de exemplo Moda praia](imagens/layout-praia.jpg)

Numa loja criada pela plataforma, que usa o perfil neutro, diga qual exemplo carregar. Só entra em loja sem produtos, e a página inicial de exemplo só entra enquanto ninguém publicou a da loja pelo painel:

```bash
LOJA=nome-da-loja php service/commands/install.php --demo=demo-praia
```

Para trazer imagens e banners novos a uma loja que já carregou o exemplo, use `--renovar-demo=demo-praia`. Textos, preços e fotos trocados pelo painel não mudam.

## Moda praia

O aviso do topo se repete correndo numa faixa preta e para quando o mouse passa por cima ou quando o aparelho pede menos movimento. Quando a página abre com o banner, o cabeçalho fica transparente sobre ele, com o logo no centro. Ao rolar, vira uma barra de uma linha na cor do rodapé em Visual da loja: o fundo aparece aos poucos, e o logo e o menu deslizam para a esquerda. De volta ao topo, faz o caminho inverso. Para quem pediu menos movimento no aparelho, só o fundo muda aos poucos. As outras páginas já abrem com a barra. Com o menu grande, o cabeçalho continua branco. Sem logo para fundo escuro, o logo normal aparece todo em branco. O texto do banner é branco e ocupa um terço da largura, na posição escolhida. Três fotos lado a lado são uma imagem só, com 640 px para cada uma. A busca abre pela lupa.

O preço em destaque no cartão é o do Pix, quando há desconto; o cheio vai embaixo, com as parcelas. Em Depoimentos, a nota geral e o selo de compra verificada só aparecem com as avaliações da loja. Texto escrito à mão não ganha nenhum dos dois. O cadastro de e-mail fica no rodapé.

A loja nasce com a página inicial montada: banners, vantagens, categorias, novidades, mais vendidos, destaques, depoimentos, notícias e a linha do Instagram. **Vídeo com produto** e **Chamadas com imagem** vêm desligadas, porque dependem de material da loja. Uma seção sem conteúdo não aparece para o cliente.

| O quê | Tamanho da imagem |
| --- | --- |
| Produto | 900 x 1350, em pé |
| Categoria | 930 x 1182, em pé |
| Banner do topo | 1920 x 900; no celular, 1080 x 1350, com o assunto na metade de cima |
| Chamada larga | 1890 x 693, com o assunto do lado esquerdo |
| Vídeo | 9:16; capa de 540 x 960 |
| Notícia | 940 x 800 |

Com um endereço de arquivo `.mp4`, o vídeo toca sozinho e sem som enquanto está na tela. Os do YouTube e do Vimeo abrem ao toque. 

No fim da página, a cor de fundo é a do rodapé em Visual da loja, e o texto por cima é claro. A foto larga atrás do cadastro é a imagem do cadastro de e-mails da página inicial: use uma foto deitada, com pelo menos 1920 de largura e a pessoa à esquerda, porque o texto fica à direita. Ela só aparece na página inicial; sem foto, e nas outras páginas, o cadastro vira uma faixa baixa. O desenho discreto ao fundo é o símbolo da marca, quando ele é um SVG de uma cor só. Contato, redes e pagamentos sem cadastro não aparecem.

No Moda, use fotos em pé, de 900 x 1200. Se todas as fotos da loja forem quadradas, os quadros também ficam quadrados.

A chave `layout` do perfil diz com que layout a loja nasce. As fotos são modelos 3D feitos para a Moveshop.

## Onde fica cada coisa

| Pasta | O que é |
| --- | --- |
| `container/web/loja/v1/` | Telas do layout Padrão. Servem a todo layout que não traz a sua |
| `container/web/loja/layouts/{estrutura}/` | Estruturas grátis. Os modelos de cada uma ficam em `modelos.php` e as capas em `assets/capas/` |
| `container/web/loja/layouts/comum/` | O que as estruturas dividem: fontes, `estrutura.css`, destaque, preço e compra pela lista |
| `container/web/loja/layouts-moves/{nome}/` | Layouts instalados à parte, como os pagos. O Git ignora esta pasta |
| `config/layouts.php` | Layouts pagos à venda, com preço. Começa vazio |

## Layouts pagos

O código de um layout pago nunca entra neste repositório, que é público. Ele fica em um repositório privado e vai para a loja do cliente depois do pagamento:

```bash
php service/commands/layout-install.php /caminho/do/layout.zip
```

O comando aceita uma pasta ou um `.zip`, confere os arquivos e não muda a loja: quem publica é o lojista, no painel. Rodar de novo atualiza. Um layout tem código PHP, por isso não há envio pelo painel. Instale só o que veio da Moves.

Para oferecer um layout, preencha `config/layouts.php`. O preço e o botão **Pedir à Moves** aparecem nas lojas que ainda não o têm. O botão usa `support_whatsapp` ou `support_email` de `config/cms.php`; sem nenhum, abre a tela Atendimento.

## Criar um layout

```
meu-layout/
  layout.php              nome, descrição, cores e fontes
  assets/layout.css       entra depois de loja.css
  assets/capa.webp        imagem da lista, 4:3
  assets/fonts/           fontes próprias
  components/...          só as telas que mudam, com o mesmo caminho do v1
```

Também aceita `varied` (na página inicial, o produto que já apareceu numa vitrine de cima vai para o fim da seguinte), `photo` (altura dividida pela largura da foto de produto em pé; sem ela, produto, kits e carrinho cortam a foto em quadrado), `tiles` (quantos atalhos de categoria cabem na página inicial; o normal é 4) e, dentro de `kit`, `home` (as seções com que a página inicial de uma loja nova começa).

O `layout.php` devolve uma lista com `contract`, `name`, `segment`, `description`, `version`, `theme`, `fonts` e `families`. `theme` usa os mesmos nomes de `brand.theme` do perfil da loja. `families` acrescenta fontes às opções de Visual da loja. `contract` é o número de `Layouts::CONTRACT`: um layout feito para outro número não aparece na lista, em vez de quebrar a loja.

As telas mais trocadas são `components/partials/header.php`, `partials/card.php`, `components/home/{tipo}.php` e `components/product.php`. Mantenha os atributos `data-*`: é por eles que o `loja.js` funciona. `ProductPage` já entrega preço, opções e ficha do produto.

## Criar um modelo

Um modelo é uma entrada em `modelos.php` da estrutura, sem tela nova:

| Campo | O que é |
| --- | --- |
| `name`, `group`, `uses`, `words` | Nome, grupo de `Layouts::GROUPS`, ramos atendidos e outras palavras que a busca deve achar |
| `colors` | `primary`, `accent`, `wash` e `ink`; `paper` e `footer` se precisar. As outras cores são calculadas |
| `letters` | Fonte dos títulos, fonte do texto, peso do título e, se quiser, `uppercase`. Os nomes estão em `comum/fontes.php` |
| `radius` | Canto dos botões e cartões |
| `kit` | Categorias, opções, campos da ficha, textos e, se quiser, vantagens |
| `sale` | Só em Serviços: `quote`, `price` ou `buy` |

A capa vai em `assets/capas/{nome}.webp`, 960 x 720. O teste `ModelsTest` confere contraste, fontes e capa de todos. As fontes são de licença aberta e as imagens das capas são modelos 3D feitos para a Moveshop.

## Fotos e tela de carregamento

Vale para todos os layouts, sem nada a fazer no template: basta escrever a foto com `image()` ou `Site::picture()` numa tag `<img>`. Ao montar a página, `Source\Support\Photos` completa a tag com versões em WebP para cada tela, a medida que reserva o lugar, o carregamento ao chegar perto e a marca `data-photo`. Imagens do tema com mais de 320 px de largura entram também.

- Enquanto a foto não chega, o lugar dela mostra um fundo suave. A cor vem de `--wash`; troque com `--photo` e `--shine` na seção, como nos banners e no rodapé.
- A primeira foto do topo leva `fetchpriority="high"` e não espera.
- Foto recortada numa caixa bem mais alta que ela precisa dizer a largura em `sizes`, senão sai sem nitidez.
- `data-plain` na tag deixa a foto como foi escrita.
- O tamanho que ainda não existe é desenhado no primeiro pedido e guardado junto das miniaturas. Por isso a primeira visita depois de instalar, ou de trocar uma foto, demora um pouco mais.
- O endereço de um tamanho novo é assinado com a `APP_KEY`: ninguém de fora pede tamanhos à vontade.
