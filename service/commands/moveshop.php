<?php

declare(strict_types=1);

/**
 * Cuida das lojas de uma instalação com várias. Ver docs/PLATAFORMA.md.
 *
 *   php service/commands/moveshop.php preparar
 *   php service/commands/moveshop.php criar --loja=pet-da-ana --nome="Pet da Ana" --endereco=petdaana.com.br --email=ana@exemplo.com --cpf=00000000000 [--modelo=pet-shop] [--perfil=nova-loja]
 *   php service/commands/moveshop.php listar
 *   php service/commands/moveshop.php suspender --loja=pet-da-ana
 *   php service/commands/moveshop.php reativar --loja=pet-da-ana
 *   php service/commands/moveshop.php endereco --loja=pet-da-ana --endereco=www.petdaana.com.br [--principal]
 *   php service/commands/moveshop.php atualizar
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
require $root . '/source/Platform/load.php';

use Source\Platform\Central;
use Source\Platform\PlatformException;
use Source\Platform\Provisioner;
use Source\Platform\Tenant;

$options = [];
foreach (array_slice($argv, 2) as $argument) {
    if (!preg_match('/^--([a-z]+)(?:=(.*))?$/s', $argument, $match)) {
        fwrite(STDERR, "Opção desconhecida: {$argument}\n");
        exit(2);
    }
    $options[$match[1]] = $match[2] ?? '1';
}
$need = static fn(string $name): string => ($options[$name] ?? '') !== '' ? $options[$name] : throw new PlatformException("Faltou --{$name}=");
$say = static function (string $line): void {
    fwrite(STDOUT, $line . PHP_EOL);
};
/** Roda um comando dentro de uma loja só. */
$inside = static function (Tenant $tenant, string $script, array $arguments = []) use ($root): int {
    $process = proc_open([PHP_BINARY, "{$root}/{$script}", ...$arguments], [STDIN, STDOUT, STDERR], $pipes, $root, ['LOJA' => $tenant->slug] + getenv());
    return is_resource($process) ? proc_close($process) : 1;
};

try {
    if (!Central::enabled()) {
        throw new PlatformException('Esta instalação é de uma loja só. Para ter várias, preencha as linhas PLATFORM_ do .env.');
    }
    $shops = new Provisioner($say);
    switch ($argv[1] ?? '') {
        case 'preparar':
            $shops->prepare();
            break;
        case 'criar':
            $cpf = $need('cpf');
            $model = ($options['modelo'] ?? '') ?: null;
            $tenant = $shops->create($need('loja'), $need('nome'), $need('email'), $need('endereco'), ($options['perfil'] ?? '') ?: 'nova-loja', $model);
            $arguments = ["--marca={$options['nome']}", "--email={$options['email']}", "--cpf={$cpf}", ...($model ? ["--modelo={$model}"] : [])];
            if ($inside($tenant, 'service/commands/install.php', $arguments) !== 0) {
                throw new PlatformException("A criação parou no meio. A loja {$tenant->slug} segue fechada; corrija e rode o mesmo comando para continuar.");
            }
            $shops->status($tenant->slug, Tenant::ACTIVE);
            $say("Loja no ar: {$tenant->url()}");
            break;
        case 'listar':
            foreach ($shops->all() as $tenant) {
                $say(sprintf('%-24s %-12s %s', $tenant->slug, ['active' => 'no ar', 'suspended' => 'suspensa', 'creating' => 'incompleta'][$tenant->status], $tenant->url()));
            }
            break;
        case 'suspender':
        case 'reativar':
            $from = $argv[1] === 'suspender' ? Tenant::ACTIVE : Tenant::SUSPENDED;
            $current = array_column(array_map(static fn(Tenant $t): array => [$t->slug, $t->status], $shops->all()), 1, 0)[$need('loja')] ?? throw new PlatformException("Loja não encontrada: {$options['loja']}");
            if ($current !== $from) {
                throw new PlatformException($argv[1] === 'suspender' ? 'Só dá para suspender uma loja que está no ar.' : 'Só dá para reativar uma loja suspensa.');
            }
            $shops->status($options['loja'], $from === Tenant::ACTIVE ? Tenant::SUSPENDED : Tenant::ACTIVE);
            $say($argv[1] === 'suspender' ? 'Loja suspensa. Nada foi apagado.' : 'Loja no ar de novo.');
            break;
        case 'endereco':
            $shops->domain($need('loja'), $need('endereco'), isset($options['principal']));
            $say('Endereço salvo.');
            break;
        case 'atualizar':
            $shops->prepare();
            $failed = [];
            foreach ($shops->all() as $tenant) {
                $say("== {$tenant->slug}");
                // Uma loja com problema não impede as outras de atualizar.
                if ($inside($tenant, 'service/commands/database-migrate.php', ['apply']) !== 0) {
                    $failed[] = $tenant->slug;
                }
            }
            if ($failed) {
                throw new PlatformException('Estas lojas não atualizaram: ' . implode(', ', $failed));
            }
            break;
        default:
            throw new PlatformException('Uso: php service/commands/moveshop.php [preparar|criar|listar|suspender|reativar|endereco|atualizar]');
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
