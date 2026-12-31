<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Platform\Central;
use Source\Platform\Env;
use Source\Support\AppLogger;
use Source\Support\Thumb;

/**
 * Últimas publicações do Instagram da loja, pela API oficial com Unified Login.
 *
 * O aplicativo na Meta é um só, da Moves (INSTAGRAM_ no .env). O acesso de cada lojista fica cifrado no banco da loja dele.
 * As fotos são copiadas para a loja: a página do cliente não chama a Meta e nenhum código dela roda ali.
 */
final class Instagram
{
    /** Quantas fotos a seção mostra. Pedimos mais porque algumas publicações vêm sem imagem. */
    public const SHOWN = 6;
    private const ASKED = 12;
    private const API = 'https://graph.facebook.com/v27.0';
    private const LOGIN = 'https://www.facebook.com/dialog/oauth';
    private const PROVIDER = 'instagram';
    private const FEED = 'instagram.feed';
    private const EVERY = 3 * 3600;
    private const RETRY = 3600;
    /** Sem conseguir atualizar por este tempo, a seção volta para as fotos escolhidas. */
    private const STALE = 7 * 86400;
    private const RENEW = 20 * 86400;
    private const MAX_BYTES = 12582912;
    private const MAX_PIXELS = 40000000;
    /** Código da exceção quando o acesso acabou de vez e só conectar de novo resolve. */
    private const LOST = 401;

    /** Nome do perfil a partir de "@loja", "loja" ou do endereço completo; null quando não é um perfil. */
    public static function handle(string $value): ?string
    {
        $value = preg_replace('~^(?:https?://)?(?:www\.|m\.)?instagram\.com/~i', '', trim($value));
        $value = ltrim((string)strtok($value, '/?#'), '@');
        return preg_match('/^[a-z0-9._]{1,30}$/i', $value) ? $value : null;
    }

    public static function profileUrl(string $handle): string
    {
        return 'https://www.instagram.com/' . rawurlencode($handle) . '/';
    }

    /** A Moves já ligou o aplicativo da Meta nesta instalação? */
    public static function configured(): bool
    {
        foreach (['ID', 'SECRET', 'CONFIG'] as $key) {
            if (self::app($key) === '') {
                return false;
            }
        }
        return !Central::enabled() || Central::consoleHost() !== '';
    }

    public static function connected(): bool
    {
        return !empty(Secrets::get(self::PROVIDER)['token']);
    }

    /** O que o painel mostra. Nunca inclui o acesso. */
    public static function status(): array
    {
        $account = Secrets::get(self::PROVIDER);
        $feed = self::stored();
        return [
            'configured' => self::configured(), 'connected' => !empty($account['token']), 'username' => $account['username'] ?? '', 'account' => $account['account_id'] ?? '', 'accounts' => $account['accounts'] ?? [],
            'posts' => $feed['posts'], 'synced_at' => $feed['synced_at'], 'error' => $feed['error'], 'showing' => self::feed() !== null,
        ];
    }

    /** Publicações prontas para a página, ou null quando ela deve usar as fotos escolhidas no painel. @return ?array{username:string,posts:list<array>} */
    public static function feed(): ?array
    {
        $feed = self::stored();
        return $feed['posts'] && $feed['username'] !== '' && $feed['synced_at'] > time() - self::STALE ? ['username' => $feed['username'], 'posts' => array_slice($feed['posts'], 0, self::SHOWN)] : null;
    }

    /** A Meta aceita um endereço de retorno só. Com várias lojas, é o do painel da Moves, que devolve a pessoa para a loja dela. */
    public static function redirectUri(): string
    {
        return Central::enabled() ? Env::get('PLATFORM_SCHEME', 'https') . '://' . Central::consoleHost() . '/instagram/retorno' : url('/painel/loja/instagram/retorno');
    }

