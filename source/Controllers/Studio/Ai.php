<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Ai\Photo;
use Source\Services\Shop\Ai\ProductWriter;
use Source\Services\Shop\Ai\Providers;
use Source\Services\Shop\Ai\Usage;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ShopException;

/** IA no painel. Devolve sugestões para a tela; quem salva é a pessoa. */
class Ai extends Studio
{
    /** Escreve o cadastro do produto com as fotos e o texto do formulário. */
    public function product(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $data = (array)$data;
        $this->respond($data, function () use ($data, $user): array {
            if (!Providers::on()) {
                throw new ShopException('A IA está desligada.');
            }
            if (RateLimit::exceeded('ai-product', 15, 600, 'user-' . $user->id)) {
                throw new ShopException('Foram muitos textos seguidos. Espere alguns minutos.');
            }
            $userId = (int)$user->id;
            // A chamada pode demorar, e a sessão aberta travaria as outras abas do painel.
            session_write_close();
            set_time_limit(150);
            $typed = (array)($data['attributes'] ?? []);
            $fields = ProductWriter::write($this->photos($data), $this->text($data, 'ai_notes', ProductWriter::NOTES), [
                'name' => $this->text($data, 'name', 180), 'brand' => $this->text($data, 'brand', 120), 'description' => is_string($data['description'] ?? null) ? $data['description'] : '',
                'attributes' => array_filter(array_map(fn(string|int $key): string => $this->text($typed, (string)$key, 255), array_combine(array_keys($typed), array_keys($typed)))),
                'options' => array_slice(array_values(array_unique(array_filter(array_map(static fn(mixed $value): string => is_string($value) ? mb_substr(trim(strip_tags($value)), 0, 60) : '', (array)($data['ai_options'] ?? []))))), 0, 30),
            ], $userId);
            return ['fields' => $fields, 'left' => Usage::left(Usage::PRODUCT)];
        });
    }

    /** As fotos recém-escolhidas ou, sem elas, a da biblioteca e as que o produto já tem. @return list<string> */
    private function photos(array $data): array
    {
        $files = [];
        foreach ((array)($_FILES['ai_photos']['tmp_name'] ?? []) as $file) {
            if (is_string($file) && is_uploaded_file($file)) {
                $files[] = $file;
            }
        }
        $sent = (bool)$files;
        if (!$files) {
            $paths = [$this->safeMediaSelection(is_string($data['library_cover'] ?? null) ? $data['library_cover'] : '')];
            $product = ($id = (int)$this->text($data, 'product', 10)) ? Catalog::productById($id) : null;
            $paths = array_filter([...$paths, ...array_map(static fn(object $image): string => $image->path, $product->images ?? [])]);
            $files = array_map(static fn(string $path): string => dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/' . $path, $paths);
        }
        $photos = array_values(array_filter(array_map(Photo::prepare(...), array_slice($files, 0, ProductWriter::PHOTOS))));
        if ($sent && !$photos) {
            throw new ShopException('Não deu para abrir a foto. Use JPG, PNG ou WebP.');
        }
        return $photos;
    }
}
