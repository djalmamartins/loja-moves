<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\Ai\Photo;
use Source\Services\Shop\Ai\ProductWriter;
use Source\Services\Shop\Ai\Providers;
use Source\Services\Shop\Ai\Usage;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\RateLimit;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Support\Access as AccessControl;
use Source\Support\Audit;

/** IA no painel. Devolve sugestões para a tela; quem salva é a pessoa. */
class Ai extends Shop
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

    /** As conversas do atendente do site, com quem espera resposta primeiro. */
    public function chats(?array $data): void
    {
        $user = $this->guard('shop.orders');
        $page = '/painel/loja/conversas';
        $settings = AccessControl::can('settings.manage', $user);
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $page, $settings): array {
                $id = (int)$this->text($data, 'chat', 10);
                switch ($data['action']) {
                    case 'switch':
                        if (!$settings) {
                            throw new ShopException('Quem liga o atendente é quem cuida das configurações da loja.');
                        }
                        $on = empty($data['on']) ? '0' : '1';
                        if ($on === '1' && (!Providers::on() || !Usage::limit(Usage::CHAT))) {
                            throw new ShopException('O seu plano não tem o atendente com IA.');
                        }
                        Audit::record('update', 'shop_settings', null, [Attendant::SETTING => Store::setting(Attendant::SETTING)], [Attendant::SETTING => $on]);
                        Store::set(Attendant::SETTING, $on);
                        $this->message->success($on === '1' ? 'Atendente ligado. Ele já aparece na loja.' : 'Atendente desligado.')->flash();
                        return ['redirect' => url($page)];
                    case 'done':
                        Db::run("UPDATE shop_ai_chats SET status='done' WHERE id=:i AND status='waiting'", ['i' => $id]);
                        return ['redirect' => url($page)];
                    case 'delete':
                        Db::run('DELETE FROM shop_ai_chats WHERE id=:i', ['i' => $id]);
                        Audit::record('delete', 'shop_ai_chats', $id);
                        return ['redirect' => url($page)];
                }
                throw new ShopException('Ação desconhecida.');
            });
            return;
        }
        $waiting = ($_GET['ver'] ?? '') === 'espera';
        $where = $waiting ? " WHERE status='waiting'" : '';
        $pager = $this->pagination($page, (int)Db::value("SELECT COUNT(*) FROM shop_ai_chats{$where}"));
        $chats = Db::all("SELECT c.*, (SELECT m.body FROM shop_ai_messages m WHERE m.chat_id=c.id AND m.author='customer' ORDER BY m.id LIMIT 1) question, (SELECT COUNT(*) FROM shop_ai_messages m WHERE m.chat_id=c.id AND m.author='customer') messages
            FROM (SELECT * FROM shop_ai_chats{$where} ORDER BY (status='waiting') DESC, updated_at DESC, id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}) c ORDER BY (c.status='waiting') DESC, c.updated_at DESC, c.id DESC");
        $chosen = Db::one('SELECT * FROM shop_ai_chats WHERE id=:i', ['i' => (int)($_GET['conversa'] ?? 0)]);
        echo $this->view->render('components/loja/chats', $this->viewData('Conversas do site', 'loja-conversas', $user, [
            'chats' => $chats, 'pager' => $pager, 'waiting' => $waiting, 'chosen' => $chosen, 'messages' => $chosen ? Attendant::messages((int)$chosen->id) : [], 'canSwitch' => $settings,
            'on' => Attendant::on(), 'real' => Providers::current()->real(), 'limit' => Providers::on() ? Usage::limit(Usage::CHAT) : 0, 'left' => Usage::left(Usage::CHAT), 'queue' => (int)Db::value("SELECT COUNT(*) FROM shop_ai_chats WHERE status='waiting'"),
        ]));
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
