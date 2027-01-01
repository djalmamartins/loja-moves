# Landing pages

Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 015) antes de abrir a loja. A página inicial continua como está.

Ficam em **Loja virtual, Landing pages**. São páginas para uma campanha ou coleção, com endereço próprio para divulgar, como `/especial/volta-as-aulas`.

![Editor de uma landing page](imagens/landing-page.jpg)

- **Criar**: dê um nome. A página nasce em rascunho, com uma capa e uma vitrine. No tipo **Captar contatos**, nasce com o topo simples e um [cadastro de contatos](ROLETA-E-CONTATOS.md).
- **Coleção**: no tipo **Coleção**, a página nasce com capa, **Fotos para comprar**, uma vitrine **Escolhidos por mim** e as outras coleções. O tipo **Página que reúne as coleções** mostra sozinho todas as que estão no ar. Precisa da migração 140.
- **Editar**: é o mesmo editor da [página inicial](PAGINA-INICIAL.md), com as mesmas seções, prévia, rascunho salvo sozinho e versões. No lugar dos Banners do topo entra a **Capa**: imagem de 1920 × 850, outra opcional de 1080 × 1350 para o celular, título, texto e botão.
- **Dados da página**: título, endereço, descrição para buscadores e **Topo só com o logo e o carrinho**, que tira o menu, a busca, o cadastro de e-mails e as colunas do rodapé.
- **Publicar**: a página entra no ar, no mapa do site e nas sugestões de endereço dos menus, banners e botões. Ela não entra no menu sozinha.
- **Trocar o endereço**: vale ao publicar. O endereço antigo passa a levar para o novo.
- **Tirar do ar**: o endereço fica reservado e responde que a página não existe. **Pôr no ar** traz a última versão publicada.
- **Duplicar**: copia o que está sendo editado para uma página nova, em rascunho.

## Coleções

- **Fotos para comprar**: até 24 fotos grandes. Em cada uma, escolha a peça que aparece; quando há mais de uma cor, a lista tem uma linha por cor. O cliente toca em **Comprar**, escolhe só o que falta, como o tamanho, e continua na página. As fileiras fecham a largura sozinhas, e uma foto deitada vale por duas em pé.
- **Vitrine, Escolhidos por mim**: os produtos e conjuntos que você quer, na sua ordem, com o botão Comprar e um botão no fim, como "Ver a coleção completa". Os esgotados vão para o fim.
- **Peça em rascunho** pode ser escolhida: a foto mostra **Em breve**, e o botão Comprar entra quando ela for publicada.
- **Seção Coleções**: as páginas do tipo Coleção que estão no ar e têm capa, da mais nova para a mais antiga. Também serve na página inicial. O cartão usa a imagem do celular da capa.

O endereço de uma peça aceita a cor: `/produto/chapeu?opcao=Folhagem` e `/kit/biquini?opcao=Folhagem`. Quem cuida disso é `Picks`; a compra rápida é `/compra-rapida` com `js/compra.js` e `css/colecao.css`, e sem JavaScript o botão abre a página da peça.

**Acessos** conta as aberturas da página publicada, sem os robôs conhecidos nem quem está conectado com acesso ao painel. A prévia também não conta.

As telas são as da página inicial: `components/home.php` e `components/home/`. A capa usa `components/home/hero.php`, então segue o desenho de cada layout.
