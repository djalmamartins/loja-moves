# Inteligência artificial

A IA nasce **simulada**: as telas funcionam, nada sai da loja e ninguém paga nada. Ela passa a valer quando a Moves põe a chave no `.env` do servidor. É uma conta só para todas as lojas, e cada plano tem um limite por mês.

Antes de usar numa loja já instalada: `composer install` (entrou o pacote oficial da Anthropic), `php service/commands/database-migrate.php apply` (migrações 100 e 101) e, na plataforma, `php service/commands/moveshop.php preparar`.

## Criar produto com IA

Em **Produtos**, ao criar ou editar, fica o quadro **Criar com IA**:

1. Escolha até três fotos e escreva o que souber do produto.
2. Clique em **Criar com IA**. A tela preenche nome, resumo, descrição, categorias e o texto do Google, e marca o que foi escrito pela IA.
3. Leia, corrija e salve. Nada muda na loja antes disso. **Voltar ao que estava** desfaz.

O que a loja já tinha escrito na ficha não é trocado. O que falta, como tecido e medidas, aparece numa lista para a pessoa completar.

### O que a IA não pode inventar

A regra escrita para ela pede isso, e a loja confere de novo depois da resposta (`Ai/Grounding.php`):

- Frase com número que a loja não informou é retirada.
- Frase sobre material, origem, garantia, frete ou desconto que a loja não escreveu é retirada.
- Na ficha, só entra valor feito de palavras que a loja escreveu.
- O HTML da descrição é montado pela loja. A resposta da IA é tratada como texto.

A conferência pega números e uma lista de palavras, não todo erro possível. Por isso a revisão da pessoa continua necessária.

## Atendente do site

Em **Clientes, Conversas do site**, a loja liga o atendente. Ele nasce desligado. Aparece um botão no canto da loja, menos no checkout. Em demonstração, só quem entrou no painel vê a janela: cliente de verdade não recebe resposta de exemplo.

### O que ele consulta

A IA não tem acesso ao banco. Ela pede uma consulta, a loja faz e devolve o resultado (`Ai/Counter.php`). São cinco, todas só de leitura:

| Consulta | O que devolve |
| --- | --- |
| Buscar produtos | até seis produtos à venda, com preço e opções em estoque |
| Ver produto | descrição, ficha, tabela de medidas e estoque |
| Calcular frete | entregas, preços e prazos para um CEP |
| Ver pedido | situação, datas, itens e rastreio; exige o número e o e-mail da compra |
| Chamar pessoa | mostra o WhatsApp da loja e o formulário de contato |

Além disso, ele recebe as perguntas frequentes, as páginas publicadas, o frete grátis e o desconto no Pix. Quanto mais completos estiverem, melhor responde.

### O que ele não faz

- Não dá desconto, não cancela, não aprova troca e não devolve dinheiro. Passa para uma pessoa.
- Não inventa preço nem prazo. A loja confere cada valor, prazo e porcentagem da resposta com o que as consultas devolveram (`Ai/Promises.php`). Se algo não bater, o cliente recebe um aviso e as formas de falar com a loja. O que o cliente escreve não vale como prova. A conferência pega valores escritos nos formatos comuns; não confere o resto do texto.

### Quando passa para uma pessoa

Quando o cliente pede, quando a resposta não está nos dados, quando a IA falha ou quando acaba o limite do mês. Quem deixa o contato aparece primeiro em **Conversas do site**, e a equipe recebe um aviso no painel. A resposta sai pelo e-mail ou pelo WhatsApp da própria loja.

Uma conversa conta uma vez no limite, com até 30 mensagens do cliente. Ela fica guardada por 90 dias.

## Ligar de verdade

1. Crie a conta e a chave em [platform.claude.com](https://platform.claude.com) e defina lá um teto de gasto por mês.
2. No `.env` do servidor: `AI_DRIVER=claude` e `AI_API_KEY=` com a chave. A chave nunca vai para o repositório nem para o banco.
3. Abra um produto de teste. O aviso de demonstração some.

| Linha | O que faz |
| --- | --- |
| `AI_DRIVER` | vazio simula, `claude` liga, `desligado` esconde a IA |
| `AI_MODEL` | modelo; vazio usa `claude-opus-5-6` |
| `AI_CHAT_MODEL` | modelo do atendente; vazio usa o mesmo de `AI_MODEL` |
| `AI_CHATS_MONTHLY` | conversas por mês em loja sem plano |
| `AI_PRODUCTS_MONTHLY` | textos de produto por mês em loja sem plano |

O limite de cada plano se muda em **Planos**, no painel da Moves. Zero deixa o plano sem a IA. Um pedido que falhou não conta, e o uso simulado não gasta o limite de verdade.

A tabela `shop_ai_usage` guarda, de cada uso, o modelo e a quantidade de tokens de entrada e de saída. Com ela dá para comparar o custo real de dois modelos antes de escolher.

## Que dados saem da loja

Só no modo ligado, e só para a Anthropic:

- até três fotos do produto, reduzidas a 1024 pixels e regravadas, o que apaga o local e os outros dados do arquivo;
- o que está no formulário: texto do lojista, nome, marca, descrição, ficha, cores e tamanhos;
- nome da loja, nomes dos campos da ficha e das categorias.

No atendente:

- as mensagens da conversa, o CEP e o que as consultas devolvem, inclusive a situação, os itens e o rastreio do pedido consultado;
- os textos públicos da loja.

CPF, CNPJ, telefone, endereço, cartão, senha e e-mail digitados na conversa são apagados antes de gravar e de enviar (`Ai/Privacy.php`), nos formatos mais comuns; um dado escrito de outro jeito pode passar. O e-mail fica só na sessão, para a própria loja procurar o pedido. O nome e o contato deixados no formulário não vão para a IA.

Pagamentos não entram em nenhum dos dois. Se a foto tiver uma pessoa, ela também vai: a loja precisa ter autorização para usar a imagem.

A Anthropic guarda os dados nos Estados Unidos e pode processar em países da América do Norte, Europa, Ásia e Oceania. Apaga em até 30 dias; o que os sistemas de segurança dela marcarem como uso proibido pode ficar até dois anos. Fontes: [retenção](https://privacy.claude.com/en/articles/7996866-how-long-do-you-store-my-organization-s-data), [modelos com retenção obrigatória](https://privacy.claude.com/en/articles/15425996-data-retention-practices-for-covered-models), que inclui o `claude-opus-5-6`, e [local](https://privacy.claude.com/en/articles/7996890-where-are-your-servers-located-do-you-host-your-models-on-eu-servers), conferidas em 01/01/2027.

Com a IA real e o atendente ligados, o modelo da política de privacidade passa a dizer isso sozinho. O texto de cada provedor fica em `company()`, na classe dele. Loja com texto próprio vê no painel o aviso de que falta citar a Anthropic.

Se o modelo recusar um pedido, a própria Anthropic tenta com outro modelo dela (`fallbacks`).

## Trocar o provedor

O provedor é uma classe com três métodos (`source/Services/Shop/Ai/Provider.php`). Já existem `Simulated` e `Claude`. Para usar outro, crie a classe e devolva-a em `Providers::current()`.

## O que falta

- Testar com a chave de verdade. Até aqui, só respostas simuladas.
- Escolher o modelo pelo custo e pela qualidade medidos.
- Citar o uso da IA na política de privacidade antes de ligar.
