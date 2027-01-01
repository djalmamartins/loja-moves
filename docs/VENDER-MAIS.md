# Vender mais

Tudo começa desligado, menos as avaliações e o avise-me, que só aparecem quando fazem sentido.

| Recurso | Onde ligar | Como funciona |
| --- | --- | --- |
| Desconto no Pix | Pagamentos | Até 50%, sobre os produtos. Só aparece se a loja aceitar Pix |
| Parcelas sem juros | Pagamentos | Aparece ao lado do preço, com parcela mínima. Só com o Mercado Pago ligado. O juro sai do valor que a loja recebe |
| Kits e compre junto | Promoções | De 2 a 6 produtos. Página própria em `/kits` e bloco na página de cada produto. Some quando uma peça esgota |
| Conjunto pronto | Produtos ou Promoções | Top e calcinha vendidos juntos, com a foto do biquíni inteiro e um tamanho para cada peça. Ver [abaixo](#conjunto-pronto) |
| Conjunto que o cliente monta | Promoções | De 2 a 4 partes, cada uma ligada a uma categoria. Ver [abaixo](#conjunto-que-o-cliente-monta) |
| Desconto progressivo | Metas e brindes | Em % ou em R$, por quantidade ou valor, na loja toda ou numa categoria. O carrinho diz quanto falta para o próximo desconto |
| Frete grátis por valor | Metas e brindes ou Entregas | Vale na entrega mais barata. Ver [abaixo](#metas-e-brindes) |
| Brinde | Metas e brindes | Por valor, para os primeiros pedidos ou os dois. Ver [abaixo](#metas-e-brindes) |
| Avaliações | Avaliações | Só quem recebeu o pedido avalia, uma vez por produto. Aparece depois de aprovada. O e-mail pedindo avaliação é opcional |
| Avise-me quando chegar | Sempre ligado | Formulário na opção esgotada. O e-mail sai quando o estoque volta |
| Lembrete de carrinho | Carrinhos e avisos | Um e-mail por pessoa a cada sete dias, para quem deixou o e-mail no fechamento. Cupom opcional |
| Medição e anúncios | Marketing > Redes e anúncios | Google, Meta, TikTok e Pinterest. Só mede quem aceitar os cookies. Ver [REDES-E-ANUNCIOS.md](REDES-E-ANUNCIOS.md) |

## Quando a cor aparece

Vale para todos os produtos, em todos os layouts. Não há o que ligar.

- Produto com uma cor só não mostra a escolha de cor. A cor continua no carrinho e no pedido.
- Cor sem nenhuma unidade, em nenhum tamanho, sai das opções. Na página do produto e na do conjunto completo, o link "Ver a cor esgotada" traz ela de volta, para quem quer pedir o avise-me.
- Produto todo esgotado continua mostrando as cores, riscadas, também por causa do avise-me.
- O filtro de cor das listas só tem cores com estoque naquela lista e some quando há menos de duas.
- Tamanho e as outras opções aparecem sempre.

## Contas

Kit e desconto progressivo não somam: vale o maior. O cupom incide sobre o que sobra e o Pix sobre o que sobra do cupom. O frete não entra em nenhum. A conta do frete grátis e do brinde está em [Metas e brindes](#metas-e-brindes).

## Fora das promoções

Marque "Não participa de promoções" numa categoria (Produtos, Categorias) ou num produto só. Vale para ofertas com data, desconto progressivo, conjuntos, cupons (também os da roleta), brindes, frete grátis por valor e cashback.

- Basta uma das categorias do produto estar marcada. A marca vale para as categorias que ficam dentro dela.
- No carrinho com outros itens, só os outros recebem a vantagem e só eles contam para atingir um valor mínimo. O item de fora aparece com o aviso "Não participa de promoções".
- Cupom num carrinho só com itens de fora é recusado, com a explicação.
- Kit pronto com uma peça de fora continua à venda, sem desconto. No conjunto que o cliente monta, com desconto, as peças de fora não são oferecidas.
- O preço promocional do cadastro do produto continua valendo.
- O desconto no Pix é do meio de pagamento e continua. Para tirar também, marque a opção em Integrações, Pagamento.

Para quem programa: a regra mora em `Source\Services\Shop\Exclusions`. `products()` devolve o que está fora, `has($id)` responde por um produto, e `open($itens)` deixa só os itens do carrinho que participam. Cupom novo não precisa de nada: `Cart` já entrega ao `Coupons::check()` só o valor que participa.

## Conjunto pronto

É um kit com cara de produto: uma página com as fotos do conjunto inteiro, a cor escolhida uma vez e o tamanho escolhido para cada parte, como o busto e a calcinha de um biquíni. Também serve para pijama, agasalho, jogo de mesa ou o que mais se vender em partes.

**Cadastrar tudo junto.** Em **Produtos**, toque em **Novo conjunto**, ou comece um produto e toque em **Criar conjunto** no fim da página:

1. Preencha a primeira parte. Em "Variações", escreva as cores e os tamanhos separados por vírgula, o preço e o estoque, e toque em **Criar linhas**. Sem SKU, a loja cria um.
2. Dê o nome do conjunto e o da primeira parte ("Parte de cima"). O desconto é opcional. Envie as fotos do conjunto inteiro.
3. Preencha a outra parte ("Parte de baixo") do mesmo jeito. Se ela já tem cadastro, escolha o produto em "Cadastro". Cabem até 4 partes.
4. Escolha se cada parte também se vende separada e salve.

Abrir qualquer parte em Produtos abre o conjunto inteiro. A peça que está em mais de um conjunto abre sozinha, com o endereço de cada um.

- **Só no conjunto.** Com "Vender cada parte também separada" desmarcado, a peça não aparece sozinha na loja, na busca, no "monte o seu" nem nos marketplaces, e o endereço dela leva ao conjunto. Se o cliente tirar uma parte do carrinho, a compra para até ele escolher de novo ou remover a outra. Conta como produto no limite do plano. No atacado não há conjuntos, então essas peças não ficam à venda para revendedores.
- **Desfazer** não apaga as partes. As que só se vendiam no conjunto voltam como rascunho.
- Em **Promoções**, no formulário de kit, "Conjunto pronto, com um tamanho para cada parte" faz o mesmo com produtos já cadastrados.
- Cada peça continua sendo um produto, com estoque e preço próprios. O conjunto não tem estoque próprio: cor sem estoque em uma das peças sai das opções e fica no link "Ver a cor esgotada", e sem nenhuma cor para vender ele fica com "Esgotado", no fim da lista. A página continua abrindo, aponta a parte que ainda se vende separada e guarda o pedido de "avise-me" do tamanho que falta. O cadastro e Promoções dizem qual parte e qual opção acabou. Em rascunho, ele não aparece.
- "Igual em todas as partes" é a opção escolhida uma vez só, como a cor. Só aparecem as que existem em todas. Quem quiser misturar cores usa o conjunto que o cliente monta ou as peças separadas.
- Foto com cor só aparece com ela escolhida. Sem foto do conjunto naquela cor, entram as de cada peça.
- Nenhum tamanho vem marcado, e faltando um a compra para com um aviso.
- Aparece em Kits, no alto da categoria em que estão todas as peças, na busca pelo nome, na página de cada peça e, na página inicial, numa vitrine com "Conjuntos".
- O desconto é o do kit e não soma com o de outros conjuntos. O endereço pode abrir numa cor: `/kit/nome-do-modelo?opcao=Preto`.

## Conjunto que o cliente monta

É um kit em que a loja escolhe as partes e o cliente escolhe a peça: qualquer top com qualquer calcinha, qualquer camiseta com qualquer bermuda. Em **Promoções**, no formulário de kit, marque "O cliente, uma peça de cada categoria". Produtos das subcategorias entram junto. Sem desconto (0%), o conjunto ajuda a combinar e não muda o preço.

- Cada peça é um produto com estoque, preço e variações próprios. Quem vende o biquíni inteiro num cadastro só precisa cadastrar as partes para vendê-las em conjunto.
- A página mostra até 60 peças com estoque por parte, primeiro as em destaque. Nada vem escolhido, a não ser quando só há uma opção, e faltando tamanho ou cor a compra para com um aviso. Isso vale também para os kits prontos.
- A foto da peça acompanha a cor escolhida quando a foto está marcada com a cor, no cadastro do produto. Na página do produto, com fotos marcadas, só aparecem as da cor escolhida e as sem marca.
- O desconto vem do que está no carrinho, mesmo que o cliente não tenha passado pela página do conjunto. Cada unidade conta uma vez, e o cliente fica com a melhor combinação.
- "Trocar uma peça", no carrinho, reabre o conjunto com as escolhas marcadas. Se a peça nova não tiver estoque, nada muda.
- O endereço do conjunto pode abrir com as peças marcadas: `/kit/nome-do-conjunto?peca=12,13`, com o número de um produto de cada parte. Serve para levar um endereço antigo ao par certo.
- O pedido guarda as peças de cada conjunto. Elas aparecem para o cliente, no e-mail e no painel, e não mudam se o conjunto for excluído depois.
- Se a categoria de uma parte for excluída, o conjunto sai da loja até ser corrigido.
- No editor da página inicial, o conjunto aparece entre os destinos de botões e banners como "Kit: nome".

Em loja já instalada, rode as migrações 018, 070, 071 e 072 (`moveshop.php atualizar` na plataforma).

## Antes de ligar

- **Privacidade:** numa loja já instalada, o texto da página Privacidade não muda sozinho. Antes de ligar o lembrete ou a medição, edite a página para falar deles. O texto novo está em `config/lojas/loja-da-tribo.php`.
- **E-mails:** o lembrete, o avise-me e o pedido de avaliação dependem do processo de segundo plano e do envio de e-mail configurado.
- **Loja já instalada:** rode `php service/commands/database-migrate.php apply` para criar as tabelas da migração 007.

## Ofertas com data e hora

Em **Ofertas com data**. Cada promoção tem começo, fim, porcentagem e alcance: loja toda, uma categoria (com as que ficam dentro dela) ou produtos escolhidos.

- O preço cadastrado não muda. A vitrine, o carrinho e o XML de produtos calculam o preço na hora, então a oferta começa e termina no minuto certo mesmo com o worker parado.
- O desconto parte do preço cheio, e o cliente paga o menor entre o cadastrado e o da oferta. Duas ofertas no mesmo produto não somam: vale a maior.
- Quem já fechou o pedido mantém o preço. Quem está com o carrinho aberto quando a oferta acaba vê o novo total antes de fechar.
- O painel de produtos e a alteração em lote mostram sempre o preço cadastrado. Anúncios do Mercado Livre não mudam.

O desconto progressivo também aceita começo e fim.

## Metas e brindes

Em **Promoções > Metas e brindes** ficam o frete grátis por valor, o desconto progressivo e os brindes. O carrinho e o aviso de item adicionado mostram numa barra só o que já foi ganho e quanto falta para a próxima vantagem. A tela do painel tem a mesma barra, para testar com qualquer valor. Regra nova nasce desligada.

**A conta**

- Frete grátis e brinde olham os produtos que participam de promoções, depois do desconto de conjunto e do cupom. Frete, Pix e saldo de cashback não mudam a meta.
- O desconto por valor olha os produtos antes do cupom. Como conjunto e desconto progressivo não somam, vale o maior.
- O desconto progressivo não conta contra as outras metas. Quem chega em R$ 500 leva os 10% e mantém o frete grátis de R$ 500.
- Se o cliente tira um item e cai abaixo do valor, a vantagem sai e o carrinho diz quanto falta para voltar.

**Brindes**

- Dá para cadastrar o brinde ali mesmo, com foto, valor e estoque, ou usar um produto da loja. O brinde novo fica como rascunho e não aparece à venda.
- Sem valor mínimo, vale para qualquer compra. Com "só para os primeiros", vale até completar o número de pedidos.
- O limite conta pedidos, não pessoas. A vaga é tomada quando o pedido é feito, com trava no banco, então nunca passa do número. Ela volta se o pedido for cancelado, vencer sem pagamento ou for reembolsado antes do envio.
- Se o pagamento chega depois do cancelamento e não há mais vaga, o pedido segue sem o brinde e o painel registra um aviso.
- Se o brinde acaba enquanto o cliente fecha a compra, ele é avisado antes de pagar.
- Vai um brinde por pedido, o de maior valor atingido. O marcado "vai junto com outro brinde" entra além dele. O brinde ganho na roleta tem preferência sobre o de valor.
- O brinde entra no pedido por R$ 0,00, sai do estoque, pesa no frete e aparece no e-mail, na separação e na etiqueta.

## Sugestões

"Combina com" aparece na página do produto, no aviso de item adicionado e no carrinho. A ordem é: o que a loja escolheu no cadastro do produto, o que outros clientes levaram junto no último ano, produtos da mesma categoria e destaques. Só entra o que tem estoque.
