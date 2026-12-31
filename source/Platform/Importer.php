<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Services\Shop\Secrets;

/**
 * Traz para a plataforma uma loja que roda numa instalação só dela.
 *
 * A origem é só lida, numa foto única do banco. A cópia leva todas as linhas e os arquivos, troca nos textos o endereço
 * antigo e o caminho das imagens, e só abre depois de cada tabela e cada arquivo conferir com a origem.
 */
final class Importer
{
    private const FOLDERS = ['images', 'medias', 'files'];
    /** Pastas de storage que a loja refaz sozinha ou que não são dela. */
    private const SKIPPED = ['backups', 'cache', 'cert', 'database', 'logs', 'lojas', 'output', 'plataforma', 'sessions', 'temp', 'tmp', 'hosts'];
    /** Tabelas que contam o que já aconteceu ou que não têm endereço: os textos passam como estão. */
    private const VERBATIM = ['app_log', 'app_session', 'module_migrations', 'movesos_schema_migrations', 'movesos_versions', 'shop_credentials', 'system_audit_logs', 'user_two_step', 'users'];
    /** O que não pode mudar enquanto a cópia é feita. */
    private const WATCHED = ['users', 'app_address', 'shop_orders', 'shop_order_items', 'shop_payments', 'shop_products', 'shop_variants', 'shop_settings', 'shop_home_versions', 'shop_credentials'];
    private const TOTALS = ['shop_products' => 'produtos', 'shop_variants' => 'variações', 'shop_orders' => 'pedidos', 'shop_payments' => 'pagamentos', 'users' => 'pessoas com conta', 'shop_product_images' => 'fotos de produto', 'shop_home_versions' => 'versões da página', 'shop_credentials' => 'contas de pagamento, frete e marketplace', 'shop_settings' => 'configurações'];

    private PDO $source;
    private string $folder;
    private array $env;
    /** Endereços antigos, com porta quando houver, que viram o principal. @var list<string> */
    private array $old = [];
    private string $url = '';
    private string $storage = '';

    /** @param callable(string):void $say */
    public function __construct(private readonly Provisioner $shops, private $say)
    {
    }