    /** O nome da loja vai junto para o retorno saber para onde voltar; quem confere o pedido é a parte sorteada, guardada na sessão. */
    public static function newState(): string
    {
        return CONF_TENANT . '.' . bin2hex(random_bytes(16));
    }

    public static function authorizationUrl(string $state): string
    {
        if (!self::configured()) {
            throw new ShopException('A conexão com o Instagram ainda não foi ligada pela Moves.');
        }
        return self::LOGIN . '?' . http_build_query([
            'client_id' => self::app('ID'), 'config_id' => self::app('CONFIG'), 'redirect_uri' => self::redirectUri(), 'response_type' => 'code', 'prompt' => 'login', 'state' => $state,
        ]);
    }

    public static function connect(string $code): void
    {
        $answer = self::call('GET', '/oauth/access_token', ['client_id' => self::app('ID'), 'client_secret' => self::app('SECRET'), 'redirect_uri' => self::redirectUri(), 'code' => $code]);
        if (empty($answer['access_token'])) {
            throw new ShopException('O Instagram não devolveu o acesso. Tente conectar de novo.');
        }
        self::adopt((string)$answer['access_token'], (int)($answer['expires_in'] ?? 0));
    }

    /** Guarda um acesso e busca as fotos. Também serve para o acesso de teste gerado no painel da Meta. */
    public static function adopt(string $token, int $expiresIn = 0): void
    {
        $accounts = [];
        foreach (self::call('GET', '/me/assigned_instagram_accounts', ['fields' => 'id,username', 'limit' => 50], $token)['data'] ?? [] as $row) {
            if (ctype_digit((string)($row['id'] ?? '')) && self::handle((string)($row['username'] ?? ''))) {
                $accounts[(string)$row['id']] = (string)$row['username'];
            }
        }
        if (!$accounts) {
            throw new ShopException('Nenhuma conta profissional do Instagram foi liberada. No aplicativo do Instagram, mude a conta para comercial ou de criador e conecte de novo, marcando a conta na lista.');
        }
        try {
            $business = (string)(self::call('GET', '/me', ['fields' => 'client_business_id'], $token)['client_business_id'] ?? '');
        } catch (\RuntimeException) {
            // Só faz falta para renovar um acesso com prazo.
            $business = '';
        }
        $before = Secrets::get(self::PROVIDER)['account_id'] ?? '';
        $id = isset($accounts[$before]) ? (string)$before : (string)array_key_first($accounts);
        Secrets::put(self::PROVIDER, ['token' => $token, 'expires_at' => $expiresIn > 0 ? time() + $expiresIn : 0, 'business_id' => $business, 'account_id' => $id, 'username' => $accounts[$id], 'accounts' => $accounts]);
        if ($id !== (string)$before) {
            self::forget();
        }
        self::sync();
    }

    /** Troca a conta mostrada, quando a pessoa liberou mais de uma. */
    public static function choose(string $id): void
    {
        Secrets::exchange(self::PROVIDER, static function (array $current) use ($id): array {
            if (empty($current['token']) || !isset($current['accounts'][$id])) {
                throw new ShopException('Essa conta não está mais liberada. Conecte de novo.');
            }
            return ['account_id' => $id, 'username' => $current['accounts'][$id]] + $current;
        });
        self::forget();
        self::sync();
    }

    /** Apaga o acesso e as cópias das fotos. A seção volta para as fotos escolhidas. */
    public static function disconnect(): void
    {
        Db::run('DELETE FROM shop_credentials WHERE provider=:p', ['p' => self::PROVIDER]);
        self::forget();
    }

    /** Chamado de minuto em minuto pelo trabalho em segundo plano; só faz algo quando chega a hora. */
    public static function refresh(): void
    {
        if (self::stored()['next_at'] <= time() && self::connected()) {
            self::sync();
        }
    }

