<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Painel da Moves: todas as lojas da plataforma, no endereço de PLATFORM_HOST.
 *
 * Não abre loja nenhuma e não alcança banco, senha ou chave de lojista. O que muda uma loja vira pedido na fila.
 */
final class Console extends Site
{
    use SiteEditor;

    private const PAGE = 50;
    public const STATUS = [Tenant::ACTIVE => ['No ar', 'active'], Tenant::SUSPENDED => ['Suspensa', 'error'], Tenant::CREATING => ['Incompleta', 'pending']];
    /** O que cada anotação do histórico quer dizer. */
    public const EVENTS = ['created' => 'Loja criada', 'bringing' => 'Vinda de outra instalação', 'brought' => 'Loja trazida e conferida', 'active' => 'Loja no ar', 'suspended' => 'Loja suspensa', 'domain_added' => 'Endereço acrescentado', 'domain_primary' => 'Endereço principal trocado', 'plan' => 'Plano trocado', 'space' => 'Espaço extra mudado', 'gift' => 'Espaço liberado pela Moves', 'trial' => 'Prazo do teste mudado', 'hired' => 'Loja sem cobrança', 'trial_ended' => 'Teste encerrado, loja suspensa', 'subscribed' => 'Assinatura confirmada', 'unsubscribed' => 'Assinatura cancelada', 'invoice_paid' => 'Mensalidade paga', 'invoice_refused' => 'Mensalidade recusada', 'invoice_refunded' => 'Mensalidade devolvida', 'late' => 'Mensalidade em atraso', 'late_closed' => 'Suspensa por atraso'];

    private Team $team;
    private ?object $admin = null;

    protected function connect(): PDO
    {
        return Central::console();
    }

