<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

use Source\Services\Shop\Db;
use Source\Services\Shop\Http;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/**
 * API oficial do WhatsApp, na nuvem da Meta. Cada loja usa o próprio número e paga a Meta direto.
 * Os acessos ficam cifrados no banco da loja e não voltam para a tela.
 */
final class Meta implements Sender
{
    private const API = 'https://graph.facebook.com/v27.0';
    private const PROVIDER = 'whatsapp';
    private const TEMPLATES = 'whatsapp.templates';
    public const FIELDS = ['phone_id' => 'Identificação do número', 'waba_id' => 'Identificação da conta do WhatsApp', 'token' => 'Token de acesso', 'app_secret' => 'Chave secreta do aplicativo'];
    public const SITUATIONS = ['APPROVED' => 'Aprovado', 'PENDING' => 'Em análise', 'REJECTED' => 'Recusado', 'PAUSED' => 'Pausado pela Meta', 'DISABLED' => 'Desativado pela Meta'];
    /** A pessoa parou as mensagens de marketing no próprio WhatsApp. */
    public const STOPPED = 131050;
    /** Limites de ritmo e quedas passageiras, em que a Meta diz que a mensagem não saiu. */
    private const AGAIN = [2, 4, 80007, 130429, 131016, 131056];

    public function real(): bool
    {
        return true;
    }

    public static function connected(): bool
    {
        return !array_diff(array_keys(self::FIELDS), array_keys(array_filter(Secrets::get(self::PROVIDER))));
    }

    /** O que o painel mostra. Nunca inclui os acessos. @return array{connected:bool,number:string,name:string,templates:array<string,array{status:string,category:string}>} */
    public static function status(): array
    {
        $account = Secrets::get(self::PROVIDER);
        return ['connected' => self::connected(), 'number' => $account['number'] ?? '', 'name' => $account['name'] ?? '', 'templates' => self::templates()];
    }

    public static function phoneId(): string
    {
        return (string)(Secrets::get(self::PROVIDER)['phone_id'] ?? '');
    }

    /**
     * Confere o número e cadastra o endereço dos avisos de volta. Campo vazio mantém o valor salvo.
     *
     * @param array<string,string> $typed
     * @return bool falso quando o endereço dos avisos não pôde ser cadastrado
     */
    public static function connect(array $typed): bool
    {
        $account = array_filter(array_map(trim(...), array_intersect_key($typed, self::FIELDS))) + Secrets::get(self::PROVIDER);
        foreach (self::FIELDS as $field => $label) {
            if (empty($account[$field])) {
                throw new ShopException("Falta preencher: {$label}.");
            }
        }
        if (!ctype_digit($account['phone_id']) || !ctype_digit($account['waba_id'])) {
            throw new ShopException('As duas identificações têm só números. Não é o número do telefone.');
        }
        if (preg_match('/[^\x21-\x7e]/', $account['token'] . $account['app_secret'])) {
            throw new ShopException('O token e a chave secreta não têm espaços nem acentos. Confira se copiou certo.');
        }
        $number = self::ask($account, 'GET', "/{$account['phone_id']}?fields=display_phone_number,verified_name");
        // Outro número começa do zero: os textos aprovados são de outra conta.
        if ($account['waba_id'] !== (Secrets::get(self::PROVIDER)['waba_id'] ?? '')) {
            Store::set(self::TEMPLATES, null);
        }
        Store::set(Senders::REAL, '0');
        Secrets::put(self::PROVIDER, ['number' => (string)($number['display_phone_number'] ?? ''), 'name' => (string)($number['verified_name'] ?? '')] + $account);
        try {
            self::ask($account, 'POST', "/{$account['waba_id']}/subscribed_apps", ['override_callback_uri' => url('/webhooks/whatsapp'), 'verify_token' => self::verifyToken()]);
            return true;
        } catch (ShopException) {
            return false;
        }
    }

    public static function disconnect(): void
    {
        Store::set(Senders::REAL, '0');
        Store::set(self::TEMPLATES, null);
        Db::run('DELETE FROM shop_credentials WHERE provider=:p', ['p' => self::PROVIDER]);
    }

    /** Manda para aprovação os textos que a Meta ainda não tem e lê a situação de todos. */
    public static function submit(): void
    {
        $known = self::refresh();
        foreach (array_keys(Texts::ALL) as $moment) {
            if (!isset($known[Texts::name($moment)])) {
                self::ask(Secrets::get(self::PROVIDER), 'POST', '/' . Secrets::get(self::PROVIDER)['waba_id'] . '/message_templates', ['name' => Texts::name($moment), 'language' => 'pt_BR', 'category' => Texts::ALL[$moment][2], 'components' => Texts::components($moment)]);
            }
        }
        self::refresh();
    }

