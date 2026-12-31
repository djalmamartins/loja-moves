<?php

declare(strict_types=1);

namespace Source\Platform;

use Composer\Autoload\ClassLoader;
use PDO;

/**
 * Painel da Moves: todas as lojas da plataforma, no endereço de PLATFORM_HOST.
 *
 * Não abre loja nenhuma e não alcança banco, senha ou chave de lojista. O que muda uma loja vira pedido na fila.
 */
final class Console
{
    private const PAGE = 50;
    public const STATUS = [Tenant::ACTIVE => ['No ar', 'active'], Tenant::SUSPENDED => ['Suspensa', 'error'], Tenant::CREATING => ['Incompleta', 'pending']];

    private PDO $pdo;
    private Team $team;
    private ?object $admin = null;

    public function run(): void
    {
        $this->headers();
        try {
            // O vendor/autoload.php abriria uma loja; aqui bastam as classes.
            $vendor = dirname(__DIR__, 2) . '/vendor/composer';
            require_once "{$vendor}/ClassLoader.php";
            $loader = new ClassLoader();
            foreach (require "{$vendor}/autoload_psr4.php" as $namespace => $folders) {
                $loader->setPsr4($namespace, $folders);
            }
            $loader->register();
            date_default_timezone_set('America/Sao_Paulo');
            $this->pdo = Central::console();
            $this->pdo->exec("SET time_zone='-03:00'");
            $this->team = new Team($this->pdo);
            $this->session();
            $this->route();
        } catch (\Throwable $exception) {
            error_log('Painel da Moves: ' . $exception->getMessage());
            http_response_code(500);
            [$title, $text] = ['Algo deu errado', 'O painel não conseguiu responder. O erro foi registrado no servidor.'];
            require __DIR__ . '/notice.php';
        }
    }

