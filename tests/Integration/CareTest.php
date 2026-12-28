<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\Cart;
use Source\Services\Shop\MailTexts;
use Source\Services\Shop\OrderMailer;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Redirects;
use Source\Services\Shop\Searches;
use Source\Services\Shop\ShopException;

/** Buscas dos clientes, endereços antigos e textos dos e-mails. */
final class CareTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['shop_searches', 'shop_redirects', 'shop_missing_pages'] as $table) {
            Db::run("DELETE FROM {$table}");
        }
        Db::run("DELETE FROM shop_rate_limits");
        foreach ([...array_keys(MailTexts::TYPES), 'footer'] as $key) {
            \Source\Services\Shop\Store::set("mail.{$key}", '');
        }
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
    }

    public function testSearchesCountTheWordAndLeaveTheListWhenSomethingIsFound(): void
    {
        Searches::record('  Moletom   Preto ', 0);
        Searches::record('moletom preto', 0);
        Searches::record('camiseta', 3);
        self::assertSame(['moletom preto'], array_column(Searches::top(30, true), 'term'));
        self::assertSame(2, (int)Searches::top(30, true)[0]->hits);
        self::assertCount(2, Searches::top(30, false));
        Searches::record('moletom preto', 1);
        self::assertSame([], Searches::top(30, true));
    }

    public function testSearchesIgnorePersonalDataAndRobots(): void
    {
        foreach (['ana@example.com', '529.982.247-25', '(11) 98765-4321', 'a'] as $typed) {
            Searches::record($typed, 0);
        }
        $_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
        Searches::record('mochila', 0);
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_searches'));
    }

    public function testRedirectFindsTheMostSpecificRule(): void
    {
        Redirects::save('https://antiga.example.com/Camiseta-Preta/', '/produto/camiseta', 'exact');
        Redirects::save('/loja/produto.php?id=12', '/produto/doze', 'exact');
        Redirects::save('/blog', 'https://blog.example.com/', 'prefix');
        Redirects::save('/blog/sobre', '/sobre', 'exact');
        self::assertSame(url('/produto/camiseta'), Redirects::find('/camiseta-preta?utm_source=x'));
        self::assertSame(url('/produto/doze'), Redirects::find('/loja/produto.php?id=12'));
        self::assertNull(Redirects::find('/loja/produto.php?id=13'));
        self::assertSame('https://blog.example.com/', Redirects::find('/blog/2020/texto'));
        self::assertSame(url('/sobre'), Redirects::find('/blog/sobre'));
        self::assertNull(Redirects::find('/blogueiras'));
        self::assertSame(1, (int)Db::value("SELECT hits FROM shop_redirects WHERE source='/Camiseta-Preta'"));
    }

    public function testRedirectRefusesLoopsAndUnsafeTargets(): void
    {
        Redirects::save('/a', '/b', 'exact');
        Redirects::save('/b', '/c', 'exact');
        foreach ([['/c', '/a'], ['/d', '/d'], ['/', '/x'], ['/e', 'javascript:alert(1)'], ['/e', '//fora.example.com']] as [$from, $to]) {
            try {
                Redirects::save($from, $to, 'exact');
                self::fail("{$from} para {$to} foi aceito");
            } catch (ShopException) {
                self::assertNull(Redirects::find($from, false));
            }
        }
        self::assertStringNotContainsString("\n", (string)Redirects::normalize("/x%0d%0aSet-Cookie:a"));
    }

    public function testImportIsAllOrNothing(): void
    {
        self::assertSame(2, Redirects::import("/um;/produto/um\n\n/dois\t/produto/dois\n"));
        try {
            Redirects::import("/tres;/produto/tres\n/quatro");
            self::fail('linha incompleta foi aceita');
        } catch (ShopException $exception) {
            self::assertStringContainsString('Linha 2', $exception->getMessage());
        }
        self::assertSame(2, (int)Db::value('SELECT COUNT(*) FROM shop_redirects'));
    }

    public function testMissingPagesSkipOrderKeysAndAttacks(): void
    {
        foreach (['/sumiu?email=ana@example.com', '/sumiu/', '/pedido/' . str_repeat('a', 64), '/wp-login.php', '/.env', '/favicon.ico', '/apple-touch-icon.png'] as $path) {
            Redirects::missing($path);
        }
        $rows = Db::all('SELECT * FROM shop_missing_pages');
        self::assertSame(['/sumiu'], array_column($rows, 'path'));
        self::assertSame(2, (int)$rows[0]->hits);
        Redirects::save('/sumiu', '/produtos', 'exact');
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_missing_pages'));
    }

    public function testMailUsesTheEditedTextAndGoesBackToTheOriginal(): void
    {
        $cart = Cart::current();
        $cart->add($this->variant(5, '50.00'), 1);
        $order = Orders::place($cart, self::customer(), Freight::quotes('01310100', $cart->summary())[0], bin2hex(random_bytes(16)), null);
        $order = Db::one('SELECT * FROM shop_orders WHERE id=:id', ['id' => $order->id]);
        $items = Orders::items((int)$order->id);
        self::assertSame("Pagamento confirmado: pedido {$order->number}", OrderMailer::render($order, $items, 'paid')[0]);
        MailTexts::save('paid', ['subject' => 'Oba, {nome}!', 'title' => '', 'text' => "Pedido {pedido}\n<b>ok</b>"]);
        MailTexts::saveFooter('Fale com a gente');
        [$subject, $html] = OrderMailer::render($order, $items, 'paid');
        self::assertSame('Oba, ' . explode(' ', $order->customer_name)[0] . '!', $subject);
        self::assertStringContainsString("Pedido {$order->number}<br", $html);
        self::assertStringContainsString('&lt;b&gt;ok&lt;/b&gt;', $html);
        self::assertStringContainsString('Pagamento confirmado', $html);
        self::assertStringContainsString('Fale com a gente', $html);
        MailTexts::save('paid', []);
        self::assertFalse(MailTexts::edited('paid'));
        $this->expectException(ShopException::class);
        MailTexts::save('paid', ['text' => 'Use {cupom}']);
    }

    public function testMailSubjectHasNoLineBreak(): void
    {
        self::assertSame('Camiseta Bcc: x voltou', MailTexts::get('alert', ['produto' => "Camiseta\r\nBcc: x"])['subject']);
    }
}