    /** Busca as publicações agora. Uma falha fica anotada para o painel e nunca derruba quem chamou. */
    public static function sync(): bool
    {
        try {
            $account = self::renewed(Secrets::get(self::PROVIDER));
            if (empty($account['token'])) {
                return false;
            }
            $answer = self::call('GET', '/' . $account['account_id'], ['fields' => 'username,media.limit(' . self::ASKED . '){id,caption,media_type,media_url,thumbnail_url,permalink}'], $account['token']);
            $posts = [];
            foreach ($answer['media']['data'] ?? [] as $row) {
                if (count($posts) < self::SHOWN && ($post = self::post($row))) {
                    $posts[] = $post;
                }
            }
            $username = self::handle((string)($answer['username'] ?? '')) ?? $account['username'];
            // Quem desconectou ou trocou de conta durante a busca não pode ver as fotos antigas voltarem.
            $current = false;
            Secrets::exchange(self::PROVIDER, static function (array $now) use ($account, $username, $posts, &$current): array {
                if ($current = ($now['token'] ?? '') === $account['token'] && $now['account_id'] === $account['account_id']) {
                    $now['username'] = $username;
                    self::store(['username' => $username, 'posts' => $posts, 'synced_at' => time(), 'next_at' => time() + self::EVERY + random_int(0, 900), 'error' => '']);
                }
                return $now;
            });
            self::sweep();
            return $current;
        } catch (\Throwable $exception) {
            if ($exception->getCode() === self::LOST) {
                Secrets::exchange(self::PROVIDER, static fn(array $now): array => ($now['token'] ?? '') === ($account['token'] ?? '') ? ['token' => ''] + $now : $now);
                if (!self::connected()) {
                    self::forget('O Instagram encerrou o acesso desta loja. Conecte de novo para voltar a atualizar.');
                }
            } else {
                self::store(['next_at' => time() + self::RETRY, 'error' => 'A última atualização não deu certo. A loja tenta de novo sozinha.'] + self::stored());
            }
            AppLogger::log('warning', 'Instagram: ' . $exception->getMessage(), ['event_type' => 'instagram_sync_failed'], 'shop');
            return false;
        }
    }

    /** Copia a imagem de uma publicação. Sem imagem utilizável, ela fica de fora. */
    private static function post(array $row): ?array
    {
        $id = (string)($row['id'] ?? '');
        $link = (string)($row['permalink'] ?? '');
        $source = (string)(($row['media_type'] ?? '') === 'VIDEO' ? $row['thumbnail_url'] ?? '' : $row['media_url'] ?? '');
        if (!ctype_digit($id) || !preg_match('~^https://(?:www\.)?instagram\.com/[^\s"<>]+$~', $link)) {
            return null;
        }
        $path = CONF_UPLOAD_IMAGE_DIR . "/instagram/{$id}.jpg";
        $file = self::root() . "/{$path}";
        if (!is_file($file)) {
            if (!preg_match('~^https://(?:[a-z0-9-]+\.)+(?:cdninstagram\.com|fbcdn\.net)/~i', $source)) {
                return null;
            }
            $response = Http::send('GET', $source, ['Accept' => 'image/*'], null, 20);
            if ($response->status !== 200) {
                throw new \RuntimeException("a imagem de uma publicação respondeu {$response->status}");
            }
            if (!self::save($response->body, $file)) {
                return null;
            }
        }
        return ['image' => $path, 'link' => $link, 'text' => Site::text($row['caption'] ?? '', 120)];
    }

