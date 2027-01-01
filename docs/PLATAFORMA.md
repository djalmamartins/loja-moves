# Várias lojas numa instalação

A Moveshop pode atender muitos lojistas com o mesmo código. O endereço acessado diz qual loja abre. Sem as linhas `PLATFORM_` no `.env`, a instalação é de uma loja só, modo que ficou para desenvolver e testar.

## O que separa uma loja da outra

| O quê | Como |
| --- | --- |
| Produtos, pedidos, clientes | Um banco por loja, com um usuário de banco que só enxerga aquele banco |
| Chaves de pagamento, frete e marketplace | Cifradas com uma chave própria de cada loja |
| Fotos e arquivos | `storage/lojas/<loja>/`, e as fotos só saem no endereço da própria loja |
| Acesso ao painel e à conta | Sessões numa pasta por loja: entrar numa não vale em outra |
| Tarefas em segundo plano | Um processo por loja, que só conhece os dados dela |

O banco central guarda só o cadastro: nome, endereço, situação e, cifradas com `PLATFORM_KEY`, a senha do banco e a chave de cada loja. O site lê esse cadastro com um usuário que não pode alterar nada. Endereço desconhecido mostra "Loja não encontrada"; não existe loja padrão.

O que a separação não cobre: quem conseguir executar código no servidor alcança a `PLATFORM_KEY` e, com ela, todas as lojas. Por isso o painel não aceita código enviado pelo lojista, e layouts entram só pela Moves.

## Preparar

No `.env`:

```
APP_ENV=production
PLATFORM_DB_NAME=moveshop_central
PLATFORM_DB_USER=moveshop_leitura
PLATFORM_DB_PASS=uma senha longa
PLATFORM_KEY=resultado de openssl rand -hex 32
PLATFORM_SCHEME=https
DB_HOST=127.0.0.1
```

Em `.env.plataforma`, que só quem roda os comandos precisa ler (`chmod 600`):

```
PLATFORM_ADMIN_USER=usuário que cria bancos e usuários
PLATFORM_ADMIN_PASS=senha dele
```

```bash
php service/commands/moveshop.php preparar
```

Guarde uma cópia da `PLATFORM_KEY` fora do servidor. Sem ela, as senhas e chaves das lojas não abrem mais.

Opcionais: `PLATFORM_DB_HOST` e `PLATFORM_DB_PORT`, `PLATFORM_DB_PREFIX` (começo do nome dos bancos, `moveshop_`) e `PLATFORM_DB_CLIENT` (de onde os usuários de banco podem entrar, `%`).

## Painel da Moves

Todas as lojas numa tela, num endereço só da Moves. Lista com busca e filtros, botões para abrir a loja e o painel de cada uma, loja nova, suspender e reativar, endereços, planos e histórico de quem mudou o quê. Para ligar:

1. No `.env`, `PLATFORM_HOST=endereço do painel`. Opcional: `PLATFORM_STORES_DOMAIN`, o domínio em que as lojas novas nascem, usado só para sugerir o endereço.
2. `php service/commands/moveshop.php preparar`
3. `php service/commands/moveshop.php equipe --email=voce@exemplo.com --nome="Seu nome" --link`, que mostra um link. A pessoa abre, escolhe a própria senha e liga o aplicativo autenticador do celular. O link vale uma vez, por 48 horas, e um novo cancela o anterior.
4. Deixe rodando, com o usuário do servidor web: `php service/commands/moveshop.php atender --loop`. Ele se encerra a cada hora para reler a configuração, então precisa de um supervisor que o reinicie.

Depois, cada um troca a senha em **Trocar senha**, no menu do painel. Para quem já tem acesso, o link troca só a senha, e a atual vale até a nova ser escolhida. Quem perdeu o celular precisa do comando sem `--link`: ele troca a senha por uma sorteada, que aparece uma vez no terminal, e pede o celular de novo.

