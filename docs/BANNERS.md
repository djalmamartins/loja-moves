# Banners

Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 014) antes de abrir a loja. Os destaques que já existiam continuam no carrossel, na mesma ordem.

Fica em **Loja virtual, Banners**.

| Lugar | O que mostra | Computador | Celular |
| --- | --- | --- | --- |
| Topo da página inicial | O carrossel, com até 12 | 1920 × 850 | 1080 × 1350 |
| Faixa em todas as páginas | O primeiro da lista, acima do menu | 1920 × 90 | 1080 × 160 |
| Topo da categoria | Os da categoria, até 6; sem eles, os da categoria acima; sem eles, os gerais | 1920 × 400 | 1080 × 600 |
| Menu grande | O da categoria aberta ou o geral, quando o [menu grande](MENU-GRANDE.md) está ligado | 600 × 720 | Não aparece |

- **Mais de um no topo da categoria**: vira carrossel, com setas, bolinhas e arraste. Com um só, fica a imagem parada.
- **Troca dos banners**: no alto da tela, escolha se passam sozinhos e quantos segundos cada um fica, de 3 a 30. Vale no topo da página inicial e no das categorias; sem escolher nada, passam a cada 7. Um some enquanto o outro aparece, com uma leve aproximação da foto.
- **Mesma altura**: o topo não muda de altura na troca. Quem manda é a arte que já traz o texto, que nunca é cortada; uma arte mais baixa que as outras aparece inteira, com ela mesma desfocada atrás. Use a mesma medida em todas para não ver essa faixa.
- **Arte com a frase na imagem**: a que sai se desfaz num desfoque antes de a seguinte aparecer, para as duas frases não se misturarem.
- **Quando a troca espera**: com a pausa ao lado das bolinhas, com o mouse num botão, com o teclado dentro do banner, com o dedo na foto, com o banner fora da tela ou em outra aba. Setas, bolinhas e arraste recomeçam a contagem. Quem pede menos movimento no aparelho troca só à mão, sem animação.
- **Medida**: o painel mostra a de cada lugar, já com a do layout em uso, e avisa quando a loja vai cortar a imagem. No Moda praia, o topo da página inicial é 1920 × 900.
- **Datas**: o banner entra e sai sozinho. Sem data, fica enquanto estiver publicado.
- **Texto sobre a imagem**: só no carrossel. Desmarque quando a arte já traz o texto; a imagem vira o link e aparece inteira, em qualquer altura entre 480 e 850 para 1920 de largura. Quando todas as artes do topo são assim, as setas ficam embaixo delas.
- **Título**: sempre preenchido. Quando não aparece, é lido para quem não enxerga a imagem.
- **Imagem do celular**: sem ela, a loja recorta a do computador.
- **Ordem**: as setas mudam a ordem dentro de cada lugar.

Salvar um banner publicado muda a loja na hora. A faixa não aparece no checkout quando ele usa só o logo.

Por dentro, os banners ficam na tabela `slides` e a regra do que aparece está em `Source\Services\Shop\Banners`. A troca automática fica em `shop_settings` (`banners.auto` e `banners.seconds`), e o movimento, em `loja.js`: o banner novo só começa a aparecer com a foto pronta, e a página abre baixando só o primeiro; o segundo vem logo depois.