    private function route(): void
    {
        $path = rtrim(rawurldecode((string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?')), '/') ?: '/';
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($post && !hash_equals($_SESSION['csrf'], $this->input('csrf'))) {
            $this->back($path, 'A página ficou aberta tempo demais. Tente de novo.');
        }
        $half = $this->team->half();
        $this->admin = $this->team->current();
        if (!$half) {
            $path === '/entrar' ? $this->login($post) : $this->go('/entrar');
            return;
        }
        if ($post && $path === '/sair') {
            $_SESSION = [];
            session_regenerate_id(true);
            $this->go('/entrar');
        }
        if (!$this->admin) {
            $path === '/codigo' ? $this->code($half, $post) : $this->go('/codigo');
            return;
        }
        match (true) {
            $path === '/' => $post ? $this->queue() : $this->shops(),
            $path === '/nova' => $this->create($post),
            $path === '/planos' => $this->plans($post),
            $path === '/senha' => $this->password($post),
            $path === '/andamento' => $this->progress(),
            in_array($path, ['/entrar', '/codigo'], true) => $this->go('/'),
            (bool)preg_match('~^/loja/([a-z0-9-]{3,40})$~D', $path, $match) => $this->shop($match[1], $post),
            default => $this->missing(),
        };
    }

    private function login(bool $post): void
    {
        if ($post) {
            $this->attempt('/entrar', fn() => $this->team->login($this->input('email'), $this->input('password')));
            $this->go('/codigo');
        }
        $this->view('login', ['title' => 'Entrar']);
    }

    private function code(object $admin, bool $post): void
    {
        if ($post) {
            $this->attempt('/codigo', fn() => $this->team->second($admin, $this->input('code')));
            $this->go('/');
        }
        $key = $admin->totp_on ? null : $this->team->setup($admin);
        $image = $key ? (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions(['outputInterface' => \chillerlan\QRCode\Output\QRMarkupSVG::class, 'outputBase64' => false, 'svgAddXmlHeader' => false, 'addQuietzone' => true])))
            ->render(\Source\Support\Totp::uri('Painel da Moves', $admin->email, $key)) : null;
        $this->view('code', ['title' => 'Código do celular', 'key' => $key, 'image' => $image]);
    }

    private function shops(): void
    {
        $search = mb_substr(trim($this->query('q')), 0, 100);
        $status = isset(self::STATUS[$this->query('situacao')]) ? $this->query('situacao') : '';
        $plan = $this->query('plano');
        [$where, $values] = [['1=1'], []];
        if ($search !== '') {
            $where[] = '(t.name LIKE ? OR t.slug LIKE ? OR t.owner_email LIKE ? OR EXISTS (SELECT 1 FROM tenant_domains d WHERE d.tenant_id=t.id AND d.host LIKE ?))';
            array_push($values, ...array_fill(0, 4, '%' . addcslashes($search, '%_\\') . '%'));
        }
        if ($status !== '') {
            $where[] = 't.status=?';
            $values[] = $status;
        }
        if ($plan === 'sem') {
            $where[] = 't.plan_id IS NULL';
        } elseif (ctype_digit($plan)) {
            $where[] = 't.plan_id=?';
            $values[] = (int)$plan;
        }
        $where = implode(' AND ', $where);
        $total = (int)$this->rows("SELECT COUNT(*) total FROM tenants t WHERE {$where}", $values)[0]->total;
        $pages = max(1, (int)ceil($total / self::PAGE));
        $page = min($pages, max(1, (int)$this->query('pagina')));
        $counts = array_column($this->rows('SELECT status, COUNT(*) total FROM tenants GROUP BY status'), 'total', 'status');
        $this->view('shops', [
            'title' => 'Lojas', 'app' => 'shops', 'search' => $search, 'status' => $status, 'plan' => $plan, 'total' => $total, 'page' => $page, 'pages' => $pages, 'counts' => $counts,
            'monthly' => $this->rows("SELECT COALESCE(SUM(p.price), 0) total FROM tenants t JOIN plans p ON p.id=t.plan_id WHERE t.status='active'")[0]->total,
            'shops' => $this->rows('SELECT t.id, t.slug, t.name, t.status, t.model, t.owner_email, t.created_at, p.name plan, (SELECT d.host FROM tenant_domains d WHERE d.tenant_id=t.id AND d.is_primary=1 LIMIT 1) host FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id WHERE ' . $where . ' ORDER BY t.id DESC LIMIT ' . self::PAGE . ' OFFSET ' . ($page - 1) * self::PAGE, $values),
            'plans' => $this->rows('SELECT id, name FROM plans ORDER BY price, name'),
        ] + $this->waiting());
    }

    /** Tenta de novo ou descarta um pedido que falhou. */
    private function queue(): never
    {
        $id = (int)$this->input('request');
        if ($this->input('action') === 'discard') {
            $this->write("DELETE FROM tenant_requests WHERE id=? AND status IN ('failed','pending')", [$id]);
            $this->back('/', 'Pedido descartado.', 'success');
        }
        $this->write("UPDATE tenant_requests SET status='pending', message=NULL, created_at=NOW() WHERE id=? AND status='failed'", [$id]);
        $this->back('/', 'O pedido voltou para a fila.', 'success');
    }

    private function create(bool $post): void
    {
        $plans = $this->rows('SELECT id, name, price FROM plans WHERE active=1 ORDER BY price, name');
        if ($post) {
            $form = array_map(fn(string $field): string => trim($this->input($field)), array_combine($fields = ['name', 'slug', 'host', 'email', 'cpf', 'model', 'plan'], $fields));
            $_SESSION['form'] = $form;
            $this->attempt('/nova', function () use ($form, $plans): void {
                Provisioner::check($form['slug'], $form['name'], $form['email']);
                $host = Provisioner::validHost($form['host']);
                $cpf = preg_replace('/\D/', '', $form['cpf']);
                if (!self::cpf($cpf)) {
                    throw new PlatformException('O CPF do lojista não é válido.');
                }
                if ($form['model'] !== '' && !isset(Models::all()[$form['model']])) {
                    throw new PlatformException('Escolha um layout da lista.');
                }
                // Uma criação que parou no meio pode ser refeita por aqui, com o mesmo endereço.
                if ($this->rows("SELECT id FROM tenants WHERE slug=? AND status<>'creating'", [$form['slug']])) {
                    throw new PlatformException("Já existe uma loja com o nome curto {$form['slug']}.");
                }
                if ($this->rows("SELECT d.host FROM tenant_domains d JOIN tenants t ON t.id=d.tenant_id WHERE d.host=? AND NOT (t.slug=? AND t.status='creating')", [$host, $form['slug']])) {
                    throw new PlatformException("O endereço {$host} já é de outra loja.");
                }
                $plan = in_array($form['plan'], array_map('strval', array_column($plans, 'id')), true) ? (int)$form['plan'] : null;
                Requests::add($this->pdo, 'create', $form['slug'], "Criar {$form['name']}", $this->admin->email, ['name' => $form['name'], 'email' => mb_strtolower($form['email']), 'host' => $host, 'cpf' => $cpf, 'model' => $form['model'] ?: null, 'plan' => $plan]);
            });
            unset($_SESSION['form']);
            $this->back('/', "A loja {$form['name']} está sendo criada.", 'success');
        }
        $form = $_SESSION['form'] ?? [];
        unset($_SESSION['form']);
        $this->view('new', ['title' => 'Nova loja', 'app' => 'new', 'form' => $form, 'plans' => $plans, 'models' => Models::all(), 'domain' => Tenants::host(Env::get('PLATFORM_STORES_DOMAIN'))]);
    }

    private function shop(string $slug, bool $post): void
    {
        $shop = $this->rows('SELECT t.id, t.slug, t.name, t.status, t.model, t.owner_email, t.plan_id, t.created_at FROM tenants t WHERE t.slug=?', [$slug])[0] ?? null;
        if (!$shop) {
            $this->missing();
            return;
        }
        if ($post) {
            $this->act($shop);
        }
        $domains = $this->rows('SELECT host, is_primary FROM tenant_domains WHERE tenant_id=? ORDER BY is_primary DESC, host', [$shop->id]);
        $link = $_SESSION['link'][$slug] ?? null;
        unset($_SESSION['link']);
        $this->view('shop', [
            'title' => $shop->name, 'app' => 'shops', 'shop' => $shop, 'domains' => $domains, 'link' => $link,
            'url' => Env::get('PLATFORM_SCHEME', 'https') . '://' . ($domains[0]->host ?? ''),
            'ready' => (bool)$this->rows("SELECT id FROM tenant_requests WHERE slug=? AND result IS NOT NULL LIMIT 1", [$slug]),
            'plans' => $this->rows('SELECT id, name, price FROM plans WHERE active=1 OR id=? ORDER BY price, name', [(int)$shop->plan_id]),
            'events' => $this->rows('SELECT event, detail, actor, created_at FROM tenant_events WHERE tenant_id=? ORDER BY id DESC LIMIT 20', [$shop->id]),
        ] + $this->waiting($slug));
    }

    private function act(object $shop): never
    {
        $here = "/loja/{$shop->slug}";
        $action = $this->input('action');
        if ($action === 'plan') {
            $plan = (int)$this->input('plan') ?: null;
            $name = $plan ? ($this->rows('SELECT name FROM plans WHERE id=?', [$plan])[0]->name ?? null) : 'Sem plano';
            if ($name === null) {
                $this->back($here, 'Escolha um plano da lista.');
            }
            if ($plan !== ($shop->plan_id === null ? null : (int)$shop->plan_id)) {
                $this->write('UPDATE tenants SET plan_id=? WHERE id=?', [$plan, $shop->id]);
                $this->write('INSERT INTO tenant_events (tenant_id, event, detail, actor) VALUES (?, ?, ?, ?)', [$shop->id, 'plan', $name, $this->admin->email]);
            }
            $this->back($here, 'Plano salvo.', 'success');
        }
        if ($action === 'reveal') {
            // O link abre o painel do lojista: aparece uma vez e some daqui.
            $row = $this->rows("SELECT id, result FROM tenant_requests WHERE slug=? AND result IS NOT NULL ORDER BY id DESC LIMIT 1", [$shop->slug])[0] ?? null;
            if ($row) {
                $_SESSION['link'] = [$shop->slug => Vault::open($row->result)];
                $this->write('UPDATE tenant_requests SET result=NULL WHERE slug=?', [$shop->slug]);
            }
            $this->go($here);
        }
        $this->attempt($here, function () use ($shop, $action): void {
            $titles = ['suspend' => 'Suspender', 'resume' => 'Reativar', 'domain' => 'Novo endereço para', 'primary' => 'Trocar o endereço principal de', 'access' => 'Novo link de acesso para'];
            $expected = ['suspend' => Tenant::ACTIVE, 'resume' => Tenant::SUSPENDED, 'access' => Tenant::ACTIVE][$action] ?? $shop->status;
            if (!isset($titles[$action]) || $shop->status !== $expected) {
                throw new PlatformException('A situação da loja mudou. Confira e tente de novo.');
            }
            $payload = [];
            if (in_array($action, ['domain', 'primary'], true)) {
                $payload['host'] = Provisioner::validHost($this->input('host'));
                $owner = $this->rows('SELECT tenant_id FROM tenant_domains WHERE host=?', [$payload['host']])[0]->tenant_id ?? null;
                if ($action === 'primary' ? (int)$owner !== (int)$shop->id : $owner !== null) {
                    throw new PlatformException($action === 'primary' ? 'Este endereço não é desta loja.' : "O endereço {$payload['host']} já está em uso.");
                }
            }
            Requests::add($this->pdo, $action, $shop->slug, "{$titles[$action]} {$shop->name}", $this->admin->email, $payload);
        });
        $this->back($here, 'Pedido anotado. Leva alguns segundos.', 'success');
    }

    private function plans(bool $post): void
    {
        if ($post) {
            $this->attempt('/planos', function (): void {
                $name = mb_substr(trim($this->input('name')), 0, 60);
                $price = str_replace(['.', ','], ['', '.'], trim($this->input('price')));
                if ($name === '' || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price)) {
                    throw new PlatformException('Informe o nome e o preço do plano, por exemplo 99,00.');
                }
                $values = [$name, $price, mb_substr(trim($this->input('description')), 0, 255) ?: null, $this->input('active') === '1' ? 1 : 0];
                $id = (int)$this->input('plan');
                if ($this->rows('SELECT id FROM plans WHERE name=? AND id<>?', [$name, $id])) {
                    throw new PlatformException('Já existe um plano com esse nome.');
                }
                $id ? $this->write('UPDATE plans SET name=?, price=?, description=?, active=? WHERE id=?', [...$values, $id]) : $this->write('INSERT INTO plans (name, price, description, active) VALUES (?, ?, ?, ?)', $values);
            });
            $this->back('/planos', 'Plano salvo.', 'success');
        }
        $plans = $this->rows('SELECT p.*, (SELECT COUNT(*) FROM tenants t WHERE t.plan_id=p.id) shops FROM plans p ORDER BY p.active DESC, p.price, p.name');
        $edit = current(array_filter($plans, fn(object $plan): bool => (string)$plan->id === $this->query('editar'))) ?: null;
        $this->view('plans', ['title' => 'Planos', 'app' => 'plans', 'plans' => $plans, 'edit' => $edit]);
    }

    private function password(bool $post): void
    {
        if ($post) {
            $this->attempt('/senha', fn() => $this->team->password($this->admin, $this->input('current'), $this->input('new')));
            $this->back('/senha', 'Senha trocada. As outras sessões foram encerradas.', 'success');
        }
        $this->view('password', ['title' => 'Trocar senha', 'app' => 'password']);
    }

    /** O navegador pergunta aqui se a fila andou. */
    private function progress(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['mark' => $this->waiting($this->query('loja') ?: null)['mark']]);
    }

