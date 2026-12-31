# Layouts da loja

Um layout troca as telas, as cores e as fontes da vitrine. Produtos, textos, menus, banners e página inicial continuam os mesmos.

## Usar

1. Abra **Loja virtual, Layouts**.
2. Em **Ver com os meus produtos**, confira a página inicial, a lista, o produto e o carrinho, no computador e no celular. A loja ainda não mudou.
3. Clique em **Publicar na loja**.

**Voltar para...** traz o layout anterior com as cores que ele tinha. As cores editadas em Visual da loja ficam guardadas para cada layout; logo e frase da marca são da loja e acompanham a troca.

## Layouts grátis

| Layout | Para | O que muda |
| --- | --- | --- |
| Tecnologia | Eletrônicos, informática e games | Busca grande no topo, oferta ao lado do destaque, botão de compra no cartão, ficha técnica aberta e quadro de compra ao lado da foto |
| Moda e acessórios | Roupas, bolsas, joias e acessórios | Logo no centro, destaque de ponta a ponta, vitrine com uma peça grande, chamadas em faixas, fotos em pé sem fundo nem botão |

![Layout Tecnologia](imagens/layout-tecnologia.jpg)

![Layout Moda e acessórios](imagens/layout-moda.jpg)

Cada um tem uma loja de exemplo, com marca e produtos fictícios. Em uma instalação nova, com banco vazio, use o perfil no `.env` e carregue o catálogo:

```bash
STORE_PROFILE=demo-tecnologia   # ou demo-moda
php service/commands/install.php --demo --email=voce@loja.com --cpf=00000000000
```

No Moda, use fotos em pé, de 900 x 1200. Se todas as fotos da loja forem quadradas, os quadros também ficam quadrados.

A chave `layout` do perfil diz com que layout a loja nasce. As fotos são modelos 3D feitos para a Moveshop.

## Onde fica cada coisa

| Pasta | O que é |
| --- | --- |
| `container/web/loja/v1/` | Telas do layout Padrão. Servem a todo layout que não traz a sua |
| `container/web/loja/layouts/{nome}/` | Layouts grátis, que vêm com a plataforma |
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
