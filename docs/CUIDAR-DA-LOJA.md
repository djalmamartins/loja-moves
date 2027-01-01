# Cuidar da loja

Três telas do painel: **Buscas** fica em **Análises**; **Endereços antigos** e **Textos dos e-mails**, em **Configurações**. Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 010).

## Buscas

Mostra o que os clientes digitam na busca e o que terminou sem produto, em 7, 30 ou 90 dias. Um termo sai da lista "sem resultado" na próxima busca que encontrar algo.

A loja guarda a palavra, a contagem do dia e quantos produtos apareceram, por 180 dias. Não guarda quem buscou. E-mails, números com 8 dígitos ou mais e robôs conhecidos ficam de fora.

## Endereços antigos

Para quem trouxe a loja de outra plataforma. A [importação](IMPORTAR-LOJA.md) já cadastra os endereços dos produtos que trouxer. O endereço antigo responde com redirecionamento permanente (301) para a página nova.

- **Só este endereço**: vale com ou sem o que vem depois de `?`. Se o endereço cadastrado tiver `?id=12`, só ele com esse final.
- **Ele e tudo dentro dele**: `/blog` leva também `/blog/2020/texto`, mas não `/blogueiras`. Um endereço cadastrado sozinho vence a regra geral.
- Uma lista pode ser colada, uma linha por endereço: `antigo;novo`. Se uma linha tiver erro, nada é salvo.
- A regra só vale quando a página pedida não existe. Páginas da loja nunca são trocadas.
- A tela também lista as páginas procuradas que não existem, por 90 dias, sem chaves de pedido nem o que vem depois de `?`.

## Textos dos e-mails

Assunto, título e texto de cada aviso, com prévia, e um rodapé para todos. Campos entre chaves, como `{nome}` e `{pedido}`, são trocados no envio; a tela mostra quais valem em cada e-mail. Itens, valores, rastreio e botão não mudam. Um campo apagado volta ao texto original. O e-mail de nova senha não é editável.