A entrada pede sempre senha e código do celular. O painel não cria nem fecha loja sozinho: ele anota o pedido, e `atender` executa, fora do servidor web. O usuário de banco do painel não lê senha nem chave de loja e não alcança banco de lojista.

Loja criada pelo painel não tem senha inicial. A ficha mostra, uma vez, um link válido por sete dias em que o lojista escolhe a senha dele. O envio do link ainda é por sua conta.

Os planos têm nome, preço, limite de produtos, limite de pessoas na equipe, espaço em disco e quantos textos a IA escreve e quantas conversas ela atende por mês, e mudam em Planos. A instalação começa com três valores de partida, R$ 59, R$ 149 e R$ 349. Ao chegar no limite, a loja não acrescenta mais; o que já existe continua funcionando, mesmo depois de baixar de plano. Produto arquivado não conta. Layouts pagos ainda não têm liberação por loja.

## Espaço em disco

Cada plano tem um espaço, em GB, para o que o lojista envia: fotos, banners, vídeos e outros arquivos. Os valores de partida são 2, 10 e 30 GB, com pacotes extras de 10 GB por R$ 19,90 por mês. Tudo muda em Planos. Plano com o campo vazio, ou loja sem plano, não tem limite.

Não contam os tamanhos menores que o sistema desenha de cada foto (`images/cache`), sessões, registros, envios pela metade e o banco. O lojista não controla nada disso. A ficha da loja mostra os dois números: o que conta para o plano e o que a pasta ocupa de fato no servidor.

| Situação | O que acontece |
| --- | --- |
| A partir de 80% | Aviso no topo do painel da loja e um e-mail |
| Espaço cheio | Foto, banner e vídeo novos são recusados, com o motivo. A loja continua vendendo, e nada é apagado |
| Lojista apaga arquivos | O espaço volta na hora |
| Contrata espaço extra | Em Mensalidade. O valor soma à assinatura, a partir da próxima cobrança, e o espaço entra quando o Mercado Pago aceita |
| Diminui o espaço ou o plano | Só se o que já está guardado couber |
| A Moves libera espaço sem cobrar | Na ficha da loja |

Mudar o preço do pacote não muda quem já contratou. Com a cobrança desligada, o lojista vê o contato da Moves no lugar da contratação. O vídeo dos Reels continua com o limite próprio de 100 MB por arquivo.

Quem mede é `atender --loop`, uma vez por hora em cada loja; ele precisa conseguir ler `storage/lojas/`. No envio de um arquivo, a conta é feita na hora.

## Site de vendas

A página em que uma pessoa conhece a Moveshop e pede a loja: Início, Recursos, Layouts, Portfólio, Planos, Integrações, Parceiros e a entrada dos lojistas. Para ligar:

1. No `.env`, `PLATFORM_SITE_HOST=endereço do site`. Precisa ser diferente de `PLATFORM_HOST`, o do painel, e de `PLATFORM_SIGNUP_HOST`, o do cadastro.
2. `php service/commands/moveshop.php preparar`, que cria as tabelas e o usuário de banco do site.
3. O servidor web precisa poder gravar em `storage/plataforma/`, onde ficam as imagens enviadas.

Se o painel morava no endereço que passa a ser do site, ponha o painel em outro, por exemplo `painel.moveshop.com.br`. As páginas antigas, como `/painel` e `/loja/nome`, levam ao endereço novo.

**Criar minha loja** abre o cadastro do lojista já com o layout e o plano escolhidos. Enquanto o cadastro está fechado, o botão abre um formulário curto, e o contato aparece em Interessados. O plano anual e a loja montada pela Moves também passam por ali, porque a assinatura automática é só mensal.

No painel da Moves:

| Tela | O que faz |
| --- | --- |
| Site de vendas | Textos, imagens, recursos, layouts mostrados, plano em destaque, situação de cada integração, dúvidas, contato e buscadores. Salvar já muda o site |
| Versões | Cada gravação fica guardada, e qualquer uma pode voltar |
| Interessados | Quem deixou contato, com situação, anotação e um botão que abre Nova loja já preenchida. Apagar é definitivo |
| Histórico | O que mudou em todas as lojas e no site, e quem mudou |

