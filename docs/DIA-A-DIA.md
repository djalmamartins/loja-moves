# Dia a dia da loja

Três telas do painel para quem cuida da loja. Nada aqui muda a loja sozinho.

## Alterar vários produtos

Em **Produtos > Alterar vários**. Pede a permissão de catálogo.

- **Por regra**: escolha os produtos (nome, categoria, marca, situação, faixa de preço) e o que muda: preço, promoção, estoque, situação ou categoria. A tela mostra o antes e o depois e deixa pular itens. Se algum produto mudar entre a conferência e o "Aplicar", nada é gravado e a tela pede para conferir de novo.
- **Direto na lista**: preço, preço antigo, custo e estoque editados na própria tabela, 20 por página. Só os campos alterados são gravados.

Regras que valem saber:

- A promoção parte do preço cheio. Aplicar 20% e depois 30% dá 30%, não 44%.
- O arredondamento vai para o final mais próximo, para cima ou para baixo.
- Preço calculado a partir do custo ignora variações sem custo.
- **Desfazer** volta só o que não foi mudado depois. O estoque volta pela diferença, então as vendas do intervalo continuam descontadas.
- O preço dos anúncios do Mercado Livre é definido em cada anúncio e não muda por aqui. Estoque e situação são enviados normalmente.
- O limite é de 3.000 variações por vez.

## Relatórios

Em **Relatórios**. Pede a permissão de pedidos. As vendas contam na data do **pagamento** e incluem frete, com descontos já aplicados. Cancelados e reembolsados ficam de fora. O valor na tabela de produtos é o dos itens, antes de descontos e frete. A comparação usa o mesmo número de dias logo antes. A previsão aparece só em "Este mês", a partir do quarto dia e com alguma venda antes de hoje: soma o que já vendeu ao ritmo até ontem nos dias que faltam. O período máximo é de dois anos.

## Pedidos

Filtros por texto, situação, data, produto, canal, pagamento, entrega, cupom, estado e cidade. As planilhas (uma linha por pedido ou uma por item) seguem o filtro da tela e trazem dados pessoais dos clientes. Cada exportação fica registrada na auditoria.

## O que não faz

Criar pedido à mão, exportar produtos por planilha e filtrar por nota fiscal. Para importar, veja [Trazer de outra loja](IMPORTAR-LOJA.md).
