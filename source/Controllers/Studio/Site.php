<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Controllers\Web\Shopping;
use Source\Controllers\Web\Store;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\CheckoutLook;
use Source\Services\Shop\Db;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Landings;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Looks;
use Source\Services\Shop\Payments;
use Source\Services\Shop\PlanLimits;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Starter;
use Source\Services\Shop\Site as Content;
use Source\Services\Shop\Store as Profile;
use Source\Support\Audit;
use Source\Support\SupportContacts;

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
        echo $this->view->render('components/site/home', $this->viewData('Página inicial', 'site-inicio', $user, $this->editor(null)));
    }

    /** O que o editor de seções precisa. Sem landing page, é a página inicial. */
    private function editor(?object $landing): array
    {
        $id = (int)($landing->id ?? 0);
        $draft = HomePage::draft($id);
        $page = $draft->page ?? HomePage::current($id);
        return [
            'landing' => $landing, 'base' => $landing ? "/painel/site/landing-pages/{$id}" : '/painel/site/inicio',
            'page' => $page, 'draft' => $draft, 'versions' => HomePage::versions($id), 'problems' => $draft ? HomePage::problems($page, $id) : [],
            'destinations' => Content::destinations(), 'categories' => Catalog::categories(),
            'products' => Db::all("SELECT name, slug FROM shop_products WHERE status='active' ORDER BY name LIMIT 500"),
        ];
    }

    private function homeAction(array $data, int $userId, ?object $landing = null): array
    {
        $id = (int)($landing->id ?? 0);
        $revision = (int)$this->text($data, 'revision', 10);
        $done = function (string $message) use ($id): array {
            $this->message->success($message)->flash();
            return ['redirect' => url($id ? "/painel/site/landing-pages/{$id}" : '/painel/site/inicio')];
        };
        switch ($data['action']) {
            case 'image':
                $path = $this->uploadedImage('image', $id ? 'landing-page' : 'pagina-inicial') ?? throw new ShopException('A imagem não chegou. Tente um arquivo menor.');
                return ['path' => $path, 'src' => Content::picture($path, 600, 384)];
            case 'draft':
                // O PHP corta formulários muito grandes sem avisar. Sem o último campo, salvar apagaria seções.
                if (empty($data['complete'])) {
                    throw new ShopException('A página ficou grande demais para salvar. Remova uma seção e tente de novo.');
                }
                $page = HomePage::read($data, $id > 0);
                return ['revision' => HomePage::saveDraft($page, $revision, $userId, $id), 'problems' => HomePage::problems($page, $id), 'slug' => $page['meta']['slug'] ?? ''];
            case 'publish':
                HomePage::publish($revision, $userId, $id);
                Audit::record('update', 'site_content', $id ?: null, [], ['screen' => $id ? 'landing' : 'home', 'publicado' => true]);
                return $done($id ? 'Página publicada em ' . Landings::PATH . Landings::find($id)->slug . '.' : 'Página inicial publicada.');
            case 'discard':
                if ($landing && $landing->slug === null) {
                    throw new ShopException('Esta página nunca foi publicada. Para desistir dela, apague na lista.');
                }
                HomePage::discard($id);
                return $done('Rascunho descartado. O editor voltou ao que foi publicado.');
            case 'restore':
                HomePage::restore((int)$this->text($data, 'version', 10), $revision, $userId, $id);
                return $done('A versão veio para o rascunho. Confira e publique.');
            case 'default':
                if (!$id) {
                    HomePage::startOver($revision, $userId);
                    return $done('A página padrão veio para o rascunho. Confira e publique.');
                }
        }
        throw new ShopException('Ação desconhecida.');
    }

    public function homePreview(): void
    {
        $this->guard('slides.manage');
        (new Store())->previewHome(HomePage::draft()->page ?? HomePage::current());
    }

    /** Lista das landing pages, com criar, copiar, tirar do ar e apagar. */
    public function landings(?array $data): void
    {
        $user = $this->guard('slides.manage');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->landingAction($data, (int)$user->id));
            return;
        }
        echo $this->view->render('components/site/landings', $this->viewData('Landing pages', 'site-landings', $user, ['pages' => Landings::all()]));
    }

    private function landingAction(array $data, int $userId): array
    {
        $home = '/painel/site/landing-pages';
        $done = function (string $message, string $path, string $verb, int $id) use ($data): array {
            Audit::record($verb, 'shop_landings', $id, [], ['acao' => $data['action']]);
            $this->message->success($message)->flash();
            return ['redirect' => url($path)];
        };
        if ($data['action'] === 'create') {
            $kind = is_string($data['kind'] ?? null) ? $data['kind'] : '';
            $id = Landings::create($this->text($data, 'name', 80), $userId, $kind);
            return $done('Página criada em rascunho. ' . match ($kind) {
                'capture' => 'Ajuste o cadastro e publique quando estiver pronta.',
                'collection' => 'Ponha a capa, as fotos e os produtos, e publique quando estiver pronta.',
                'collections' => 'Ela mostra sozinha as coleções que estão no ar.',
                default => 'Escolha a imagem da capa e publique quando estiver pronta.',
            }, "{$home}/{$id}", 'create', $id);
        }
        $landing = Landings::find((int)$this->text($data, 'page_id', 10)) ?? throw new ShopException('Esta página não existe mais. Atualize a tela.');
        switch ($data['action']) {
            case 'copy':
                $id = Landings::copy($landing, $userId);
                return $done('Cópia criada em rascunho.', "{$home}/{$id}", 'create', $id);
            case 'show':
            case 'hide':
                Landings::show($landing, $data['action'] === 'show');
                return $done($data['action'] === 'show' ? "\"{$landing->name}\" voltou ao ar." : "\"{$landing->name}\" saiu do ar.", $home, 'update', (int)$landing->id);
            case 'remove':
                Landings::remove($landing);
                return $done('Página apagada.', $home, 'delete', (int)$landing->id);
        }
        throw new ShopException('Ação desconhecida.');
    }

    public function landing(?array $data): void
    {
        $user = $this->guard('slides.manage');
        $landing = Landings::find((int)($data['id'] ?? 0));
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->homeAction($data, (int)$user->id, $landing ?? throw new ShopException('Esta página foi apagada.')));
            return;
        }
        if (!$landing) {
            redirect('/painel/site/landing-pages');
        }
        echo $this->view->render('components/site/home', $this->viewData($landing->name, 'site-landings', $user, $this->editor($landing)));
    }

    public function landingPreview(array $data): void
    {
        $this->guard('slides.manage');
        $landing = Landings::find((int)$data['id']);
        if (!$landing) {
            redirect('/painel/site/landing-pages');
        }
        (new Store())->previewLanding(HomePage::draft((int)$landing->id)->page ?? HomePage::current((int)$landing->id));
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

    /** A loja com o menu grande só nesta resposta, para ver antes de trocar. */
    public function menuPreview(): void
    {
        $this->guard('pages.manage');
        Profile::tryOn('menus', ['style' => 'mega'] + Content::menus());
        (new Store())->previewHome(HomePage::current());
    }

    /** Lista dos visuais: o que está na loja e os guardados. */
    public function looks(?array $data): void
    {
        $user = $this->guard('settings.manage');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->lookAction('store', $data, (int)$user->id));
            return;
        }
        echo $this->view->render('components/site/looks', $this->viewData('Visual da loja', 'site-aparencia', $user, ['looks' => Looks::all('store')]));
    }

    public function look(?array $data): void
    {
        $user = $this->guard('settings.manage');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->lookAction('store', $data, (int)$user->id));
            return;
        }
        $look = Looks::find('store', (int)($data['id'] ?? 0));
        if (!$look) {
            redirect('/painel/site/aparencia');
        }
        echo $this->view->render('components/site/appearance', $this->viewData($look->name, 'site-aparencia', $user, ['look' => $look, 'brand' => Looks::brand($look)]));
    }

    public function lookPreview(?array $data): void
    {
        $this->guard('settings.manage');
        $look = Looks::find('store', (int)($data['id'] ?? 0));
        if (!$look) {
            redirect('/painel/site/aparencia');
        }
        Profile::tryOn('brand', $look->data);
        (new Store())->previewHome(HomePage::current());
    }

    public function checkout(?array $data): void
    {
        $user = $this->guard('settings.manage');
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->lookAction('checkout', $data, (int)$user->id));
            return;
        }
        $look = Looks::current('checkout');
        $values = CheckoutLook::complete($look->data);
        echo $this->view->render('components/site/checkout', $this->viewData('Visual do checkout', 'site-checkout', $user, [
            'look' => $look, 'values' => $values, 'payments' => CheckoutLook::sort(Payments::options(), $values), 'theme' => Profile::profile('brand.theme'),
        ]));
    }

    public function checkoutPreview(): void
    {
        $this->guard('settings.manage');
        (new Shopping())->previewCheckout(CheckoutLook::complete(Looks::current('checkout')->data));
    }

    /** Tudo aqui mexe só nos visuais guardados; "publish" é o que muda a loja. */
    private function lookAction(string $area, array $data, int $userId): array
    {
        $look = Looks::find($area, (int)$this->text($data, 'look', 10)) ?? throw new ShopException('Este visual não existe mais. Atualize a página.');
        $revision = (int)$this->text($data, 'revision', 10);
        $home = $area === 'store' ? '/painel/site/aparencia' : '/painel/site/checkout';
        $done = function (string $message, string $path) use ($area, $look, $data): array {
            Audit::record('update', 'site_content', null, [], ['screen' => $area === 'store' ? 'appearance' : 'checkout', 'acao' => $data['action'], 'visual' => $look->name]);
            $this->message->success($message)->flash();
            return ['redirect' => url($path)];
        };
        $edit = $area === 'store' ? "{$home}/{$look->id}" : $home;
        switch ($data['action']) {
            case 'draft':
                $next = $area === 'store' ? Content::readAppearance($data, Looks::brand($look), fn(string $field): ?string => $this->brandFile($field)) : CheckoutLook::read($data);
                $revision = Looks::save($look, $next, $revision, $userId);
                $brand = $area === 'store' ? Looks::brand(Looks::find($area, (int)$look->id)) : [];
                return ['revision' => $revision, 'pending' => Looks::find($area, (int)$look->id)->pending, 'pictures' => array_map([Content::class, 'asset'], array_intersect_key($brand, ['logo' => 1, 'logo_dark' => 1, 'symbol' => 1]))];
            case 'publish':
                Looks::publish($look, $revision);
                return $done($area === 'store' ? "\"{$look->name}\" está na loja." : 'O checkout foi publicado.', $home);
            case 'discard':
                Looks::discard($look, $revision, $userId);
                return $done('As edições foram descartadas.', $edit);
            case 'default':
                Looks::save($look, [], $revision, $userId);
                return $done('O padrão voltou para este visual. Confira e publique.', $edit);
            case 'copy':
                return $done('Cópia criada. Ela só vai para a loja quando você publicar.', $area === 'store' ? $home . '/' . Looks::copy($look, $userId) : $home);
            case 'rename':
                Looks::rename($look, $this->text($data, 'name', 60));
                return $done('Nome trocado.', $edit);
            case 'remove':
                Looks::remove($look);
                return $done('Visual apagado.', $home);
        }
        throw new ShopException('Ação desconhecida.');
    }

    /** Layouts instalados e os que a Moves oferece. Com ?ver=nome, a prévia de um deles. */
    public function layouts(?array $data): void
    {
        $user = $this->guard('settings.manage');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $slug = $data['action'] === 'back' ? (Layouts::previous() ?? throw new ShopException('Não há layout anterior para voltar.')) : $this->text($data, 'layout', 40);
                $before = Layouts::published();
                $said = '';
                if ($data['action'] !== 'starter') {
                    Layouts::publish($slug);
                    $said = 'O layout ' . Layouts::all()[$slug]['name'] . ' está na loja.';
                }
                if ($data['action'] === 'starter' || !empty($data['starter'])) {
                    ['categories' => $created, 'home' => $home] = Starter::apply($slug);
                    $said = trim($said . ' ' . ($created ? ($created === 1 ? 'Uma categoria foi criada.' : "{$created} categorias foram criadas.") : 'As categorias do ramo já existiam.') . ($home ? ' Os textos do ramo entraram na página inicial.' : ' Os textos da sua página inicial não mudaram.'));
                }
                Audit::record('update', 'site_content', null, ['layout' => $before], ['screen' => 'layouts', 'layout' => $slug, 'acao' => $data['action']]);
                $this->message->success($said)->flash();
                return ['redirect' => url('/painel/site/layouts')];
            });
            return;
        }
        $slug = is_string($_GET['ver'] ?? null) ? $_GET['ver'] : '';
        $shared = ['layouts' => Layouts::all(), 'active' => Layouts::published(), 'previous' => Layouts::previous()];
        if (isset($shared['layouts'][$slug])) {
            $category = array_values(array_filter(Catalog::categories(), static fn(object $c): bool => $c->parent_id === null))[0] ?? null;
            $product = Catalog::listing([], 'novidades', 1)['items'][0] ?? null;
            echo $this->view->render('components/site/layout', $this->viewData('Prévia do layout', 'site-layouts', $user, $shared + ['slug' => $slug, 'starter' => Starter::summary($slug), 'empty' => !$product, 'pages' => array_filter([
                'Página inicial' => '/', 'Produtos' => $category ? "/categoria/{$category->slug}" : '/loja', 'Produto' => $product ? "/produto/{$product->slug}" : '', 'Carrinho' => '/carrinho',
            ])]));
            return;
        }
        echo $this->view->render('components/site/layouts', $this->viewData('Layouts', 'site-layouts', $user, $shared + ['offers' => Layouts::offers(), 'ask' => static fn(string $name): string => SupportContacts::ask(static fn(string $key): string => (string)cms($key), "Quero o layout {$name} na loja " . CONF_SITE_NAME)]));
    }

    /** Uma página da loja com outro layout. Só leitura: quem está na loja não vê diferença. */
    public function layoutPreview(array $data): void
    {
        $this->guard('settings.manage');
        try {
            Layouts::pretend((string)$data['slug']);
        } catch (ShopException) {
            redirect('/painel/site/layouts');
        }
        $path = is_string($_GET['pagina'] ?? null) ? $_GET['pagina'] : '/';
        $address = (string)parse_url($path, PHP_URL_PATH);
        parse_str((string)parse_url($path, PHP_URL_QUERY), $_GET);
        $store = new Store();
        match (true) {
            preg_match('~^/produto/([a-z0-9-]+)$~', $address, $found) === 1 => $store->product(['slug' => $found[1]]),
            preg_match('~^/categoria/([a-z0-9-]+)$~', $address, $found) === 1 => $store->listing(['slug' => $found[1]]),
            preg_match('~^/especial/([a-z0-9-]+)$~', $address, $found) === 1 => $store->landing(['slug' => $found[1]]),
            $address === '/loja' => $store->listing([]),
            $address === '/ofertas' => $store->offers(),
            $address === '/carrinho' => (new Shopping())->cart(),
            default => $store->home(),
        };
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
        if ($full = PlanLimits::full((int)$_FILES[$field]['size'])) {
            throw new ShopException($full);
        }
        return $this->safeSvgUpload($_FILES[$field]) ?? throw new ShopException('O arquivo SVG não é válido ou tem conteúdo que não é permitido.');
    }
}
