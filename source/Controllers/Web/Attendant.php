<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Core\Session;
use Source\Services\Shop\Ai\Attendant as Chat;
use Source\Services\Shop\Ai\Privacy;
use Source\Services\Shop\Ai\Providers;
use Source\Services\Shop\ShopException;

/** A conversa com o atendente, na janela do canto da loja. */
class Attendant extends Base
{
    private const CHAT = 'ai_chat';
    private const EMAIL = 'ai_chat_email';

    /** A conversa de agora, para quem mudou de página continuar de onde parou. */
    public function open(): void
    {
        if (!Chat::visible()) {
            $this->json(['message' => 'O atendente está desligado.'], 404);
            return;
        }
        $session = new Session();
        $session->csrf();
        $chat = Chat::find($_SESSION[self::CHAT] ?? null);
        $this->json([
            'csrf' => $session->csrf_token, 'messages' => $chat ? Chat::messages((int)$chat->id) : [], 'person' => (bool)($chat->reason ?? false), 'waiting' => ($chat->status ?? '') === 'waiting',
            'whatsapp' => Chat::whatsapp(), 'real' => Providers::current()->real(),
        ]);
    }

    public function message(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $chat = $this->chat();
            $typed = mb_substr(trim(strip_tags($this->typed($data, 'message'))), 0, Chat::LENGTH);
            if ($email = Privacy::email($typed)) {
                $_SESSION[self::EMAIL] = $email;
            }
            $email = $_SESSION[self::EMAIL] ?? null;
            // A resposta pode demorar, e a sessão aberta travaria as outras páginas da loja.
            session_write_close();
            set_time_limit(180);
            return Chat::reply($chat, Privacy::mask($typed), $email);
        });
    }

    public function person(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            Chat::askPerson($this->chat(), $this->typed($data, 'name'), $this->typed($data, 'contact'));
            return ['success' => 'Anotado. Uma pessoa da loja fala com você pelo contato que deixou.'];
        });
    }

    private function chat(): object
    {
        if (!Chat::visible()) {
            throw new ShopException('O atendente está desligado.');
        }
        $chat = Chat::find($_SESSION[self::CHAT] ?? null);
        if (!$chat) {
            $chat = Chat::start();
            unset($_SESSION[self::EMAIL]);
            $_SESSION[self::CHAT] = $chat->token;
        }
        return $chat;
    }

    private function typed(?array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }
}