    /** @param list<string> $hosts o primeiro é o principal; os outros levam a ele */
    public function run(string $folder, string $slug, array $hosts, ?string $name, ?string $email, ?string $server, bool $apply): ?Tenant
    {
        $this->open($folder, $server);
        $settings = $this->source->query('SELECT site_name, site_domain_ssl FROM settings ORDER BY id LIMIT 1')->fetch();
        $name = trim((string)($name ?: ($settings->site_name ?? '')));
        $email = $email ?: (string)$this->source->query('SELECT email FROM users WHERE level>=5 ORDER BY level DESC, id LIMIT 1')->fetchColumn();
        Provisioner::check($slug, $name, $email);
        $hosts = array_values(array_unique(array_map([Provisioner::class, 'validHost'], $hosts)));
        $profile = $this->profile();
        $key = $this->key();
        $this->migrations();
        $this->layouts();

        $this->url = Env::get('PLATFORM_SCHEME', 'https') . "://{$hosts[0]}";
        $this->storage = "storage/lojas/{$slug}";
        foreach ([$this->env['APP_URL'] ?? '', (string)($settings->site_domain_ssl ?? ''), ...array_map(static fn(string $host): string => "http://{$host}", $hosts)] as $address) {
            $parts = parse_url($address);
            if (!empty($parts['host'])) {
                $this->old[] = $parts['host'] . (isset($parts['port']) ? ":{$parts['port']}" : '');
            }
        }
        $this->old = array_values(array_unique($this->old));

        $this->shops->free($slug, $hosts);
        $tables = $this->tables();
        $files = $this->files();
        $bytes = array_sum($files);
        if ($bytes * 1.1 > (float)disk_free_space(dirname(__DIR__, 2))) {
            throw new PlatformException('Não há espaço em disco para copiar os arquivos da loja.');
        }

        $say = $this->say;
        $say("Loja: {$name}, perfil {$profile}, lojista {$email}");
        $say('Endereço: ' . $hosts[0] . (count($hosts) > 1 ? ', recebendo também ' . implode(', ', array_slice($hosts, 1)) : ''));
        // Percorre tudo com as trocas de texto, para a simulação já acusar o que a cópia acusaria.
        $source = $changed = [];
        foreach ($tables as $table => $columns) {
            $source[$table] = $this->read($this->source, $table, $columns, true, function (array $row, int $texts) use (&$changed, $table, $columns): void {
                if ($texts) {
                    $changed[$table] = ($changed[$table] ?? 0) + $texts;
                    $this->fits($table, $columns, $row);
                }
            });
        }
        foreach (self::TOTALS as $table => $label) {
            $say(sprintf('  %6d %s', $source[$table][0] ?? 0, $label));
        }
        $rows = array_sum(array_column($source, 0));
        $say(sprintf('  %6d linhas ao todo, em %d tabelas', $rows, count($tables)));
        $say(sprintf('  %6d arquivos, %s MB', count($files), number_format($bytes / 1048576, 1, ',', '.')));
        $say('Textos com endereço ou caminho de imagem a trocar: ' . ($changed ? implode(', ', array_map(static fn(string $table, int $total): string => "{$table} ({$total})", array_keys($changed), $changed)) : 'nenhum'));

        $worker = (bool)$this->source->query('SELECT IS_USED_LOCK(' . $this->source->quote("loja_worker_{$this->env['DB_NAME']}") . ')')->fetchColumn();
        if (!$apply) {
            $worker && $say('Atenção: o processo de segundo plano da origem está rodando. Pare-o antes de aplicar.');
            $say('Simulação: nada foi gravado. Tire a origem do ar e repita com --aplicar.');
            return null;
        }
        if ($worker) {
            throw new PlatformException('O processo de segundo plano da origem está rodando. Pare-o antes, para nenhum pedido ou e-mail ser tratado duas vezes.');
        }

        $tenant = $this->shops->adopt($slug, $name, $email, $hosts, $profile, $key);
        try {
            $this->copy($tenant, $tables, $source, $files);
        } catch (\Throwable $exception) {
            unset($this->source);
            $this->shops->discard($slug);
            throw new PlatformException("A loja não foi trazida, e nada dela ficou na plataforma. A origem está como estava. Motivo: {$exception->getMessage()}", 0, $exception);
        }
        $say('Tudo conferido com a origem, linha por linha e arquivo por arquivo.');
        $this->shops->note($slug, 'brought', sprintf('%d produtos, %d pedidos, %d pessoas', $source['shop_products'][0], $source['shop_orders'][0], $source['users'][0]));
        $this->shops->status($slug, Tenant::ACTIVE);
        return $tenant;
    }

