<?php

declare(strict_types=1);

namespace Source\Services\Shop\Import;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Db;
use Source\Services\Shop\Jobs;
use Source\Services\Shop\Money;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Stock;
use Source\Services\Shop\Store;
use Source\Support\AppLogger;
use Source\Support\Upload;

/**
 * Traz produtos ou contatos de outra plataforma.
 *
 * O arquivo é lido e conferido na hora, sem tocar na loja. Depois do sim da pessoa, o processo de segundo plano grava aos poucos:
 * cada produto é uma transação, então parar no meio não deixa nada pela metade nem repete o que já entrou.
 */
final class Imports
{
    public const PIECE = 1048576;
    public const STATES = ['ready' => 'Pronto', 'blocked' => 'Com erro', 'done' => 'Entrou', 'skipped' => 'Ficou de fora', 'failed' => 'Não entrou', 'undone' => 'Desfeito', 'kept' => 'Mantido'];
    /** Tempo de cada volta do segundo plano, para não segurar pagamentos e avisos. */
    private const BUDGET = 20;
    private const PHOTO_TRIES = 3;
    private const KEEP_FILE_DAYS = 7;

    // Envio do arquivo, em pedaços: o limite de envio do servidor costuma ser menor que a planilha

    public static function start(int $userId, string $name, int $size): string
    {
        if (!preg_match('/\.(csv|txt|xlsx|xls)$/i', $name)) {
            throw new ShopException('Envie uma planilha CSV ou XLSX.');
        }
        if ($size < 1 || $size > Sheet::MAX_BYTES) {
            throw new ShopException($size < 1 ? 'O arquivo está vazio.' : 'O arquivo passa de 20 MB. Divida em partes.');
        }
        foreach (glob(self::folder() . "/{$userId}-*.part") ?: [] as $old) {
            @unlink($old);
        }
        $token = bin2hex(random_bytes(16));
        file_put_contents(self::part($userId, $token), '');
        return $token;
    }

    /** @return int quanto do arquivo já chegou */
    public static function piece(int $userId, string $token, int $offset, string $bytes): int
    {
        $file = self::part($userId, $token);
        $handle = @fopen($file, 'r+b') ?: throw new ShopException('O envio expirou. Escolha o arquivo de novo.');
        flock($handle, LOCK_EX);
        $have = (int)fstat($handle)['size'];
        if ($offset === $have && $bytes !== '') {
            if ($have + strlen($bytes) > Sheet::MAX_BYTES) {
                throw new ShopException('O arquivo passa de 20 MB. Divida em partes.');
            }
            fseek($handle, $have);
            fwrite($handle, $bytes);
            fflush($handle);
            $have += strlen($bytes);
        }
        fclose($handle);
        return $have;
    }

    /** Lê o arquivo que acabou de chegar e abre a conferência. */
    public static function open(int $userId, string $token, string $name, string $kind): int
    {
        $part = self::part($userId, $token);
        if (!is_file($part)) {
            throw new ShopException('O envio expirou. Escolha o arquivo de novo.');
        }
        return self::read($part, $name, $kind, $userId);
    }

    public static function read(string $file, string $name, string $kind, ?int $userId): int
    {
        $kind = $kind === 'contacts' ? 'contacts' : 'products';
        [$header] = self::header($kind, $file);
        $platform = Formats::platform($header);
        $stored = bin2hex(random_bytes(16)) . '.planilha';
        rename($file, self::folder() . "/{$stored}");
        $id = Db::insert('shop_imports', [
            'kind' => $kind, 'platform' => $platform, 'file_name' => mb_substr(basename($name), 0, 190), 'file_path' => $stored, 'header_json' => self::json($header), 'mapping_json' => self::json((object)Formats::map($kind, $platform, $header)),
            'choices_json' => self::json(['visibility' => 'draft', 'existing' => 'skip', 'unlimited' => 0, 'old_path' => Formats::oldPath($platform), 'weight_unit' => '', 'options' => (object)[]]), 'user_id' => $userId,
        ]);
        self::analyse($id);
        return $id;
    }

    /** O cabeçalho pode não ser a primeira linha: vale a primeira, entre as dez do começo, com dois nomes conhecidos. @return array{0:list<string>,1:int} */
    private static function header(string $kind, string $file): array
    {
        $best = null;
        $seen = 0;
        foreach (Sheet::rows($file) as $line => $cells) {
            $filled = count(array_filter($cells, static fn(string $cell): bool => $cell !== ''));
            if (count(Formats::map($kind, Formats::platform($cells), $cells)) >= 2) {
                return [$cells, $line];
            }
            $best ??= $filled >= 2 ? [$cells, $line] : null;
            if (++$seen >= 10) {
                break;
            }
        }
        return $best ?? throw new ShopException('Não achei colunas nesta planilha. A primeira linha precisa ter os nomes, como Nome e Preço.');
    }

    /** Refaz a leitura com as colunas escolhidas. Só mexe na conferência. */
    public static function analyse(int $id): void
    {
        self::roomy();
        $import = self::find($id) ?? throw new ShopException('Esta importação não existe mais.');
        if ($import->status !== 'review' || !$import->file_path || !is_file($file = self::folder() . "/{$import->file_path}")) {
            throw new ShopException('O arquivo desta importação já foi apagado. Envie de novo.');
        }
        [$header, $top] = self::header($import->kind, $file);
        $rows = (static function () use ($file, $top): \Generator {
            foreach (Sheet::rows($file) as $line => $cells) {
                if ($line > $top) {
                    yield $line => $cells;
                }
            }
        })();
        $reading = new Reading($import->platform, $header, $import->mapping, (string)$import->choices['weight_unit']);
        Db::transaction(static function () use ($import, $reading, $rows): void {
            Db::run('DELETE FROM shop_import_items WHERE import_id=:id', ['id' => $import->id]);
            $names = [];
            if (!self::missing($import)) {
                $batch = [];
                foreach ($import->kind === 'contacts' ? $reading->contacts($rows) : $reading->products($rows) as $item) {
                    foreach ($item['data']['variants'] ?? [] as $variant) {
                        $names += array_fill_keys(array_keys($variant['options']), true);
                    }
                    $batch[] = $item;
                    if (count($batch) === 200) {
                        self::keep($import, $batch);
                        $batch = [];
                    }
                }
                self::keep($import, $batch);
            }
            $known = array_keys(Store::profile('options', []));
            $options = [];
            foreach (array_keys($names) as $name) {
                $same = array_filter($known, static fn(string $own): bool => str_slug($own) === str_slug((string)$name));
                $options[$name] = $import->choices['options'][$name] ?? (reset($same) ?: $name);
            }
            self::set((int)$import->id, ['choices_json' => self::json(['options' => (object)$options] + $import->choices)]);
        });
    }

