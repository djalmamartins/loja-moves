<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Assunto, título e texto dos e-mails da loja. O painel guarda só o que foi mudado; o resto usa o padrão daqui. */
final class MailTexts
{
    /** tipo => nome no painel, assunto, título, texto e campos que podem ser usados */
    public const TYPES = [
        'created' => ['Pedido recebido', 'Recebemos o pedido {pedido}', 'Recebemos seu pedido', 'Olá, {nome}. Assim que o pagamento for confirmado, começamos a separar. Se ainda não pagou, use o botão abaixo até {prazo}.', ['nome', 'pedido', 'prazo', 'loja']],
        'paid' => ['Pagamento confirmado', 'Pagamento confirmado: pedido {pedido}', 'Pagamento confirmado', 'Olá, {nome}. Já estamos separando suas peças. O próximo aviso traz o envio.', ['nome', 'pedido', 'loja']],
        'shipped' => ['Pedido enviado', 'Seu pedido {pedido} foi enviado', 'Seu pedido foi enviado', 'Olá, {nome}. A entrega já está com a transportadora.', ['nome', 'pedido', 'loja']],
        'pickup' => ['Pronto para retirar', 'Seu pedido {pedido} está pronto para retirar', 'Pronto para retirar', 'Olá, {nome}. Leve um documento com foto e o número do pedido.', ['nome', 'pedido', 'loja']],
        'cancelled' => ['Pedido cancelado', 'Pedido {pedido} cancelado', 'Pedido cancelado', 'Olá, {nome}. Nada foi cobrado. Se ainda quiser as peças, é só fazer um novo pedido.', ['nome', 'pedido', 'loja']],
        'refunded' => ['Reembolso', 'Reembolso do pedido {pedido}', 'Reembolso registrado', 'Olá, {nome}. O prazo para o valor aparecer depende do meio de pagamento usado.', ['nome', 'pedido', 'loja']],
        'return_requested' => ['Troca pedida', 'Recebemos o pedido de troca ou devolução {devolucao}', 'Recebemos seu pedido', 'Olá, {nome}. Recebemos seu pedido de troca ou devolução do pedido {pedido}. A loja vai responder por e-mail com o próximo passo.', ['nome', 'pedido', 'devolucao', 'loja']],
        'return_approved' => ['Troca aprovada', 'Troca ou devolução {devolucao} aprovada', 'Aprovada: veja como enviar', 'Olá, {nome}. Está aprovado. Embale a peça, coloque um papel com o número {devolucao} dentro do pacote e envie assim:', ['nome', 'pedido', 'devolucao', 'loja']],
        'return_posted' => ['Peça a caminho da loja', 'A peça da {devolucao} está a caminho', 'A peça está a caminho da loja', 'Olá, {nome}. Anotamos o envio. Avisamos quando a peça chegar.', ['nome', 'pedido', 'devolucao', 'loja']],
        'return_received' => ['Peça chegou na loja', 'A peça da {devolucao} chegou', 'A peça chegou na loja', 'Olá, {nome}. A peça chegou. Vamos conferir e concluir.', ['nome', 'pedido', 'devolucao', 'loja']],
        'return_done' => ['Troca concluída', 'Troca ou devolução {devolucao} concluída', 'Concluída', 'Olá, {nome}. Terminamos a sua troca ou devolução do pedido {pedido}.', ['nome', 'pedido', 'devolucao', 'loja']],
        'return_refused' => ['Troca recusada', 'Sobre a troca ou devolução {devolucao}', 'Não conseguimos aceitar', 'Olá, {nome}. Não conseguimos aceitar este pedido. Se quiser conversar, responda este e-mail.', ['nome', 'pedido', 'devolucao', 'loja']],
        'voucher_created' => ['Vale-presente pedido', 'Recebemos o pedido {pedido}', 'Recebemos seu pedido', 'Olá, {nome}. O vale-presente fica pronto assim que o pagamento for confirmado. Se ainda não pagou, use o botão abaixo até {prazo}.', ['nome', 'pedido', 'prazo', 'loja']],
        'voucher_paid' => ['Vale-presente pago', 'O vale-presente para {para} foi enviado', 'Presente enviado', 'Olá, {nome}. O pagamento foi confirmado, e mandamos o vale-presente de {valor} para o e-mail de {para}.', ['nome', 'para', 'valor', 'pedido', 'loja']],
        'voucher' => ['Vale-presente recebido', 'Um presente de {de} para {para}', 'Um presente de {de}', 'Olá, {nome}. Este vale-presente da {loja} é de {de} para {para}.', ['nome', 'de', 'para', 'valor', 'loja']],
        'voucher_cancelled' => ['Vale-presente cancelado', 'Pedido {pedido} cancelado', 'Pedido cancelado', 'Olá, {nome}. Nada foi cobrado. Se ainda quiser dar o vale-presente, é só fazer um novo pedido.', ['nome', 'pedido', 'loja']],
        'reminder' => ['Lembrete de carrinho', 'Seu carrinho está guardado', 'Seu carrinho está guardado', 'Você começou uma compra e não terminou. Os itens continuam aqui, mas o estoque não fica reservado.', ['loja']],
        'alert' => ['Produto voltou', '{produto} voltou', 'Chegou de novo', 'Você pediu para avisarmos quando este produto voltasse. Não reservamos a peça: ela fica com quem comprar primeiro.', ['produto', 'loja']],
        'review' => ['Pedido de avaliação', 'O que você achou da sua compra?', 'O que você achou?', 'Sua opinião ajuda quem está escolhendo agora. Leva um minuto.', ['nome', 'pedido', 'loja']],
        'reseller_yes' => ['Revendedor aprovado', 'Seu cadastro de revendedor foi aprovado', 'Cadastro aprovado', 'Olá, {nome}. Entre na sua conta para ver os preços de atacado.', ['nome', 'empresa', 'loja']],
        'reseller_no' => ['Revendedor recusado', 'Sobre o seu cadastro de revendedor', 'Não aprovamos o cadastro agora', 'Olá, {nome}. Fale com a gente se quiser corrigir os dados ou tirar dúvidas.', ['nome', 'empresa', 'loja']],
    ];
    public const LIMITS = ['subject' => 150, 'title' => 120, 'text' => 1500];

