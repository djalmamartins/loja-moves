<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Catalog;
use Source\Services\Shop\Db;
use Source\Services\Shop\MailTexts;
use Source\Services\Shop\OrderMailer;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\Searches;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\StoreMailer;
use Source\Support\Audit;

/** Cuidado do dia a dia: o que os clientes procuram, endereços antigos e textos dos e-mails. */
class Care extends Shop
{
    public const PERIODS = [7, 30, 90];

    public function searches(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        if (!empty($data['action'])) {
            $this->respond($data, static function () use ($data): array {
                if ($data['action'] !== 'clear') {
                    throw new ShopException('Ação desconhecida.');
                }
                Db::run('DELETE FROM shop_searches');
                Audit::record('delete', 'shop_searches');
                return ['redirect' => url('/painel/loja/buscas')];
            });
            return;
        }
        $days = in_array((int)($_GET['dias'] ?? 0), self::PERIODS, true) ? (int)$_GET['dias'] : 30;
        echo $this->view->render('components/loja/searches', $this->viewData('Buscas', 'loja-buscas', $user, [
            'days' => $days, 'missing' => Searches::top($days, true), 'top' => Searches::top($days, false, 20),
        ]));
    }

    public function redirects(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        $page = '/painel/loja/enderecos';
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $page): array {
                $id = (int)($data['id'] ?? 0);
                switch ($data['action']) {
                    case 'save':
                        Redirects::save((string)($data['source'] ?? ''), (string)($data['target'] ?? ''), (string)($data['kind'] ?? 'exact'));
                        $this->message->success('Endereço salvo.')->flash();
                        break;
                    case 'import':
                        $count = Redirects::import((string)($data['lines'] ?? ''));
                        if (!$count) {
                            throw new ShopException('Cole pelo menos um endereço.');
                        }
                        $this->message->success($count === 1 ? '1 endereço salvo.' : "{$count} endereços salvos.")->flash();
                        break;
                    case 'delete':
                        Db::run('DELETE FROM shop_redirects WHERE id=:id', ['id' => $id]);
                        break;
                    case 'ignore':
                        Db::run('DELETE FROM shop_missing_pages WHERE path=:p', ['p' => (string)($data['path'] ?? '')]);
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                Audit::record($data['action'] === 'delete' ? 'delete' : 'update', 'shop_redirects', $id);
                return ['redirect' => url($page)];
            });
            return;
        }
        $search = trim((string)($_GET['q'] ?? ''));
        $params = ['q' => "%{$search}%"];
        $pager = $this->pagination($page, (int)Db::value('SELECT COUNT(*) FROM shop_redirects WHERE source LIKE :q OR target LIKE :q', $params));
        echo $this->view->render('components/loja/redirects', $this->viewData('Endereços antigos', 'loja-enderecos', $user, [
            'redirects' => Db::all("SELECT * FROM shop_redirects WHERE source LIKE :q OR target LIKE :q ORDER BY id DESC LIMIT {$pager->limit()} OFFSET {$pager->offset()}", $params),
            'pager' => $pager, 'search' => $search, 'source' => (string)($_GET['antigo'] ?? ''),
            'missing' => Db::all('SELECT * FROM shop_missing_pages ORDER BY hits DESC, last_at DESC LIMIT 30'),
            'products' => Db::all("SELECT name, CONCAT('/produto/', slug) path FROM shop_products WHERE status='active' ORDER BY name"), 'categories' => Catalog::categories(),
        ]));
    }

    public function mails(?array $data): void
    {
        $user = $this->guard('shop.marketing');
        $type = isset(MailTexts::TYPES[$_GET['email'] ?? '']) ? $_GET['email'] : 'created';
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $type = (string)($data['type'] ?? '');
                $text = static fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
                if ($data['action'] === 'footer') {
                    MailTexts::saveFooter($text('footer'));
                } elseif ($data['action'] === 'save' || $data['action'] === 'reset') {
                    MailTexts::save($type, $data['action'] === 'reset' ? [] : ['subject' => $text('subject'), 'title' => $text('title'), 'text' => $text('text')]);
                } else {
                    throw new ShopException('Ação desconhecida.');
                }
                Audit::record('update', 'shop_settings', null, [], ['mail' => $data['action'] === 'footer' ? 'footer' : $type]);
                $this->message->success($data['action'] === 'reset' ? 'O texto original voltou.' : 'Texto salvo. Os próximos e-mails já saem assim.')->flash();
                return ['redirect' => url('/painel/loja/emails') . ($type ? "?email={$type}" : '')];
            });
            return;
        }
        echo $this->view->render('components/loja/mails', $this->viewData('Textos dos e-mails', 'loja-emails', $user, ['type' => $type, 'texts' => MailTexts::raw($type), 'footer' => MailTexts::footer()]));
    }

    /** O e-mail como o cliente recebe, com um pedido de exemplo. */
    public function mailPreview(?array $data): void
    {
        $this->guard('shop.marketing');
        $type = isset(MailTexts::TYPES[$data['type'] ?? '']) ? $data['type'] : 'created';
        $item = static fn(string $name, string $detail): object => (object)['quantity' => 1, 'name' => $name, 'options_label' => $detail, 'detail' => $detail, 'gift' => 0, 'total' => '129.90'];
        header('X-Robots-Tag: noindex');
        if (str_starts_with($type, 'return_')) {
            $texts = MailTexts::get($type, ['nome' => 'Ana', 'pedido' => '000123', 'devolucao' => '000123-T1']);
            $details = ['return_requested' => 'Você pediu: trocar a peça.', 'return_approved' => "Código de postagem: 1234567890. Use até 31/12/2030.\n\nA volta é por conta da loja.", 'return_posted' => 'Rastreio: AA123456789BR.', 'return_done' => 'Devolvemos R$ 129,90 por Pix.', 'return_refused' => 'Motivo: o texto que você escrever.'][$type] ?? '';
            echo StoreMailer::render('exemplo@example.com', ['title' => $texts['title'], 'text' => trim("{$texts['text']}\n\n{$details}"), 'items' => [$item('1x Produto de exemplo', 'Tamanho M')], 'link' => url('/'), 'button' => 'Acompanhar']);
            return;
        }
        if (in_array($type, ['reminder', 'alert', 'review', 'reseller_yes', 'reseller_no'], true)) {
            $texts = MailTexts::get($type, ['nome' => 'Ana', 'pedido' => '000123', 'produto' => 'Produto de exemplo', 'empresa' => 'Empresa Exemplo']);
            echo StoreMailer::render('exemplo@example.com', [
                'title' => $texts['title'], 'text' => $texts['text'], 'items' => str_starts_with($type, 'reseller') ? [] : [$item('Produto de exemplo', 'Tamanho M')], 'link' => url('/'),
                'button' => ['reminder' => 'Voltar ao carrinho', 'alert' => 'Ver produto', 'review' => 'Avaliar', 'reseller_yes' => 'Ver produtos', 'reseller_no' => 'Ver meu cadastro'][$type], 'optout' => in_array($type, ['reminder', 'review'], true),
            ]);
            return;
        }
        if (in_array($type, ['voucher', 'voucher_paid'], true)) {
            $texts = MailTexts::get($type, ['nome' => 'Ana', 'de' => 'Bia', 'para' => 'Ana', 'valor' => 'R$ 100,00', 'pedido' => '000123']);
            $details = $type === 'voucher' ? "\n\n“O recado de quem deu o presente.”\n\nValor: R$ 100,00\nCódigo: AAAA-BBBB-CCCC-DDDD" : '';
            echo StoreMailer::render('exemplo@example.com', ['title' => $texts['title'], 'text' => $texts['text'] . $details, 'link' => url('/'), 'button' => $type === 'voucher' ? 'Abrir o presente' : 'Ver o pedido']);
            return;
        }
        $order = (object)[
            'voucher' => str_starts_with($type, 'voucher_') ? 1 : 0, 'voucher_products' => '0.00', 'voucher_shipping' => '0.00', 'number' => '000123', 'customer_name' => 'Ana Exemplo', 'expires_at' => date('Y-m-d H:i:s', time() + 86400), 'public_token' => 'exemplo', 'shipping_provider' => $type === 'pickup' ? 'retirada' : 'tabela',
            'tracking_code' => $type === 'shipped' ? 'AA123456789BR' : '', 'discount' => '0.00', 'promo_discount' => '0.00', 'promo_label' => '', 'manual_discount' => '0.00', 'credit_used' => '0.00',
            'coupon_code' => null, 'pix_discount' => '0.00', 'pix_offer' => '0.00', 'shipping' => '18.00', 'total' => '147.90',
        ];
        echo OrderMailer::render($order, [$item('Produto de exemplo', 'Tamanho M')], $type === 'pickup' ? 'shipped' : preg_replace('/^voucher_/', '', $type))[1];
    }
}