    /** @param list<array> $batch */
    private static function keep(object $import, array $batch): void
    {
        if (!$batch) {
            return;
        }
        $known = $import->kind === 'products' ? self::known($import, $batch) : [];
        $values = [];
        $params = [];
        foreach ($batch as $i => $item) {
            $blocked = in_array('erro', array_column($item['problems'], 0), true);
            $values[] = "(:import, :l{$i}, :r{$i}, :n{$i}, :d{$i}, :p{$i}, :w{$i}, :s{$i}, :k{$i})";
            $params += [
                "l{$i}" => $item['line'], "r{$i}" => $item['ref'], "n{$i}" => $item['name'], "d{$i}" => self::json($item['data']), "p{$i}" => $item['problems'] ? self::json(array_slice($item['problems'], 0, 200)) : null,
                "w{$i}" => (int)(bool)$item['problems'], "s{$i}" => $blocked ? 'blocked' : 'ready', "k{$i}" => $known[$i] ?? null,
            ];
        }
        Db::run('INSERT INTO shop_import_items (import_id, line, ref, name, data, problems, warned, state, known_id) VALUES ' . implode(',', $values), ['import' => $import->id] + $params);
    }

    /** Produtos que já estão na loja: pelo SKU ou porque vieram da mesma plataforma numa importação anterior. @return array<int,int> */
    private static function known(object $import, array $batch): array
    {
        $skus = $refs = [];
        foreach ($batch as $i => $item) {
            foreach ($item['data']['variants'] as $variant) {
                $variant['sku'] === '' || $skus[$variant['sku']] = $i;
            }
            self::lasting($import, $item['ref']) && $refs[mb_strtolower($item['ref'])] = $i;
        }
        $found = [];
        foreach (self::in('SELECT i.ref, i.target_id FROM shop_import_items i JOIN shop_imports m ON m.id=i.import_id AND m.platform=' . self::quoted($import->platform) . " JOIN shop_products p ON p.id=i.target_id WHERE i.state='done' AND i.ref IN ", array_keys($refs)) as $row) {
            $i = $refs[mb_strtolower($row->ref)] ?? null;
            $i === null || $found[$i] = (int)$row->target_id;
        }
        foreach (self::in('SELECT sku, product_id FROM shop_variants WHERE sku IN ', array_keys($skus)) as $row) {
            $i = $skus[mb_strtoupper($row->sku)] ?? null;
            $i === null || $found[$i] = (int)$row->product_id;
        }
        return $found;
    }

    /** O número da linha não identifica o produto na próxima planilha. */
    private static function lasting(object $import, string $ref): bool
    {
        return $import->platform !== 'outra' && !preg_match('/^(linha-|pai )/', $ref);
    }

    private static function quoted(string $platform): string
    {
        return isset(Formats::PLATFORMS[$platform]) ? "'{$platform}'" : "''";
    }

    /** @return list<object> */
    private static function in(string $sql, array $values): array
    {
        if (!$values) {
            return [];
        }
        $params = [];
        foreach (array_values($values) as $i => $value) {
            $params["in{$i}"] = (string)$value;
        }
        return Db::all($sql . '(:' . implode(',:', array_keys($params)) . ')', $params);
    }

    // Conferência

    public static function find(int $id): ?object
    {
        $import = Db::one("SELECT i.*, CONCAT(u.first_name,' ',u.last_name) author FROM shop_imports i LEFT JOIN users u ON u.id=i.user_id WHERE i.id=:id", ['id' => $id]);
        if ($import) {
            $import->header = json_decode($import->header_json, true) ?: [];
            $import->mapping = array_filter(json_decode($import->mapping_json, true) ?: [], 'is_string');
            $import->choices = json_decode($import->choices_json, true) ?: [];
        }
        return $import;
    }