    /** @return array{subject:string,title:string,text:string} textos como estão no painel, com os campos entre chaves */
    public static function raw(string $type): array
    {
        [, $subject, $title, $text] = self::TYPES[$type];
        $saved = json_decode((string)Store::setting("mail.{$type}"), true) ?: [];
        return array_replace(['subject' => $subject, 'title' => $title, 'text' => $text], array_filter($saved, static fn(mixed $v): bool => is_string($v) && $v !== ''));
    }

    /** @param array<string,string> $values campo => valor. @return array{subject:string,title:string,text:string} */
    public static function get(string $type, array $values = []): array
    {
        $values += ['loja' => CONF_SITE_NAME];
        $swap = array_combine(array_map(static fn(string $key): string => "{{$key}}", array_keys($values)), array_values($values));
        $texts = array_map(static fn(string $text): string => strtr($text, $swap), self::raw($type));
        // Um nome de produto com quebra de linha não pode criar outro cabeçalho no e-mail.
        $texts['subject'] = trim(preg_replace('/\s+/u', ' ', $texts['subject']));
        return $texts;
    }

    public static function edited(string $type): bool
    {
        return (string)Store::setting("mail.{$type}") !== '';
    }

    /** @param array<string,string> $texts campo vazio volta ao padrão */
    public static function save(string $type, array $texts): void
    {
        [$label, $subject, $title, $text, $fields] = self::TYPES[$type] ?? throw new ShopException('E-mail desconhecido.');
        $default = ['subject' => $subject, 'title' => $title, 'text' => $text];
        $changed = [];
        foreach (self::LIMITS as $part => $limit) {
            $value = trim(str_replace("\r\n", "\n", $texts[$part] ?? ''));
            if (mb_strlen($value) > $limit) {
                throw new ShopException("{$label}: o texto passou de {$limit} letras.");
            }
            preg_match_all('/\{([^{}\s]*)\}/u', $value, $used);
            if ($unknown = array_diff($used[1], $fields)) {
                throw new ShopException("{$label}: o campo {" . reset($unknown) . '} não existe neste e-mail.');
            }
            if ($value !== '' && $value !== $default[$part]) {
                $changed[$part] = $value;
            }
        }
        Store::set("mail.{$type}", $changed ? json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : '');
    }

    public static function saveFooter(string $text): void
    {
        if (mb_strlen(trim($text)) > 600) {
            throw new ShopException('O rodapé passou de 600 letras.');
        }
        Store::set('mail.footer', trim(str_replace("\r\n", "\n", $text)));
    }

    public static function footer(): string
    {
        return trim((string)Store::setting('mail.footer'));
    }
}
