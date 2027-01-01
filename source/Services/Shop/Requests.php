<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Pedidos de quem quer ver, corrigir ou apagar os próprios dados. A loja recebe, responde no prazo e guarda a data de cada passo. */
final class Requests
{
    /** Os direitos do artigo 18 da LGPD, como aparecem para o cliente. */
    public const KINDS = [
        'acesso' => 'Saber quais dados a loja tem sobre mim',
        'correcao' => 'Corrigir um dado',
        'exclusao' => 'Apagar meus dados',
        'portabilidade' => 'Receber uma cópia para levar a outro lugar',
        'oposicao' => 'Parar um uso ou retirar uma autorização',
        'outro' => 'Outra dúvida sobre meus dados',
    ];

    public const LABELS = [
        'acesso' => 'Ver os dados', 'correcao' => 'Corrigir dados', 'exclusao' => 'Apagar dados', 'portabilidade' => 'Cópia dos dados', 'oposicao' => 'Parar um uso', 'outro' => 'Dúvida sobre dados',
    ];

    /** Prazo da declaração completa: LGPD, art. 19, II. */
    public const DAYS = 15;
    private const KEEP_YEARS = 5;

    public static function open(string $kind, string $name, string $email, string $message): object
    {
        $name = trim($name);
        $email = mb_strtolower(trim($email));
        $message = trim($message);
        if (!isset(self::KINDS[$kind])) {
            throw new ShopException('Escolha o que você precisa.');
        }
        if (mb_strlen($name) < 2) {
            throw new ShopException('Escreva seu nome.');
        }
        if (!is_email($email) || mb_strlen($email) > 190) {
            throw new ShopException('Confira o e-mail.');
        }
        if (in_array($kind, ['correcao', 'oposicao', 'outro'], true) && $message === '') {
            throw new ShopException('Conte o que você precisa no campo de detalhes.');
        }
        $protocol = 'D' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        $id = Db::insert('shop_requests', [
            'protocol' => $protocol, 'kind' => $kind, 'name' => mb_substr($name, 0, 120), 'email' => $email, 'message' => mb_substr($message, 0, 1500), 'due_at' => date('Y-m-d', strtotime('+' . self::DAYS . ' days')),
        ]);
        StoreMailer::send($email, $name, "Recebemos sua solicitação {$protocol}", [
            'title' => 'Recebemos sua solicitação', 'text' => 'Assunto: ' . self::LABELS[$kind] . ".\nProtocolo: {$protocol}.\nA loja responde por e-mail em até " . self::DAYS . ' dias e pode pedir uma confirmação de que é você mesmo. Se não foi você quem pediu, responda avisando.',
            'button' => 'Ver a política de privacidade', 'link' => url('/p/privacidade'),
        ]);
        // Sino do painel de quem administra a loja, para o pedido não depender só do e-mail.
        Db::run("INSERT INTO notifications (users_id, category, image, title, body, severity, link, view) SELECT u.id, c.id, 'images/default.svg', 'Pedido sobre dados pessoais', :b, 'warning', :l, 0
            FROM (SELECT id FROM users WHERE level>=5 ORDER BY level DESC, id LIMIT 1) u JOIN notifications_categories c ON c.uri='studio'", ['b' => self::LABELS[$kind] . ". Responda em até " . self::DAYS . ' dias.', 'l' => url('/painel/loja/dados-pessoais')]);
        $store = Policies::settings()['email'];
        if (is_email($store)) {
            StoreMailer::send($store, CONF_SITE_NAME, 'Pedido sobre dados pessoais: ' . self::LABELS[$kind], [
                'title' => self::LABELS[$kind], 'text' => "Protocolo {$protocol}.\nA lei dá até " . self::DAYS . ' dias para responder.', 'button' => 'Abrir no painel', 'link' => url('/painel/loja/dados-pessoais'),
            ]);
        }
        return Db::one('SELECT * FROM shop_requests WHERE id=:id', ['id' => $id]);
    }

    /** Fecha com a resposta, que vai por e-mail para o cliente. */
    public static function answer(int $id, string $answer, ?int $userId): object
    {
        $answer = trim($answer);
        if (mb_strlen($answer) < 5) {
            throw new ShopException('Escreva a resposta ao cliente.');
        }
        $request = Db::one('SELECT * FROM shop_requests WHERE id=:id', ['id' => $id]);
        if (!$request || Db::run('UPDATE shop_requests SET answer=:a, closed_at=NOW(), closed_by=:u WHERE id=:id AND closed_at IS NULL', ['a' => mb_substr($answer, 0, 1500), 'u' => $userId, 'id' => $id])->rowCount() !== 1) {
            throw new ShopException('Esta solicitação já foi respondida.');
        }
        StoreMailer::send($request->email, $request->name, "Resposta da solicitação {$request->protocol}", [
            'title' => 'A loja respondeu sua solicitação', 'text' => mb_substr($answer, 0, 1500), 'button' => 'Falar de novo com a loja', 'link' => url('/meus-dados'),
        ]);
        return $request;
    }

    public static function waiting(): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM shop_requests WHERE closed_at IS NULL');
    }

    public static function prune(): void
    {
        Db::run('DELETE FROM shop_requests WHERE closed_at<DATE_SUB(NOW(), INTERVAL ' . self::KEEP_YEARS . ' YEAR)');
    }
}
