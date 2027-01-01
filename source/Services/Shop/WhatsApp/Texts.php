<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

/**
 * Os textos dos avisos. A Meta aprova cada um antes do uso e só deixa trocar as partes marcadas com {{1}}, {{2}}...
 * Por isso eles são fixos: mudar uma palavra aqui cria outro modelo, com outro nome, que precisa de nova aprovação.
 */
final class Texts
{
    /** Momento => nome, quando sai, categoria na Meta, texto, exemplos, botão e endereço dele. {loja} é o nome da loja. */
    public const ALL = [
        'pix' => ['Pix pendente', 'Uma vez, se o pedido no Pix continua sem pagamento.', 'UTILITY',
            'Oi, {{1}}! Seu pedido {{2}} da {loja} está guardado, esperando o Pix de {{3}}. Ele vale até {{4}}. Se você já pagou, desconsidere este aviso.',
            ['Ana', 'P01234', 'R$ 189,90', '05/01 às 18:00'], 'Ver o Pix', '/pedido/'],
        'paid' => ['Pagamento aprovado', 'Quando o pagamento é confirmado.', 'UTILITY',
            'Oi, {{1}}! Recebemos o pagamento do pedido {{2}} da {loja}. Agora vamos separar os seus produtos.',
            ['Ana', 'P01234'], 'Ver o pedido', '/pedido/'],
        'shipped' => ['Pedido enviado', 'Quando o pedido é marcado como enviado, com o rastreio.', 'UTILITY',
            'Oi, {{1}}! Seu pedido {{2}} da {loja} foi enviado. Entrega: {{3}}. Código de rastreio: {{4}}. O andamento está na página do pedido.',
            ['Ana', 'P01234', 'Correios PAC', 'AB123456789BR'], 'Acompanhar', '/pedido/'],
        'pickup' => ['Pronto para retirar', 'No lugar do aviso de envio, quando o cliente retira na loja.', 'UTILITY',
            'Oi, {{1}}! Seu pedido {{2}} da {loja} está pronto para retirar. Os detalhes estão na página do pedido.',
            ['Ana', 'P01234'], 'Ver o pedido', '/pedido/'],
        'cart' => ['Carrinho esquecido', 'Para quem aceitou o lembrete no fechamento e não terminou a compra.', 'MARKETING',
            'Oi! Você deixou {{1}} no carrinho da {loja}. Os produtos não ficam reservados. Se ainda quiser, é só voltar de onde parou.',
            ['Camiseta Preta e mais 2 itens'], 'Voltar ao carrinho', '/carrinho/whatsapp/'],
    ];

    public const FOOTER = 'Para não receber mais, responda SAIR.';
    /** Botão do lembrete de carrinho. A Meta devolve o código quando a pessoa toca. */
    public const STOP = 'Parar lembretes';
    public const STOP_CODE = 'PARAR_LEMBRETES';

    public static function marketing(string $moment): bool
    {
        return self::ALL[$moment][2] === 'MARKETING';
    }

    /** O texto com as partes marcadas, como vai para aprovação. */
    public static function template(string $moment): string
    {
        // Chaves no nome da loja virariam uma parte variável.
        return str_replace('{loja}', str_replace(['{', '}'], '', self::clean(CONF_SITE_NAME, 60)), self::ALL[$moment][3]);
    }

    /** @param list<string> $values */
    public static function body(string $moment, array $values): string
    {
        $marks = array_map(static fn(int $n): string => '{{' . ($n + 1) . '}}', array_keys($values));
        return strtr(self::template($moment), array_combine($marks, $values));
    }

    public static function sample(string $moment): string
    {
        return self::body($moment, self::ALL[$moment][4]);
    }

    /** O nome muda junto com o texto ou o endereço da loja, para nunca usar a aprovação de outro texto. */
    public static function name(string $moment): string
    {
        return "moveshop_{$moment}_" . substr(hash('sha256', json_encode(self::components($moment), JSON_THROW_ON_ERROR)), 0, 8);
    }

    /** O modelo no formato da Meta. */
    public static function components(string $moment): array
    {
        [, , , , $samples, $button, $path] = self::ALL[$moment];
        $buttons = [['type' => 'URL', 'text' => $button, 'url' => url($path) . '{{1}}', 'example' => [url($path) . 'exemplo']]];
        if (self::marketing($moment)) {
            $buttons[] = ['type' => 'QUICK_REPLY', 'text' => self::STOP];
        }
        return [
            ['type' => 'BODY', 'text' => self::template($moment), 'example' => ['body_text' => [$samples]]],
            ['type' => 'FOOTER', 'text' => self::FOOTER],
            ['type' => 'BUTTONS', 'buttons' => $buttons],
        ];
    }

    /** A Meta recusa valor vazio, quebra de linha e espaços seguidos. */
    public static function clean(string $value, int $limit = 80): string
    {
        $value = trim((string)preg_replace('/\s+/u', ' ', $value));
        return mb_strlen($value) > $limit ? rtrim(mb_substr($value, 0, $limit - 1)) . '…' : $value;
    }
}