    /** @return array{requests:list<object>,late:bool,mark:string} pedidos que ainda não terminaram bem */
    private function waiting(?string $slug = null): array
    {
        $rows = $this->rows("SELECT id, kind, slug, title, status, message, created_at, (status='pending' AND created_at<DATE_SUB(NOW(), INTERVAL 1 MINUTE)) late FROM tenant_requests WHERE status<>'done'" . ($slug === null ? '' : ' AND slug=?') . ' ORDER BY id DESC LIMIT 20', $slug === null ? [] : [$slug]);
        return ['requests' => $rows, 'late' => (bool)array_sum(array_column($rows, 'late')), 'mark' => implode(',', array_map(static fn(object $row): string => "{$row->id}{$row->status}", $rows))];
    }

    private function missing(): void
    {
        http_response_code(404);
        $this->view('missing', ['title' => 'Página não encontrada']);
    }

    /** @param array<string,mixed> $data */
    private function view(string $name, array $data): void
    {
        $data += ['admin' => $this->admin, 'app' => '', 'flash' => $_SESSION['flash'] ?? null, 'cms' => require dirname(__DIR__, 2) . '/config/cms.php'];
        unset($_SESSION['flash']);
        $folder = dirname(__DIR__, 2) . '/container/central';
        (static function (string $folder, string $name, array $data): void {
            extract($data);
            $e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES);
            $money = static fn(mixed $value): string => 'R$ ' . number_format((float)$value, 2, ',', '.');
            $date = static fn(string $value, string $format = 'd/m/Y'): string => date($format, strtotime($value));
            $csrf = '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
            $file = static fn(string $path): string => "{$path}?v=" . filemtime(dirname($folder, 2) . $path);
            ob_start();
            require "{$folder}/{$name}.php";
            $content = ob_get_clean();
            require "{$folder}/layout.php";
        })($folder, $name, $data);
    }

    private function attempt(string $path, callable $work): void
    {
        try {
            $work();
        } catch (PlatformException $exception) {
            $this->back($path, $exception->getMessage());
        }
    }

    private function back(string $path, string $message, string $kind = 'error'): never
    {
        $_SESSION['flash'] = [$kind, $message];
        $this->go($path);
    }

    private function go(string $path): never
    {
        header("Location: {$path}", true, 303);
        exit;
    }

    /** @return list<object> */
    private function rows(string $sql, array $values = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll();
    }

    private function write(string $sql, array $values): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }

    private function input(string $name): string
    {
        return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    }

    private function query(string $name): string
    {
        return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
    }

    private static function cpf(string $cpf): bool
    {
        if (!preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1+$/', $cpf)) {
            return false;
        }
        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int)$cpf[$i] * ($length + 1 - $i);
            }
            if ((int)$cpf[$length] !== ($sum * 10) % 11 % 10) {
                return false;
            }
        }
        return true;
    }

    private function headers(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    }

    private function session(): void
    {
        $folder = dirname(__DIR__, 2) . '/storage/plataforma/sessions';
        if (!is_dir($folder) && !mkdir($folder, 0700, true)) {
            throw new \RuntimeException('Não foi possível criar storage/plataforma/sessions.');
        }
        $secure = Env::get('PLATFORM_SCHEME', 'https') === 'https';
        session_save_path($folder);
        session_name($secure ? '__Host-painel' : 'painel');
        session_start(['use_strict_mode' => 1, 'use_only_cookies' => 1, 'gc_probability' => 1, 'gc_divisor' => 100, 'gc_maxlifetime' => 28800, 'cookie_path' => '/', 'cookie_secure' => $secure, 'cookie_httponly' => true, 'cookie_samesite' => 'Strict']);
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }
}
