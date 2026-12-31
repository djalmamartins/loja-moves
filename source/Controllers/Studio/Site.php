<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Controllers\Web\Store;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site as Content;
use Source\Services\Shop\Store as Profile;
use Source\Support\Audit;

/** Conteúdo e aparência do site: página inicial, menus e marca da loja. */
class Site extends Studio
{
    /** Editor da página inicial. Tudo aqui mexe no rascunho; só "publish" muda a loja. */
    public function home(?array $data): void
    {
        $user = $this->guard('slides.manage');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->homeAction($data, (int)$user->id));
            return;
        }
        $draft = HomePage::draft();
        $page = $draft->page ?? HomePage::current();
        echo $this->view->render('components/site/home', $this->viewData('Página inicial', 'site-inicio', $user, [
            'page' => $page, 'draft' => $draft, 'versions' => HomePage::versions(), 'problems' => $draft ? HomePage::problems($page) : [],
            'destinations' => Content::destinations(), 'categories' => Catalog::categories(),
        ]));
    }

    private function homeAction(array $data, int $userId): array
    {
        $revision = (int)$this->text($data, 'revision', 10);
        $done = function (string $message): array {
            $this->message->success($message)->flash();
            return ['redirect' => url('/painel/site/inicio')];
        };
        switch ($data['action']) {
            case 'image':
                $path = $this->uploadedImage('image', 'pagina-inicial') ?? throw new ShopException('A imagem não chegou. Tente um arquivo menor.');
                return ['path' => $path, 'src' => Content::picture($path, 600, 384)];
            case 'draft':
                // O PHP corta formulários muito grandes sem avisar. Sem o último campo, salvar apagaria seções.
                if (empty($data['complete'])) {
                    throw new ShopException('A página ficou grande demais para salvar. Remova uma seção e tente de novo.');
                }
                $page = HomePage::read($data);
                return ['revision' => HomePage::saveDraft($page, $revision, $userId), 'problems' => HomePage::problems($page)];
            case 'publish':
                HomePage::publish($revision, $userId);
                Audit::record('update', 'site_content', null, [], ['screen' => 'home', 'publicado' => true]);
                return $done('Página inicial publicada.');
            case 'discard':
                HomePage::discard();
                return $done('Rascunho descartado. O editor voltou ao que está na loja.');
            case 'restore':
                HomePage::restore((int)$this->text($data, 'version', 10), $revision, $userId);
                return $done('A versão veio para o rascunho. Confira e publique.');
            case 'default':
                HomePage::startOver($revision, $userId);
                return $done('A página padrão veio para o rascunho. Confira e publique.');
        }
        throw new ShopException('Ação desconhecida.');
    }

    public function homePreview(): void
    {
        $this->guard('slides.manage');
        (new Store())->previewHome(HomePage::draft()->page ?? HomePage::current());
    }

    public function menus(?array $data): void
    {
        $user = $this->guard('pages.manage');
        if (!empty($data['action'])) {
            $this->save($data, 'menus', '/painel/site/menus', 'Menus salvos.', static fn() => Content::saveMenus($data));
            return;
        }
        echo $this->view->render('components/site/menus', $this->viewData('Menus', 'site-menus', $user, [
            'menus' => Content::menus(), 'automatic' => Content::automatic(), 'destinations' => Content::destinations(), 'customized' => Content::customized('menus'),
        ]));
    }

    public function appearance(?array $data): void
    {
        $user = $this->guard('settings.manage');
        if (!empty($data['action'])) {
            $this->save($data, 'appearance', '/painel/site/aparencia', 'Aparência salva.', fn() => Content::saveAppearance($data, fn(string $field): ?string => $this->brandFile($field)));
            return;
        }
        echo $this->view->render('components/site/appearance', $this->viewData('Visual da loja', 'site-aparencia', $user, [
            'brand' => Profile::profile('brand'), 'customized' => Content::customized('brand'),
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
