<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Site de vendas da Moveshop, no endereço de PLATFORM_SITE_HOST.
 *
 * Mostra layouts, recursos e planos e leva ao cadastro do lojista. Com o cadastro fechado, anota o contato de quem se
 * interessou. Não usa sessão nem cookie e não consegue ler os contatos que anota.
 */
final class Showcase extends Site
{
    /** Endereços do painel da Moves que já moraram aqui: favoritos antigos continuam abrindo. */
    private const PANEL = '~^/(?:painel|nova|cobranca|cadastro|codigo|senha|loja/[a-z0-9-]+)$~D';

    private object $settings;
    /** @var array<string,array<string,mixed>> */
    private array $content;

    protected function connect(): PDO
    {
        return Central::showcase();
    }

    protected function route(string $path, bool $post): void
    {
        if (preg_match('~^/imagens/([0-9a-f]{24}\.webp)$~D', $path, $match)) {
            $this->picture($match[1]);
        }
        if (preg_match(self::PANEL, $path) && Central::consoleHost() !== '') {
            $this->leave(Central::consoleHost(), $path === '/painel' ? '/' : $path);
        }
        $this->settings = $this->rows('SELECT signup_open, trial_days, contact, terms_url, privacy_url FROM platform_settings')[0];
        $this->content = Content::load($this->pdo);
        if ($this->content['contato']['index']) {
            header_remove('X-Robots-Tag');
        }
        match (true) {
            $path === '/' => $this->page('home', ''),
            $path === '/recursos' => $this->page('features', $this->content['recursos']['title']),
            $path === '/layouts' => $this->page('layouts', 'Layouts'),
            $path === '/portfolio' && $this->content['portfolio']['items'] => $this->page('portfolio', 'Portfólio'),
            $path === '/planos' => $this->page('plans', 'Planos e preços'),
            $path === '/integracoes' => $this->page('integrations', 'Integrações'),
            $path === '/parceiros' && $this->content['parceiros']['on'] => $this->contact('partner', $post),
            $path === '/comecar' => $this->contact($this->query('assunto') === 'montagem' && $this->content['planos']['setup_on'] ? 'setup' : 'store', $post),
            $path === '/obrigado' => $this->page('done', 'Recebemos o seu contato'),
            $path === '/entrar' => $this->login($post),
            $path === '/robots.txt' => $this->robots(),
            (bool)preg_match('~^/layouts/([a-z0-9-]{2,60})$~D', $path, $match) && isset($this->models()[$match[1]]) => $this->layout($match[1]),
            default => $this->missing(),
        };
    }

    /** @return array<string,array<string,mixed>> */
    private function models(): array
    {
        return array_diff_key(Models::all(), array_flip($this->content['layouts']['hidden']));
    }

    private function layout(string $slug): void
    {
        $models = $this->models();
        $near = array_filter($models, static fn(array $model, string $key): bool => $key !== $slug && $model['group'] === $models[$slug]['group'], ARRAY_FILTER_USE_BOTH);
        $this->page('layout', "Layout {$models[$slug]['name']}", ['slug' => $slug, 'model' => $models[$slug], 'near' => array_slice($near, 0, 3, true)]);
    }

    /** O cadastro cria a loja na hora. Fechado, ou para o que ele não faz, a pessoa deixa o contato. */
    private function contact(string $kind, bool $post): void
    {
        $plans = $this->plans();
        $form = ['model' => $this->query('layout'), 'plan' => $this->query('plano'), 'period' => $this->query('periodo') === 'anual' && $this->content['planos']['annual_discount'] ? 'anual' : ''];
        $form['model'] = isset($this->models()[$form['model']]) ? $form['model'] : '';
        $form['plan'] = in_array($form['plan'], array_map('strval', array_column($plans, 'id')), true) ? $form['plan'] : '';
        if ($kind === 'store' && !$post && $form['period'] === '' && $this->open()) {
            $this->leave(Central::signupHost(), '/' . ($form['model'] . $form['plan'] !== '' ? '?' . http_build_query(array_filter(['layout' => $form['model'], 'plano' => $form['plan']])) : ''));
        }
        $error = null;
        if ($post) {
            foreach (['name', 'email', 'phone', 'message', 'way', 'site'] as $field) {
                $form[$field] = trim($this->input($field));
            }
            foreach (['model', 'plan', 'period'] as $field) {
                $form[$field] = $this->input($field);
            }
            try {
                $this->note($kind, $form, $plans);
                $this->go('/obrigado');
            } catch (PlatformException $exception) {
                http_response_code(422);
                $error = $exception->getMessage();
            }
        }
        $title = ['store' => 'Quero a minha loja', 'setup' => 'Loja montada pela Moves', 'partner' => 'Parceiros'][$kind];
        $this->page($kind === 'partner' ? 'partners' : 'start', $title, ['kind' => $kind, 'form' => $form, 'error' => $error]);
    }