    /** @return array<string,array{status:string,category:string}> */
    public static function refresh(): array
    {
        $account = Secrets::get(self::PROVIDER);
        $found = [];
        foreach (self::ask($account, 'GET', "/{$account['waba_id']}/message_templates?fields=name,status,category&limit=200")['data'] ?? [] as $row) {
            $found[(string)($row['name'] ?? '')] = ['status' => (string)($row['status'] ?? ''), 'category' => (string)($row['category'] ?? '')];
        }
        Store::set(self::TEMPLATES, json_encode($found, JSON_THROW_ON_ERROR));
        return $found;
    }

    /** @return array<string,array{status:string,category:string}> */
    private static function templates(): array
    {
        return json_decode((string)Store::setting(self::TEMPLATES), true) ?: [];
    }

    public static function approved(string $moment): bool
    {
        return (self::templates()[Texts::name($moment)]['status'] ?? '') === 'APPROVED';
    }

    public function send(string $phone, string $moment, array $values, string $link): ?string
    {
        $text = static fn(string $value): array => ['type' => 'text', 'text' => $value];
        $components = [
            ['type' => 'body', 'parameters' => array_map($text, $values)],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$text($link)]],
        ];
        if (Texts::marketing($moment)) {
            $components[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => '1', 'parameters' => [['type' => 'payload', 'payload' => Texts::STOP_CODE]]];
        }
        $account = Secrets::get(self::PROVIDER);
        $answer = self::call($account, 'POST', "/{$account['phone_id']}/messages", [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $phone, 'type' => 'template',
            'template' => ['name' => Texts::name($moment), 'language' => ['code' => 'pt_BR'], 'components' => $components],
        ]);
        if ($error = self::error($answer)) {
            throw in_array($error[0], self::AGAIN, true) ? new RetryException(self::explain($error[0])) : new \RuntimeException(self::explain($error[0]));
        }
        return isset($answer->json['messages'][0]['id']) ? (string)$answer->json['messages'][0]['id'] : throw new \RuntimeException('A Meta não confirmou o envio');
    }

    /** O que aconteceu, para quem cuida da loja. */
    public static function explain(int $code): string
    {
        return match ($code) {
            self::STOPPED => 'O cliente parou as ofertas no WhatsApp',
            131026 => 'Este número não recebe mensagens no WhatsApp',
            131049 => 'O WhatsApp segurou o lembrete para o cliente não receber ofertas demais',
            131042 => 'Falta a forma de pagamento na conta da Meta',
            10, 190 => 'O acesso à Meta acabou. Conecte de novo',
            132001, 132015, 132016 => 'A Meta não aceita mais este texto. Confira a situação dele',
            131048 => 'A Meta limitou o número da loja por reclamações',
            2, 4, 80007, 130429, 131016, 131056 => 'O WhatsApp pediu para esperar',
            default => "A Meta recusou (código {$code})",
        };
    }

    public static function verifyToken(): string
    {
        return substr(hash_hmac('sha256', 'whatsapp-webhook', (string)getenv('APP_KEY')), 0, 40);
    }

    public static function validSignature(string $raw, string $header): bool
    {
        $secret = (string)(Secrets::get(self::PROVIDER)['app_secret'] ?? '');
        return $secret !== '' && hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $header);
    }

    private static function call(array $account, string $method, string $path, ?array $body = null): object
    {
        $proof = (str_contains($path, '?') ? '&' : '?') . 'appsecret_proof=' . hash_hmac('sha256', $account['token'], $account['app_secret']);
        return Http::send($method, self::API . $path . $proof, ['Authorization' => "Bearer {$account['token']}"], $body);
    }

    /** @return ?array{0:int,1:string} */
    private static function error(object $answer): ?array
    {
        return $answer->status >= 400 || isset($answer->json['error']) ? [(int)($answer->json['error']['code'] ?? 0), (string)($answer->json['error']['error_user_msg'] ?? $answer->json['error']['message'] ?? 'sem detalhe')] : null;
    }

    /** Para as telas: qualquer problema vira uma mensagem. */
    private static function ask(array $account, string $method, string $path, ?array $body = null): array
    {
        try {
            $answer = self::call($account, $method, $path, $body);
        } catch (\RuntimeException) {
            throw new ShopException('A Meta não respondeu. Tente de novo em alguns minutos.');
        }
        if ($error = self::error($answer)) {
            throw new ShopException("A Meta recusou (código {$error[0]}): " . mb_substr($error[1], 0, 200));
        }
        return $answer->json;
    }
}
