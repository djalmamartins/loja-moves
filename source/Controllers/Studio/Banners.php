<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Banners as Content;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Site as Links;
use Source\Services\Sites\Contents;
use Source\Support\Audit;

/** Banners da loja: lista por lugar e formulário. */
class Banners extends Studio
{
    public function index(?array $data): void
    {
        $user = $this->guard('slides.manage');
        if (($data['action'] ?? '') === 'move') {
            $this->respond($data, static function () use ($data): array {
                Content::move((int)($data['slide_id'] ?? 0), ($data['to'] ?? '') === 'up');
                return ['reload' => true];
            });
            return;
        }
        if (($data['action'] ?? '') === 'motion') {
            $this->respond($data, function () use ($data): array {
                Content::saveMotion($data);
                Audit::record('update', 'slides', 0, [], ['auto' => Content::seconds(), 'height' => Content::height()]);
                $this->message->success('Altura e troca dos banners salvas. Já valem na loja.')->flash();
                return ['reload' => true];
            });
            return;
        }
        echo $this->view->render('components/slides/home', $this->viewData('Banners', 'slides', $user, ['groups' => Content::grouped(), 'where' => Contents::map('slide')]));
    }

    public function edit(?array $data): void
    {
        $user = $this->guard('slides.manage');
        $id = (int)($data['id'] ?? 0);
        $banner = $id ? Content::find($id) : null;
        if ($id && !$banner) {
            redirect('/painel/slides');
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $banner, $user): array {
                if ($data['action'] === 'delete' && $banner) {
                    Content::remove((int)$banner->id);
                    Audit::record('delete', 'slides', (int)$banner->id, ['title' => $banner->title]);
                    $this->message->success('Banner excluído.')->flash();
                    return ['redirect' => url('/painel/slides')];
                }
                $images = [];
                foreach (['cover' => 'banner', 'cover_mobile' => 'banner-celular'] as $field => $name) {
                    $images[$field] = $this->uploadedImage($field, $name) ?? $this->safeMediaSelection($this->text($data, "library_{$field}", 255));
                }
                $saved = Content::save($banner, $data, $images, (int)$user->id);
                Audit::record($banner ? 'update' : 'create', 'slides', $saved, [], ['title' => $this->text($data, 'title', 120), 'status' => $this->text($data, 'status', 10)]);
                $this->message->success('Banner salvo.')->flash();
                return ['redirect' => url('/painel/slides')];
            });
            return;
        }
        $place = is_string($_GET['lugar'] ?? null) && isset(Content::PLACES[$_GET['lugar']]) ? $_GET['lugar'] : 'home';
        echo $this->view->render('components/slides/form', $this->viewData($banner ? 'Editar banner' : 'Novo banner', 'slides', $user, [
            'banner' => $banner, 'place' => $banner->place ?? $place, 'categories' => Catalog::categories(), 'destinations' => Links::destinations(), 'siteIds' => $banner ? Contents::sites('slide', (int)$banner->id) : [],
        ]));
    }
}
