# Visual da loja e do checkout

Depois de atualizar o código, rode `php service/commands/database-migrate.php apply` (migração 013) antes de abrir estas telas. A loja continua como está até você publicar.

## Visual da loja

Fica em **Loja virtual, Visual da loja**. A primeira tela mostra o visual que está na loja e os guardados. Em **Editar**, os campos ficam à esquerda e a página inicial aparece ao lado, no tamanho de computador ou de celular.

- **O que muda**: logo, logo para fundo escuro, símbolo, frase da marca, três cores, letra dos títulos e dos textos, títulos em maiúsculas e cantos.
- **Rascunho**: as edições são guardadas sozinhas e aparecem só na prévia.
- **Publicar na loja**: só aqui o cliente vê a mudança.
- **Descartar**: volta ao que está na loja.
- **Duplicar**: cria um visual guardado, para testar uma campanha sem mexer no atual. Cabem até 20.
- **Publicar um guardado**: ele troca de lugar com o que está na loja, que fica guardado como estava. As edições não publicadas do que saiu são descartadas, e a tela avisa antes.

A loja recusa cores que deixariam textos difíceis de ler e diz qual trocar.

## Visual do checkout

Fica em **Loja virtual, Visual do checkout** e muda a tela Finalizar compra.

| Opção | O que faz |
| --- | --- |
| Cores | Fundo, resumo, títulos e botão. Campo vazio segue o visual da loja |
| Topo da página | Igual ao resto da loja, ou só o logo, sem menu nem rodapé grande |
| Pagamento | Ordem das formas ligadas e se a primeira já vem marcada |
| Textos e campos | Texto do botão, recado abaixo dele e campo de observação |

Quais formas de pagamento aparecem continua em **Pagamentos**.

## Por dentro

A tabela `shop_looks` guarda os visuais. A loja não a lê: publicar copia o visual para `site.brand` ou `site.checkout` em `shop_settings`. Cada linha pertence a um layout (`padrao` é o atual), e `Looks::activate()` põe na loja o visual publicado de outro layout, mantendo logo e frase.
