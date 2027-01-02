<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Support\Photos;
use Source\Core\Controller;
use Source\Models\Auth;
use Source\Models\Report\Online;
use Source\Models\User;
use Source\Services\Shop\Cart;
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Overview;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store as Profile;
use Source\Services\Shop\Tracking;
use Source\Services\Shop\Wholesale;
use Source\Services\Sites\Modules;

/** O que toda tela da loja compartilha: tema, menu, carrinho e respostas de formulário. */
abstract class Base extends Controller
{
    /** Medição desligada, para as prévias do painel. */
    protected const SILENT = Tracking::NONE + ['path' => '/', 'secret' => false, 'private' => true];

    private bool $private = false;

    public function __construct()
    {
        // Com a loja em manutenção, o tema é outro e os layouts não entram.
        parent::__construct(CONF_VIEW_THEME === CONF_VIEW_THEMES ? Layouts::directories() : moves_container_path('web', CONF_VIEW_THEME));
    }

    /** @param array{title?:string,description?:string,image?:?string,index?:bool,path?:string,quiet?:bool} $page */
    protected function page(string $template, array $page, array $data = []): void
    {
        // A prévia de um layout não conta visita, não mede nada e não vai para buscadores.
        if (Layouts::previewing()) {
            $this->privatePage();
            $page = ['index' => false, 'quiet' => true] + $page;
            $data['tracking'] = self::SILENT;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && empty($page['quiet'])) {
            Overview::visit();
            (new Online())->report();
        }
        $title = isset($page['title']) ? $page['title'] . ' | ' . CONF_SITE_NAME : CONF_SITE_TITLE;
        $path = $page['path'] ?? (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $image = $page['image'] ?? null;
        $address = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $address = '/' . ltrim(substr($address, strlen(rtrim((string)parse_url(url(), PHP_URL_PATH), '/'))), '/');
        $symbol = (string)Profile::profile('brand.symbol', '');
        // Um site sem loja usa o mesmo tema, sem categorias, marcas, preço nem carrinho.
        $shop = Modules::on('produtos');
        $data += [
            'head' => $this->seo->render($title, $page['description'] ?? CONF_SITE_DESC, url($path), $image ?: ($symbol === '' ? '' : Site::asset($symbol)), $page['index'] ?? true),
            'categories' => array_values(array_filter($shop ? Catalog::categories() : [], static fn(object $c): bool => $c->parent_id === null)),
            'brands' => $shop ? Catalog::brands() : [],
            'tracking' => Tracking::ids() + ['path' => Tracking::publicPath($address), 'secret' => Tracking::secret($address), 'private' => $this->private],
            'events' => [],
            // A página inicial, também na prévia do editor, que abre em outro endereço.
            'front' => $path === '/',
            'wholesaleMode' => $shop ? Wholesale::mode() : 'off',
            'priceHidden' => $shop && Wholesale::hidden(),
            'cartCount' => $shop ? Cart::current()->count() : 0,
            'customer' => Auth::user(),
            'search' => '',
        ];
        echo Photos::dressed(fn(): string => $this->view->render("components/{$template}", $data));
    }

    protected function customer(): ?User
    {
        return Auth::user();
    }

    protected function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Executa uma ação de formulário: confere o CSRF e transforma erro de regra em mensagem para a tela. */
    protected function submit(?array $data, callable $work): void
    {
        if (!csrf_verify($data ?? [])) {
            $this->json(['message' => 'Sua sessão expirou. Atualize a página e tente de novo.'], 419);
            return;
        }
        try {
            $this->json($work());
        } catch (ShopException $exception) {
            $this->json(['message' => $exception->getMessage()], 422);
        }
    }

    /** Páginas com dados de uma pessoa não ficam em cache compartilhado nem em buscadores. */
    protected function privatePage(): void
    {
        $this->private = true;
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow');
    }

    public function error(?array $data): void
    {
        $code = (string)($data['errcode'] ?? '404');
        $status = ctype_digit($code) && (int)$code >= 400 && (int)$code < 600 ? (int)$code : 503;
        if ($status === 404 && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            $address = (string)($_SERVER['REQUEST_URI'] ?? '/');
            if ($target = Redirects::find($address)) {
                header("Location: {$target}", true, 301);
                return;
            }
            Redirects::missing($address);
        }
        http_response_code($status);
        $this->page('error', ['title' => $status === 404 ? 'Página não encontrada' : ($status === 503 ? 'Em breve' : 'Algo deu errado'), 'index' => false], ['status' => $status]);
    }
}
