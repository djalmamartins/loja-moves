# Menu grande

Um segundo modelo de menu do topo, para lojas com muitas categorias. O menu ao lado do logo continua sendo o padrão. Não há migração.

Troque em **Loja virtual, Menus, Modelo do menu**. **Ver o menu grande** abre a loja com ele antes da troca, só para você.

![Menu grande aberto](imagens/menu-grande.jpg)

## De onde vem cada parte

| Parte | Origem |
| --- | --- |
| Categorias no alto, com foto | Categorias principais. Sem foto, usa a do produto mais novo; sem produto, a primeira letra |
| Colunas | Subcategorias que têm outras dentro. As que não têm ficam juntas numa coluna |
| Marcas | Marcas à venda, quando há mais de uma |
| Banner à direita | **Banners**, lugar **Menu grande**, 600 × 720. Pode ser de uma categoria ou geral |
| Links ao lado de Todas as categorias | Os itens do menu do topo |

Cabem oito opções no alto, quatro colunas e dez itens por coluna. As categorias principais que passam disso entram em **Mais categorias**. Uma categoria sem nada dentro é só um link.

No celular, o mesmo conteúdo vira uma sanfona, sem o banner. Os itens do menu do topo que já aparecem como categoria com foto não se repetem na lista abaixo dela. No teclado: Enter abre, as setas trocam de categoria, Tab entra nas colunas e Esc fecha.

## Em um layout próprio

`layouts/loja.php` põe `components/partials/mega.php` logo depois do cabeçalho. O `header.php` do layout só precisa não desenhar o próprio `nav#menu` quando `$menus['style'] === 'mega'` e manter o botão `.menu-button` dentro de um `header`. As regras ficam em `Source\Services\Shop\MegaMenu`.
