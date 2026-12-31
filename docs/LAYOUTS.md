# Layouts da loja

Um layout troca as telas, as cores e as fontes da vitrine. Produtos, textos, menus, banners e página inicial continuam os mesmos.

## Usar

1. Abra **Loja virtual, Layouts**.
2. Em **Ver com os meus produtos**, confira a página inicial, a lista, o produto e o carrinho, no computador e no celular. A loja ainda não mudou.
3. Clique em **Publicar na loja**.

**Voltar para...** traz o layout anterior com as cores que ele tinha. As cores editadas em Visual da loja ficam guardadas para cada layout; logo e frase da marca são da loja e acompanham a troca.

## Modelos grátis

São 43 modelos, um para cada ramo, sobre sete estruturas de tela. Cada modelo tem cores, fontes, textos e categorias próprios. Ramos que vendem do mesmo jeito usam a mesma estrutura, então uma melhoria na estrutura chega a todos os modelos dela.

| Estrutura | Modelos | O que muda na loja |
| --- | --- | --- |
| Tecnologia | 5 | Busca grande no topo, oferta ao lado do destaque, ficha técnica aberta |
| Moda | 7 | Logo no centro, destaque de ponta a ponta, fotos em pé |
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

Tecnologia e Moda têm uma loja de exemplo completa, com marca e produtos fictícios. Em uma instalação nova, com banco vazio, use o perfil no `.env` e carregue o catálogo:

```bash
STORE_PROFILE=demo-tecnologia   # ou demo-moda
php service/commands/install.php --demo --email=voce@loja.com --cpf=00000000000
```

![Loja de exemplo Tecnologia](imagens/layout-tecnologia.jpg)

![Loja de exemplo Moda](imagens/layout-moda.jpg)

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
