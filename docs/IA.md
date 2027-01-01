# Inteligência artificial

A IA nasce **simulada**: as telas funcionam, nada sai da loja e ninguém paga nada. Ela passa a valer quando a Moves põe a chave no `.env` do servidor. É uma conta só para todas as lojas, e cada plano tem um limite por mês.

Antes de usar numa loja já instalada: `composer install` (entrou o pacote oficial da Anthropic), `php service/commands/database-migrate.php apply` (migração 100) e, na plataforma, `php service/commands/moveshop.php preparar`.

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

## Ligar de verdade

1. Crie a conta e a chave em [platform.claude.com](https://platform.claude.com) e defina lá um teto de gasto por mês.
2. No `.env` do servidor: `AI_DRIVER=claude` e `AI_API_KEY=` com a chave. A chave nunca vai para o repositório nem para o banco.
3. Abra um produto de teste. O aviso de demonstração some.

| Linha | O que faz |
| --- | --- |
| `AI_DRIVER` | vazio simula, `claude` liga, `desligado` esconde a IA |
| `AI_MODEL` | modelo; vazio usa `claude-opus-5-6` |
| `AI_PRODUCTS_MONTHLY` | textos de produto por mês em loja sem plano |

O limite de cada plano se muda em **Planos**, no painel da Moves. Zero deixa o plano sem a IA. Um pedido que falhou não conta, e o uso simulado não gasta o limite de verdade.

A tabela `shop_ai_usage` guarda, de cada uso, o modelo e a quantidade de tokens de entrada e de saída. Com ela dá para comparar o custo real de dois modelos antes de escolher.

## Que dados saem da loja

Só no modo ligado, e só para a Anthropic:

- até três fotos do produto, reduzidas a 1024 pixels e regravadas, o que apaga o local e os outros dados do arquivo;
- o que está no formulário: texto do lojista, nome, marca, descrição, ficha, cores e tamanhos;
- nome da loja, nomes dos campos da ficha e das categorias.

Dados de clientes, pedidos e pagamentos não entram. A loja não guarda o que foi enviado. O modelo padrão exige que a Anthropic retenha os dados por até 30 dias. Se a foto tiver uma pessoa, ela também vai: a loja precisa ter autorização para usar a imagem.

Se o modelo recusar um pedido, a própria Anthropic tenta com outro modelo dela (`fallbacks`).

## Trocar o provedor

O provedor é uma classe com dois métodos (`source/Services/Shop/Ai/Provider.php`). Já existem `Simulated` e `Claude`. Para usar outro, crie a classe e devolva-a em `Providers::current()`.

## O que falta

- Testar com a chave de verdade. Até aqui, só respostas simuladas.
- Escolher o modelo pelo custo e pela qualidade medidos.
- Citar o uso da IA na política de privacidade antes de ligar.
