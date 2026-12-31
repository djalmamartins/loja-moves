<?php

declare(strict_types=1);

namespace Source\Platform;

/**
 * Decide de qual loja é esta execução, antes de qualquer conexão com banco de loja.
 *
 * No site vale o endereço acessado; na linha de comando, a variável LOJA. Sem uma resposta certa a execução para:
 * não existe loja padrão, para um engano nunca abrir os dados de outra pessoa.
 */
final class Gate
{
    public static function enter(): Tenant
    {
        return PHP_SAPI === 'cli' ? self::fromCommand() : self::fromRequest();
    }

    /** Tela da própria Moveshop que atende neste endereço, ou nulo quando ele é de uma loja. */
    public static function site(): ?string
    {
        $host = Central::enabled() ? Tenants::host((string)($_SERVER['HTTP_HOST'] ?? '')) : '';
        return $host === '' ? null : match ($host) {
            Central::consoleHost() => 'Console',
            Central::signupHost() => preg_match('~^/(?:assinatura/|webhooks/mercadopago$)~', (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?')) ? 'Account' : 'Signup',
            Central::siteHost() => 'Showcase',
            default => null,
        };
    }

    public static function fromCommand(): Tenant
    {
        $slug = (string)getenv('LOJA');
        $tenant = $slug !== '' ? Tenants::bySlug($slug) : null;
        if (!$tenant) {
            throw new PlatformException($slug === '' ? 'Esta instalação tem várias lojas. Diga qual, por exemplo: LOJA=minha-loja php ...' : "Loja não encontrada: {$slug}");
        }
        return $tenant;
    }

    private static function fromRequest(): Tenant
    {
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        $address = '/' . ltrim((string)($_SERVER['REQUEST_URI'] ?? '/'), '/');
        $path = (string)strtok($address, '?');
        try {
            $tenant = Tenants::byHost($host);
        } catch (\Throwable $exception) {
            error_log('Moveshop, banco central: ' . $exception->getMessage());
            self::stop(503, 'Voltamos em instantes', 'O sistema está passando por uma instabilidade. Tente de novo em alguns minutos.');
        }
        if (!$tenant) {
            // O contêiner pergunta pela saúde sem endereço de loja.
            if ($path === '/api/v1/health') {
                header('Content-Type: application/json; charset=utf-8');
                exit('{"data":{"service":"moveshop","status":"ready"}}');
            }
            self::stop(404, 'Loja não encontrada', 'Nenhuma loja atende neste endereço. Confira se ele foi digitado certo.');
        }
        if ($tenant->status === Tenant::CREATING) {
            self::stop(503, 'Loja em preparação', 'Esta loja está sendo criada. Volte daqui a pouco.');
        }
        // O aviso de um pagamento já feito precisa entrar mesmo com a loja suspensa.
        $notice = str_starts_with($path, '/webhooks/');
        if ($tenant->status !== Tenant::ACTIVE && !$notice) {
            self::stop(503, 'Loja fora do ar', preg_match('~^/painel(?:/|$)~', $path) ? 'Se a loja é sua, veja o último e-mail da Moveshop: ele diz como voltar.' : 'Esta loja está temporariamente indisponível.');
        }
        if (Tenants::host($host) !== $tenant->domain && !$notice && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            header('Cache-Control: max-age=3600');
            header('Location: ' . $tenant->url() . (preg_match('/:\d+$/', $host, $port) ? $port[0] : '') . $address, true, 301);
            exit;
        }
        return $tenant;
    }

    private static function stop(int $status, string $title, string $text): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        if ($status === 503) {
            header('Retry-After: 600');
        }
        require __DIR__ . '/notice.php';
        exit;
    }
}
