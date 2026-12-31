<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Fila entre o painel da Moves e os comandos.
 *
 * O painel só anota o pedido. Quem cria banco e muda situação é "moveshop.php atender", que roda fora do servidor web
 * com o usuário de administração. Assim o site nunca tem na mão a senha que manda em todos os bancos.
 */
final class Requests
{
    /** @param array<string,mixed> $payload */
    public static function add(PDO $pdo, string $kind, string $slug, string $title, string $actor, array $payload = []): void
    {
        // Um pedido por loja de cada vez, mesmo com clique duplo.
        $insert = $pdo->prepare("INSERT INTO tenant_requests (kind, slug, title, actor, payload) SELECT ?, ?, ?, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tenant_requests WHERE slug=? AND (status IN ('pending','running') OR (status='failed' AND kind='create' AND ?='create')))");
        $insert->execute([$kind, $slug, mb_substr($title, 0, 190), $actor, $payload ? Vault::seal(json_encode($payload, JSON_THROW_ON_ERROR)) : null, $slug, $kind]);
        if (!$insert->rowCount()) {
            throw new PlatformException('Já há um pedido em andamento para esta loja. Espere ele terminar.');
        }
    }

    /** Atende um pedido. @return bool havia algum */
    public static function serve(PDO $pdo, Provisioner $shops): bool
    {
        $row = $pdo->query("SELECT * FROM tenant_requests WHERE status='pending' ORDER BY id LIMIT 1")->fetch();
        if (!$row) {
            return false;
        }
        // Quem descartou o pedido neste instante ganha.
        $taken = $pdo->prepare("UPDATE tenant_requests SET status='running' WHERE id=? AND status='pending'");
        $taken->execute([$row->id]);
        if (!$taken->rowCount()) {
            return true;
        }
        $data = [];
        try {
            $data = $row->payload ? json_decode(Vault::open($row->payload), true, 8, JSON_THROW_ON_ERROR) : [];
            $shops->actor = $row->actor;
            $result = self::run($pdo, $shops, $row->kind, $row->slug, $data);
            $pdo->prepare("UPDATE tenant_requests SET status='done', message=NULL, payload=NULL, result=?, finished_at=NOW() WHERE id=?")->execute([$result === null ? null : Vault::seal($result), $row->id]);
        } catch (\Throwable $exception) {
            $message = $exception instanceof PlatformException ? $exception->getMessage() : 'Erro inesperado. Veja o registro do servidor.';
            if (!$exception instanceof PlatformException) {
                fwrite(STDERR, "Pedido {$row->id}: {$exception->getMessage()}\n");
            }
            $pdo->prepare("UPDATE tenant_requests SET status='failed', message=?, finished_at=NOW() WHERE id=?")->execute([mb_substr($message, 0, 500), $row->id]);
            if (isset($data['signup'])) {
                Signups::fail($pdo, $data['signup'], $message);
            }
        }
        return true;
    }

    private static function run(PDO $pdo, Provisioner $shops, string $kind, string $slug, array $data): ?string
    {
        switch ($kind) {
            case 'create':
                $tenant = $shops->create($slug, $data['name'], $data['email'], $data['host'], 'nova-loja', $data['model']);
                if (isset($data['trial'])) {
                    $shops->trial($slug, $data['trial']);
                }
                // Ninguém vê esta senha: o lojista escolhe a dele pelo link.
                $shops->open($tenant, $data['name'], $data['email'], $data['cpf'], $data['model'], ['ADMIN_PASSWORD' => bin2hex(random_bytes(16))]);
                $shops->plan($slug, $data['plan']);
                $link = $shops->accessLink($slug);
                if (isset($data['signup'])) {
                    // Quem criou pela página recebe o link nela, e não a equipe da Moves.
                    Signups::done($pdo, $data['signup'], $link, $tenant, $data['trial']);
                    return null;
                }
                return $link;
            case 'access':
                return $shops->accessLink($slug);
            case 'suspend':
                $shops->change($slug, Tenant::ACTIVE, Tenant::SUSPENDED);
                return null;
            case 'resume':
                $shops->change($slug, Tenant::SUSPENDED, Tenant::ACTIVE);
                return null;
            default:
                $shops->domain($slug, $data['host'], $kind === 'primary');
                return null;
        }
    }
}