Portfólio mostra lojas de verdade, com a tela do computador e a do celular. Enquanto a lista está vazia, a página, o link do menu e a parte do Início ficam fora do site. As imagens entram pelo painel e ficam em `storage/plataforma/site`, não no repositório.

Preços e limites vêm de Planos. Desconto anual, loja montada e aparecer nos buscadores começam desligados.

O texto inicial está em `config/site.php`, e as integrações em `config/integracoes.php`. Os dois dizem só o que o sistema faz hoje. Uma integração testada só com respostas simuladas fica como Em testes; passe para Disponível depois de usar uma conta de verdade.

O site não usa cookies nem sessão. O usuário de banco dele grava um contato e não consegue ler nenhum.

## Cadastro do lojista

Uma página pública em que o lojista escolhe o layout, informa nome, endereço, e-mail e CPF, confirma o e-mail e recebe a loja em teste. Começa fechada. Para abrir:

1. No `.env`: `PLATFORM_SIGNUP_HOST` (endereço da página), `PLATFORM_STORES_DOMAIN` (as lojas nascem em `nome.dominio`, que precisa de um DNS curinga apontando para o servidor) e `PLATFORM_MAIL_HOST`, `PLATFORM_MAIL_PORT`, `PLATFORM_MAIL_SECURE` e `PLATFORM_MAIL_FROM`.
2. Em `.env.plataforma`: `PLATFORM_MAIL_USER` e `PLATFORM_MAIL_PASS`.
3. `php service/commands/moveshop.php preparar`
4. No painel da Moves, em Cadastro: dias de teste, contato, termos de uso e política de privacidade. A tela mostra o que ainda falta e só abre com tudo preenchido.

O endereço `/?layout=pet-shop` abre a página com o layout já escolhido, para usar em anúncios.

Como se protege: nada é criado antes de a pessoa confirmar pelo e-mail e clicar no botão; cada CPF e cada e-mail abre um teste só; há limite de tentativas por endereço de internet e por e-mail; o usuário de banco da página não lê dados das lojas. O CPF fica cifrado até a loja ser criada e depois some do banco central, onde resta só um código para reconhecer repetição. Quem não confirma é apagado em sete dias. Com um proxy na frente, o servidor web precisa repassar o endereço real do visitante, ou o limite vale para todos juntos.

O teste termina no fim do último dia. Três dias antes, e de novo quando acaba, o lojista recebe um e-mail; a loja é suspensa, e nada é apagado. Na ficha da loja, a equipe muda a data, anota um pagamento ou deixa a loja sem cobrança. Trocar os dias de teste vale só para cadastros novos. Os e-mails, a criação e o fim do teste são feitos por `atender --loop`.

## Mensalidade

A Moves cobra por assinaturas do Mercado Pago, com a conta dela. Começa desligada: ninguém é cobrado nem suspenso por atraso. Para ligar, em Cobrança no painel da Moves:

1. A chave de acesso (Access Token) e a assinatura secreta dos avisos, que o painel grava cifradas e não mostra de novo.
2. No Mercado Pago, em Suas integrações, Webhooks, o endereço que a tela mostra, com o evento Planos e assinaturas.
3. O contato em Cadastro, o endereço `PLATFORM_SIGNUP_HOST` e o e-mail da plataforma. Sem e-mail, ninguém pode ser avisado, e por isso ninguém é suspenso.

O lojista contrata em Mensalidade, no menu do perfil do painel dele, ou pelo link dos e-mails, que vale 30 dias e só abre a loja dele. O link também funciona com a loja fora do ar. Quem tem o link pode contratar, trocar de plano e cancelar, então ele deve ir só para o lojista. O cartão é informado no Mercado Pago e nunca passa pela Moveshop.

