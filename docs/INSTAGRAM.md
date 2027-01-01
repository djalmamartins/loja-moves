# Instagram na loja

A seção **Instagram e fotos** da página inicial funciona de dois jeitos:

- **Com o arroba e fotos escolhidas.** Não depende da Meta. O arroba vem de **Marketing > Redes e anúncios**, e o lojista envia até seis fotos na seção. Foto sem endereço abre o perfil.
- **Com a conta conectada.** As seis últimas publicações entram sozinhas, e cada foto abre a publicação.

Só o arroba não basta para buscar as fotos: a Meta exige que o dono de uma conta profissional autorize.

## Uma vez, para a Moveshop

1. Na Meta, ter um portfólio empresarial da Moves com a empresa verificada.
2. Em developers.facebook.com, criar o aplicativo com o uso **Manage messaging & content on Instagram**, ligado a esse portfólio.
3. Em **Use cases > Customize > API setup with Unified login**, criar a configuração:
   - acesso do tipo **System-user access token**, sem prazo para acabar;
   - só contas do Instagram, sem contas de anúncio;
   - permissão `instagram_basic`. Tire as que a tela deixar tirar: cada permissão a mais precisa passar pela revisão.
4. Em **Redirect URL**, colocar `https://PLATFORM_HOST/instagram/retorno`, com o endereço do painel da Moves. É um só para todas as lojas. Numa instalação de uma loja só, é `https://endereco-da-loja/painel/loja/instagram/retorno`.
5. No `.env` do servidor, preencher `INSTAGRAM_APP_ID`, `INSTAGRAM_APP_SECRET` (os do aplicativo da Meta, em App settings > Basic) e `INSTAGRAM_CONFIG_ID`.
6. Conectar uma conta de teste, pedir a revisão (**App Review**) e, aprovada, pôr o aplicativo em **Live**. Antes disso, só conectam pessoas com função no aplicativo. A revisão pede ícone, endereço da página de privacidade e um vídeo mostrando o uso.

## Cada loja

1. No aplicativo do Instagram, mudar a conta para profissional, comercial ou de criador.
2. No painel, **Marketing > Redes e anúncios > Conectar Instagram**, entrar e marcar a conta.

## Testar sem https

A Meta só devolve a pessoa para um endereço com https, então o botão não completa a conexão numa máquina com `.lab`. Para testar, gere um acesso em **Generate access tokens**, no painel da Meta, e rode:

```bash
LOJA=minha-loja php service/commands/instagram.php
```

## Como funciona

- O trabalho em segundo plano (`plataforma.php` ou `shop.php`) busca as publicações a cada três horas. **Atualizar agora** faz na hora.
- As fotos são copiadas para a loja, com até 800 pixels, e aparecem em 400 x 400 só quando o cliente chega perto delas. A página não chama a Meta e não carrega código dela. O pixel da Meta, em Medição, é outra coisa e continua separado.
- O acesso fica cifrado no banco de cada loja, com a chave dela, e não volta para a tela.
- **Falha passageira:** as fotos ficam e a loja tenta de novo em uma hora. Depois de sete dias sem conseguir, valem as fotos escolhidas.
- **Acesso encerrado:** as cópias são apagadas, valem as fotos escolhidas e o painel pede para conectar de novo.
- **Desconectar** apaga o acesso e as cópias. O lojista também pode tirar o aplicativo no portfólio dele.
- Publicação apagada no Instagram sai da loja na atualização seguinte.

Tudo foi testado com respostas simuladas. Nenhuma conta real foi conectada.

Documentação oficial, conferida em 31/12/2026: [Unified Login](https://developers.facebook.com/documentation/instagram-platform/instagram-api-with-unified-login/get-started), [publicações](https://developers.facebook.com/documentation/instagram-platform/reference/instagram-media), [acessos](https://developers.facebook.com/documentation/facebook-login/facebook-login-for-business).
