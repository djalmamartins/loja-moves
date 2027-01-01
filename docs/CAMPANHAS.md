# Campanhas de e-mail

Em **Marketing, Campanhas de e-mail**, a loja escreve para quem autorizou receber ofertas. O envio nasce **simulado**: a campanha faz todo o caminho, com fila e relatório, e ninguém recebe nada.

Antes de usar numa loja já instalada: `php service/commands/database-migrate.php apply` (migração 028). O processo `service/workers/shop.php` precisa estar rodando.

## Montar e enviar

1. Crie a campanha. Ela nasce em rascunho.
2. Preencha assunto, título, texto, botão, imagem, até quatro produtos e um cupom. A prévia mostra o e-mail pronto. Preços e estoque são os da hora do envio.
3. Escolha quem recebe: todos que autorizaram, quem ganhou cupom na roleta e não usou (o e-mail leva o cupom da própria pessoa), quem já comprou ou quem ainda não comprou.
4. Envie agora ou marque uma data. Dá para pausar, retomar, cancelar e duplicar. Depois de enviada, a campanha não muda mais.

O relatório mostra enviados, cliques, saídas, motivos de quem não recebeu e, com cupom, as vendas pagas. Abertura não é medida, porque vários programas de e-mail abrem a mensagem sozinhos.

## Quem recebe

- Só quem autorizou. Isso é conferido de novo na hora de cada envio, para valer a saída de quem desistiu na espera.
- No envio real, só quem também clicou no e-mail de confirmação. Os contatos que já existem recebem o pedido quando a loja clica em **Pedir confirmação**, uma vez só.
- Quem devolveu o e-mail, reclamou ou saiu não recebe.
- No máximo duas campanhas por pessoa em sete dias.
- Todo e-mail tem link de saída e o botão de sair em um clique do Gmail (RFC 8058).

## Limites e proteção

- `CAMPAIGN_MAIL_MONTHLY` é o máximo por loja em cada mês, e `CAMPAIGN_MAIL_PER_SECOND` é o ritmo.
- A fila é separada da dos e-mails de pedido e trabalha no máximo 20 segundos por volta.
- Falha passageira é repetida até três vezes. Com dez falhas ou mais, e 5% ou mais do total, a campanha para sozinha.
- Uma campanha que começou simulada nunca vira real no meio. Ela pausa, e é preciso duplicar.

## Trocar o provedor

O provedor é uma classe com dois métodos (`source/Services/Shop/Mail/Sender.php`). Já existem duas:

- `Simulated`, o padrão.
- `Smtp`, que serve para qualquer provedor com SMTP. Liga com `CAMPAIGN_MAIL_DRIVER=smtp` e os dados `CAMPAIGN_MAIL_` no `.env`.

Para usar a API de um provedor, crie outra classe e devolva-a em `Senders::current()`.

## O que falta antes do envio real

- Contratar o provedor e conferir nele o domínio do remetente, com SPF, DKIM e DMARC.
- Receber do provedor os avisos de devolução e reclamação e chamar `Contacts::block()`. Hoje só é bloqueado o endereço recusado na hora do envio.
- Limite por plano. Hoje o limite é um só para todas as lojas.
- Não deixar loja em teste grátis enviar de verdade.
- Testar a aparência no Outlook, que pode não mostrar imagens webp.
- Conferir com um advogado o texto da autorização e a página Privacidade.
