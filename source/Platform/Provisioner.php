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
        foreach (['tenants', 'tenant_domains'] as $table) {
            $this->pdo->exec("GRANT SELECT ON `{$name}`.`{$table}` TO {$this->account($user)}");
        }
        ($this->say)('Banco central pronto.');
    }

    /** Registra a loja e cria banco, usuário e pastas. Rodar de novo continua de onde parou. */
    public function create(string $slug, string $name, string $email, string $domain, string $profile, ?string $model): Tenant
    {
        if (!preg_match('/^[a-z](?:[a-z0-9]|-(?=[a-z0-9])){2,39}$/', $slug) || in_array($slug, self::RESERVED, true)) {
            throw new PlatformException('Nome curto inválido ou reservado. Use de 3 a 40 letras minúsculas, números e hífens, começando por letra.');
        }
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new PlatformException('Informe o nome da loja, com até 120 caracteres.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new PlatformException('Informe o e-mail do lojista.');
        }
        if (!preg_match('/^[a-z0-9-]+$/', $profile) || !is_file(dirname(__DIR__, 2) . "/config/lojas/{$profile}.php")) {
            throw new PlatformException("Perfil não encontrado em config/lojas: {$profile}");
        }
        $host = $this->validHost($domain);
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
        $this->pdo->prepare('UPDATE tenants SET status=? WHERE id=?')->execute([$status, $tenant->id]);
        $this->event($tenant->id, $status);
    }

    /** Acrescenta um endereço à loja. O principal é o que os clientes veem; os outros levam a ele. */
    public function domain(string $slug, string $domain, bool $primary): void
    {
        $tenant = $this->tenant($slug);
        $host = $this->validHost($domain);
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

    private function validHost(string $domain): string
    {
        return Tenants::host($domain) ?: throw new PlatformException('Informe o endereço da loja sem http, por exemplo: minhaloja.com.br');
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
        $this->pdo->prepare('INSERT INTO tenant_events (tenant_id, event, detail) VALUES (?, ?, ?)')->execute([$tenantId, $event, $detail]);
    }
}
