<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Textos, listas e escolhas do site de vendas.
 *
 * O ponto de partida é config/site.php; o que a equipe grava pelo painel entra por cima. FIELDS diz o que cada aba
 * edita, e tanto o formulário quanto a conferência saem dele.
 */
final class Content
{
    /** Aba => [nome, página do site, [campo => [tipo, rótulo, limite ou colunas, ajuda]]] */
    public const TABS = [
        'inicio' => ['Início', '/', [
            'title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 300], 'button' => ['text', 'Botão principal', 40],
            'panel_title' => ['text', 'Título do painel', 90], 'panel_text' => ['area', 'Texto do painel', 200],
            'panel' => ['rows', 'Telas do painel', ['title' => ['text', 'Título', 60], 'text' => ['area', 'Texto', 200], 'image' => ['image', 'Imagem', 0]], 'Até 6. As imagens que já vêm são da loja de exemplo.', 6],
            'demo' => ['rows', 'Lojas de demonstração', ['title' => ['text', 'Nome', 60], 'url' => ['url', 'Endereço', 200]], 'Aparecem no Início. Sem nenhuma, a parte some do site.', 6],
            'end_title' => ['text', 'Título do fim da página', 90], 'end_text' => ['area', 'Texto do fim da página', 200],
        ]],
        'recursos' => ['Recursos', '/recursos', [
            'title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 300],
            'items' => ['rows', 'Recursos', ['group' => ['text', 'Grupo', 30], 'title' => ['text', 'Título', 60], 'text' => ['area', 'Texto', 200]], 'Os grupos viram colunas do menu Recursos, na ordem em que aparecem aqui. Escreva só o que a loja faz hoje.', 60],
        ]],
        'layouts' => ['Layouts', '/layouts', ['title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 300], 'featured' => ['models', 'No Início', 0], 'hidden' => ['models', 'Fora do site', 0]]],
        'portfolio' => ['Portfólio', '/portfolio', [
            'title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 300],
            'items' => ['rows', 'Lojas', ['title' => ['text', 'Nome', 60], 'kind' => ['text', 'O que vende', 40], 'text' => ['area', 'Texto', 200], 'url' => ['url', 'Endereço', 200], 'image' => ['image', 'Tela do computador, 4 por 3', 0], 'phone' => ['image', 'Tela do celular, em pé', 0]], 'Só lojas de verdade, com o sim do dono. As quatro primeiras aparecem também no Início. Sem nenhuma, a página e o link somem do site.', 24],
        ]],
        'planos' => ['Planos', '/planos', [
            'title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 300], 'highlight' => ['plan', 'Plano em destaque', 20], 'highlight_label' => ['text', 'Faixa do destaque', 30],
            'common' => ['lines', 'Todos os planos têm', 20, 'Um item por linha.'],
            'annual_discount' => ['number', 'Desconto do plano anual (%)', 60, 'Zero deixa o anual fora do site. O pedido do anual chega em Interessados, porque a assinatura automática é só mensal.'],
            'setup_on' => ['check', 'Oferecer loja montada pela Moves', 0], 'setup_title' => ['text', 'Título da loja montada', 90], 'setup_text' => ['area', 'O que entra e quanto custa', 300], 'setup_button' => ['text', 'Botão da loja montada', 40],
        ]],
        'integracoes' => ['Integrações', '/integracoes', ['title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 300], 'status' => ['status', 'Situação de cada uma', 0]]],
        'parceiros' => ['Parceiros', '/parceiros', ['on' => ['check', 'Mostrar a página no site', 0], 'title' => ['text', 'Título', 90], 'text' => ['area', 'Texto', 400], 'ways' => ['lines', 'Opções do formulário', 10, 'Uma por linha.']]],
        'duvidas' => ['Dúvidas', '/#duvidas', ['title' => ['text', 'Título', 90], 'items' => ['rows', 'Perguntas', ['title' => ['text', 'Pergunta', 120], 'text' => ['area', 'Resposta', 700]], 'Aparecem no Início e em Planos.', 20]]],
        'contato' => ['Contato e buscadores', '/', [
            'whatsapp' => ['phone', 'WhatsApp', 20, 'Com DDD. Vazio, não aparece.'], 'email' => ['email', 'E-mail', 190], 'hours' => ['text', 'Horário', 80], 'instagram' => ['url', 'Endereço do Instagram', 200],
            'description' => ['area', 'Descrição para buscadores', 160], 'index' => ['check', 'Aparecer no Google e em outros buscadores', 0],
        ]],
    ];

    public const STATUS = ['ready' => 'Disponível', 'testing' => 'Em testes', 'hidden' => 'Fora do site'];

    /** @return array<string,array<string,mixed>> */
    public static function load(PDO $pdo, ?int $version = null): array
    {
        $row = $pdo->prepare('SELECT content FROM site_versions ' . ($version ? 'WHERE id=?' : 'ORDER BY id DESC LIMIT 1'));
        $row->execute($version ? [$version] : []);
        $saved = json_decode((string)$row->fetchColumn(), true) ?: [];
        $content = self::defaults();
        foreach ($content as $tab => $fields) {
            $content[$tab] = array_intersect_key(($saved[$tab] ?? []) + $fields, $fields);
        }
        return $content;
    }

    /** @return array<string,array<string,mixed>> */
    public static function defaults(): array
    {
        return require dirname(__DIR__, 2) . '/config/site.php';
    }

    /** @param array<string,mixed> $content */
    public static function save(PDO $pdo, array $content, string $summary, string $actor): void
    {
        $pdo->prepare('INSERT INTO site_versions (content, summary, actor) VALUES (?, ?, ?)')->execute([json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $summary, $actor]);
    }

    /** Lê uma aba do formulário. @param array<string,mixed> $post @return array<string,mixed> */
    public static function read(string $tab, array $post): array
    {
        $values = [];
        foreach (self::TABS[$tab][2] as $name => $field) {
            [$type, $label, $limit] = $field;
            $values[$name] = match ($type) {
                'rows' => self::rows($name, $label, $limit, $field[4], $post),
                'lines' => array_slice(array_values(array_filter(array_map(static fn(string $line): string => mb_substr(trim($line), 0, 80), explode("\n", self::string($post[$name] ?? ''))))), 0, $limit),
                'models' => array_values(array_intersect(array_keys(Models::all()), array_filter((array)($post[$name] ?? []), 'is_string'))),
                'status' => array_filter(array_intersect_key((array)($post[$name] ?? []), self::integrations()), static fn(mixed $status): bool => is_string($status) && isset(self::STATUS[$status])),
                'check' => ($post[$name] ?? '') === '1',
                default => self::value($type, $label, $limit, self::string($post[$name] ?? '')),
            };
        }
        return $values;
    }

    /** Integrações com a situação que vale. @return array<string,array<string,string>> */
    public static function integrations(array $status = []): array
    {
        $all = require dirname(__DIR__, 2) . '/config/integracoes.php';
        foreach ($all as $slug => $item) {
            $all[$slug]['status'] = $status[$slug] ?? $item['status'];
        }
        return $all;
    }

    public static function folder(): string
    {
        return dirname(__DIR__, 2) . '/storage/plataforma/site';
    }

    /** Endereço de uma imagem: as que vêm com o sistema têm nome curto; as enviadas, um código. */
    public static function image(string $name): string
    {
        return preg_match('/^[0-9a-f]{24}\.webp$/D', $name) ? "/imagens/{$name}" : (is_file(dirname(__DIR__, 2) . ($file = "/container/central/assets/site/painel/{$name}.webp")) ? $file : '');
    }

    /** Guarda uma imagem enviada, refeita em WebP: nada do arquivo original vai para o ar. @param array<string,mixed> $file */
    public static function upload(array $file): string
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
            throw new PlatformException(in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'A imagem passa do tamanho aceito pelo servidor.' : 'A imagem não chegou inteira. Tente de novo.');
        }
        $size = getimagesize($file['tmp_name']);
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $size[0] * $size[1] > 40_000_000) {
            throw new PlatformException('Envie uma imagem JPG, PNG ou WebP, com até 40 megapixels.');
        }
        $image = imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if ($image && $size[0] > 1600) {
            $image = imagescale($image, 1600);
        }
        if (!$image || (!is_dir(self::folder()) && !mkdir(self::folder(), 0770, true))) {
            throw new PlatformException('Não deu para guardar a imagem.');
        }
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        $name = bin2hex(random_bytes(12)) . '.webp';
        if (!imagewebp($image, self::folder() . "/{$name}", 84)) {
            throw new PlatformException('Não deu para guardar a imagem.');
        }
        return $name;
    }

    /** As colunas chegam em listas paralelas, na ordem da tela. @return list<array<string,string>> */
    private static function rows(string $name, string $label, array $columns, int $most, array $post): array
    {
        $rows = [];
        $first = array_key_first(array_filter($columns, static fn(array $column): bool => $column[0] !== 'image'));
        foreach (array_keys((array)($post["{$name}-{$first}"] ?? [])) as $i) {
            $row = [];
            $filled = false;
            foreach ($columns as $column => [$type, $title, $limit]) {
                $value = self::string(((array)($post["{$name}-{$column}"] ?? []))[$i] ?? '');
                if ($type === 'image') {
                    $file = $_FILES["{$name}-{$column}-file"] ?? null;
                    $row[$column] = is_array($file['error'] ?? null) && ($file['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                        ? self::upload(['error' => $file['error'][$i], 'tmp_name' => $file['tmp_name'][$i]]) : (self::image($value) !== '' ? $value : '');
                    continue;
                }
                $row[$column] = self::value($type, "{$label}, {$title}", $limit, $value);
                $filled = $filled || $row[$column] !== '';
            }
            if (!$filled) {
                continue;
            }
            foreach ($columns as $column => [$type, $title]) {
                if ($type !== 'image' && $row[$column] === '') {
                    throw new PlatformException("{$label}: falta preencher {$title} em um dos itens.");
                }
            }
            $rows[] = $row;
        }
        if (count($rows) > $most) {
            throw new PlatformException("{$label}: são no máximo {$most}.");
        }
        return $rows;
    }

    private static function value(string $type, string $label, int $limit, string $text): string|int
    {
        $text = trim(str_replace("\r", '', $text));
        if ($type === 'number') {
            if (!ctype_digit($text === '' ? '0' : $text) || (int)$text > $limit) {
                throw new PlatformException("{$label}: use um número de 0 a {$limit}.");
            }
            return (int)$text;
        }
        if (mb_strlen($text) > $limit) {
            throw new PlatformException("{$label}: são no máximo {$limit} letras.");
        }
        if ($text === '') {
            return '';
        }
        if ($type === 'url' && (!filter_var($text, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $text))) {
            throw new PlatformException("{$label}: o endereço precisa começar com https://");
        }
        if ($type === 'email' && !filter_var($text, FILTER_VALIDATE_EMAIL)) {
            throw new PlatformException("{$label}: confira o e-mail.");
        }
        if ($type === 'phone' && !in_array(strlen((string)preg_replace('/\D/', '', $text)), [10, 11], true)) {
            throw new PlatformException("{$label}: informe o DDD e o número.");
        }
        return $text;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
