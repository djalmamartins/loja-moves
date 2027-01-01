<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Db;
use Source\Services\Shop\ReelNumbers;
use Source\Services\Shop\Reels as Content;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Audit;

/** Vídeos em pé da loja: lista, formulário e envio do arquivo em pedaços. */
class Reels extends Studio
{
    public function index(?array $data): void
    {
        $user = $this->guard('slides.manage');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $user): array {
                if ($data['action'] === 'home') {
                    $live = Content::putAtHome((int)$user->id);
                    Audit::record('update', 'site_content', null, [], ['screen' => 'home', 'publicado' => $live]);
                    $this->message->success($live ? 'A página inicial agora mostra os Reels.' : 'Os Reels entraram no rascunho da página inicial. Confira e publique.')->flash();
                    return ['redirect' => url($live ? '/painel/reels' : '/painel/site/inicio')];
                }
                if ($data['action'] === 'places') {
                    Store::set('reels.product', empty($data['product_page']) ? '0' : '1');
                    Store::set('reels.buy', empty($data['buy']) ? '0' : '1');
                    Store::set('reels.themes', empty($data['themes']) ? '0' : '1');
                    Store::set('reels.page', empty($data['page']) ? '0' : '1');
                    Store::set('reels.auto', empty($data['auto']) ? '0' : '1');
                    Store::set('reels.auto_seconds', (string)max(3, min(60, (int)$this->text($data, 'auto_seconds', 3) ?: 8)));
                    Store::set('reels.numbers', empty($data['numbers']) ? '0' : '1');
                    Audit::record('update', 'reels', null, [], ['comprar_no_video' => !empty($data['buy']), 'temas' => !empty($data['themes']), 'pagina_de_videos' => !empty($data['page']), 'numeros' => !empty($data['numbers']), 'passar_sozinho' => !empty($data['auto']), 'pagina_do_produto' => !empty($data['product_page'])]);
                    $this->message->success('Escolha salva.')->flash();
                    return ['reload' => true];
                }
                $reel = Content::find((int)($data['reel_id'] ?? 0)) ?? throw new ShopException('Este vídeo foi excluído. Atualize a página.');
                if ($data['action'] === 'move') {
                    Content::move((int)$reel->id, ($data['to'] ?? '') === 'up');
                } elseif ($data['action'] === 'publish') {
                    Content::publish($reel, ($data['to'] ?? '') === 'post');
                    Audit::record('update', 'reels', (int)$reel->id, ['status' => $reel->status], ['status' => ($data['to'] ?? '') === 'post' ? 'post' : 'draft']);
                }
                return ['reload' => true];
            });
            return;
        }
        echo $this->view->render('components/reels/home', $this->viewData('Reels', 'reels', $user, ['reels' => Content::all(), 'numbers' => ReelNumbers::on() ? ReelNumbers::read() : null, 'atHome' => Content::atHome()]));
    }

    public function edit(?array $data): void
    {
        $user = $this->guard('slides.manage');
        $id = (int)($data['id'] ?? 0);
        $reel = $id ? Content::find($id) : null;
        if ($id && !$reel) {
            redirect('/painel/reels');
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $reel, $user): array {
                if ($data['action'] === 'delete' && $reel) {
                    Content::remove($reel);
                    Audit::record('delete', 'reels', (int)$reel->id, ['title' => $reel->title]);
                    $this->message->success('Vídeo excluído.')->flash();
                    return ['redirect' => url('/painel/reels')];
                }
                $cover = $this->uploadedImage('cover', 'reel-capa', null, 1080) ?? $this->safeMediaSelection($this->text($data, 'library_cover', 255));
                $saved = Content::save($reel, $data, $cover, (int)$user->id);
                Audit::record($reel ? 'update' : 'create', 'reels', $saved, [], ['title' => $this->text($data, 'title', 80), 'status' => $this->text($data, 'status', 10)]);
                $this->message->success('Vídeo salvo.')->flash();
                return ['redirect' => url('/painel/reels')];
            });
            return;
        }
        echo $this->view->render('components/reels/form', $this->viewData($reel ? 'Editar vídeo' : 'Novo vídeo', 'reels', $user, [
            'reel' => $reel, 'themes' => array_column(Db::all("SELECT DISTINCT theme FROM shop_reels WHERE theme<>'' ORDER BY theme"), 'theme'), 'others' => $reel ? Content::others($id) : [], 'products' => Db::all("SELECT name, slug FROM shop_products WHERE status='active' ORDER BY name LIMIT 500"),
        ]));
    }

    /** Recebe o arquivo aos poucos. Responde sempre em JSON; "problem" traz o que a pessoa precisa saber. */
    public function upload(?array $data): void
    {
        $user = $this->guard('slides.manage');
        $data = (array)$data;
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!csrf_verify($data)) {
            echo json_encode(['problem' => 'Sua sessão expirou. Atualize a página e escolha o mesmo arquivo: o envio continua de onde parou.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        // Os pedaços podem demorar: solta a sessão para o resto do painel não esperar.
        session_write_close();
        $number = static fn(string $key): int => is_scalar($data[$key] ?? null) ? max(0, (int)$data[$key]) : 0;
        $token = is_string($data['token'] ?? null) ? $data['token'] : '';
        try {
            $answer = match ($data['action'] ?? '') {
                'start' => Content::start((int)$user->id, is_string($data['name'] ?? null) ? $data['name'] : '', $number('size'), $number('modified')),
                'piece' => Content::piece((int)$user->id, $token, $number('offset'), $this->piece()),
                'cancel' => [Content::cancel((int)$user->id, $token)],
                default => ['problem' => 'Pedido desconhecido.'],
            };
        } catch (ShopException $exception) {
            $answer = ['problem' => $exception->getMessage()];
        }
        echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Pedaço que chegou cortado conta como vazio, e o navegador manda de novo. */
    private function piece(): string
    {
        $file = $_FILES['piece'] ?? null;
        if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['size'] > Content::PIECE) {
            return '';
        }
        return (string)file_get_contents($file['tmp_name']);
    }
}