| Situação | O que acontece |
| --- | --- |
| Contrata durante o teste | A primeira cobrança é no dia seguinte ao fim do teste |
| Pagamento aprovado | A loja fica em dia por um mês a partir da data da cobrança |
| Cartão recusado | O lojista recebe um e-mail, e o prazo não anda |
| Prazo vencido | Um e-mail avisa. Passados os dias de tolerância, contados do aviso, a loja é suspensa, e nada é apagado |
| Pagamento entra depois | A loja volta sozinha, a não ser que a equipe a tenha suspendido |
| Troca de plano | O valor novo vale da próxima cobrança; os limites mudam na hora |
| Cancelamento | As cobranças param, e a loja fica no ar até o fim do período |
| Devolução ou contestação | Só é anotada. O que fazer com a loja é decisão da equipe |

O aviso do Mercado Pago nunca vale como pagamento: `atender --loop` consulta a conta da Moves e anota o que ela diz. Cada assinatura também é conferida de hora em hora, então um aviso perdido não perde um pagamento. O banco aceita uma assinatura viva por loja.

Suspender uma loja pela equipe não para a cobrança: cancele também a assinatura, na ficha dela. Mudar o preço de um plano não muda quem já assina. Pagamento por fora, como Pix ou transferência, se anota na ficha, com o valor e até que dia vale.

A integração foi feita pela documentação e só foi testada com respostas simuladas. Antes de ligar, faça uma assinatura com uma conta de teste do Mercado Pago.

## Trazer uma loja que roda sozinha

Uma loja com instalação própria (versão 1) vira uma loja da plataforma. Vêm produtos, estoque, pedidos, clientes, senhas, login em duas etapas, imagens, configurações, contas de pagamento, frete e marketplace, versões da página e a fila de e-mails. A chave da loja (`APP_KEY`) vem junto, por isso nada precisa ser cadastrado de novo. A origem é só lida.

```bash
php service/commands/moveshop.php trazer --loja=pet-da-ana --origem=/pasta/da/outra/instalacao \
  --endereco=petdaana.com.br,www.petdaana.com.br
```

Sem `--aplicar` é uma simulação: mostra as contagens, os textos que vão mudar e o que impede a vinda, sem gravar nada. O primeiro endereço é o principal, e os outros levam a ele. Nome e e-mail do lojista saem da própria loja; `--nome` e `--email` trocam. Se o `.env` da origem aponta para um banco que só o Docker alcança, informe `--servidor=127.0.0.1:porta`.

Para valer:

1. Faça uma cópia do banco e da pasta `storage` da origem.
2. Tire a origem do ar e pare o processo de segundo plano dela. Com ele rodando, o comando recusa: um pedido ou e-mail seria tratado duas vezes.
3. Repita o comando com `--aplicar`. Ele copia, compara cada linha e cada arquivo com a origem, aplica as migrações que faltarem e só então abre a loja. Se algo falhar, apaga o que copiou.
4. Aponte os endereços para esta instalação. A origem fica desligada e guardada.

Nos textos, o endereço antigo da loja vira o principal, e o caminho das imagens vira o da plataforma. Sites de fora e endereços de e-mail não mudam. Não vêm sessões, registros em arquivo e miniaturas: as pessoas entram de novo, com a mesma senha. A loja chega sem prazo, sem plano e sem mensalidade.

**Voltar.** Aponte o endereço para a pasta de origem, ligue o processo dela e suspenda a loja aqui. O que foi vendido aqui nesse meio tempo não vai para a origem. Para refazer a vinda, com a loja suspensa, `retirar --loja=pet-da-ana` mostra o que só existe aqui e, com `--aplicar`, apaga a cópia. Havendo pedido ou conta nova, recusa.

## Criar uma loja pelo comando

```bash
php service/commands/moveshop.php criar --loja=pet-da-ana --nome="Pet da Ana" \
  --endereco=petdaana.com.br --email=ana@exemplo.com --cpf=CPF_DA_ANA --modelo=pet-shop
```