    /** @return list<object> */
    public static function history(int $limit = 20): array
    {
        return Db::all("SELECT i.*, CONCAT(u.first_name,' ',u.last_name) author, (SELECT COUNT(*) FROM shop_import_items t WHERE t.import_id=i.id) items, (SELECT COUNT(*) FROM shop_import_items t WHERE t.import_id=i.id AND t.state='done') done
            FROM shop_imports i LEFT JOIN users u ON u.id=i.user_id ORDER BY i.id DESC LIMIT " . $limit);
    }

    /** Colunas sem as quais não há o que ler. @return list<string> */
    public static function missing(object $import): array
    {
        $fields = Formats::fields($import->kind);
        return array_values(array_map(static fn(string $field): string => $fields[$field], array_diff($import->kind === 'contacts' ? ['email', 'accepts'] : ['name', 'price'], $import->mapping)));
    }

    /** @param array<int|string,mixed> $typed coluna => campo */
    public static function remap(int $id, array $typed, string $platform, string $weightUnit): void
    {
        $import = self::reviewing($id);
        $fields = Formats::fields($import->kind);
        $map = [];
        foreach (array_keys($import->header) as $column) {
            $field = $typed[$column] ?? '';
            if (!is_string($field) || !isset($fields[$field])) {
                continue;
            }
            if (in_array($field, $map, true) && !in_array($field, Formats::MANY, true)) {
                throw new ShopException("Duas colunas estão como {$fields[$field]}. Escolha só uma.");
            }
            $map[$column] = $field;
        }
        $platform = isset(Formats::PLATFORMS[$platform]) ? $platform : $import->platform;
        if ($platform !== $import->platform && $map === $import->mapping) {
            $map = Formats::map($import->kind, $platform, $import->header);
        }
        $choices = ['weight_unit' => in_array($weightUnit, ['kg', 'g', 'lbs', 'oz'], true) ? $weightUnit : ''] + $import->choices;
        if ($platform !== $import->platform) {
            $choices['old_path'] = Formats::oldPath($platform);
        }
        self::set($id, ['platform' => $platform, 'mapping_json' => self::json((object)$map), 'choices_json' => self::json(['options' => (object)($choices['options'] ?? [])] + $choices)]);
        self::analyse($id);
    }

    /** @return object{items:int,ready:int,blocked:int,warned:int,known:int,variants:int,photos:int,categories:list<string>,unlimited:int,draft:int,urls:int,room:?int} */
    public static function summary(object $import): object
    {
        $sum = (object)['items' => 0, 'ready' => 0, 'blocked' => 0, 'warned' => 0, 'known' => 0, 'variants' => 0, 'photos' => 0, 'categories' => [], 'unlimited' => 0, 'draft' => 0, 'urls' => 0, 'room' => PlanLimits::room()];
        $paths = [];
        for ($last = 0; $rows = Db::all('SELECT id, state, warned, known_id, data, ref FROM shop_import_items WHERE import_id=:i AND id>:l ORDER BY id LIMIT 500', ['i' => $import->id, 'l' => $last]);) {
            foreach ($rows as $row) {
                $last = (int)$row->id;
                $sum->items++;
                $sum->blocked += (int)($row->state === 'blocked');
                if ($row->state === 'blocked') {
                    continue;
                }
                $sum->ready++;
                $sum->warned += (int)$row->warned;
                $sum->known += (int)($row->known_id !== null);
                $data = json_decode((string)$row->data, true) ?: [];
                if ($import->kind !== 'products' || $row->known_id) {
                    continue;
                }
                $sum->variants += count($data['variants']);
                $sum->photos += count($data['photos']);
                $sum->draft += (int)!$data['visible'];
                $sum->unlimited += count(array_filter($data['variants'], static fn(array $v): bool => $v['stock'] === null));
                $sum->urls += (int)($data['old_url'] !== '' || ($import->choices['old_path'] !== '' && self::handle($row->ref)));
                foreach ($data['categories'] as $path) {
                    for ($depth = 1; $depth <= count($path); $depth++) {
                        $part = array_slice($path, 0, $depth);
                        $paths[mb_strtolower(implode(' > ', $part))] = $part;
                    }
                }
            }
        }
        foreach ($paths as $path) {
            if (!self::category($path, false)) {
                $sum->categories[] = implode(' > ', $path);
            }
        }
        sort($sum->categories);
        return $sum;
    }

    /** @return array<string,int> problema, sem o que varia => quantos itens */
    public static function problems(int $id): array
    {
        $counts = [];
        foreach (Db::all('SELECT problems FROM shop_import_items WHERE import_id=:i AND problems IS NOT NULL', ['i' => $id]) as $row) {
            foreach (array_unique(array_map(static fn(array $p): string => "{$p[0]}|" . preg_replace(['/^(O SKU) .+ (está repetido)\..*/', '/^(Variação repetida): .*/', '/ \([^)]*\)/'], ['$1 $2 e ganha um número no fim.', '$1.', ''], $p[2]), json_decode($row->problems, true) ?: [])) as $key) {
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        arsort($counts);
        return $counts;
    }

    /** Tudo o que não entrou ou pede atenção, para abrir ao lado da planilha original. @return \Generator<list<mixed>> */
    public static function report(int $id): \Generator
    {
        yield ['Linha', 'Item', 'Tipo', 'O que aconteceu'];
        for ($last = 0; $rows = Db::all('SELECT * FROM shop_import_items WHERE import_id=:i AND id>:l AND (problems IS NOT NULL OR note IS NOT NULL) ORDER BY id LIMIT 500', ['i' => $id, 'l' => $last]);) {
            foreach ($rows as $row) {
                $last = (int)$row->id;
                foreach (json_decode((string)$row->problems, true) ?: [] as [$type, $line, $text]) {
                    yield [$line, $row->name, $type === 'erro' ? 'Erro' : 'Aviso', $text];
                }
                if ($row->note !== null) {
                    yield [$row->line, $row->name, self::STATES[$row->state], $row->note];
                }
            }
        }
        foreach (Db::all("SELECT f.url, f.error, t.line, t.name FROM shop_import_photos f JOIN shop_import_items t ON t.id=f.item_id WHERE f.import_id=:i AND f.state='failed' ORDER BY f.id", ['i' => $id]) as $row) {
            yield [$row->line, $row->name, 'Foto', "{$row->error} {$row->url}"];
        }
    }

    // Gravação

    /** @param array{visibility?:mixed,existing?:mixed,unlimited?:mixed,old_path?:mixed,options?:mixed,declared?:mixed} $typed */
    public static function run(int $id, array $typed, int $userId): void
    {
        Db::transaction(static function () use ($id, $typed, $userId): void {
            $import = self::reviewing($id);
            if (!Db::value("SELECT 1 FROM shop_import_items WHERE import_id=:i AND state='ready' LIMIT 1", ['i' => $id])) {
                throw new ShopException('Não há nada pronto para entrar. Corrija os erros na planilha e envie de novo.');
            }
            $choices = $import->choices;
            if ($import->kind === 'contacts') {
                if (empty($typed['declared'])) {
                    throw new ShopException('Marque a declaração sobre a lista de contatos.');
                }
                $choices['declared_by'] = $userId;
            } else {
                $choices['visibility'] = ($typed['visibility'] ?? '') === 'file' ? 'file' : 'draft';
                $choices['existing'] = ($typed['existing'] ?? '') === 'update' ? 'update' : 'skip';
                $choices['unlimited'] = is_scalar($typed['unlimited'] ?? null) ? max(0, min(1000000, (int)$typed['unlimited'])) : 0;
                $path = is_string($typed['old_path'] ?? null) ? trim($typed['old_path']) : '';
                if ($path !== '' && !preg_match('~^/[\w/.-]{0,100}$~', $path)) {
                    throw new ShopException('O começo do endereço antigo precisa ser como /produtos/.');
                }
                $choices['old_path'] = $path === '' ? '' : rtrim($path, '/') . '/';
                $choices['options'] = self::optionChoices($choices['options'], (array)($typed['options'] ?? []));
                self::addOptions($id, $choices['options']);
            }
            self::set($id, ['status' => 'running', 'started_at' => date('Y-m-d H:i:s'), 'error' => null, 'choices_json' => self::json(['options' => (object)($choices['options'] ?? [])] + $choices)]);
            self::queue($id);
        });
    }

    /** @param array<string,string> $found @return array<string,string> */
    private static function optionChoices(array $found, array $typed): array
    {
        $known = array_keys(Store::profile('options', []));
        foreach (array_keys($found) as $name) {
            $wanted = $typed[bin2hex((string)$name)] ?? null;
            if (is_string($wanted) && ($wanted === (string)$name || in_array($wanted, $known, true))) {
                $found[$name] = $wanted;
            }
        }
        if (count(array_unique($found)) !== count($found)) {
            throw new ShopException('Duas variações da planilha estão com o mesmo nome na loja. Escolha nomes diferentes.');
        }
        return $found;
    }

    /** O cadastro de produto só mostra as opções que a loja conhece: as novas se somam às dela. */
    private static function addOptions(int $id, array $options): void
    {
        $values = [];
        foreach (Db::all("SELECT data FROM shop_import_items WHERE import_id=:i AND state='ready'", ['i' => $id]) as $row) {
            foreach (json_decode($row->data, true)['variants'] ?? [] as $variant) {
                foreach ($variant['options'] as $name => $value) {
                    $values[$options[$name] ?? $name][(string)$value] = true;
                }
            }
        }
        $own = Store::profile('options', []);
        $saved = json_decode((string)Store::stored('site.options'), true) ?: [];
        foreach ($values as $name => $list) {
            if (!isset($own[$name])) {
                // A ordem da planilha costuma ser a da loja antiga: P, M, G.
                $saved[$name] = ['values' => array_slice(array_map('strval', array_keys($list)), 0, 60)];
            }
        }
        if ($saved) {
            Store::set('site.options', self::json($saved));
        }
    }

    public static function queue(int $id, int $delay = 0): void
    {
        Jobs::push('import.step', ['import_id' => $id], "import.step:{$id}", $delay);
    }

    /** Uma volta do segundo plano. O que sobrar fica para a próxima. */
    public static function step(int $id): void
    {
        // Parar e retomar depressa deixa dois trabalhos na fila. Um de cada vez, para não gravar o mesmo item duas vezes.
        $lock = ['l' => 'importar-' . substr(md5((string)Db::value('SELECT DATABASE()')), 0, 16) . "-{$id}"];
        if (!Db::value('SELECT GET_LOCK(:l, 0)', $lock)) {
            self::queue($id, 15);
            return;
        }
        try {
            self::advance($id);
        } finally {
            Db::value('SELECT RELEASE_LOCK(:l)', $lock);
        }
    }

    private static function advance(int $id): void
    {
        self::roomy();
        $import = self::find($id);
        if (!$import || !in_array($import->status, ['running', 'undoing'], true)) {
            return;
        }
        $until = microtime(true) + self::BUDGET;
        $undo = $import->status === 'undoing';
        $tried = [];
        $wait = 0;
        while (microtime(true) < $until) {
            if ($undo) {
                $item = Db::one("SELECT * FROM shop_import_items WHERE import_id=:i AND state='done' ORDER BY id DESC LIMIT 1", ['i' => $id]);
                if (!$item) {
                    self::close($import);
                    return;
                }
                self::guarded($item, 'kept', static fn() => $import->kind === 'contacts' ? self::undoContact($item) : self::undoProduct($item));
                continue;
            }
            // Relê a situação a cada item, porque a pessoa pode ter mandado parar.
            if (Db::value('SELECT status FROM shop_imports WHERE id=:i', ['i' => $id]) !== 'running') {
                return;
            }
            if ($item = Db::one("SELECT * FROM shop_import_items WHERE import_id=:i AND state='ready' ORDER BY id LIMIT 1", ['i' => $id])) {
                self::guarded($item, 'failed', static fn() => $import->kind === 'contacts' ? self::putContact($import, $item) : self::putProduct($import, $item));
                continue;
            }
            $photo = Db::one("SELECT * FROM shop_import_photos WHERE import_id=:i AND state='ready' ORDER BY attempts, id LIMIT 1", ['i' => $id]);
            if (!$photo) {
                self::close($import);
                return;
            }
            if (isset($tried[$photo->id])) {
                $wait = 60; // só restam as que falharam agora: o site antigo pode estar se recuperando
                break;
            }
            $tried[$photo->id] = true;
            self::photo($photo);
        }
        self::queue($id, $wait ?: 1);
    }

    /** Um item com problema não segura os outros. */
    private static function guarded(object $item, string $otherwise, callable $work): void
    {
        try {
            Db::transaction($work);
        } catch (ShopException $exception) {
            Db::update('shop_import_items', (int)$item->id, ['state' => $otherwise, 'note' => mb_substr($exception->getMessage(), 0, 500)]);
        } catch (\Throwable $exception) {
            Db::update('shop_import_items', (int)$item->id, ['state' => $otherwise, 'note' => 'Não deu certo por um erro interno. Tente de novo.']);
            AppLogger::exception($exception, 'shop', ['event_type' => 'import_item_failed', 'item_id' => (int)$item->id]);
        }
    }

    private static function putProduct(object $import, object $item): void
    {
        $data = json_decode((string)$item->data, true, 32, JSON_THROW_ON_ERROR);
        $choices = $import->choices;
        $known = self::known($import, [['ref' => $item->ref, 'data' => $data]])[0] ?? null;
        // Um SKU repetido dentro da própria planilha não faz de dois produtos um só.
        if ($known && !Db::value("SELECT 1 FROM shop_import_items WHERE import_id=:i AND target_id=:p AND state='done' AND known_id IS NULL", ['i' => $import->id, 'p' => $known])) {
            $choices['existing'] === 'update' ? self::refresh($import, $item, $known, $data) : self::done($item, 'skipped', ['known_id' => $known, 'note' => 'Já estava na loja e não foi mexido.']);
            return;
        }
        PlanLimits::products();
        $status = $choices['visibility'] === 'file' && $data['visible'] ? 'active' : 'draft';
        $slug = self::handle($item->ref) && $choices['old_path'] !== '' ? $item->ref : $data['name'];
        $productId = Db::insert('shop_products', [
            'name' => $data['name'], 'slug' => Catalog::uniqueSlug('shop_products', $slug), 'subtitle' => $data['subtitle'] ?: null, 'description' => $data['description'], 'brand' => $data['brand'] ?: null, 'ncm' => $data['ncm'] ?: null,
            'status' => $status, 'featured' => (int)$data['featured'], 'attributes_json' => '{}', 'size_chart_json' => '[]',
        ]);
        foreach ($data['variants'] as $position => $variant) {
            $options = [];
            foreach ($variant['options'] as $name => $value) {
                $options[$choices['options'][$name] ?? $name] = $value;
            }
            $variantId = Db::insert('shop_variants', [
                'product_id' => $productId, 'sku' => self::freeSku($variant['sku'] ?: self::makeSku($data['name'], $options)), 'gtin' => $variant['gtin'] ?: null, 'options_json' => $options ? self::json($options) : '{}', 'price' => Money::decimal($variant['price']),
                'compare_at' => $variant['compare_at'] ? Money::decimal($variant['compare_at']) : null, 'cost' => $variant['cost'] ? Money::decimal($variant['cost']) : null, 'weight_g' => $variant['weight_g'],
                'length_cm' => $variant['length_cm'], 'width_cm' => $variant['width_cm'], 'height_cm' => $variant['height_cm'], 'position' => $position,
            ]);
            Stock::adjust($variantId, $variant['stock'] ?? (int)$choices['unlimited'], self::author($import), 'importação');
        }
        $made = [];
        foreach ($data['categories'] as $path) {
            Db::run('INSERT IGNORE INTO shop_product_categories (product_id, category_id) VALUES (:p, :c)', ['p' => $productId, 'c' => self::category($path, true, $status === 'active', $made)]);
        }
        if ($made) {
            $all = json_decode((string)Db::value('SELECT made_json FROM shop_imports WHERE id=:i', ['i' => $import->id]), true) ?: [];
            self::set((int)$import->id, ['made_json' => self::json([...$all, ...$made])]);
        }
        if ($status === 'active' && $data['categories'] && ($all ??= json_decode((string)Db::value('SELECT made_json FROM shop_imports WHERE id=:i', ['i' => $import->id]), true) ?: [])) {
            self::showCategories($productId, $all);
        }
        foreach ($data['photos'] as $position => $photo) {
            Db::insert('shop_import_photos', ['import_id' => $import->id, 'item_id' => $item->id, 'product_id' => $productId, 'url' => $photo['url'], 'option_value' => $photo['option'] === null ? null : mb_substr($photo['option'], 0, 60), 'position' => $position]);
        }
        $old = $data['old_url'] !== '' ? $data['old_url'] : ($choices['old_path'] !== '' && self::handle($item->ref) ? $choices['old_path'] . $item->ref : '');
        self::done($item, 'done', ['target_id' => $productId, 'undo_json' => self::json(['print' => self::print($productId), 'redirect' => $old === '' ? null : self::redirect($old, $productId)])]);
    }

    /** Só preço e estoque, e só das variações que a planilha traz com o mesmo SKU. */
    private static function refresh(object $import, object $item, int $productId, array $data): void
    {
        $changes = [];
        foreach ($data['variants'] as $variant) {
            $own = $variant['sku'] === '' ? null : Db::one('SELECT * FROM shop_variants WHERE sku=:s FOR UPDATE', ['s' => $variant['sku']]);
            if (!$own) {
                continue;
            }
            $new = ['price' => Money::decimal($variant['price']), 'compare_at' => $variant['compare_at'] ? Money::decimal($variant['compare_at']) : null];
            $change = ['id' => (int)$own->id];
            foreach ($new as $field => $value) {
                if ((string)$own->$field !== (string)$value) {
                    $change[$field] = [$own->$field, $value];
                }
            }
            Db::update('shop_variants', (int)$own->id, $new);
            if ($variant['stock'] !== null && $variant['stock'] !== (int)$own->stock) {
                $change['stock'] = [(int)$own->stock, $variant['stock']];
                Stock::adjust((int)$own->id, $variant['stock'], self::author($import), 'importação');
            }
            if (count($change) > 1) {
                $changes[] = $change;
            }
        }
        $changes ? self::done($item, 'done', ['known_id' => $productId, 'target_id' => $productId, 'undo_json' => self::json(['changes' => $changes]), 'note' => 'Já estava na loja: preço e estoque atualizados.'])
            : self::done($item, 'skipped', ['known_id' => $productId, 'note' => 'Já estava na loja com o mesmo preço e estoque.']);
    }

    private static function putContact(object $import, object $item): void
    {
        $data = json_decode((string)$item->data, true, 8, JSON_THROW_ON_ERROR);
        $column = $import->header[array_search('accepts', $import->mapping, true)] ?? '';
        $notice = "Autorização dada na loja anterior, trazida por planilha (coluna \"{$column}\"). O responsável pela loja declarou que pode usar esta lista.";
        [$id, $new] = Contacts::bring($data['email'], $data['name'], Formats::PLATFORMS[$import->platform], $notice);
        // O e-mail sai da importação: daqui em diante ele só existe em Contatos.
        self::done($item, $new ? 'done' : 'skipped', ['target_id' => $new ? $id : null, 'data' => null, 'name' => "Linha {$item->line}", 'note' => $new ? null : 'Já estava em Contatos e não foi mexido.']);
    }

    private static function done(object $item, string $state, array $more): void
    {
        Db::update('shop_import_items', (int)$item->id, ['state' => $state] + $more + ['note' => null]);
    }

    private static function photo(object $photo): void
    {
        try {
            $path = Photos::bring($photo->url);
        } catch (\RuntimeException $exception) {
            $again = $exception->getCode() === 1 && (int)$photo->attempts + 1 < self::PHOTO_TRIES;
            Db::update('shop_import_photos', (int)$photo->id, ['attempts' => (int)$photo->attempts + 1, 'state' => $again ? 'ready' : 'failed', 'error' => mb_substr($exception->getMessage(), 0, 255)]);
            return;
        }
        $kept = Db::transaction(static function () use ($photo, $path): bool {
            // Enquanto a foto vinha, a pessoa pode ter parado, desfeito ou excluído o produto.
            $name = Db::value('SELECT name FROM shop_products WHERE id=:p FOR UPDATE', ['p' => $photo->product_id]);
            if (!$name || !Db::value("SELECT 1 FROM shop_import_photos f JOIN shop_imports i ON i.id=f.import_id AND i.status='running' WHERE f.id=:f", ['f' => $photo->id])) {
                Db::update('shop_import_photos', (int)$photo->id, ['state' => 'failed', 'error' => $name ? 'A importação foi parada antes desta foto.' : 'O produto foi excluído.']);
                return false;
            }
            Db::insert('shop_product_images', ['product_id' => $photo->product_id, 'path' => $path, 'alt' => $name, 'option_value' => $photo->option_value, 'position' => $photo->position]);
            Db::update('shop_import_photos', (int)$photo->id, ['state' => 'done', 'error' => null]);
            return true;
        });
        $kept || self::dropPhoto($path);
    }

    private static function close(object $import): void
    {
        if ($import->status === 'undoing') {
            self::dropCategories($import);
        }
        // Desfeita ou pronta, a planilha não serve mais para nada.
        self::dropFile($import);
        self::set((int)$import->id, $import->status === 'undoing' ? ['status' => 'undone', 'undone_at' => date('Y-m-d H:i:s')] : ['status' => 'done', 'finished_at' => date('Y-m-d H:i:s')]);
        if ($import->kind === 'contacts') {
            Db::run('UPDATE shop_import_items SET data=NULL, name=CONCAT(\'Linha \', line) WHERE import_id=:i', ['i' => $import->id]);
        }
    }

    // Depois de pronta

    /** Põe à venda o que entrou como rascunho, menos o que já estava escondido na loja antiga. */
    public static function publish(int $id): int
    {
        return Db::transaction(static function () use ($id): int {
            $import = self::finished($id);
            $count = 0;
            foreach (Db::all("SELECT t.target_id, t.data FROM shop_import_items t JOIN shop_products p ON p.id=t.target_id AND p.status='draft' WHERE t.import_id=:i AND t.state='done' AND t.known_id IS NULL", ['i' => $id]) as $row) {
                if (!empty(json_decode((string)$row->data, true)['visible'])) {
                    Db::update('shop_products', (int)$row->target_id, ['status' => 'active']);
                    self::showCategories((int)$row->target_id, json_decode((string)$import->made_json, true) ?: []);
                    $count++;
                }
            }
            return $count ?: throw new ShopException('Não há rascunhos desta importação para colocar à venda.');
        });
    }

    /** Quantos rascunhos desta importação podem ir à venda. */
    public static function drafts(int $id): int
    {
        return (int)Db::value("SELECT COUNT(*) FROM shop_import_items t JOIN shop_products p ON p.id=t.target_id AND p.status='draft' WHERE t.import_id=:i AND t.state='done' AND t.known_id IS NULL AND JSON_VALUE(t.data, '$.visible')=1", ['i' => $id]);
    }

    /** Tenta de novo o que não entrou, como depois de mudar de plano, e as fotos que faltaram. */
    public static function retry(int $id): void
    {
        $import = self::finished($id);
        $again = Db::run("UPDATE shop_import_items SET state='ready', note=NULL WHERE import_id=:i AND state='failed' AND data IS NOT NULL", ['i' => $id])->rowCount() + Db::run("UPDATE shop_import_photos SET state='ready', attempts=0 WHERE import_id=:i AND state='failed'", ['i' => $id])->rowCount();
        if (!$again) {
            throw new ShopException('Não sobrou nada para tentar de novo.');
        }
        self::set((int)$import->id, ['status' => 'running', 'finished_at' => null]);
        self::queue($id);
    }

    public static function stop(int $id): void
    {
        $import = self::find($id);
        if (!$import || $import->status !== 'running') {
            throw new ShopException('Esta importação já terminou.');
        }
        self::set($id, ['status' => 'done', 'finished_at' => date('Y-m-d H:i:s')]);
        Db::run("UPDATE shop_import_items SET state='failed', note='A importação foi parada antes deste item.' WHERE import_id=:i AND state='ready'", ['i' => $id]);
        Db::run("UPDATE shop_import_photos SET state='failed', error='A importação foi parada antes desta foto.' WHERE import_id=:i AND state='ready'", ['i' => $id]);
        self::dropFile($import);
    }

    public static function undo(int $id): void
    {
        self::finished($id);
        Db::run("DELETE FROM shop_import_photos WHERE import_id=:i AND state<>'done'", ['i' => $id]);
        self::set($id, ['status' => 'undoing']);
        self::queue($id);
    }

    public static function discard(int $id): void
    {
        $import = self::reviewing($id);
        self::dropFile($import);
        Db::run('DELETE FROM shop_imports WHERE id=:i', ['i' => $id]);
    }

    private static function undoProduct(object $item): void
    {
        $undo = json_decode((string)$item->undo_json, true) ?: [];
        $id = (int)$item->target_id;
        if (isset($undo['changes'])) {
            self::undoChanges($item, $undo['changes']);
            return;
        }
        if (!Db::value('SELECT 1 FROM shop_products WHERE id=:p FOR UPDATE', ['p' => $id])) {
            self::done($item, 'undone', ['note' => 'Já tinha sido excluído.']);
            return;
        }
        $reason = match (true) {
            (bool)Db::value('SELECT 1 FROM shop_order_items WHERE product_id=:p LIMIT 1', ['p' => $id]) => 'já teve pedido',
            (bool)Db::value('SELECT 1 FROM shop_channel_listings l JOIN shop_variants v ON v.id=l.variant_id WHERE v.product_id=:p AND l.external_id IS NOT NULL LIMIT 1', ['p' => $id]) => 'está anunciado em um marketplace',
            (bool)Db::value('SELECT 1 FROM shop_bundle_items WHERE product_id=:p LIMIT 1', ['p' => $id]) => 'faz parte de um conjunto ou kit',
            (bool)Db::value('SELECT 1 FROM shop_variants v WHERE v.product_id=:p AND (EXISTS(SELECT 1 FROM shop_gifts g WHERE g.variant_id=v.id) OR EXISTS(SELECT 1 FROM shop_wheel_prizes w WHERE w.variant_id=v.id)) LIMIT 1', ['p' => $id]) => 'é usado como brinde ou prêmio',
            (bool)Db::value('SELECT 1 FROM shop_coupons k JOIN shop_variants v ON v.id=k.gift_variant_id WHERE v.product_id=:p LIMIT 1', ['p' => $id]) => 'é o brinde de um cupom',
            (bool)Db::value("SELECT 1 FROM shop_sale_links l JOIN shop_cart_items i ON i.cart_id=l.cart_id JOIN shop_variants v ON v.id=i.variant_id WHERE v.product_id=:p AND l.status='open' LIMIT 1", ['p' => $id]) => 'está em um link de venda aberto',
            self::print($id) !== ($undo['print'] ?? '') => 'foi mudado depois da importação',
            default => null,
        };
        if ($reason) {
            self::done($item, 'kept', ['note' => "Ficou na loja, porque {$reason}."]);
            return;
        }
        $paths = array_column(Db::all('SELECT path FROM shop_product_images WHERE product_id=:p', ['p' => $id]), 'path');
        $slug = Db::value('SELECT slug FROM shop_products WHERE id=:p', ['p' => $id]);
        if (!empty($undo['redirect'])) {
            Db::run('DELETE FROM shop_redirects WHERE source=:s AND target=:t', ['s' => $undo['redirect'], 't' => "/produto/{$slug}"]);
        }
        Db::run('DELETE FROM shop_products WHERE id=:p', ['p' => $id]);
        self::done($item, 'undone', []);
        foreach ($paths as $path) {
            if (!Db::value('SELECT 1 FROM shop_product_images WHERE path=:x UNION SELECT 1 FROM shop_bundle_images WHERE path=:x LIMIT 1', ['x' => $path])) {
                self::dropPhoto($path);
            }
        }
    }

    /** O preço volta se ninguém o mudou depois. O estoque volta pela diferença: o que vendeu continua descontado. */
    private static function undoChanges(object $item, array $changes): void
    {
        $left = false;
        foreach ($changes as $change) {
            $own = Db::one('SELECT * FROM shop_variants WHERE id=:v FOR UPDATE', ['v' => $change['id']]);
            if (!$own) {
                continue;
            }
            foreach (['price', 'compare_at'] as $field) {
                if (isset($change[$field])) {
                    (string)$own->$field === (string)$change[$field][1] ? Db::update('shop_variants', (int)$own->id, [$field => $change[$field][0]]) : $left = true;
                }
            }
            if (isset($change['stock'])) {
                Stock::adjust((int)$own->id, max(0, (int)$own->stock + $change['stock'][0] - $change['stock'][1]), null, 'importação desfeita');
            }
        }
        self::done($item, $left ? 'kept' : 'undone', ['note' => $left ? 'Um preço foi mudado depois e ficou como está.' : null]);
    }

    private static function undoContact(object $item): void
    {
        $contact = Db::one("SELECT id, email FROM shop_subscribers WHERE id=:c AND origin='import'", ['c' => $item->target_id]);
        if ($contact && Db::value('SELECT 1 FROM shop_wheel_spins WHERE email=:e LIMIT 1', ['e' => $contact->email])) {
            self::done($item, 'kept', ['note' => 'Ficou em Contatos, porque a pessoa já participou da roleta.']);
            return;
        }
        $contact && Db::run('DELETE FROM shop_subscribers WHERE id=:c', ['c' => $contact->id]);
        self::done($item, 'undone', []);
    }

    // Peças

    /** O que a pessoa teria mudado à mão. Situação e estoque ficam de fora: mudam sozinhos ou pelo botão desta tela. */
    private static function print(int $productId): string
    {
        $product = Db::one('SELECT name, subtitle, description, brand FROM shop_products WHERE id=:p', ['p' => $productId]);
        return md5(self::json([$product, Db::all('SELECT sku, options_json, price, compare_at, weight_g FROM shop_variants WHERE product_id=:p ORDER BY id', ['p' => $productId])]));
    }

    /** @param list<string> $path @param list<int> $made ids criados agora */
    private static function category(array $path, bool $create, bool $active = true, array &$made = []): ?int
    {
        $parent = null;
        foreach ($path as $name) {
            $id = Db::value('SELECT id FROM shop_categories WHERE name=:n AND parent_id<=>:p ORDER BY id LIMIT 1', ['n' => $name, 'p' => $parent]);
            // Uma categoria solta na planilha pode ser subcategoria aqui.
            $id ??= count($path) === 1 ? Db::value('SELECT id FROM shop_categories WHERE name=:n ORDER BY id LIMIT 1', ['n' => $name]) : null;
            if (!$id) {
                if (!$create) {
                    return null;
                }
                $id = Db::insert('shop_categories', ['name' => $name, 'parent_id' => $parent, 'slug' => Catalog::uniqueSlug('shop_categories', $name), 'position' => 1 + (int)Db::value('SELECT MAX(position) FROM shop_categories'), 'active' => (int)$active]);
                $made[] = $id;
            }
            $parent = (int)$id;
        }
        return $parent;
    }

    /** As categorias criadas por uma importação em rascunho só aparecem no menu quando um produto delas vai à venda. @param list<int> $made */
    private static function showCategories(int $productId, array $made): void
    {
        foreach (Db::all('SELECT category_id FROM shop_product_categories WHERE product_id=:p', ['p' => $productId]) as $row) {
            for ($id = (int)$row->category_id, $step = 0; $id && $step < 10; $id = (int)Db::value('SELECT parent_id FROM shop_categories WHERE id=:c', ['c' => $id]), $step++) {
                if (in_array($id, $made, true)) {
                    Db::update('shop_categories', $id, ['active' => 1]);
                }
            }
        }
    }

    private static function dropCategories(object $import): void
    {
        foreach (array_reverse(json_decode((string)Db::value('SELECT made_json FROM shop_imports WHERE id=:i', ['i' => $import->id]), true) ?: []) as $id) {
            Db::run('DELETE c FROM shop_categories c LEFT JOIN shop_product_categories pc ON pc.category_id=c.id LEFT JOIN shop_categories k ON k.parent_id=c.id WHERE c.id=:c AND pc.product_id IS NULL AND k.id IS NULL', ['c' => (int)$id]);
        }
    }

    /** Leva o endereço antigo para o produto, sem trocar uma regra que alguém já cadastrou. */
    private static function redirect(string $old, int $productId): ?string
    {
        $source = Redirects::normalize($old);
        $target = '/produto/' . Db::value('SELECT slug FROM shop_products WHERE id=:p', ['p' => $productId]);
        if (in_array($source, ['', '/', $target], true) || Db::value('SELECT 1 FROM shop_redirects WHERE source=:s', ['s' => $source])) {
            return null;
        }
        try {
            Redirects::save($source, $target, 'exact');
            return $source;
        } catch (ShopException) {
            return null;
        }
    }

    /** O identificador da planilha serve de fim de endereço? */
    private static function handle(string $ref): bool
    {
        return (bool)preg_match('/^(?=.*[a-z])[a-z0-9][a-z0-9_-]{1,119}$/', $ref) && !preg_match('/^linha-\d+$/', $ref);
    }

    private static function freeSku(string $sku): string
    {
        for ($n = 1, $free = $sku; Db::value('SELECT 1 FROM shop_variants WHERE sku=:s', ['s' => $free]); $free = mb_substr($sku, 0, 70) . '-' . ++$n);
        return $free;
    }

    private static function makeSku(string $name, array $options): string
    {
        $short = static fn(string $text, int $words): string => implode('-', array_map(static fn(string $word): string => substr($word, 0, 3), array_slice(array_values(array_diff(explode('-', str_slug($text)), ['de', 'da', 'do', 'e', ''])), 0, $words)));
        return mb_strtoupper(substr(implode('-', array_filter([$short($name, 5), ...array_map(static fn(string $value): string => $short($value, 2), array_values($options))])), 0, 70)) ?: 'PRODUTO';
    }

    private static function author(object $import): ?int
    {
        return $import->user_id === null ? null : (int)$import->user_id;
    }

    private static function reviewing(int $id): object
    {
        $import = self::find($id);
        return $import && $import->status === 'review' ? $import : throw new ShopException('Esta importação já começou ou foi descartada. Atualize a página.');
    }

    private static function finished(int $id): object
    {
        $import = self::find($id);
        return $import && $import->status === 'done' ? $import : throw new ShopException('Espere a importação terminar. Atualize a página.');
    }

    /** @return object{total:int,left:int,photos:int,photos_left:int,photos_failed:int,states:array<string,int>,stuck:bool} */
    public static function progress(object $import): object
    {
        $count = static fn(string $table): array => array_map('intval', array_column(Db::all("SELECT state, COUNT(*) total FROM {$table} WHERE import_id=:i GROUP BY state", ['i' => $import->id]), 'total', 'state'));
        $items = $count('shop_import_items');
        $photos = $count('shop_import_photos');
        $undo = $import->status === 'undoing';
        return (object)[
            'total' => array_sum($items) - ($items['blocked'] ?? 0), 'left' => $items[$undo ? 'done' : 'ready'] ?? 0, 'photos' => array_sum($photos), 'photos_left' => $photos['ready'] ?? 0, 'photos_failed' => $photos['failed'] ?? 0, 'states' => $items,
            // Sem trabalho na fila, ninguém vai continuar: a tela oferece retomar.
            'stuck' => in_array($import->status, ['running', 'undoing'], true) && !Db::value("SELECT 1 FROM shop_jobs WHERE type='import.step' AND status IN ('pending','running') AND JSON_VALUE(payload, '$.import_id')=:i LIMIT 1", ['i' => $import->id]),
        ];
    }

    /** Arquivos de quem começou e não voltou. Listas de contatos não ficam guardadas à toa. */
    public static function prune(): void
    {
        foreach (Db::all("SELECT id, file_path FROM shop_imports WHERE status='review' AND created_at<DATE_SUB(NOW(), INTERVAL " . self::KEEP_FILE_DAYS . ' DAY)') as $old) {
            self::dropFile($old);
            Db::run('DELETE FROM shop_imports WHERE id=:i', ['i' => $old->id]);
        }
        foreach (glob(self::folder() . '/*.part') ?: [] as $file) {
            if (filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }

    private static function dropPhoto(string $path): void
    {
        (new Upload())->remove(dirname(__DIR__, 4) . '/' . CONF_UPLOAD_DIR . "/{$path}");
    }

    private static function dropFile(object $import): void
    {
        if ($import->file_path) {
            @unlink(self::folder() . "/{$import->file_path}");
            self::set((int)$import->id, ['file_path' => null]);
        }
    }

    private static function set(int $id, array $row): void
    {
        Db::update('shop_imports', $id, $row);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Uma planilha no limite pede mais memória que uma página comum. */
    private static function roomy(): void
    {
        $limit = ini_parse_quantity((string)ini_get('memory_limit'));
        if ($limit > 0 && $limit < 512 * 1048576) {
            ini_set('memory_limit', '512M');
        }
        PHP_SAPI === 'cli' || set_time_limit(180);
    }

    /** Fora do alcance do navegador. */
    private static function folder(): string
    {
        $folder = dirname(__DIR__, 4) . '/' . CONF_UPLOAD_DIR . '/temp/importar';
        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new \RuntimeException("Sem permissão para criar {$folder}.");
        }
        return $folder;
    }

    private static function part(int $userId, string $token): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            throw new ShopException('O envio expirou. Escolha o arquivo de novo.');
        }
        return self::folder() . "/{$userId}-{$token}.part";
    }
}
