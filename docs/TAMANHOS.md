# Sugestão de tamanho

O cliente toca em **Descubra seu tamanho**, informa as medidas do corpo e a loja indica o tamanho pela tabela daquele produto. Sem IA: a regra é fixa e a tela mostra a conta. Nasce desligada, em **Produtos > Sugestão de tamanho**.

Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 115).

## Quando o botão aparece

- A primeira coluna da tabela tem os tamanhos das variações. Tabela deitada, com os tamanhos na primeira linha, também serve.
- Pelo menos uma coluna tem o nome de uma medida da lista do painel, com um número ou uma faixa (`88 a 92`) em cada tamanho, sempre crescendo.
- A tabela é do corpo. A loja reconhece sozinha busto, cintura, quadril e pé com valores de corpo inteiro. Se houver coluna da peça, como comprimento ou largura, ou valores baixos, ela não arrisca: marque **Medidas do corpo** no cadastro do produto.

A tela do painel lista os produtos sem sugestão e o motivo. Medida criada pelo lojista, como "Costas" num pet shop, vale como medida do corpo.

## A regra

1. Número único na tabela aceita a diferença definida no painel (2 cm), nunca mais de um terço do passo até o tamanho vizinho. Faixa vale exata.
2. Com várias medidas, vale a que pede o tamanho maior.
3. Entre dois tamanhos, a loja diz isso e o cliente escolhe o mais justo ou o mais folgado.
4. Fora da tabela, ou com medidas a mais de um tamanho de distância, a loja diz isso e não indica nenhum.

No conjunto pronto e no que o cliente monta, a janela pede as medidas uma vez e cada parte recebe o tamanho da tabela dela. Kit pronto com listas de opções não mostra o botão.

## Medidas do corpo

A conta é feita no navegador (`tamanho.js`). As medidas não vão para o servidor nem para pixels. Ficam no aparelho (`loja:medidas`) só se o cliente marcar a opção, e desmarcar apaga na hora. As políticas de privacidade e de cookies que usam o modelo da loja dizem isso quando o recurso está ligado.
