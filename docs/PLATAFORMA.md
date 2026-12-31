# Várias lojas numa instalação

A Moveshop pode atender muitos lojistas com o mesmo código. O endereço acessado diz qual loja abre. Sem as linhas `PLATFORM_` no `.env`, nada disto vale e a instalação continua sendo de uma loja só.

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

Todas as lojas numa tela, num endereço só da Moves. Lista com busca e filtros, loja nova, suspender e reativar, endereços, planos e histórico de quem mudou o quê. Para ligar:

1. No `.env`, `PLATFORM_HOST=endereço do painel`. Opcional: `PLATFORM_STORES_DOMAIN`, o domínio em que as lojas novas nascem, usado só para sugerir o endereço.
2. `php service/commands/moveshop.php preparar`
3. `php service/commands/moveshop.php equipe --email=voce@exemplo.com --nome="Seu nome"`, que mostra a senha uma vez. Rodar de novo para a mesma pessoa troca a senha e pede o celular outra vez: é assim que se recupera o acesso.
4. Deixe rodando, com o usuário do servidor web: `php service/commands/moveshop.php atender --loop`. Ele se encerra a cada hora para reler a configuração, então precisa de um supervisor que o reinicie.

A entrada pede sempre senha e código do celular. O painel não cria nem fecha loja sozinho: ele anota o pedido, e `atender` executa, fora do servidor web. O usuário de banco do painel não lê senha nem chave de loja e não alcança banco de lojista.

Loja criada pelo painel não tem senha inicial. A ficha mostra, uma vez, um link válido por sete dias em que o lojista escolhe a senha dele. O envio do link ainda é por sua conta.

Os planos guardam nome, preço e descrição, e começam vazios. São só anotação: nada é cobrado e nenhum limite é aplicado ainda. Layouts pagos também ainda não têm liberação por loja.

## Cadastro do lojista

Uma página pública em que o lojista escolhe o layout, informa nome, endereço, e-mail e CPF, confirma o e-mail e recebe a loja em teste. Começa fechada. Para abrir:

1. No `.env`: `PLATFORM_SIGNUP_HOST` (endereço da página), `PLATFORM_STORES_DOMAIN` (as lojas nascem em `nome.dominio`, que precisa de um DNS curinga apontando para o servidor) e `PLATFORM_MAIL_HOST`, `PLATFORM_MAIL_PORT`, `PLATFORM_MAIL_SECURE` e `PLATFORM_MAIL_FROM`.
2. Em `.env.plataforma`: `PLATFORM_MAIL_USER` e `PLATFORM_MAIL_PASS`.
3. `php service/commands/moveshop.php preparar`
4. No painel da Moves, em Cadastro: dias de teste, contato, termos de uso e política de privacidade. A tela mostra o que ainda falta e só abre com tudo preenchido.

O endereço `/?layout=pet-shop` abre a página com o layout já escolhido, para usar em anúncios.

Como se protege: nada é criado antes de a pessoa confirmar pelo e-mail e clicar no botão; cada CPF e cada e-mail abre um teste só; há limite de tentativas por endereço de internet e por e-mail; o usuário de banco da página não lê dados das lojas. O CPF fica cifrado até a loja ser criada e depois some do banco central, onde resta só um código para reconhecer repetição. Quem não confirma é apagado em sete dias. Com um proxy na frente, o servidor web precisa repassar o endereço real do visitante, ou o limite vale para todos juntos.

O teste termina no fim do último dia. Três dias antes, e de novo quando acaba, o lojista recebe um e-mail; a loja é suspensa, e nada é apagado. Na ficha da loja, a equipe muda a data ou marca como contratada. Trocar os dias de teste vale só para cadastros novos. Os e-mails, a criação e o fim do teste são feitos por `atender --loop`.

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
php service/commands/moveshop.php atualizar
```

- **Suspender** fecha vitrine e painel e não apaga nada. Pagamentos já feitos continuam sendo confirmados.
- **Endereço** novo leva ao principal. O domínio também precisa apontar para o servidor e ter certificado HTTPS.
- **Atualizar** aplica as migrações em todas as lojas depois de um `git pull`. Uma loja com erro não impede as outras. Faça uma cópia dos bancos antes.

Um comando dentro de uma loja só leva o nome dela: `LOJA=pet-da-ana php service/commands/two-step-off.php ana@exemplo.com`.

O processo de segundo plano é um para todas: `php service/workers/plataforma.php --loop`. No Docker, troque o comando do serviço `worker` no `compose.yaml` por este.

## Servidor web

Todos os domínios apontam para a mesma pasta. No Apache, um `VirtualHost` padrão com `AllowOverride All` basta; o `.htaccess` protege sessões, registros e as fotos das outras lojas. Com outro servidor, essas regras precisam ser refeitas nele.

## Testes

`php tests/run.php --testsuite platform` cria duas lojas de verdade e tenta passar de uma para a outra por endereço, sessão, banco, chave e arquivo. Também entra no painel da Moves, cria e suspende uma loja por ele, faz o cadastro do lojista até o fim do teste e confere o que cada tela não alcança. Precisa de um usuário de banco que possa criar bancos e usuários; sem ele, é pulado. O teste usa o servidor embutido do PHP, então mudanças no `.htaccess` precisam ser conferidas num Apache.