A loja nasce com o modelo, as categorias do ramo, um logo provisório com o nome e o painel em `/painel`. A senha inicial aparece uma vez. Os modelos estão em [Layouts](LAYOUTS.md). Se algo parar no meio, a loja fica fechada e o mesmo comando continua de onde parou.

Os comandos precisam rodar com o mesmo usuário do servidor web, ou a pasta `storage/lojas/` precisa ficar com ele.

## Dia a dia

```bash
php service/commands/moveshop.php listar
php service/commands/moveshop.php suspender --loja=pet-da-ana
php service/commands/moveshop.php reativar --loja=pet-da-ana
php service/commands/moveshop.php endereco --loja=pet-da-ana --endereco=www.petdaana.com.br [--principal]
php service/commands/moveshop.php sem-cobranca --loja=pet-da-ana
php service/commands/moveshop.php atualizar
```

- **Suspender** fecha vitrine e painel e não apaga nada. Pagamentos já feitos continuam sendo confirmados.
- **Endereço** novo leva ao principal. O domínio também precisa apontar para o servidor e ter certificado HTTPS.
- **Sem cobrança** tira o prazo de teste e a mensalidade, para uma loja da própria Moves. Sem prazo, nada suspende a loja sozinho. `listar` mostra o prazo de cada uma.
- **Atualizar** aplica as migrações em todas as lojas depois de um `git pull`. Uma loja com erro não impede as outras. Faça uma cópia dos bancos antes.

Um comando dentro de uma loja só leva o nome dela: `LOJA=pet-da-ana php service/commands/two-step-off.php ana@exemplo.com`.

O processo de segundo plano é um para todas: `php service/workers/plataforma.php --loop`. No Docker, troque o comando do serviço `worker` no `compose.yaml` por este.

## Servidor web

Todos os domínios apontam para a mesma pasta. No Apache, um `VirtualHost` padrão com `AllowOverride All` basta; o `.htaccess` protege sessões, registros e as fotos das outras lojas. Com outro servidor, essas regras precisam ser refeitas nele.

## Registros de acesso

O [Marco Civil da Internet](https://www.planalto.gov.br/ccivil_03/_ato2011-2014/2014/lei/l12965.htm), art. 15, manda guardar por 6 meses a data, a hora e o IP de cada acesso, em sigilo e em ambiente seguro. Quem guarda é o servidor de publicação, não a loja. Antes de publicar:

1. Ligue o registro de acesso em todos os endereços, com o IP real do visitante. Atrás de um proxy ou CDN, configure o servidor para ler o IP que ele repassa.
2. Veja quantos arquivos a rotação mantém. No Linux costuma ficar em `/etc/logrotate.d/apache2`: com `daily`, use `rotate 190`. Um número como 14 guarda só duas semanas.
3. No Docker deste projeto o registro sai pelo contêiner e some quando ele é recriado. Mande para um arquivo fora dele ou para um serviço de registros.
4. Deixe só quem administra o servidor ler esses arquivos, e apague os antigos depois do prazo.
5. Guarde uma cópia fora do servidor, e confira depois de alguns dias se os arquivos continuam lá.

O registro traz IP, que é dado pessoal. Entregue a outra pessoa só com ordem judicial.

## Testes

`php tests/run.php --testsuite platform` cria duas lojas de verdade e tenta passar de uma para a outra por endereço, sessão, banco, chave e arquivo. Também entra no painel da Moves, cria e suspende uma loja por ele, faz o cadastro do lojista até o fim do teste, percorre a mensalidade com um Mercado Pago simulado, traz uma loja de outra instalação e a retira, e confere o que cada tela não alcança. Precisa de um usuário de banco que possa criar bancos e usuários; sem ele, é pulado. O teste usa o servidor embutido do PHP, então mudanças no `.htaccess` precisam ser conferidas num Apache.
