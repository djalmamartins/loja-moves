# Roleta, presente e contatos

O cliente deixa o e-mail, recebe um cupom na hora e entra na lista de contatos da loja. Tudo começa desligado.

![Editor da roleta](imagens/roleta-editor.jpg)

Antes de usar numa loja já instalada: `php service/commands/database-migrate.php apply` (migrações 026 e 027).

## Dois jeitos de premiar

| Tipo | Como funciona | Autorização |
| --- | --- | --- |
| **Presente igual para todos** | Quem deixa o e-mail recebe o mesmo cupom. Sem sorte e sem limite de quantidade | Em geral não precisa |
| **Roleta com sorteio** | O prêmio sai por sorteio, com a chance que a loja definiu | Pode precisar. Leia abaixo antes de ligar |

## Montar

Em **Marketing, Roleta e presentes**, dê um nome, escolha o tipo e edite ao lado da prévia.

- **Fatias** (2 a 12): cor, texto, prêmio, chance, quantidade, validade e compra mínima. A soma das chances precisa dar 100%.
- **Prêmios**: desconto em %, desconto em R$, frete grátis, brinde (um produto do catálogo) ou nenhum.
- **Onde aparece**: pop-up, em todas as páginas de produtos e conteúdo só no início ou só em produtos e categorias; e a seção **Cadastro de contatos**, em qualquer página do editor. Nunca aparece no carrinho, no fechamento, nos pedidos nem na conta.
- **Quando abre**: depois de alguns segundos, no meio da página, ao sair (no computador) ou por um botão no canto. Quem fecha só vê de novo depois do prazo escolhido.
- **Período** e **quantas vezes cada pessoa participa**.
- **Antes de ligar** lista o que impede e avisa de desconto alto e de soma com promoções, desconto progressivo, Pix e cashback.

## O que o sistema garante

- O servidor sorteia, com `random_int`. O navegador só mostra o resultado, e as regras mostram a chance de cada fatia naquele momento.
- Prêmio esgotado sai da roleta. A chance dele passa para as fatias sem prêmio; sem elas, divide entre as que sobraram. Sem nenhum prêmio disponível, a roleta não aparece.
- Fatia com chance zero não pode ir ao ar.
- O cupom é único, vale uma compra e só com o e-mail que ganhou. O mesmo CPF não usa dois prêmios da mesma roleta no período.
- A mesma pessoa não joga de novo trocando `+algo` ou pontos do Gmail, nem no mesmo navegador. Há limite por conexão. Isso dificulta o abuso; não o elimina.
- O brinde entra no pedido e sai do estoque quando a compra é fechada. Sem estoque, o cliente é avisado e o cupom continua valendo.
- O e-mail digitado não é confirmado. O cupom aparece na tela, não vai por e-mail.

## A lei dos prêmios

Isto é um resumo, não um parecer. Consultado em 31/12/2026.

- A [Lei 5.768/71](https://www.planalto.gov.br/ccivil_03/leis/l5768compilado.htm) exige autorização prévia do Ministério da Fazenda para distribuir prêmios de graça, como propaganda, por sorteio, vale-brinde, concurso ou operação parecida. A multa pode chegar ao valor total dos prêmios, com proibição de novas promoções por até dois anos.
- A Fazenda [informa](https://www.gov.br/fazenda/pt-br/composicao/orgaos/secretaria-de-premios-e-apostas/promocao-comercial/promocao-comercial) que descontos e benefícios oferecidos a todos, sem sorte, competição nem limite de estoque promocional, em geral não precisam. É o caso do **Presente igual para todos**.
- Na modalidade parecida com vale-brinde, em que o resultado sai na hora, a mesma página proíbe definir o ganhador de modo aleatório. Por isso a roleta com sorteio talvez nem possa ser autorizada como está.

A roleta com sorteio só liga com o número da autorização ou com a declaração de que a loja conferiu com um advogado. O advogado deve confirmar:

1. se um cupom de desconto sorteado conta como prêmio;
2. se precisa de autorização, em qual modalidade, e se o sorteio na hora é aceito;
3. se limitar a quantidade muda a resposta;
4. se algum produto da loja é proibido em promoções, como bebida alcoólica e remédio.

## Contatos

**Marketing, Contatos** reúne quem veio da roleta, da página de captação e do rodapé, com origem, data, prêmio e autorização. Há filtros e planilha.

- **Participar não é autorizar.** A caixa de receber ofertas é separada, vem desmarcada e não muda o prêmio.
- Cada autorização guarda data, origem e o texto lido.
- **Planilha para campanha** traz só quem autorizou e não saiu.
- **Tirar das campanhas** registra a saída. Cada contato também tem um link próprio de saída, para ser usado nas campanhas.
- **Apagar** remove os dados. Fica só um código sem o e-mail, para a pessoa não participar de novo.
- Quem já estava na lista de novidades continua autorizado, com a data do cadastro.

Em loja já instalada, acrescente à página **Privacidade** que a roleta guarda o e-mail e dados técnicos do acesso para entregar o prêmio e evitar repetição. Lojas novas já nascem com esse texto.

A Moveshop ainda não envia campanhas. A lista fica pronta para isso.

## Página de captação

Em **Loja virtual, Landing pages**, crie com o tipo **Captar contatos**. Ela nasce em rascunho, com topo simples e a seção **Cadastro de contatos**, que aceita imagem, textos e, se quiser, uma roleta ou presente ligado. O resto é igual às outras [landing pages](LANDING-PAGES.md).

## Onde está no código

`Wheels.php` (montagem, avisos e regras), `WheelSpin.php` (sorteio, cupom e limites) e `Contacts.php` (lista e autorizações), em `source/Services/Shop/`. As telas da loja ficam em `components/wheel/` e `components/home/capture.php`. O pop-up só baixa o conteúdo quando vai aparecer.