    private function open(string $folder, ?string $server): void
    {
        $this->folder = realpath($folder) ?: throw new PlatformException("Pasta não encontrada: {$folder}");
        if ($this->folder === realpath(dirname(__DIR__, 2))) {
            throw new PlatformException('A origem precisa ser a pasta da outra instalação, não esta.');
        }
        $file = "{$this->folder}/.env";
        $env = is_file($file) ? (parse_ini_file($file, false, INI_SCANNER_RAW) ?: []) : throw new PlatformException("Não há .env em {$this->folder}.");
        if (($env['PLATFORM_DB_NAME'] ?? '') !== '') {
            throw new PlatformException('A origem já é uma instalação com várias lojas.');
        }
        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $name) {
            $env[$name] = ($env["MOVESOS_{$name}"] ?? '') !== '' ? $env["MOVESOS_{$name}"] : ($env[$name] ?? '');
        }
        if ($server !== null) {
            [$env['DB_HOST'], $env['DB_PORT']] = array_pad(explode(':', $server, 2), 2, '');
        }
        $this->env = $env;
        $this->source = $this->connect();
        $this->snapshot();
        foreach (['settings', 'shop_products', 'shop_orders', 'movesos_schema_migrations'] as $table) {
            if (!$this->source->query('SHOW TABLES LIKE ' . $this->source->quote($table))->fetchColumn()) {
                throw new PlatformException("O banco {$env['DB_NAME']} não é de uma loja Moveshop: falta a tabela {$table}.");
            }
        }
        $odd = $this->source->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type<>'BASE TABLE' UNION ALL SELECT trigger_name FROM information_schema.triggers WHERE trigger_schema=DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
        if ($odd) {
            throw new PlatformException('O banco de origem tem visões ou gatilhos, que este comando não leva: ' . implode(', ', $odd));
        }
    }

    private function connect(): PDO
    {
        $pdo = new PDO('mysql:host=' . ($this->env['DB_HOST'] ?: '127.0.0.1') . ';port=' . (int)($this->env['DB_PORT'] ?: 3306) . ";dbname={$this->env['DB_NAME']};charset=utf8mb4", $this->env['DB_USER'], $this->env['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ]);
        // Datas lidas e escritas no mesmo fuso, e a origem trancada contra escrita nesta conexão.
        $pdo->exec("SET SESSION sql_mode='', time_zone='+00:00'");
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
        return $pdo;
    }

    private function snapshot(): void
    {
        $this->source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->source->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    }

    private function profile(): string
    {
        $profile = ($this->env['STORE_PROFILE'] ?? '') ?: 'loja-da-tribo';
        $here = dirname(__DIR__, 2) . "/config/lojas/{$profile}.php";
        if (!preg_match('/^[a-z0-9-]+$/', $profile) || !is_file($here)) {
            throw new PlatformException("O perfil {$profile} não existe em config/lojas desta instalação.");
        }
        $there = "{$this->folder}/config/lojas/{$profile}.php";
        if (is_file($there) && hash_file('sha256', $there) !== hash_file('sha256', $here)) {
            ($this->say)("Atenção: config/lojas/{$profile}.php está diferente nas duas instalações. Vale o desta.");
        }
        return $profile;
    }

    /** A chave vai junto: com outra, as contas de pagamento, o login em duas etapas e os links já enviados deixariam de valer. */
    private function key(): string
    {
        $sealed = [...$this->source->query('SELECT payload FROM shop_credentials')->fetchAll(PDO::FETCH_COLUMN)];
        if ($this->source->query("SHOW TABLES LIKE 'user_two_step'")->fetchColumn()) {
            $sealed = [...$sealed, ...$this->source->query('SELECT secret FROM user_two_step')->fetchAll(PDO::FETCH_COLUMN)];
        }
        $key = (string)($this->env['APP_KEY'] ?? '');
        if (strlen($key) < 32) {
            if ($sealed) {
                throw new PlatformException('A origem tem dados cifrados, mas a APP_KEY do .env dela está vazia ou curta. Sem a chave certa eles não abrem.');
            }
            return bin2hex(random_bytes(32));
        }
        require_once dirname(__DIR__) . '/Services/Shop/Secrets.php';
        $before = getenv('APP_KEY');
        putenv("APP_KEY={$key}");
        try {
            array_map([Secrets::class, 'unseal'], $sealed);
        } catch (\Throwable) {
            throw new PlatformException('A APP_KEY do .env da origem não abre os dados cifrados do banco. Confira se a pasta e o banco são da mesma loja.');
        } finally {
            putenv($before === false ? 'APP_KEY' : "APP_KEY={$before}");
        }
        return $key;
    }

    /** A origem pode estar atrás desta instalação, nunca à frente nem com um arquivo mudado. */
    private function migrations(): void
    {
        $folder = dirname(__DIR__, 2) . '/database/migrations';
        foreach ($this->source->query('SELECT migration, checksum FROM movesos_schema_migrations')->fetchAll() as $done) {
            if (!is_file("{$folder}/{$done->migration}") || hash_file('sha256', "{$folder}/{$done->migration}") !== $done->checksum) {
                throw new PlatformException("A origem tem a migração {$done->migration}, que esta instalação não tem igual. Atualize esta instalação antes.");
            }
        }
    }

    private function layouts(): void
    {
        $path = 'container/web/loja/layouts-moves';
        foreach (glob("{$this->folder}/{$path}/*/layout.php") ?: [] as $layout) {
            $folder = dirname($layout);
            if (!is_file(dirname(__DIR__, 2) . "/{$path}/" . basename($folder) . '/layout.php')) {
                throw new PlatformException("A origem tem um layout instalado à parte. Instale-o aqui antes: LOJA=uma-loja php service/commands/layout-install.php {$folder}");
            }
        }
    }

    /** @return array<string, array<string, object>> colunas de cada tabela */
    private function tables(): array
    {
        $tables = [];
        foreach ($this->source->query('SELECT table_name AS t, column_name AS name, data_type AS type, character_maximum_length AS size, character_octet_length AS bytes, column_key AS k, extra FROM information_schema.columns WHERE table_schema=DATABASE() ORDER BY table_name, ordinal_position')->fetchAll() as $column) {
            if (stripos((string)$column->extra, 'generated') !== false && stripos((string)$column->extra, 'default_generated') === false) {
                throw new PlatformException("A tabela {$column->t} tem coluna calculada, que este comando não leva.");
            }
            $tables[$column->t][$column->name] = $column;
        }
        return $tables;
    }

    /**
     * Passa por todas as linhas de uma tabela.
     *
     * @param bool $translate troca os endereços e caminhos nos textos
     * @param null|callable(array, int):void $each recebe a linha e quantos textos mudaram
     * @return array{0:int,1:string} quantas linhas e um resumo do conteúdo delas
     */
    private function read(PDO $pdo, string $table, array $columns, bool $translate, ?callable $each = null): array
    {
        $keys = array_keys(array_filter($columns, static fn(object $column): bool => $column->k === 'PRI')) ?: array_keys($columns);
        $texts = in_array($table, self::VERBATIM, true) ? [] : array_keys(array_filter($columns, static fn(object $column): bool => $column->size !== null && $column->type !== 'enum'));
        $quoted = static fn(array $names): string => implode(', ', array_map(static fn(string $name): string => "`{$name}`", $names));
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $statement = $pdo->query("SELECT {$quoted(array_keys($columns))} FROM `{$table}` ORDER BY {$quoted($keys)}", PDO::FETCH_ASSOC);
            $hash = hash_init('sha256');
            $count = 0;
            foreach ($statement as $row) {
                $changed = 0;
                foreach ($translate ? $texts : [] as $name) {
                    if ($row[$name] !== null && ($new = $this->translate($row[$name])) !== $row[$name]) {
                        $row[$name] = $new;
                        $changed++;
                    }
                }
                hash_update($hash, serialize(array_map(static fn(mixed $value): ?string => $value === null ? null : (string)$value, array_values($row))));
                $count++;
                $each && $each($row, $changed);
            }
            $statement->closeCursor();
            return [$count, hash_final($hash)];
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
    }

    /**
     * Endereço antigo vira o principal, e storage/images vira a pasta da loja. Vale também dentro de JSON, com \/.
     * Endereço de e-mail e site de fora ficam como estão.
     */
    private function translate(string $text): string
    {
        if (!str_contains($text, 'storage') && !str_contains($text, 'http')) {
            return $text;
        }
        $old = implode('|', array_map(static fn(string $host): string => preg_quote($host, '~'), $this->old));
        $text = (string)preg_replace_callback('~(?:(https?:(?:\\\\?/){2}[^/\\\\"\'\s<>]+)|(?<![\w.%-]))(\\\\?/)storage\\\\?/(images|medias)(?=\\\\?/)~i', function (array $match) use ($old): string {
            // Só mexe no caminho solto ou no que vem depois de um endereço da própria loja.
            if ($match[1] !== '' && !preg_match("~(?:/)(?:{$old})$~i", $match[1])) {
                return $match[0];
            }
            return $match[1] . $match[2] . str_replace('/', $match[2], $this->storage) . $match[2] . $match[3];
        }, $text);
        return (string)preg_replace_callback("~https?:(\\\\?/){2}(?:{$old})(?![\\w:-]|\\.\\w)~i", fn(array $match): string => str_replace('/', $match[1], $this->url), $text);
    }

    private function fits(string $table, array $columns, array $row): void
    {
        foreach ($columns as $name => $column) {
            if ($column->size !== null && $row[$name] !== null && (str_contains($column->type, 'text') ? strlen($row[$name]) > $column->bytes : mb_strlen($row[$name]) > $column->size)) {
                throw new PlatformException("Um texto de {$table}.{$name} não cabe mais na coluna com o endereço novo. Encurte-o na origem ou use um nome curto menor.");
            }
        }
    }

    /** @return array<string, int> caminho dentro de storage => tamanho */
    private function files(): array
    {
        $files = [];
        foreach (scandir("{$this->folder}/storage") ?: [] as $name) {
            if (is_dir("{$this->folder}/storage/{$name}") && $name[0] !== '.' && !in_array($name, [...self::FOLDERS, ...self::SKIPPED], true)) {
                ($this->say)("Atenção: storage/{$name} não faz parte da loja e não vai junto.");
            }
        }
        foreach (self::FOLDERS as $name) {
            $base = realpath("{$this->folder}/storage/{$name}");
            if (!$base) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = $name . substr($file->getPathname(), strlen($base));
                if (str_starts_with($path, 'images/cache/') || str_starts_with($file->getFilename(), '.')) {
                    continue;
                }
                if ($file->isLink() || preg_match('/\.(?:php\d?|phtml|phar)$/i', $path)) {
                    ($this->say)("Atenção: {$path} não vai junto, por ser um atalho ou um programa.");
                    continue;
                }
                $files[$path] = $file->getSize();
            }
        }
        return $files;
    }

    private function copy(Tenant $tenant, array $tables, array $source, array $files): void
    {
        $target = new PDO('mysql:host=' . Central::host() . ';port=' . Central::port() . ";dbname={$tenant->database};charset=utf8mb4", $tenant->user, $tenant->password(), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ]);
        $target->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO', time_zone='+00:00', foreign_key_checks=0, unique_checks=0");
        ($this->say)('Copiando o banco...');
        foreach ($tables as $table => $columns) {
            $target->exec($this->source->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1]);
        }
        $names = static fn(array $columns): string => '`' . implode('`, `', array_keys($columns)) . '`';
        foreach ($tables as $table => $columns) {
            $rows = [];
            $size = 0;
            $flush = static function () use (&$rows, &$size, $target, $table, $columns, $names): void {
                if ($rows) {
                    $target->exec("INSERT INTO `{$table}` ({$names($columns)}) VALUES " . implode(', ', $rows));
                    [$rows, $size] = [[], 0];
                }
            };
            $this->read($this->source, $table, $columns, true, static function (array $row) use (&$rows, &$size, $target, $flush): void {
                $rows[] = '(' . implode(', ', array_map(static fn(mixed $value): string => $value === null ? 'NULL' : $target->quote((string)$value), $row)) . ')';
                $size += strlen(end($rows));
                if ($size > 500000 || count($rows) >= 500) {
                    $flush();
                }
            });
            $flush();
        }
        $this->source->exec('COMMIT');

        ($this->say)('Copiando os arquivos...');
        $to = dirname(__DIR__, 2) . '/' . $tenant->storage();
        foreach ($files as $path => $bytes) {
            $from = "{$this->folder}/storage/{$path}";
            if (!is_dir(dirname("{$to}/{$path}"))) {
                mkdir(dirname("{$to}/{$path}"), 0755, true);
            }
            if (!copy($from, "{$to}/{$path}") || hash_file('sha256', $from) !== hash_file('sha256', "{$to}/{$path}")) {
                throw new PlatformException("O arquivo {$path} não foi copiado direito.");
            }
            touch("{$to}/{$path}", (int)filemtime($from));
        }

        ($this->say)('Conferindo...');
        foreach ($tables as $table => $columns) {
            if ($this->read($target, $table, $columns, false) !== $source[$table]) {
                throw new PlatformException("A tabela {$table} não confere com a origem.");
            }
        }
        $broken = $this->orphans($target);
        if ($broken) {
            ($this->say)('Atenção: já na origem há linhas ligadas a algo que não existe mais em ' . implode(', ', $broken) . '.');
        }
        $this->snapshot();
        foreach (array_intersect(self::WATCHED, array_keys($tables)) as $table) {
            if ($this->read($this->source, $table, $tables[$table], true) !== $source[$table]) {
                throw new PlatformException("A origem mudou durante a cópia, em {$table}. Tire a loja de origem do ar e repita.");
            }
        }
        $this->source->exec('COMMIT');

        [$code] = $this->shops->inside($tenant, 'service/commands/database-migrate.php', ['apply'], [], true);
        if ($code !== 0) {
            throw new PlatformException('As migrações não entraram no banco copiado.');
        }
        foreach ($source as $table => [$count]) {
            if ((int)$target->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() < $count) {
                throw new PlatformException("A atualização do banco tirou linhas de {$table}.");
            }
        }
    }

    /** @return list<string> */
    private function orphans(PDO $target): array
    {
        $broken = [];
        foreach ($target->query('SELECT table_name AS t, column_name AS c, referenced_table_name AS rt, referenced_column_name AS rc FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND referenced_table_name IS NOT NULL')->fetchAll() as $link) {
            if ($target->query("SELECT 1 FROM `{$link->t}` a LEFT JOIN `{$link->rt}` b ON b.`{$link->rc}`=a.`{$link->c}` WHERE a.`{$link->c}` IS NOT NULL AND b.`{$link->rc}` IS NULL LIMIT 1")->fetchColumn()) {
                $broken[] = "{$link->t}.{$link->c}";
            }
        }
        return $broken;
    }
}
