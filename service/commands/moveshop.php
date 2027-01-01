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
 *   php service/commands/moveshop.php sem-cobranca --loja=pet-da-ana
 *   php service/commands/moveshop.php trazer --loja=pet-da-ana --origem=/pasta/da/outra/instalacao --endereco=petdaana.com.br,www.petdaana.com.br [--nome=] [--email=] [--servidor=127.0.0.1:3306] [--aplicar]
 *   php service/commands/moveshop.php retirar --loja=pet-da-ana [--aplicar]
 *   php service/commands/moveshop.php atualizar
 *   php service/commands/moveshop.php equipe --email=voce@moves.com.br --nome="Seu nome" [--link]
 *   php service/commands/moveshop.php atender [--loop]
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__, 2);
require $root . '/source/Platform/load.php';

use Source\Platform\Billing;
use Source\Platform\Central;
use Source\Platform\Disk;
use Source\Platform\Env;
use Source\Platform\Importer;
use Source\Platform\PlatformException;
use Source\Platform\Provisioner;
use Source\Platform\Requests;
use Source\Platform\Signups;
use Source\Platform\Team;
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
            $shops->open($tenant, $options['nome'], $options['email'], $cpf, $model);
            $say("Loja no ar: {$tenant->url()}");
            break;
        case 'listar':
            foreach ($shops->all() as $tenant) {
                $terms = $tenant->trialEndsOn ? "teste até {$tenant->trialEndsOn}" : ($tenant->paidUntil ? "pago até {$tenant->paidUntil}" : 'sem prazo');
                $say(sprintf('%-24s %-12s %-24s %s', $tenant->slug, ['active' => 'no ar', 'suspended' => 'suspensa', 'creating' => 'incompleta'][$tenant->status], $terms, $tenant->url()));
            }
            break;
        case 'suspender':
        case 'reativar':
            $argv[1] === 'suspender' ? $shops->change($need('loja'), Tenant::ACTIVE, Tenant::SUSPENDED) : $shops->change($need('loja'), Tenant::SUSPENDED, Tenant::ACTIVE);
            $say($argv[1] === 'suspender' ? 'Loja suspensa. Nada foi apagado.' : 'Loja no ar de novo.');
            break;
        case 'endereco':
            $shops->domain($need('loja'), $need('endereco'), isset($options['principal']));
            $say('Endereço salvo.');
            break;
        case 'sem-cobranca':
            $shops->freeOfCharge($need('loja'));
            $say('A loja fica no ar sem prazo e sem mensalidade.');
            break;
        case 'trazer':
            $tenant = (new Importer($shops, $say))->run($need('origem'), $need('loja'), preg_split('/[\s,]+/', $need('endereco'), -1, PREG_SPLIT_NO_EMPTY), $options['nome'] ?? null, $options['email'] ?? null, $options['servidor'] ?? null, isset($options['aplicar']));
            if ($tenant) {
                $say("Loja no ar: {$tenant->url()}");
                $say('Aponte o endereço para esta instalação e deixe a origem desligada, com o processo de segundo plano parado.');
            }
            break;
        case 'retirar':
            $since = $shops->since($need('loja'));
            foreach ($since as $label => $count) {
                $say(sprintf('  %6d %s desde que a loja veio', $count, $label));
            }
            if ($since['pedidos novos'] || $since['contas novas']) {
                throw new PlatformException('Há pedidos ou contas que só existem aqui. Para voltar à instalação de origem sem perdê-los, suspenda a loja em vez de retirar.');
            }
            if (!isset($options['aplicar'])) {
                $say('Simulação: nada foi apagado. Com --aplicar, a cópia desta loja na plataforma é apagada. A instalação de origem não é tocada.');
                break;
            }
            $shops->discard($options['loja']);
            $say('Loja retirada da plataforma. A instalação de origem continua como estava.');
            break;
        case 'atualizar':
            $shops->prepare();
            $failed = [];
            foreach ($shops->all() as $tenant) {
                $say("== {$tenant->slug}");
                // Uma loja com problema não impede as outras de atualizar.
                if ($shops->inside($tenant, 'service/commands/database-migrate.php', ['apply'])[0] !== 0) {
                    $failed[] = $tenant->slug;
                }
            }
            if ($failed) {
                throw new PlatformException('Estas lojas não atualizaram: ' . implode(', ', $failed));
            }
            break;
        case 'equipe':
            $pdo = Central::admin();
            $pdo->exec('USE `' . Central::name() . '`');
            if (isset($options['link'])) {
                $code = (new Team($pdo))->link($options['nome'] ?? '', $need('email'));
                $say('Link para escolher a senha do painel da Moves. Vale uma vez, por ' . Team::LINK_HOURS . ' horas:');
                $say(Env::get('PLATFORM_SCHEME', 'https') . '://' . (Central::consoleHost() ?: throw new PlatformException('Preencha PLATFORM_HOST no .env, o endereço do painel.')) . "/acesso/{$code}");
                break;
            }
            $password = (new Team($pdo))->invite($options['nome'] ?? '', $need('email'));
            $say("Senha para o painel da Moves (anote agora, ela não aparece de novo): {$password}");
            $say('Na primeira entrada, o painel pede para ligar o aplicativo autenticador do celular.');
            break;
        case 'atender':
            $pdo = Central::admin();
            $pdo->exec('USE `' . Central::name() . '`');
            if ((int)$pdo->query("SELECT GET_LOCK('moveshop_atender_" . md5(Central::name()) . "', 0)")->fetchColumn() !== 1) {
                $say('Os pedidos já estão sendo atendidos por outro processo.');
                break;
            }
            // Só um atende por vez: o que ficou pela metade é de um processo que caiu.
            $pdo->exec("UPDATE tenant_requests SET status='failed', message='O atendimento foi interrompido. Tente de novo.', finished_at=NOW() WHERE status='running'");
            $pdo->exec("UPDATE signups s JOIN tenant_requests r ON r.slug=s.reserved AND r.kind='create' AND r.status='failed' SET s.status='failed' WHERE s.status='creating'");
            $started = time();
            do {
                while (Signups::serve($pdo, $shops) || Billing::serve($pdo, $shops) || Requests::serve($pdo, $shops) || Disk::serve($pdo)) {
                }
                if (isset($options['loop'])) {
                    sleep(2);
                }
                // Reinicia de hora em hora para reler o .env e soltar memória e conexão.
            } while (isset($options['loop']) && time() - $started < 3600);
            break;
        default:
            throw new PlatformException('Uso: php service/commands/moveshop.php [preparar|criar|listar|suspender|reativar|endereco|sem-cobranca|trazer|retirar|atualizar|equipe|atender]');
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
