# Separação, saída e etiquetas

Tudo aqui funciona sem ERP e sem contratar nada.

## Quando o estoque baixa

Fazer o pedido **reserva** a peça e o **pagamento confirmado** dá baixa. Conferir e registrar a saída não baixam de novo. Só a **saída avulsa** mexe no estoque.

## Separação e saída

Em **Vendas > Separação e saída**. Pede a permissão de pedidos.

1. **Para separar** mostra os pedidos pagos, do pagamento mais antigo para o mais novo. Marque um ou vários e imprima a **lista de separação**: primeiro o total de cada peça a buscar, depois pedido por pedido, com recado do cliente e as peças de cada conjunto.
2. **Conferir** abre o pedido. Leia as peças com um leitor de código de barras, uma de cada vez, ou conte à mão. A tela recusa peça que não é do pedido e peça a mais. Servem o código do fabricante, o SKU e o número interno da etiqueta. A primeira peça conferida passa o pedido para "Em separação".
3. Informe os **volumes** e use **Registrar saída**. Ficam gravados o dia, a hora e a pessoa. O pedido passa para enviado e o cliente recebe o e-mail com o rastreio, se houver. Em pedido de retirada, o aviso é de pronto para retirar.

Também dá para registrar a saída de vários pedidos de uma vez. Sair sem conferir é permitido e fica marcado como "sem conferência". Quando a transportadora avisa da postagem antes, a saída é registrada sozinha, sem responsável.

O **romaneio** sai em uma folha por forma de entrega, com volumes, peso do cadastro e espaço para a assinatura de quem retirou.

Na busca, ler o código de barras da lista de separação ou da etiqueta de endereço abre o pedido.

## Etiqueta de envio

- **Etiquetas compradas**: abre num só link as etiquetas já pagas no Melhor Envio dos pedidos marcados. A compra continua sendo feita em cada pedido. Se algum pedido marcado não tiver etiqueta comprada, a tela diz qual e nada é impresso. É preciso estar conectado no Melhor Envio naquele navegador.
- **Etiqueta de endereço**: remetente, destinatário e código do pedido, uma por volume, em folha A4 (4 por folha) ou térmica de 100 × 150 mm. **Não é frete pago nem etiqueta de transportadora.** Não traz CPF, telefone nem e-mail. O remetente vem de Configurações, Dados da loja.

## Etiqueta de produto

Em **Produtos > Etiquetas de produto**, ou pelo botão na página do produto. Pede a permissão de catálogo.

| Folha A4 | Rolo térmico |
| --- | --- |
| Pimaco A4251, 65 de 38,1 × 21,2 mm | 3 colunas de 33 × 22 mm (rolo de 105 mm) |
| Pimaco A4256, 33 de 63,5 × 25,4 mm | 40 × 25 mm |
| Pimaco A4260, 21 de 63,5 × 38,1 mm | 50 × 30 mm |
| Pimaco A4263, 14 de 99 × 38,1 mm | 60 × 40 mm |

O código de barras impresso é, nesta ordem:

1. O **código do fabricante** (GTIN/EAN) do cadastro, se o dígito verificador estiver certo.
2. O **SKU**, se couber na etiqueta com barras que um leitor comum lê.
3. Um **número interno** de 8 algarismos começado em 2, faixa reservada para uso dentro da empresa. Ele serve só nesta loja.

A loja nunca inventa um GTIN. O preço é o de venda do cadastro; ofertas com data e desconto no Pix não entram.

### Para sair no lugar

Imprima o PDF em **tamanho real** ou 100%, sem "ajustar à página". Antes de gastar etiqueta, ligue **Desenhar o contorno**, imprima em papel comum e compare contra a luz com a folha de etiquetas. A diferença se corrige em milímetros, e o navegador lembra o ajuste.

## Saída avulsa

Em **Produtos > Saída avulsa**: perda ou avaria, troca, uso da loja, brinde ou outro motivo. Pede a permissão de catálogo. Peças reservadas em pedidos não podem sair. **Desfazer** devolve as peças uma vez e mantém o registro.

Numa troca, registre a peça nova que foi para o cliente. A que voltou entra pelo estoque do produto.

## O que não faz

Nota fiscal, declaração de conteúdo, compra de etiqueta de vários pedidos num clique e leitura pela câmera do celular.
