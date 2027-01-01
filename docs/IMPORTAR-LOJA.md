# Trazer de outra loja

Em **Produtos > Trazer de outra loja**, o lojista envia a planilha exportada da loja atual, confere o que vai entrar e só então importa. Nada é gravado na loja antes disso, e dá para desfazer.

## O que entra

| Plataforma | Arquivo | O que foi conferido na ajuda pública |
| --- | --- | --- |
| Nuvemshop | CSV | Colunas confirmadas. A planilha deles não traz fotos. |
| Shopify | CSV | Colunas novas e antigas confirmadas. |
| WooCommerce | CSV | Colunas em inglês confirmadas. Em português, não: o que não for reconhecido se escolhe na tela. |
| Loja Integrada | XLSX | Colunas confirmadas. O endereço do produto não vem na exportação. |
| Tray | CSV ou XLSX | Nomes das colunas confirmados. Não foi possível confirmar como vêm as linhas de variação nem a unidade do peso. Confira na prévia. |
| Nosso modelo | XLSX ou CSV | Baixado na própria tela, serve para qualquer outra origem. |

- **Produtos**: nome, textos, marca, NCM, categorias, variações, SKU, código de barras, preço, preço antigo, custo, estoque, peso, medidas e fotos por endereço.
- **Contatos**: só e-mail e nome de quem a planilha marca como autorizado. A pessoa responsável declara que pode usar a lista, e a declaração fica registrada. Quem já está em Contatos não muda, mesmo que tenha saído da lista, e nenhum e-mail é enviado.
- **Não entram**: senhas, CPF, endereços e pedidos antigos.

## Passo a passo

1. Escolha Produtos ou Contatos e envie o arquivo, CSV ou XLSX, até 20 MB e 30 mil linhas. Um arquivo `.xls` antigo precisa ser salvo como XLSX.
2. Confira os números, os avisos e a lista. Se uma coluna não foi reconhecida, abra **Colunas da planilha**, escolha o campo e leia de novo.
3. Decida:
   - produtos novos entram como rascunho (padrão) ou como estavam;
   - produtos que já estão na loja ficam como estão (padrão) ou têm só preço e estoque atualizados;
   - o nome de cada variação aqui na loja;
   - a quantidade de quem não tinha controle de estoque;
   - o começo do endereço antigo, como `/produtos/`, para levar quem chega do Google ao produto certo.
4. **Começar a importar**. O trabalho segue sozinho, mesmo com a página fechada.
5. Confira alguns rascunhos e use **Colocar à venda**. O que não entrou pode ser baixado em planilha ou tentado de novo.

Não feche a loja antiga antes de as fotos terminarem: elas são copiadas de lá.

## Desfazer

Tira os produtos, as fotos, as categorias vazias e os redirecionamentos criados pela importação. Continuam na loja os produtos que já tiveram pedido, estão em marketplace, conjunto, brinde ou link de venda aberto, ou foram mudados depois. Numa atualização, o preço volta ao de antes se ninguém o mudou, e o estoque volta pela diferença, sem devolver o que foi vendido. Um nome de variação criado, como "Aroma", continua disponível no cadastro.

## Cuidados no código

- `Sheet` lê linha a linha, com limite de linhas e de tamanho aberto. Fórmula nunca é calculada, e as planilhas de avisos saem com fórmulas neutralizadas.
- `Photos` só acessa sites públicos: recusa rede interna, outras portas e senha no endereço, liga no mesmo IP que conferiu e confere de novo a cada redirecionamento. Fotos têm até 12 MB e 40 megapixels.
- `Imports` grava um produto por transação, em voltas de 20 segundos na fila `shop_jobs`. Precisa do processo `service/workers/shop.php` rodando.
- O limite de produtos do plano vale para cada produto novo.
- A planilha fica em `storage/temp/importar`, fora do alcance do navegador, e é apagada no fim ou depois de 7 dias sem conferir.
- Precisa da migração `20270101_105_imports.sql` e das extensões `zip` e `xmlreader` do PHP.

O formato de cada plataforma foi lido em: [Nuvemshop](https://atendimento.nuvemshop.com.br/), [Shopify](https://help.shopify.com/en/manual/products/import-export/using-csv), [WooCommerce](https://woocommerce.com/document/product-csv-importer-exporter/), [Loja Integrada](https://ajuda.lojaintegrada.com.br/) e [Tray](https://basedeconhecimento.tray.com.br/).
