# Arquitetura

## Camadas

| Pasta | O que guarda |
| --- | --- |
| `config/lojas/` | Perfil de cada nicho: marca, cores, textos, variações, ficha, páginas iniciais |
| `container/web/loja/layouts/` e `source/Services/Shop/Layouts.php` | Layouts prontos da vitrine |
| `config/layouts.php` | Layouts pagos à venda |
| `config/cms.php` | Nome, versão e assinatura do CMS, iguais em todas as lojas |
| `source/Services/Shop/` | Regras da loja: catálogo, carrinho, pedidos, estoque, pagamento, frete, canais |
| `source/Controllers/Web/` e `container/web/loja/v1/` | Vitrine |
| `source/Controllers/Studio/Shop.php` e `container/cms/studio/v1/components/loja/` | Telas da loja no painel |
| `source/Controllers/Studio/Marketing.php` | Promoções, avaliações, carrinhos e avisos no painel |
| `source/Controllers/Studio/Operations.php` | Alteração em lote, relatórios e lista de pedidos no painel |
| `source/Services/Shop/{Wheels,WheelSpin,Contacts}.php` e `source/Controllers/{Web,Studio}/Leads.php` | Roleta e lista de contatos |
| `source/Services/Shop/MailCampaigns.php` e `source/Services/Shop/Mail/` | Campanhas de e-mail e o provedor que entrega |
| `source/Services/Shop/WhatsApp/` | Avisos no WhatsApp: aceites, fila, textos e a conexão com a Meta |
| `source/Controllers/Studio/Dispatching.php`, `source/Services/Shop/Dispatch.php`, `StockExits.php` e `Paper/` | Conferência e saída dos pedidos, saída avulsa e papéis em PDF |
| `source/Services/Shop/{Returns,ReturnMath,ReturnRules}.php` e `source/Controllers/{Web,Studio}/Returns.php` | Trocas e devoluções |
| `source/Services/Shop/Referrals.php` e `source/Controllers/{Web,Studio}/Referrals.php` | Indique e ganhe |
| `source/Services/Shop/HomePage.php` | Seções, rascunho e versões da página inicial |
| `source/Services/Shop/Site.php`, `source/Controllers/Studio/Site.php` e `components/site/` | Página inicial, menus e aparência, editados no painel |
| `source/{Boot,Core,Models,Support}/` | Base Organic Code: sessão, usuários, permissões, registros, conteúdo |
| `source/Platform/` e `database/platform/` | Várias lojas numa instalação: cadastro central, criação, separação, painel da Moves e cadastro do lojista (telas em `container/central/`) |
| `service/` | Instalador, migrações e o processo de segundo plano |

## Decisões

**Um código, um banco por loja.** Uma instalação atende muitas lojas, e cada uma tem banco, usuário de banco, chave, arquivos e sessões próprios. Com todos no mesmo banco, bastaria uma consulta sem o filtro da loja para vazar dados de outra; assim, quem nega é o banco. Também permite restaurar ou mudar de servidor uma loja só. O custo é aplicar cada migração em todos os bancos, o que `moveshop.php atualizar` faz. A linha principal é só a plataforma. O modo de loja única, sem as linhas `PLATFORM_`, segue no código para desenvolver e testar; quem precisa dele de verdade usa o ramo `loja-unica`. Ver [Plataforma](PLATAFORMA.md).

**O painel da Moves pede, o comando executa.** Criar loja exige um usuário de banco que manda em todos os bancos. Ele fica fora do servidor web: a tela grava um pedido numa fila, e um processo de linha de comando o atende.

**O perfil traz o padrão, o painel manda.** O arquivo do nicho define os valores iniciais. O que for salvo no painel fica em `shop_settings` e tem precedência.

**A marca da loja não toca a do CMS.** O perfil e a tela Visual da loja mudam só a vitrine, os e-mails da loja e o logo no cartão de entrada. O painel lê a própria identidade de `config/cms.php`.

