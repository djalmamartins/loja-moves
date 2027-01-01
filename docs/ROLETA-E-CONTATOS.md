# Roleta de descontos e contatos

O cliente deixa o e-mail, recebe um cupom na hora e entra na lista de contatos da loja. Tudo começa desligado.

![Editor da roleta](imagens/roleta-editor.jpg)

Antes de usar numa loja já instalada: `php service/commands/database-migrate.php apply` (migrações 026 e 027).

## Dois jeitos de dar o cupom

| Tipo | Como funciona | Antes de ligar numa loja publicada |
| --- | --- | --- |
| **Roleta de cupons** | Todo giro dá um cupom de desconto. O valor varia, com a chance que a loja definiu | Um advogado confere um ponto, explicado abaixo |
| **Cupom igual para todos** | Quem deixa o e-mail recebe o mesmo cupom, sem roleta | Em geral, nada |

## Montar

Em **Marketing, Roleta de descontos**, dê um nome, escolha o tipo e edite ao lado da prévia.

- **Fatias** (2 a 12): cor, texto, desconto, chance, quantidade, validade e compra mínima. A soma das chances precisa dar 100%.
- **Cupons**: desconto em %, desconto em R$ ou frete grátis. A roleta nasce só com cupons, e todo mundo ganha algum. Dá para incluir brinde ou fatia sem desconto; o painel avisa que isso aproxima a roleta de um sorteio de prêmios.
- **Onde aparece**: pop-up, em todas as páginas de produtos e conteúdo só no início ou só em produtos e categorias; e a seção **Cadastro de contatos**, em qualquer página do editor. Nunca aparece no carrinho, no fechamento, nos pedidos nem na conta.
- **Quando abre**: depois de alguns segundos, no meio da página, ao sair (no computador) ou por um botão no canto. Quem fecha só vê de novo depois do prazo escolhido.
- **Período** e **quantas vezes cada pessoa participa**.
- **Antes de ligar** lista o que impede e avisa de desconto alto e de soma com promoções, desconto progressivo, Pix e cashback.

## O que o sistema garante

- O servidor sorteia, com `random_int`. O navegador só mostra o resultado, e as regras mostram a chance de cada fatia naquele momento.
- Cupom esgotado sai da roleta, e a chance dele se divide entre os que sobraram. Se houver fatia sem desconto, a chance vai para ela. Sem nenhum cupom, a roleta não aparece.
- Fatia com chance zero não pode ir ao ar.
- O cupom é único, vale uma compra e só com o e-mail que ganhou. O mesmo CPF não usa dois cupons da mesma roleta no período.
- A mesma pessoa não joga de novo trocando `+algo` ou pontos do Gmail, nem no mesmo navegador. Há limite por conexão. Isso dificulta o abuso; não o elimina.
- O brinde entra no pedido e sai do estoque quando a compra é fechada. Sem estoque, o cliente é avisado e o cupom continua valendo.
- O e-mail digitado não é confirmado. O cupom aparece na tela, não vai por e-mail.

## O ponto que um advogado confirma

Isto é um resumo, não um parecer. Consultado em 31/12/2026.

- A roleta dá cupom de desconto, e não prêmio. A Fazenda [informa](https://www.gov.br/fazenda/pt-br/composicao/orgaos/secretaria-de-premios-e-apostas/promocao-comercial/promocao-comercial) que descontos oferecidos a todos os clientes, sem sorte, competição nem limite de estoque promocional, em geral não precisam de autorização.
- O que resta é o "sem sorte": na roleta, o valor do desconto sai ao acaso. A [Lei 5.768/71](https://www.planalto.gov.br/ccivil_03/leis/l5768compilado.htm) exige autorização para distribuir prêmios por sorte, com multa de até o valor dos prêmios.
- O advogado deve dizer se um desconto que varia ao acaso conta como prêmio e se limitar a quantidade muda a resposta. Com brinde ou fatia sem desconto, a dúvida é maior.
- No **Cupom igual para todos** não há sorte.

Numa loja publicada, a roleta só liga com a confirmação de que um advogado conferiu ou com o número de uma autorização. Numa instalação de demonstração (`APP_ENV=local`) ela liga sem isso. Se essa loja for publicada depois, a roleta sai do ar até alguém confirmar.

## Contatos

**Marketing, Contatos** reúne quem veio da roleta, da página de captação e do rodapé, com origem, data, cupom e autorização. Há filtros e planilha.

- **Participar não é autorizar.** A caixa de receber ofertas é separada, vem desmarcada e não muda o cupom.
- Cada autorização guarda data, origem e o texto lido.
- **Planilha para campanha** traz só quem autorizou e não saiu.
- **Tirar das campanhas** registra a saída. Cada contato também tem um link próprio de saída, para ser usado nas campanhas.
- **Apagar** remove os dados. Fica só um código sem o e-mail, para a pessoa não participar de novo.
- Quem já estava na lista de novidades continua autorizado, com a data do cadastro.

Em loja já instalada, acrescente à página **Privacidade** que a roleta guarda o e-mail e dados técnicos do acesso para entregar o desconto e evitar repetição. Lojas novas já nascem com esse texto.

A Moveshop ainda não envia campanhas. A lista fica pronta para isso.

## Página de captação

Em **Loja virtual, Landing pages**, crie com o tipo **Captar contatos**. Ela nasce em rascunho, com topo simples e a seção **Cadastro de contatos**, que aceita imagem, textos e, se quiser, uma roleta ou cupom ligado. O resto é igual às outras [landing pages](LANDING-PAGES.md).

## Onde está no código

`Wheels.php` (montagem, avisos e regras), `WheelSpin.php` (sorteio, cupom e limites) e `Contacts.php` (lista e autorizações), em `source/Services/Shop/`. As telas da loja ficam em `components/wheel/` e `components/home/capture.php`. O pop-up só baixa o conteúdo quando vai aparecer.
