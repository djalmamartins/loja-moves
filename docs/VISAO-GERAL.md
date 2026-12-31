# Visão geral do Início

A tela **Início** mostra vendas pagas, pedidos pagos, visitas e conversão de 7, 30 ou 90 dias, ou do mês, contra o mesmo número de dias logo antes. Não há migração. Os números da imagem são de exemplo.

![Início do painel](imagens/cms-inicio.jpg)

| Número | O que conta |
| --- | --- |
| Vendas e pedidos pagos | Pela data do pagamento, sem cancelados e reembolsados. São os mesmos dos Relatórios |
| Visitas | Da abertura da loja até a pessoa fechar o navegador |
| Conversão | Pedidos pagos na loja a cada 100 visitas. Vendas por marketplace ficam fora |

## Desde quando os números valem

Robôs conhecidos e quem está conectado com acesso ao painel não contam como visita, e abrir o painel também não. Antes desta versão, contavam: a tela avisa enquanto somar dias dessa época.

Em **Entenda ou mude a data**, escolha o dia em que a loja abriu. Os quatro números e os gráficos passam a somar só a partir dele. Nada é apagado: com o campo vazio, tudo volta. A data fica em `overview.since` e os Relatórios não mudam.

A comparação só aparece quando a contagem cobre todos os dias do período anterior.