    /** Regrava como JPEG de até 800 pixels: o que vem de fora nunca é guardado como chegou. */
    private static function save(string $body, string $file): bool
    {
        $size = strlen($body) <= self::MAX_BYTES ? @getimagesizefromstring($body) : false;
        $picture = $size && $size[0] * $size[1] <= self::MAX_PIXELS ? @imagecreatefromstring($body) : false;
        if (!$picture) {
            return false;
        }
        if ($size[0] > 800) {
            $picture = imagescale($picture, 800);
        }
        $folder = dirname($file);
        if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new \RuntimeException('não foi possível criar a pasta das fotos');
        }
        $partial = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (!@imagejpeg($picture, $partial, 84) || !rename($partial, $file)) {
            throw new \RuntimeException('não foi possível gravar uma foto');
        }
        return true;
    }

    /** Pede outro acesso quando o atual tem prazo e ele está perto. O recomendado na Meta é o acesso sem prazo. */
    private static function renewed(array $account): array
    {
        if (empty($account['token']) || empty($account['expires_at']) || $account['expires_at'] - time() > self::RENEW || empty($account['business_id'])) {
            return $account;
        }
        try {
            return Secrets::exchange(self::PROVIDER, static function (array $current) use ($account): array {
                if (($current['token'] ?? '') !== $account['token']) {
                    return $current;
                }
                $answer = self::call('POST', "/{$current['business_id']}/system_user_access_tokens", ['set_token_expires_in_60_days' => 'true'], $current['token']);
                return empty($answer['access_token']) ? $current : ['token' => (string)$answer['access_token'], 'expires_at' => time() + (int)($answer['expires_in'] ?? 60 * 86400)] + $current;
            });
        } catch (\RuntimeException $exception) {
            // O acesso atual ainda vale: tenta de novo na próxima volta, e a busca segue.
            AppLogger::log('warning', 'Instagram: o acesso não foi renovado. ' . $exception->getMessage(), ['event_type' => 'instagram_renew_failed'], 'shop');
            return $account;
        }
    }

    private static function call(string $method, string $path, array $query, string $token = ''): array
    {
        if ($token !== '' && self::app('SECRET') !== '') {
            $query['appsecret_proof'] = hash_hmac('sha256', $token, self::app('SECRET'));
        }
        $response = Http::send($method, self::API . $path . '?' . http_build_query($query), $token !== '' ? ['Authorization' => "Bearer {$token}"] : []);
        if ($response->status >= 400 || isset($response->json['error'])) {
            $code = (int)($response->json['error']['code'] ?? 0);
            $lost = $token !== '' && (in_array($code, [10, 102, 190], true) || ($code >= 200 && $code < 300));
            throw new \RuntimeException("a Meta respondeu {$response->status}, código {$code}: " . mb_substr((string)($response->json['error']['message'] ?? 'sem detalhe'), 0, 200), $lost ? self::LOST : 0);
        }
        return $response->json;
    }

    private static function app(string $key): string
    {
        return Env::get(['ID' => 'INSTAGRAM_APP_ID', 'SECRET' => 'INSTAGRAM_APP_SECRET', 'CONFIG' => 'INSTAGRAM_CONFIG_ID'][$key]);
    }

    /** @return array{username:string,posts:list<array>,synced_at:int,next_at:int,error:string} */
    private static function stored(): array
    {
        return (json_decode((string)Store::stored(self::FEED), true) ?: []) + ['username' => '', 'posts' => [], 'synced_at' => 0, 'next_at' => 0, 'error' => ''];
    }

    private static function store(array $feed): void
    {
        Store::set(self::FEED, json_encode($feed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function forget(string $error = ''): void
    {
        self::store(['error' => $error]);
        self::sweep();
    }

    /** Apaga as cópias que não estão mais na lista, inclusive as de publicações que a loja removeu do Instagram. */
    private static function sweep(): void
    {
        Store::forget();
        $kept = array_column(self::stored()['posts'], 'image');
        foreach (glob(self::root() . '/' . CONF_UPLOAD_IMAGE_DIR . '/instagram/*.jpg') ?: [] as $file) {
            $path = CONF_UPLOAD_IMAGE_DIR . '/instagram/' . basename($file);
            if (!in_array($path, $kept, true)) {
                (new Thumb())->flush($path);
                @unlink($file);
            }
        }
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR;
    }
}
