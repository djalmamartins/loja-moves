# Políticas, cookies e dados pessoais

Os textos são modelos feitos a partir da lei. Um advogado deve revisar antes de a loja ser publicada.

Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migrações 085 a 087).

## As quatro páginas

Privacidade, cookies, trocas e devoluções e termos de compra nascem em toda loja e ficam em **Loja virtual, Políticas**.

- A página que segue o modelo é montada com a razão social, o CNPJ, o endereço, o contato e os serviços ligados na loja. Mudou um dado, o texto e a data mudam.
- O que a loja não preencheu não aparece no texto. O painel lista o que falta, com o link para preencher.
- Quem edita o texto passa a ter a própria página. A loja não mexe mais nela, e o painel avisa quando ela deixa de citar um serviço ligado.
- **Usar o modelo** guarda o texto anterior. **Voltar ao meu texto** desfaz.
- Ao atualizar uma loja instalada, só passa a seguir o modelo a página que ainda tem, letra por letra, o texto com que a loja nasceu.

Os links aparecem no pé da página, sem repetir os que os menus já mostram, e no fechamento da compra.

Os modelos ficam em `config/politicas`. Um serviço novo que recebe dados de clientes entra em `Policies::partners()`. Um serviço novo de medição ou de anúncios entra em `Consents::SERVICES`. Sem isso, a política fica errada.

## Prazos de troca

O texto lê os ajustes `returns.regret_days`, `returns.defect_days`, `returns.size_days`, `returns.size_freight` e `returns.credit_days`, os mesmos do recurso de trocas. Desistência nunca fica abaixo de 7 dias nem defeito abaixo de 90. Enquanto o recurso de trocas não existe na instalação, o texto manda o cliente falar com a loja.

## Aviso de cookies

Aparece só quando há um serviço em **Marketing, Redes e anúncios**. Recusar e aceitar têm o mesmo botão, e **Escolher** abre as finalidades, todas desmarcadas.

| Finalidade | Serviços |
| --- | --- |
| Medição de visitas | Google Analytics |
| Anúncios | Google Ads, Meta, TikTok, Pinterest |
| As duas | Google Tag Manager, porque pode levar programas dos dois tipos |

- Nada é pedido a esses serviços antes do aceite. Ao recusar depois, a página recarrega sem eles e os cookies que a loja consegue apagar são apagados.
- A escolha vale 12 meses. Ligar ou desligar um serviço faz o aviso voltar.
- Cada escolha é registrada por 24 meses, com um código sorteado no navegador, sem nome e sem IP. O visitante vê o código em **Escolher cookies**, e a loja confere em **Políticas**.
- O cookie `access`, que conta visitantes do dia, continua sem pedir aceite: guarda o número 1, igual para todos, e é descrito na política.

## Pedidos sobre dados pessoais

O cliente pede em `/meus-dados`. Ele recebe um protocolo por e-mail, e quem administra a loja recebe um aviso. A resposta é dada em **Clientes, Dados pessoais**, em até 15 dias, e vai por e-mail.

**Apagar conta**, na ficha do cliente, remove a conta, os endereços, o cadastro de ofertas e o cashback. Pedidos ficam guardados pelo prazo fiscal. A conta com pedido em andamento não pode ser apagada.

## De onde vem cada regra

| Regra | Lei |
| --- | --- |
| 7 dias para desistir, com devolução de tudo | [Código de Defesa do Consumidor](https://www.planalto.gov.br/ccivil_03/leis/l8078compilado.htm), art. 49 |
| Defeito: prazo para reclamar e para resolver | Mesmo código, arts. 18 e 26 |
| Nome, CNPJ, endereço e contato na loja; resumo antes de fechar; resposta em 5 dias | [Decreto 7.962/2013](https://www.planalto.gov.br/ccivil_03/_ato2011-2014/2013/decreto/d7962.htm), arts. 2º, 4º e 5º |
| Informar o uso dos dados, provar o aceite e atender pedidos | [LGPD](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709compilado.htm), arts. 8º, 9º, 18 e 19 |
| Recusar tão fácil quanto aceitar, finalidades separadas e desmarcadas | [Guia de cookies da ANPD](https://www.gov.br/anpd/pt-br/centrais-de-conteudo/materiais-educativos-e-publicacoes/processo-guia-orientativo-cookies-e-protecao-de-dados-pessoais.pdf) |
| Guardar registros de acesso por 6 meses | [Marco Civil da Internet](https://www.planalto.gov.br/ccivil_03/_ato2011-2014/2014/lei/l12965.htm), art. 15. Depende do servidor: confira a guarda dos registros dele |
