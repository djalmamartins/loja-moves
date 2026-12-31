<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** Cria lojas e muda a situação delas. Só pela linha de comando, com o usuário de administração do banco. */
final class Provisioner
{
    /** Endereços que a Moves pode querer para si. */
    private const RESERVED = ['admin', 'ajuda', 'api', 'app', 'assinar', 'blog', 'central', 'cdn', 'conta', 'email', 'ftp', 'imap', 'loja', 'mail', 'moves', 'moveshop', 'painel', 'pop', 'smtp', 'status', 'suporte', 'teste', 'www'];

    private PDO $pdo;
    /** Quem pediu, para o histórico da loja. */
    public string $actor = 'linha de comando';

    /** @param callable(string):void $say */
    public function __construct(private $say)
    {
        $this->pdo = Central::admin();
    }

    /** Cria ou atualiza o banco central e o usuário de leitura que o site usa. */
    public function prepare(): void
    {
        $user = Env::get('PLATFORM_DB_USER');
        $pass = Env::get('PLATFORM_DB_PASS');
        if (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $user) || strlen($pass) < 12) {
            throw new PlatformException('Defina PLATFORM_DB_USER e uma PLATFORM_DB_PASS com pelo menos 12 caracteres no .env.');
        }
        if ($user === Env::admin('PLATFORM_ADMIN_USER')) {
            throw new PlatformException('PLATFORM_DB_USER precisa ser diferente do usuário de administração: ele só lê.');
        }
        Vault::open(Vault::seal('teste'));
        $name = Central::name();
        $this->pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->central();
        Migrator::run($this->pdo, dirname(__DIR__, 2) . '/database/platform', 'apply', $this->say);
        $this->user($user, $pass);
        foreach (['tenants', 'tenant_domains', 'plans'] as $table) {
            $this->pdo->exec("GRANT SELECT ON `{$name}`.`{$table}` TO {$this->account($user)}");
        }
        $attempts = 'SELECT, INSERT, UPDATE, DELETE ON `platform_attempts`';
        foreach (['painel' => [
            'SELECT (id, slug, name, status, profile, model, owner_email, plan_id, trial_ends_on, paid_until, late_since, closed_by, created_at), UPDATE (plan_id, trial_ends_on, trial_notice, paid_until, late_since) ON `tenants`', 'SELECT ON `tenant_domains`', 'SELECT, INSERT ON `tenant_events`',
            'SELECT, INSERT, UPDATE, DELETE ON `tenant_requests`', 'SELECT, INSERT, UPDATE ON `plans`', 'SELECT, UPDATE ON `platform_admins`', 'SELECT, UPDATE ON `platform_settings`',
            'SELECT (id, status, name, email, slug, reserved, message, created_at), UPDATE (status, reserved, payload) ON `signups`', $attempts,
            'SELECT (name), INSERT, UPDATE ON `platform_secrets`', 'SELECT, UPDATE (status, next_plan_id, tries, next_at) ON `subscriptions`', 'SELECT, INSERT ON `invoices`',
        ], 'cadastro' => [
            'SELECT (id, slug) ON `tenants`', 'SELECT ON `tenant_domains`', 'SELECT ON `plans`', 'SELECT ON `platform_settings`', 'SELECT, INSERT, UPDATE ON `signups`', $attempts,
        ], 'conta' => [
            'SELECT (id, slug, name, owner_email, status, plan_id, trial_ends_on, paid_until, late_since, closed_by) ON `tenants`', 'SELECT ON `plans`', 'SELECT ON `platform_settings`', 'SELECT ON `platform_secrets`',
            'SELECT, INSERT, UPDATE ON `subscriptions`', 'SELECT ON `invoices`', 'INSERT ON `billing_notices`', $attempts,
        ]] as $role => $grants) {
            $screen = Central::roleUser($role);
            $this->user($screen, Central::rolePassword($role));
            foreach ($grants as $grant) {
                $this->pdo->exec('GRANT ' . str_replace(' ON `', " ON `{$name}`.`", $grant) . " TO {$this->account($screen)}");
            }
        }
        ($this->say)('Banco central pronto.');
    }

    /** Registra a loja e cria banco, usuário e pastas. Rodar de novo continua de onde parou. */
    public function create(string $slug, string $name, string $email, string $domain, string $profile, ?string $model): Tenant
    {
        $name = trim($name);
        self::check($slug, $name, $email);
        if (!preg_match('/^[a-z0-9-]+$/', $profile) || !is_file(dirname(__DIR__, 2) . "/config/lojas/{$profile}.php")) {
            throw new PlatformException("Perfil não encontrado em config/lojas: {$profile}");
        }
        $host = self::validHost($domain);
        $this->central();

        $tenant = Tenants::bySlug($slug, $this->pdo);
        if ($tenant && $tenant->status !== Tenant::CREATING) {
            throw new PlatformException("Já existe uma loja com o nome curto {$slug}.");
        }
        if ($tenant && $tenant->domain !== $host) {
            throw new PlatformException("A criação de {$slug} ficou pela metade com o endereço {$tenant->domain}. Use o mesmo endereço para continuar.");
        }
        if ($tenant) {
            $this->pdo->prepare('UPDATE tenants SET name=?, owner_email=?, profile=?, model=? WHERE id=?')->execute([$name, $email, $profile, $model, $tenant->id]);
        } else {
            $tenant = $this->register($slug, $name, $email, $host, $profile, $model);
        }

        $this->pdo->exec("CREATE DATABASE IF NOT EXISTS `{$tenant->database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->user($tenant->user, $tenant->password());
        // No GRANT o sublinhado é curinga: sem a barra, loja_a alcançaria também o banco lojaXa.
        $this->pdo->exec('GRANT ALL PRIVILEGES ON `' . str_replace('_', '\\_', $tenant->database) . "`.* TO {$this->account($tenant->user)}");
        $this->folders($tenant);
        return $tenant;
    }

    private function register(string $slug, string $name, string $email, string $host, string $profile, ?string $model): Tenant
    {
        $prefix = Env::get('PLATFORM_DB_PREFIX', 'moveshop_');
        if (!preg_match('/^[a-z0-9_]{1,16}$/', $prefix)) {
            throw new PlatformException('PLATFORM_DB_PREFIX aceita até 16 letras minúsculas, números e sublinhados.');
        }
        $database = $prefix . str_replace('-', '_', $slug);
        $exists = $this->pdo->prepare('SELECT 1 FROM information_schema.schemata WHERE schema_name=?');
        $exists->execute([$database]);
        // Um banco que já existe pode ser de outra coisa: nunca é aproveitado.
        if ($database === Central::name() || $exists->fetchColumn()) {
            throw new PlatformException("O banco {$database} já existe e não é desta loja. Escolha outro nome curto.");
        }
        $taken = $this->pdo->prepare('SELECT 1 FROM tenant_domains WHERE host=?');
        $taken->execute([$host]);
        if ($taken->fetchColumn()) {
            throw new PlatformException("O endereço {$host} já é de outra loja.");
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO tenants (slug, name, profile, model, owner_email, db_name, db_user, db_pass, app_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                $slug, $name, $profile, $model, $email, $database, $prefix . bin2hex(random_bytes(6)), Vault::seal(bin2hex(random_bytes(24))), Vault::seal(bin2hex(random_bytes(32))),
            ]);
            $id = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO tenant_domains (host, tenant_id, is_primary) VALUES (?, ?, 1)')->execute([$host, $id]);
            $this->event($id, 'created', $host);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
        return Tenants::bySlug($slug, $this->pdo);
    }

    /** Abre ou fecha a loja. Nada é apagado. */
    public function status(string $slug, string $status): void
    {
        $tenant = $this->tenant($slug);
        if ($tenant->status === $status) {
            return;
        }
        $this->pdo->prepare('UPDATE tenants SET status=?, closed_by=?, late_since=NULL WHERE id=?')->execute([$status, $status === Tenant::SUSPENDED ? 'team' : null, $tenant->id]);
        $this->event($tenant->id, $status);
    }

    /** Muda a situação só se ela ainda é a esperada. */
    public function change(string $slug, string $from, string $to): void
    {
        if ($this->tenant($slug)->status !== $from) {
            throw new PlatformException($from === Tenant::ACTIVE ? 'Só dá para suspender uma loja que está no ar.' : 'Só dá para reativar uma loja suspensa.');
        }
        if ($to === Tenant::ACTIVE) {
            $over = $this->pdo->prepare('SELECT 1 FROM tenants WHERE slug=? AND trial_ends_on<CURDATE()');
            $over->execute([$slug]);
            if ($over->fetchColumn()) {
                throw new PlatformException('O teste desta loja acabou. Mude a data ou marque como contratada antes de reativar.');
            }
        }
        $this->status($slug, $to);
    }

    /** Põe a loja em teste por tantos dias, a contar de hoje. */
    public function trial(string $slug, int $days): void
    {
        $this->pdo->prepare('UPDATE tenants SET trial_ends_on=DATE_ADD(CURDATE(), INTERVAL ? DAY), trial_notice=0 WHERE id=?')->execute([$days, $this->tenant($slug)->id]);
    }

    /** Fecha sozinha a loja cujo teste ou prazo de pagamento venceu. Quem pagou ou ganhou prazo neste instante continua no ar. */
    public function close(string $slug, string $why): bool
    {
        $over = ['trial' => 'trial_ends_on<CURDATE()', 'late' => 'trial_ends_on IS NULL AND paid_until<CURDATE()'][$why];
        $end = $this->pdo->prepare("UPDATE tenants SET status='suspended', closed_by=? WHERE slug=? AND status='active' AND {$over}");
        $end->execute([$why, $slug]);
        if ($end->rowCount()) {
            $this->actor = $why === 'trial' ? 'fim do teste' : 'cobrança';
            $this->note($slug, $why === 'trial' ? 'trial_ended' : 'late_closed');
        }
        return (bool)$end->rowCount();
    }

    /** Anota no histórico da loja. */
    public function note(string $slug, string $event, ?string $detail = null): void
    {
        $this->event($this->tenant($slug)->id, $event, $detail);
    }

    public function plan(string $slug, ?int $plan): void
    {
        $this->pdo->prepare('UPDATE tenants SET plan_id=? WHERE id=?')->execute([$plan, $this->tenant($slug)->id]);
    }

    /** Acrescenta um endereço à loja. O principal é o que os clientes veem; os outros levam a ele. */
    public function domain(string $slug, string $domain, bool $primary): void
    {
        $tenant = $this->tenant($slug);
        $host = self::validHost($domain);
        $owner = $this->pdo->prepare('SELECT tenant_id FROM tenant_domains WHERE host=?');
        $owner->execute([$host]);
        $owner = $owner->fetchColumn();
        if ($owner !== false && (int)$owner !== $tenant->id) {
            throw new PlatformException("O endereço {$host} já é de outra loja.");
        }
        $this->pdo->beginTransaction();
        try {
            if ($owner === false) {
                $this->pdo->prepare('INSERT INTO tenant_domains (host, tenant_id) VALUES (?, ?)')->execute([$host, $tenant->id]);
            }
            if ($primary) {
                $this->pdo->prepare('UPDATE tenant_domains SET is_primary=(host=?) WHERE tenant_id=?')->execute([$host, $tenant->id]);
            }
            $this->event($tenant->id, $primary ? 'domain_primary' : 'domain_added', $host);
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
        $this->folders($this->tenant($slug));
    }

    /** @return list<Tenant> */
    public function all(): array
    {
        $this->central();
        return Tenants::all($this->pdo);
    }

    private function tenant(string $slug): Tenant
    {
        $this->central();
        return Tenants::bySlug($slug, $this->pdo) ?? throw new PlatformException("Loja não encontrada: {$slug}");
    }

    /** O que dá para conferir antes de mexer em qualquer banco. O painel usa as mesmas regras. */
    public static function check(string $slug, string $name, string $email, string $about = 'Nome curto inválido ou reservado. Use de 3 a 40 letras minúsculas, números e hífens, começando por letra.'): void
    {
        if (!preg_match('/^[a-z](?:[a-z0-9]|-(?=[a-z0-9])){2,39}$/D', $slug) || in_array($slug, self::RESERVED, true)) {
            throw new PlatformException($about);
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new PlatformException('Informe o nome da loja, com até 120 caracteres.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PlatformException('Informe um e-mail válido.');
        }
    }

    public static function validHost(string $domain): string
    {
        $host = Tenants::host($domain) ?: throw new PlatformException('Informe o endereço da loja sem http, por exemplo: minhaloja.com.br');
        if ($host === Central::consoleHost() || $host === Central::signupHost()) {
            throw new PlatformException('Este endereço é da própria Moveshop.');
        }
        return $host;
    }

    /** Monta a loja por dentro e a põe no ar. @param array<string,string> $env */
    public function open(Tenant $tenant, string $name, string $email, string $cpf, ?string $model, array $env = []): void
    {
        [$code] = $this->inside($tenant, 'service/commands/install.php', ["--marca={$name}", "--email={$email}", "--cpf={$cpf}", ...($model ? ["--modelo={$model}"] : [])], $env);
        if ($code !== 0) {
            throw new PlatformException("A criação parou no meio. A loja {$tenant->slug} segue fechada; corrija e tente de novo para continuar.");
        }
        $this->status($tenant->slug, Tenant::ACTIVE);
    }

    /** Roda um comando dentro de uma loja só. @return array{0:int,1:string} código de saída e a última linha escrita */
    public function inside(Tenant $tenant, string $script, array $arguments = [], array $env = [], bool $quiet = false): array
    {
        $root = dirname(__DIR__, 2);
        $process = proc_open([PHP_BINARY, "{$root}/{$script}", ...$arguments], [1 => ['pipe', 'w'], 2 => STDERR], $pipes, $root, ['LOJA' => $tenant->slug] + $env + getenv());
        if (!is_resource($process)) {
            return [1, ''];
        }
        $last = '';
        while (($line = fgets($pipes[1])) !== false) {
            $last = rtrim($line);
            if (!$quiet) {
                ($this->say)($last);
            }
        }
        return [proc_close($process), $last];
    }

    /** Endereço, válido por sete dias, em que o lojista escolhe a senha do painel. */
    public function accessLink(string $slug): string
    {
        $tenant = $this->tenant($slug);
        $email = $this->pdo->prepare('SELECT owner_email FROM tenants WHERE id=?');
        $email->execute([$tenant->id]);
        [$code, $link] = $this->inside($tenant, 'service/commands/access-link.php', [(string)$email->fetchColumn()], [], true);
        if ($code !== 0 || !filter_var($link, FILTER_VALIDATE_URL)) {
            throw new PlatformException('O e-mail do lojista não tem mais conta no painel da loja.');
        }
        return $link;
    }

    private function central(): void
    {
        $this->pdo->exec('USE `' . Central::name() . '`');
    }

    /** Sessões e registros ficam fora do alcance do navegador; hosts/ diz ao .htaccess em que endereço as fotos saem. */
    private function folders(Tenant $tenant): void
    {
        $base = dirname(__DIR__, 2) . '/' . $tenant->storage();
        foreach (['', '/hosts', '/images', '/logs', '/sessions'] as $folder) {
            if (!is_dir($base . $folder) && !mkdir($base . $folder, $folder === '/sessions' ? 0700 : 0755, true)) {
                throw new PlatformException("Não foi possível criar a pasta {$tenant->storage()}{$folder}.");
            }
        }
        $domains = $this->pdo->prepare('SELECT host FROM tenant_domains WHERE tenant_id=?');
        $domains->execute([$tenant->id]);
        foreach ($domains->fetchAll(PDO::FETCH_COLUMN) as $host) {
            touch("{$base}/hosts/{$host}");
        }
    }

    private function user(string $user, string $password): void
    {
        $this->pdo->exec("CREATE USER IF NOT EXISTS {$this->account($user)}");
        $this->pdo->exec("ALTER USER {$this->account($user)} IDENTIFIED BY {$this->pdo->quote($password)}");
    }

    private function account(string $user): string
    {
        return $this->pdo->quote($user) . '@' . $this->pdo->quote(Env::get('PLATFORM_DB_CLIENT', '%'));
    }

    private function event(int $tenantId, string $event, ?string $detail = null): void
    {
        $this->pdo->prepare('INSERT INTO tenant_events (tenant_id, event, detail, actor) VALUES (?, ?, ?, ?)')->execute([$tenantId, $event, $detail, $this->actor]);
    }
}
