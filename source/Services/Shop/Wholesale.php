<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Models\Auth;

/** Atacado: preço próprio para revendedores aprovados pela loja. */
final class Wholesale
{
    public const MODES = ['off' => 'Desligado', 'both' => 'Varejo e atacado', 'only' => 'Só atacado, com preço depois de entrar'];
    public const LABELS = ['pending' => 'Aguardando', 'approved' => 'Aprovado', 'rejected' => 'Recusado'];

    /** @var array<int,bool> */
    private static array $approved = [];
    /** Cliente da venda que a equipe está montando. Sem ele, vale quem está navegando. */
    private static ?int $buyer = null;

    /** Faz as contas de $work com o preço deste cliente, e não com o de quem está no painel. Zero é o varejo. */
    public static function for(int $userId, callable $work): mixed
    {
        [$before, self::$buyer] = [self::$buyer, $userId];
        try {
            return $work();
        } finally {
            self::$buyer = $before;
        }
    }

    public static function mode(): string
    {
        $mode = (string)Store::setting('wholesale.mode', 'off');
        return isset(self::MODES[$mode]) ? $mode : 'off';
    }

    /** Quem está navegando é um revendedor aprovado e o atacado está ligado. */
    public static function active(): bool
    {
        if (self::mode() === 'off') {
            return false;
        }
        $id = self::$buyer ?? (int)(Auth::user()->id ?? 0);
        return $id && (self::$approved[$id] ??= self::request($id)?->status === 'approved');
    }

    /** A loja vende só no atacado e esta pessoa ainda não pode ver preços nem comprar. */
    public static function hidden(): bool
    {
        return self::mode() === 'only' && !self::active();
    }

    public static function percent(): float
    {
        return min(90.0, Pricing::percent(Store::setting('wholesale.percent')));
    }

    public static function request(int $userId): ?object
    {
        return Db::one('SELECT * FROM shop_resellers WHERE user_id=:u', ['u' => $userId]);
    }

    public static function ask(object $user, string $company, string $document, string $register, string $note): void
    {
        if (self::mode() === 'off') {
            throw new ShopException('O cadastro de revendedor está fechado.');
        }
        $document = preg_replace('/\D/', '', $document);
        if (mb_strlen($company) < 3) {
            throw new ShopException('Informe o nome da empresa.');
        }
        if (strlen($document) !== 14 || !is_document($document)) {
            throw new ShopException('Informe um CNPJ válido.');
        }
        $current = self::request((int)$user->id);
        if ($current && $current->status !== 'rejected') {
            throw new ShopException($current->status === 'approved' ? 'Seu cadastro já foi aprovado.' : 'Seu pedido já está com a loja.');
        }
        Db::run(
            "INSERT INTO shop_resellers (user_id, company, document, state_register, note) VALUES (:u, :c, :d, :r, :n)
             ON DUPLICATE KEY UPDATE status='pending', company=VALUES(company), document=VALUES(document), state_register=VALUES(state_register), note=VALUES(note), decided_at=NULL",
            ['u' => $user->id, 'c' => mb_substr($company, 0, 180), 'd' => $document, 'r' => mb_substr($register, 0, 30) ?: null, 'n' => mb_substr($note, 0, 500) ?: null]
        );
        self::$approved = [];
    }

    public static function decide(int $userId, string $status): void
    {
        $request = self::request($userId);
        if (!$request || !in_array($status, ['approved', 'rejected'], true)) {
            throw new ShopException('Pedido não encontrado.');
        }
        if ($request->status === $status) {
            return;
        }
        Db::run('UPDATE shop_resellers SET status=:s, decided_at=NOW() WHERE user_id=:u', ['s' => $status, 'u' => $userId]);
        self::$approved = [];
        $user = Db::one('SELECT first_name, email FROM users WHERE id=:id', ['id' => $userId]);
        $texts = MailTexts::get($status === 'approved' ? 'reseller_yes' : 'reseller_no', ['nome' => $user->first_name, 'empresa' => $request->company]);
        StoreMailer::send($user->email, $user->first_name, $texts['subject'], [
            'title' => $texts['title'], 'text' => $texts['text'], 'button' => $status === 'approved' ? 'Ver produtos' : 'Ver meu cadastro', 'link' => url($status === 'approved' ? '/loja' : '/atacado'),
        ]);
    }
}