    protected function route(string $path, bool $post): void
    {
        if ($path === '/instagram/retorno') {
            $this->instagram();
        }
        $this->team = new Team($this->pdo);
        $this->session();
        if ($post && !hash_equals($_SESSION['csrf'], $this->input('csrf'))) {
            $this->back($path, !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 ? 'As imagens passam do tamanho aceito pelo servidor. Nada foi salvo.' : 'A página ficou aberta tempo demais. Tente de novo.');
        }
        $half = $this->team->half();
        $this->admin = $this->team->current();
        if (preg_match('~^/acesso/([0-9a-f]{64})$~D', $path, $match)) {
            $this->access($match[1], $post);
            return;
        }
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
            $path === '/cobranca' => $this->billing($post),
            $path === '/cadastro' => $this->signups($post),
            $path === '/interessados' => $this->leads($post),
            $path === '/historico' => $this->history(),
            $path === '/site' => $this->go('/site/inicio'),
            $path === '/site/versoes' => $this->versions($post),
            (bool)preg_match('~^/site/([a-z]+)$~D', $path, $match) => $this->site($match[1], $post),
            (bool)preg_match('~^/imagens/([0-9a-f]{24}\.webp)$~D', $path, $match) => $this->picture($match[1]),
            $path === '/senha' => $this->password($post),
            $path === '/andamento' => $this->progress(),
            in_array($path, ['/entrar', '/codigo'], true) => $this->go('/'),
            (bool)preg_match('~^/loja/([a-z0-9-]{3,40})$~D', $path, $match) => $this->shop($match[1], $post),
            default => $this->missing(),
        };
    }

    /** A Meta devolve aqui quem conectou o Instagram. Segue para a loja que pediu, que confere o pedido na sessão dela. */
    private function instagram(): never
    {
        $host = $this->rows('SELECT d.host FROM tenant_domains d JOIN tenants t ON t.id=d.tenant_id WHERE t.slug=? AND d.is_primary=1', [(string)strstr($this->query('state'), '.', true)])[0]->host ?? '';
        if ($host === '') {
            http_response_code(404);
            [$title, $text] = ['Loja não encontrada', 'Volte ao painel da sua loja e conecte o Instagram de novo.'];
            require __DIR__ . '/notice.php';
            exit;
        }
        $this->go(Env::get('PLATFORM_SCHEME', 'https') . "://{$host}/painel/loja/instagram/retorno?" . http_build_query(array_filter(['code' => $this->query('code'), 'state' => $this->query('state'), 'error' => $this->query('error')])));
    }

    /** Primeiro acesso: a pessoa abre o link feito no servidor e escolhe a própria senha. */
    private function access(string $code, bool $post): void
    {
        if ($post) {
            $this->attempt("/acesso/{$code}", fn() => $this->team->choose($code, $this->input('password'), $this->input('again')));
            $this->go('/codigo');
        }
        $this->admin = null;
        $person = $this->team->linked($code);
        if (!$person) {
            http_response_code(404);
        }
        $this->view('access', ['title' => 'Primeiro acesso', 'person' => $person, 'code' => $code]);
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
        $status = isset(self::STATUS[$this->query('situacao')]) || in_array($this->query('situacao'), ['teste', 'atraso', 'espaco'], true) ? $this->query('situacao') : '';
        $plan = $this->query('plano');
        [$where, $values] = [['1=1'], []];
        if ($search !== '') {
            $where[] = '(t.name LIKE ? OR t.slug LIKE ? OR t.owner_email LIKE ? OR EXISTS (SELECT 1 FROM tenant_domains d WHERE d.tenant_id=t.id AND d.host LIKE ?))';
            array_push($values, ...array_fill(0, 4, '%' . addcslashes($search, '%_\\') . '%'));
        }
        if ($status === 'teste') {
            $where[] = "t.trial_ends_on IS NOT NULL AND t.status='active'";
        } elseif ($status === 'atraso') {
            $where[] = "t.trial_ends_on IS NULL AND t.paid_until<CURDATE() AND (t.status='active' OR t.closed_by='late')";
        } elseif ($status === 'espaco') {
            $where[] = 't.space_used>=(SELECT (l.max_space+t.extra_space+t.gift_space)*' . Disk::MB * Disk::NEAR / 100 . ' FROM plans l WHERE l.id=t.plan_id)';
        } elseif ($status !== '') {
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
            'title' => 'Lojas', 'app' => 'shops', 'search' => $search, 'status' => $status, 'plan' => $plan, 'total' => $total, 'page' => $page, 'pages' => $pages, 'counts' => $counts, 'trials' => $this->rows("SELECT COUNT(*) total FROM tenants WHERE status='active' AND trial_ends_on IS NOT NULL")[0]->total,
            'monthly' => $this->rows("SELECT COALESCE(SUM(p.price + COALESCE(s.extra_price, 0)), 0) total FROM tenants t JOIN plans p ON p.id=t.plan_id LEFT JOIN subscriptions s ON s.live=t.id AND s.status IN ('active','changing') WHERE t.status='active' AND t.trial_ends_on IS NULL")[0]->total,
            'disk' => (int)$this->rows('SELECT COALESCE(SUM(space_total), 0) total FROM tenants')[0]->total,
            'shops' => $this->rows('SELECT t.id, t.slug, t.name, t.status, t.model, t.owner_email, t.trial_ends_on, t.paid_until, t.created_at, t.extra_space, t.gift_space, t.space_used, p.name plan, p.max_space, (SELECT d.host FROM tenant_domains d WHERE d.tenant_id=t.id AND d.is_primary=1 LIMIT 1) host FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id WHERE ' . $where . ' ORDER BY t.id DESC LIMIT ' . self::PAGE . ' OFFSET ' . ($page - 1) * self::PAGE, $values),
            'plans' => $this->rows('SELECT id, name FROM plans ORDER BY price, name'), 'scheme' => Env::get('PLATFORM_SCHEME', 'https'),
        ] + $this->waiting());
    }

    /** Tenta de novo ou descarta um pedido que falhou. */
    private function queue(): never
    {
        $id = (int)$this->input('request');
        if ($this->input('action') === 'discard') {
            $request = $this->rows("SELECT slug, kind FROM tenant_requests WHERE id=? AND status IN ('failed','pending')", [$id])[0] ?? null;
            $this->write("DELETE FROM tenant_requests WHERE id=? AND status IN ('failed','pending')", [$id]);
            if ($request?->kind === 'create') {
                // O endereço volta a ficar livre, e a pessoa pode se cadastrar de novo.
                $this->write("UPDATE signups SET status='discarded', reserved=NULL, payload=NULL WHERE reserved=? AND status IN ('failed','creating')", [$request->slug]);
            }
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
                if ($this->rows("SELECT id FROM tenants WHERE slug=? AND status<>'creating'", [$form['slug']]) || $this->rows("SELECT id FROM signups WHERE reserved=? AND status IN ('confirmed','creating')", [$form['slug']])) {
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
        $form = $_SESSION['form'] ?? $this->fromLead();
        unset($_SESSION['form']);
        $this->view('new', ['title' => 'Nova loja', 'app' => 'new', 'form' => $form, 'plans' => $plans, 'models' => Models::all(), 'domain' => Tenants::host(Env::get('PLATFORM_STORES_DOMAIN'))]);
    }

    private function shop(string $slug, bool $post): void
    {
        $shop = $this->rows('SELECT t.id, t.slug, t.name, t.status, t.model, t.owner_email, t.plan_id, t.trial_ends_on, t.paid_until, t.late_since, t.closed_by, t.created_at, t.extra_space, t.gift_space, t.space_used, t.space_total, t.space_at, p.max_space FROM tenants t LEFT JOIN plans p ON p.id=t.plan_id WHERE t.slug=?', [$slug])[0] ?? null;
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
            'live' => $this->rows("SELECT s.*, p.name plan FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.tenant_id=? ORDER BY s.id DESC LIMIT 1", [$shop->id])[0] ?? null,
            'invoices' => $this->rows('SELECT amount, status, due_on, actor FROM invoices WHERE tenant_id=? ORDER BY due_on DESC, id DESC LIMIT 12', [$shop->id]),
            'pay' => Central::signupHost() !== '' ? Billing::link($slug, 30) : null, 'billing' => (bool)$this->rows('SELECT billing_on FROM platform_settings')[0]->billing_on,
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
        if ($action === 'space') {
            $gift = self::megabytes($this->input('gift') ?: '0');
            if ($gift === null) {
                $this->back($here, 'Informe o espaço em GB, por exemplo 10 ou 0,5.');
            }
            // Sem assinatura viva, o que sobrou da anterior deixa de valer: quem decide é a equipe.
            $paid = (bool)$this->rows("SELECT id FROM subscriptions WHERE tenant_id=? AND status NOT IN ('cancelled','failed')", [$shop->id]);
            $this->write('UPDATE tenants SET gift_space=?, extra_space=IF(?, extra_space, 0) WHERE id=?', [$gift, $paid ? 1 : 0, $shop->id]);
            $this->write('INSERT INTO tenant_events (tenant_id, event, detail, actor) VALUES (?, ?, ?, ?)', [$shop->id, 'gift', $gift ? Disk::space($gift) : 'Nenhum', $this->admin->email]);
            $this->back($here, 'Espaço salvo.', 'success');
        }
        if ($action === 'trial' || $action === 'hired') {
            $date = $action === 'trial' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $this->input('date')) : null;
            if ($date === false || ($date && ($date->format('Y-m-d') !== $this->input('date') || $date < new \DateTimeImmutable('today') || $date > new \DateTimeImmutable('+1 year')))) {
                $this->back($here, 'Escolha uma data de hoje em diante, até um ano.');
            }
            $this->write('UPDATE tenants SET trial_ends_on=?, trial_notice=0, paid_until=NULL, late_since=NULL WHERE id=?', [$date?->format('Y-m-d'), $shop->id]);
            $this->write('INSERT INTO tenant_events (tenant_id, event, detail, actor) VALUES (?, ?, ?, ?)', [$shop->id, $action, $date?->format('d/m/Y'), $this->admin->email]);
            $this->back($here, ($date ? 'O teste vai até ' . $date->format('d/m/Y') . '.' : 'A loja ficou sem prazo e sem cobrança.') . ($shop->status === Tenant::SUSPENDED ? ' Ela continua suspensa: use Reativar loja.' : ''), 'success');
        }
        if ($action === 'paid') {
            $amount = self::price($this->input('amount'));
            $until = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->input('until'));
            if ($amount === null || !$until || $until->format('Y-m-d') !== $this->input('until') || $until < new \DateTimeImmutable('today') || $until > new \DateTimeImmutable('+2 years')) {
                $this->back($here, 'Informe o valor recebido e até que dia ele vale, de hoje em diante.');
            }
            $this->write("INSERT INTO invoices (tenant_id, amount, status, due_on, covers_until, actor) VALUES (?, ?, 'paid', CURDATE(), ?, ?)", [$shop->id, $amount, $until->format('Y-m-d'), $this->admin->email]);
            $this->write('UPDATE tenants SET paid_until=?, trial_ends_on=NULL, late_since=NULL WHERE id=?', [$until->format('Y-m-d'), $shop->id]);
            $this->write('INSERT INTO tenant_events (tenant_id, event, detail, actor) VALUES (?, ?, ?, ?)', [$shop->id, 'invoice_paid', 'até ' . $until->format('d/m/Y'), $this->admin->email]);
            $this->back($here, 'Pagamento anotado.' . ($shop->status === Tenant::SUSPENDED ? ($shop->closed_by === 'team' ? ' A loja foi suspensa pela equipe: use Reativar loja.' : ' A loja volta ao ar em até um minuto.') : ''), 'success');
        }
        if ($action === 'unsubscribe') {
            $this->write("UPDATE subscriptions SET status='cancelling', next_plan_id=NULL, tries=0, next_at=NULL WHERE tenant_id=? AND status IN ('new','pending','active','changing')", [$shop->id]);
            $this->back($here, 'O cancelamento foi pedido ao Mercado Pago.', 'success');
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
            if ($action === 'resume' && $shop->trial_ends_on && $shop->trial_ends_on < date('Y-m-d')) {
                throw new PlatformException('O teste desta loja acabou. Mude a data ou marque como contratada antes de reativar.');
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
        if ($post && $this->input('action') === 'pack') {
            $this->attempt('/planos', function (): void {
                $space = self::megabytes($this->input('pack_space'));
                $price = self::price($this->input('pack_price'));
                if (!$space || $price === null || (float)$price <= 0) {
                    throw new PlatformException('Informe o tamanho do pacote em GB e o preço por mês, por exemplo 10 e 19,90.');
                }
                $this->write('UPDATE platform_settings SET pack_space=?, pack_price=? WHERE id=1', [$space, $price]);
            });
            $this->back('/planos', 'Espaço extra salvo.', 'success');
        }
        if ($post) {
            $this->attempt('/planos', function (): void {
                $name = mb_substr(trim($this->input('name')), 0, 60);
                $price = self::price($this->input('price'));
                if ($name === '' || $price === null) {
                    throw new PlatformException('Informe o nome e o preço do plano, por exemplo 99,00.');
                }
                $limits = [];
                foreach (['max_products', 'max_team'] as $field) {
                    $limits[] = $limit = trim($this->input($field)) === '' ? null : str_replace('.', '', trim($this->input($field)));
                    if ($limit !== null && !preg_match('/^[1-9]\d{0,6}$/', $limit)) {
                        throw new PlatformException('Os limites são números a partir de 1. Deixe vazio para não limitar.');
                    }
                }
                $limits[] = $space = trim($this->input('max_space')) === '' ? null : self::megabytes($this->input('max_space'));
                if ($space === 0 || ($space === null && trim($this->input('max_space')) !== '')) {
                    throw new PlatformException('O espaço é em GB, por exemplo 10 ou 0,5. Deixe vazio para não limitar.');
                }
                $ai = [];
                foreach (['ai_products', 'ai_chats'] as $field) {
                    $ai[] = $limit = str_replace('.', '', trim($this->input($field))) ?: '0';
                    if (!preg_match('/^\d{1,6}$/', $limit)) {
                        throw new PlatformException('Os usos da IA por mês são números. Zero deixa o plano sem o recurso.');
                    }
                }
                $values = [$name, $price, ...$limits, ...array_map('intval', $ai), mb_substr(trim($this->input('description')), 0, 255) ?: null, $this->input('active') === '1' ? 1 : 0];
                $id = (int)$this->input('plan');
                if ($this->rows('SELECT id FROM plans WHERE name=? AND id<>?', [$name, $id])) {
                    throw new PlatformException('Já existe um plano com esse nome.');
                }
                $id ? $this->write('UPDATE plans SET name=?, price=?, max_products=?, max_team=?, max_space=?, ai_products=?, ai_chats=?, description=?, active=? WHERE id=?', [...$values, $id]) : $this->write('INSERT INTO plans (name, price, max_products, max_team, max_space, ai_products, ai_chats, description, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $values);
            });
            $this->back('/planos', 'Plano salvo.', 'success');
        }
        $plans = $this->rows('SELECT p.*, (SELECT COUNT(*) FROM tenants t WHERE t.plan_id=p.id) shops FROM plans p ORDER BY p.active DESC, p.price, p.name');
        $edit = current(array_filter($plans, fn(object $plan): bool => (string)$plan->id === $this->query('editar'))) ?: null;
        $this->view('plans', ['title' => 'Planos', 'app' => 'plans', 'plans' => $plans, 'edit' => $edit, 'settings' => $this->rows('SELECT pack_space, pack_price FROM platform_settings')[0]]);
    }

    /** Como veio da tela, 1.099,90, para o banco, 1099.90. Nulo quando não é um valor. */
    private static function price(string $text): ?string
    {
        $price = str_replace(['.', ','], ['', '.'], trim($text));
        return preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price) ? $price : null;
    }

    /** GB como a pessoa digita, 1,5, em MB. Nulo quando não é um tamanho. */
    private static function megabytes(string $text): ?int
    {
        $space = str_replace(',', '.', trim($text));
        return preg_match('/^\d{1,5}(\.\d{1,2})?$/', $space) ? (int)round((float)$space * 1024) : null;
    }

    /** Liga a cobrança, guarda as chaves da conta da Moves e mostra quem deve. */
    private function billing(bool $post): void
    {
        $settings = $this->rows('SELECT * FROM platform_settings')[0];
        $missing = function () use (&$settings): array {
            $keys = array_column($this->rows('SELECT name FROM platform_secrets'), 'name');
            return array_keys(array_filter([
                'A chave de acesso do Mercado Pago' => !in_array('mp_token', $keys, true), 'A assinatura secreta dos avisos' => !in_array('mp_secret', $keys, true),
                'PLATFORM_SIGNUP_HOST no .env, o endereço da página da mensalidade' => Central::signupHost() === '',
                'PLATFORM_MAIL_HOST e PLATFORM_MAIL_FROM no .env, para avisar antes de fechar uma loja' => !Mailer::ready(),
                'O contato, na tela Cadastro' => !$settings->contact,
            ]));
        };
        if ($post) {
            $this->attempt('/cobranca', function () use ($missing): void {
                $grace = trim($this->input('grace_days'));
                if (!ctype_digit($grace) || (int)$grace > 60) {
                    throw new PlatformException('A tolerância vai de 0 a 60 dias.');
                }
                foreach (['mp_token', 'mp_secret'] as $name) {
                    if (($value = trim($this->input($name))) !== '') {
                        if (!preg_match('/^[\x21-\x7e]{16,300}$/', $value)) {
                            throw new PlatformException('Confira a chave: ela não tem espaços e vem inteira do Mercado Pago.');
                        }
                        $sealed = Vault::seal($value);
                        // Sem "ON DUPLICATE KEY": ele pede licença de leitura, e esta tela não lê as chaves.
                        in_array($name, array_column($this->rows('SELECT name FROM platform_secrets'), 'name'), true)
                            ? $this->write('UPDATE platform_secrets SET value=? WHERE name=?', [$sealed, $name])
                            : $this->write('INSERT INTO platform_secrets (name, value) VALUES (?, ?)', [$name, $sealed]);
                    }
                }
                $open = $this->input('billing_on') === '1';
                $left = $missing();
                $this->write('UPDATE platform_settings SET billing_on=?, grace_days=? WHERE id=1', [$open && !$left ? 1 : 0, (int)$grace]);
                if ($open && $left) {
                    throw new PlatformException('Os dados foram salvos, mas a cobrança continua desligada.');
                }
            });
            $this->back('/cobranca', 'Cobrança salva.', 'success');
        }
        $this->view('billing', [
            'title' => 'Cobrança', 'app' => 'billing', 'settings' => $settings, 'missing' => $missing(), 'keys' => array_column($this->rows('SELECT name FROM platform_secrets'), 'name'),
            'hook' => Central::signupHost() !== '' ? Env::get('PLATFORM_SCHEME', 'https') . '://' . Central::signupHost() . '/webhooks/mercadopago' : null,
            'late' => $this->rows("SELECT slug, name, status, paid_until FROM tenants WHERE trial_ends_on IS NULL AND paid_until<CURDATE() AND (status='active' OR closed_by='late') ORDER BY paid_until LIMIT 50"),
            'troubles' => $this->rows("SELECT t.slug, t.name, s.status, s.message FROM subscriptions s JOIN tenants t ON t.id=s.tenant_id WHERE s.message IS NOT NULL AND s.id=(SELECT MAX(l.id) FROM subscriptions l WHERE l.tenant_id=s.tenant_id) ORDER BY s.id DESC LIMIT 20"),
            'invoices' => $this->rows('SELECT t.slug, t.name, i.amount, i.status, i.due_on, i.actor FROM invoices i JOIN tenants t ON t.id=i.tenant_id ORDER BY i.due_on DESC, i.id DESC LIMIT 30'),
        ]);
    }

    /** Quem abre o cadastro público, por quantos dias é o teste e quem está no meio do caminho. */
    private function signups(bool $post): void
    {
        $settings = $this->rows('SELECT * FROM platform_settings')[0];
        if ($post) {
            $this->attempt('/cadastro', function () use ($settings): void {
                $days = trim($this->input('trial_days'));
                if ($days !== '' && (!ctype_digit($days) || (int)$days < 1 || (int)$days > 365)) {
                    throw new PlatformException('Os dias de teste vão de 1 a 365.');
                }
                $links = [];
                foreach (['terms_url' => 'dos termos de uso', 'privacy_url' => 'da política de privacidade'] as $field => $label) {
                    $links[$field] = trim($this->input($field)) ?: null;
                    if ($links[$field] !== null && (strlen($links[$field]) > 255 || !preg_match('~^https://[^\s"<>]+$~', $links[$field]))) {
                        throw new PlatformException("O endereço {$label} precisa começar com https://");
                    }
                }
                $settings->trial_days = $days === '' ? null : (int)$days;
                $settings->contact = mb_substr(trim($this->input('contact')), 0, 190) ?: null;
                [$settings->terms_url, $settings->privacy_url] = array_values($links);
                $open = $this->input('signup_open') === '1';
                $missing = Signup::missing($settings);
                $this->write('UPDATE platform_settings SET signup_open=?, trial_days=?, contact=?, terms_url=?, privacy_url=? WHERE id=1', [$open && !$missing ? 1 : 0, $settings->trial_days, $settings->contact, $settings->terms_url, $settings->privacy_url]);
                if ($open && $missing) {
                    throw new PlatformException('Os dados foram salvos, mas o cadastro continua fechado. Falta: ' . implode('; ', $missing) . '.');
                }
            });
            $this->back('/cadastro', 'Cadastro salvo.', 'success');
        }
        $this->view('signups', [
            'title' => 'Cadastro', 'app' => 'signups', 'settings' => $settings, 'missing' => Signup::missing($settings), 'host' => Central::signupHost(),
            'signups' => $this->rows("SELECT name, email, slug, status, message, created_at FROM signups WHERE status<>'done' ORDER BY id DESC LIMIT 50"),
        ]);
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

    /** @param array<string,mixed> $data */
    private function view(string $name, array $data): void
    {
        $data += ['admin' => $this->admin, 'app' => '', 'fresh' => $this->admin ? (int)$this->rows("SELECT COUNT(*) total FROM leads WHERE status='new'")[0]->total : 0, 'flash' => $_SESSION['flash'] ?? null, 'csrf' => '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">'];
        unset($_SESSION['flash']);
        $this->screen('layout', $name, $data);
    }

    private function missing(): void
    {
        http_response_code(404);
        $this->view('missing', ['title' => 'Página não encontrada']);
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