**Edições do site em linhas `site.*`.** Menus e aparência ficam em `shop_settings` e se combinam com o perfil. Voltar ao padrão apaga a linha. Um item de menu é `[nome, endereço]`; no topo pode ter um terceiro valor, a lista de subitens. No modo automático, as subcategorias aparecem dentro da categoria delas.

**Página inicial em versões.** A tabela `shop_home_versions` guarda o rascunho e as publicações; a loja lê a mais nova. Sem nenhuma publicação, `HomePage` monta as seções a partir dos blocos fixos de antes, que continuam nas linhas `site.*`. Uma categoria apagada deixa a seção vazia em vez de quebrar a página.

**Layout é uma camada, não outra loja.** Uma pasta com cores, fontes e só as telas que mudam; o resto sai de `v1`. A ordem é perfil, layout, painel. Layout que some ou foi feito para outra versão volta ao padrão. Ver [Layouts](LAYOUTS.md).

**Dinheiro em centavos inteiros** no código e `DECIMAL` no banco, sem ponto flutuante.

**Um estoque para todos os canais.** Fazer o pedido reserva a peça, o pagamento dá baixa e o cancelamento devolve. A reserva trava a linha do banco: no teste com 8 compras ao mesmo tempo para 2 peças, só 2 foram vendidas.

**A saída do pedido não mexe no estoque.** Ele já baixou no pagamento. Toda passagem para enviado, pelo painel ou por aviso da transportadora, cria o registro de saída no mesmo ponto do código. Só a saída avulsa baixa estoque.

**Impressos são PDF.** O navegador muda margem e escala de página da web por conta própria, e etiqueta precisa de medida exata.

**Aviso externo nunca muda o pedido sozinho.** O webhook apenas põe uma consulta na fila, e a situação do pagamento vem da resposta do provedor. Repetir o aviso não repete o efeito.

**Conectores trocáveis.** Um novo meio de pagamento implementa `Payment/Gateway`, uma transportadora implementa `Shipping/Carrier` (ou `Shipping/LabelCarrier`, se também vende etiqueta), um marketplace implementa `Channel/Channel` e um ERP implementa `Erp/Erp`. Pedido e estoque não conhecem nenhum deles.

**Comprar etiqueta é sempre decisão de uma pessoa.** `Shipments` grava a tentativa antes de chamar a transportadora e trava o pedido, então clique duplo, queda do servidor ou resposta perdida não compram duas vezes.

**Desconto em ordem fixa.** Promoção automática (kit ou progressivo, a maior), depois cupom, depois Pix, só sobre produtos. O pedido guarda quanto veio de cada um.

**O desconto do Pix só vira desconto quando o Pix é aprovado.** O pedido nasce com o total cheio e a oferta (`pix_offer`). A cobrança do Pix sai com o valor menor, e a aprovação ajusta o total. Quem troca para o cartão paga o total cheio.

**Kit não é um produto.** É um conjunto de produtos com porcentagem. O carrinho e o pedido continuam com as variações de sempre, então estoque, etiqueta e marketplace não mudam.

**Medição só com aceite.** `medicao.js` não pede nada ao Google, à Meta, ao TikTok nem ao Pinterest antes do aceite. A chave que abre o pedido nunca vai no endereço enviado, e as páginas com dados do cliente não carregam o programa da Meta.

**Credenciais cifradas** com `APP_KEY` no banco. Elas não voltam para a tela nem aparecem nos registros.

**Página do pedido por chave aleatória**, para quem compra sem conta acompanhar sem expor o número do pedido.

## O que mudou em relação ao Organic Code

- O painel virou o Moveshop, em `/painel`, com identidade própria e sem os módulos de ERP e App.
- O painel não depende mais de jQuery nem de TinyMCE, que não estavam no repositório. O editor é o Organic Editor.
- A fonte Gotham saiu, por ser paga, e deu lugar à Archivo.
- Registro de erro não envia mais e-mail durante a requisição.
- A validação de CNPJ aceitava números inválidos e foi corrigida.
- O schema completo está em `database/migrations/`.
