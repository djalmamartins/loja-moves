<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** O que as telas da plataforma têm em comum: o painel da Moves e as páginas públicas. Nenhuma abre loja. */
abstract class Site
{
    protected PDO $pdo;

    abstract protected function connect(): PDO;

    abstract protected function route(string $path, bool $post): void;

    final public function run(): void
    {
        $this->headers();
        try {
            Vendor::load();
            $this->pdo = $this->connect();
            $path = rtrim(rawurldecode((string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?')), '/') ?: '/';
            $this->route($path, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
        } catch (\Throwable $exception) {
            error_log('Moveshop, ' . static::class . ': ' . $exception->getMessage());
            http_response_code(500);
            [$title, $text] = ['Algo deu errado', 'A página não conseguiu responder. O erro foi registrado no servidor.'];
            require __DIR__ . '/notice.php';
        }
    }

    /** @param array<string,mixed> $data */
    protected function screen(string $frame, string $name, array $data): void
    {
        $data += ['cms' => require dirname(__DIR__, 2) . '/config/cms.php'];
        $folder = dirname(__DIR__, 2) . '/container/central';
        (static function (string $folder, string $frame, string $name, array $data): void {
            extract($data);
            $e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES);
            $soft = static fn(mixed $value): string => str_replace(['@', '.'], ['@<wbr>', '<wbr>.'], $e($value));
            $money = static fn(mixed $value): string => 'R$ ' . number_format((float)$value, 2, ',', '.');
            $date = static fn(string $value, string $format = 'd/m/Y'): string => date($format, strtotime($value));
            $file = static fn(string $path): string => "{$path}?v=" . filemtime(dirname($folder, 2) . $path);
            ob_start();
            require "{$folder}/{$name}.php";
            $content = ob_get_clean();
            require "{$folder}/{$frame}.php";
        })($folder, $frame, $name, $data);
    }

    protected function go(string $path): never
    {
        header("Location: {$path}", true, 303);
        exit;
    }

    /** @return list<object> */
    protected function rows(string $sql, array $values = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll();
    }

    protected function write(string $sql, array $values): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }

    protected function input(string $name): string
    {
        return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    }

    protected function query(string $name): string
    {
        return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
    }

    /** Imagem enviada pela equipe para o site de vendas. Sai pelo PHP porque storage/plataforma é fechado. */
    protected function picture(string $name): never
    {
        $file = Content::folder() . "/{$name}";
        if (!is_file($file)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/webp');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($file);
        exit;
    }

    protected static function cpf(string $cpf): bool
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
}