    /** @param array<string,string> $form @param list<object> $plans */
    private function note(string $kind, array $form, array $plans): void
    {
        // Campo que ninguém vê: só robô preenche. Ele acha que deu certo.
        if ($form['site'] !== '') {
            return;
        }
        $phone = (string)preg_replace('/\D/', '', $form['phone']);
        if ($form['name'] === '' || mb_strlen($form['name']) > 120) {
            throw new PlatformException('Informe o seu nome.');
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 190) {
            throw new PlatformException('Confira o e-mail.');
        }
        if ($phone !== '' && !in_array(strlen($phone), [10, 11], true)) {
            throw new PlatformException('No WhatsApp, informe o DDD e o número, ou deixe vazio.');
        }
        if (mb_strlen($form['message']) > 900) {
            throw new PlatformException('A mensagem pode ter até 900 letras.');
        }
        Attempts::limit($this->pdo, 'lead-ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 6, 60);
        $way = $kind === 'partner' && in_array($form['way'], $this->content['parceiros']['ways'], true) ? $form['way'] : '';
        $plan = array_column($plans, 'name', 'id')[$form['plan']] ?? null;
        $this->write('INSERT INTO leads (kind, name, email, phone, model, plan, message) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $kind, $form['name'], mb_strtolower($form['email']), $phone ?: null, isset($this->models()[$form['model']]) ? $form['model'] : null,
            $plan && $form['period'] === 'anual' ? "{$plan}, anual" : $plan, trim(($way !== '' ? "{$way}. " : '') . $form['message']) ?: null,
        ]);
    }

    /** O lojista entra no painel da loja dele. Aqui só se descobre em que endereço ela está. */
    private function login(bool $post): void
    {
        $asked = trim($this->input('address'));
        $error = null;
        if ($post) {
            $host = (string)preg_replace('~^https?://|[/?#].*$~i', '', $asked);
            $stores = Tenants::host(Env::get('PLATFORM_STORES_DOMAIN'));
            $host = Tenants::host(str_contains($host, '.') || $stores === '' ? $host : "{$host}.{$stores}");
            // Quem é da equipe e escreve o endereço da própria Moveshop vai para o painel dela.
            if ($host !== '' && Central::consoleHost() !== '' && in_array($host, [Central::siteHost(), Central::consoleHost()], true)) {
                $this->leave(Central::consoleHost(), '/');
            }
            try {
                Attempts::limit($this->pdo, 'find-ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30);
                if ($host === '' || !$this->rows('SELECT host FROM tenant_domains WHERE host=?', [$host])) {
                    throw new PlatformException('Não achamos uma loja nesse endereço. Confira como ele aparece no navegador.');
                }
                $this->leave($host, '/painel');
            } catch (PlatformException $exception) {
                http_response_code(422);
                $error = $exception->getMessage();
            }
        }
        // O formulário termina em outro endereço, o da loja, e a regra geral só deixa enviar para este.
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; base-uri 'none'; form-action 'self' http: https:; frame-ancestors 'none'");
        $this->page('login', 'Entrar na loja', ['asked' => $asked, 'error' => $error, 'domain' => Tenants::host(Env::get('PLATFORM_STORES_DOMAIN')), 'team' => Central::consoleHost() !== '']);
    }

    private function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\n", $this->content['contato']['index'] ? "Disallow:\n" : "Disallow: /\n";
    }

    private function missing(): void
    {
        http_response_code(404);
        $this->page('missing', 'Página não encontrada');
    }

    private function open(): bool
    {
        return $this->settings->signup_open && !Signup::missing($this->settings);
    }

    /** @return list<object> */
    private function plans(): array
    {
        return $this->rows('SELECT id, name, price, max_products, max_team, max_space, description FROM plans WHERE active=1 ORDER BY price, name');
    }

    /** @param array<string,mixed> $data */
    private function page(string $name, string $title, array $data = []): void
    {
        $plans = $this->plans();
        $chosen = $this->content['planos']['highlight'];
        $this->screen('site/frame', "site/{$name}", $data + [
            'page' => $name, 'title' => $title, 'site' => $this->content, 'settings' => $this->settings, 'open' => $this->open(), 'plans' => $plans, 'models' => $this->models(),
            'highlight' => $chosen === '' ? (int)($plans[intdiv(count($plans), 2)]->id ?? 0) : (int)$chosen,
        ]);
    }

    /** Vai para outro endereço da Moveshop, mantendo a porta de quem testa na própria máquina. */
    private function leave(string $host, string $path): never
    {
        preg_match('/:\d+$/', (string)($_SERVER['HTTP_HOST'] ?? ''), $port);
        header('Location: ' . Env::get('PLATFORM_SCHEME', 'https') . "://{$host}" . ($port[0] ?? '') . $path, true, 303);
        exit;
    }
}
