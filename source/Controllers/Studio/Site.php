<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site as Content;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** Conteúdo e aparência do site: página inicial, menus e marca da loja. */
class Site extends Studio
{
    public function home(?array $data): void
    {
        $user = $this->guard('slides.manage');
        if (!empty($data['action'])) {
            $this->save($data, 'home', '/painel/site/inicio', 'Página inicial salva.', fn() => Content::saveHome(
                $data,
                fn(string $field, int $index): ?string => $this->uploadedImage("{$field}_file", $field, $index)
            ));
            return;
        }
        echo $this->view->render('components/site/home', $this->viewData('Página inicial', 'site-inicio', $user, [
            'blocks' => Content::blocks(), 'destinations' => Content::destinations(), 'customized' => Content::customized('home'),
        ]));
    }

    public function menus(?array $data): void
    {
        $user = $this->guard('pages.manage');
        if (!empty($data['action'])) {
            $this->save($data, 'menus', '/painel/site/menus', 'Menus salvos.', static fn() => Content::saveMenus($data));
            return;
        }
        echo $this->view->render('components/site/menus', $this->viewData('Menus', 'site-menus', $user, [
            'menus' => Content::menus(), 'destinations' => Content::destinations(), 'customized' => Content::customized('menus'),
        ]));
    }

    public function appearance(?array $data): void
    {
        $user = $this->guard('settings.manage');
        if (!empty($data['action'])) {
            $this->save($data, 'appearance', '/painel/site/aparencia', 'Aparência salva.', fn() => Content::saveAppearance($data, fn(string $field): ?string => $this->brandFile($field)));
            return;
        }
        echo $this->view->render('components/site/appearance', $this->viewData('Aparência', 'site-aparencia', $user, [
            'brand' => Store::profile('brand'), 'customized' => Content::customized('brand'),
        ]));
    }

    private function save(array $data, string $screen, string $path, string $success, callable $work): void
    {
        $this->respond($data, function () use ($data, $screen, $path, $success, $work): array {
            $reset = $data['action'] === 'reset';
            $reset ? Content::reset($screen) : $work();
            Audit::record('update', 'site_content', null, [], ['screen' => $screen, 'reset' => $reset]);
            $this->message->success($reset ? 'O padrão da loja voltou.' : $success)->flash();
            return ['redirect' => url($path)];
        });
    }

    private function brandFile(string $field): ?string
    {
        if (strtolower(pathinfo((string)($_FILES[$field]['name'] ?? ''), PATHINFO_EXTENSION)) !== 'svg') {
            return $this->uploadedImage($field, 'marca', null, 800);
        }
        return $this->safeSvgUpload($_FILES[$field]) ?? throw new ShopException('O arquivo SVG não é válido ou tem conteúdo que não é permitido.');
    }
}
