<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Cart;
use Source\Services\Shop\CartReminders;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Orders;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Policies;
use Source\Services\Shop\Secrets;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\WhatsApp\Contacts;
use Source\Services\Shop\WhatsApp\Meta;
use Source\Services\Shop\WhatsApp\Notices;
use Source\Services\Shop\WhatsApp\RetryException;
use Source\Services\Shop\WhatsApp\Sender;
use Source\Services\Shop\WhatsApp\Senders;
use Source\Services\Shop\WhatsApp\Texts;

/** Avisos pelo WhatsApp: quem aceitou, quando sai, uma vez só, e o caminho de volta da Meta. */
final class WhatsAppTest extends ShopTestCase
{
    private const PHONE = '5531987654321';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (Notices::SWITCHES as $moment) {
            Store::set("whatsapp.{$moment}.enabled", '1');
        }
        // O dia todo aberto, para o teste não depender da hora em que roda.
        foreach (['from' => '0', 'until' => '24', 'sunday' => '1'] as $name => $value) {
            Store::set("whatsapp.{$name}", $value);
        }
    }

    protected function tearDown(): void
    {
        Senders::use(null);
        putenv('WHATSAPP_DRIVER');
        putenv('WHATSAPP_MONTHLY');
        parent::tearDown();
    }

    /** Provedor de mentira que se diz de verdade. */
    private static function provider(?\Closure $fails = null): object
    {
        $sender = new class ($fails) implements Sender {
            /** @var list<array> */
            public array $sent = [];

            public function __construct(public ?\Closure $fails)
            {
            }

            public function real(): bool
            {
                return true;
            }

            public function send(string $phone, string $moment, array $values, string $link): ?string
            {
                $this->fails && ($this->fails)();
                $this->sent[] = [$phone, $moment, $values, $link];
                return 'wamid.' . count($this->sent);
            }
        };
        Senders::use($sender);
        Secrets::put('whatsapp', ['token' => 'tok', 'app_secret' => 'segredo', 'waba_id' => '22', 'phone_id' => '11']);
        Store::set('whatsapp.templates', json_encode(array_combine(array_map(Texts::name(...), array_keys(Texts::ALL)), array_map(static fn(array $t): array => ['status' => 'APPROVED', 'category' => $t[2]], Texts::ALL))));
        return $sender;
    }

    private function accepted(bool $yes = true): object
    {
        $order = $this->order($this->variant());
        Contacts::order($order, $yes);
        return Orders::find((int)$order->id);
    }

    private function cart(): Cart
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($this->variant(), 2);
        $cart->add($this->variant(), 1);
        Contacts::cart($cart, '(31) 98765-4321', true);
        Db::run('UPDATE shop_carts SET updated_at=DATE_SUB(NOW(), INTERVAL 5 HOUR) WHERE id=:id', ['id' => $cart->id()]);
        return Cart::current();
    }

    /** @return list<array{0:string,1:string,2:string}> */
    private static function notices(): array
    {
        return array_map(static fn(object $n): array => [$n->moment, $n->status, $n->reason], Db::all('SELECT moment, status, reason FROM shop_whatsapp_notices ORDER BY id'));
    }

    public function testPhoneNumbers(): void
    {
        foreach (['(31) 98765-4321' => self::PHONE, '+55 31 98765-4321' => self::PHONE, '553187654321' => self::PHONE, '3133334444' => null, '553133334444' => null, '123' => null, '' => null] as $typed => $expected) {
            self::assertSame($expected, Contacts::phone((string)$typed), (string)$typed);
        }
        // DDD 55, do Rio Grande do Sul, não é o código do país.
        self::assertSame('5555987654321', Contacts::phone('55987654321'));
    }

    public function testNothingIsQueuedWithoutAcceptance(): void
    {
        $order = $this->accepted(false);
        Orders::transition((int)$order->id, 'paid');
        Notices::sweep();
        self::assertSame([], self::notices());
        self::assertNull(Contacts::find(self::PHONE));
    }

    public function testQuestionsFollowTheSwitchesAndBothStayApart(): void
    {
        self::assertSame(['orders', 'marketing'], array_keys(Contacts::questions()));
        self::assertStringContainsString(CONF_SITE_NAME, Contacts::questions()['orders']);
        Store::set('whatsapp.cart.enabled', '0');
        self::assertSame(['orders'], array_keys(Contacts::questions()));
        $this->accepted();
        $contact = Contacts::find(self::PHONE);
        self::assertSame([1, 0], [(int)$contact->orders, (int)$contact->marketing]);
        self::assertSame(Contacts::questions()['orders'], Db::value('SELECT notice FROM shop_whatsapp_consents'));
    }

    public function testPaidAndShippedAreSimulatedOnce(): void
    {
        $order = $this->accepted();
        $id = (int)$order->id;
        Orders::transition($id, 'paid');
        Notices::order(Orders::find($id), 'paid');
        self::assertSame(1, Notices::work());
        Orders::transition($id, 'shipped', null, ['tracking_code' => 'AB123456789BR']);
        Notices::work();
        Notices::work();
        self::assertSame([['paid', 'sent', ''], ['shipped', 'sent', '']], self::notices());
        $last = Notices::rows('shipped', '', 5, 0)[0];
        self::assertStringContainsString('AB123456789BR', $last->body);
        self::assertStringContainsString("Oi, Ana! Seu pedido {$order->number}", $last->body);
        self::assertSame([1, null], [(int)$last->simulated, $last->external_id]);
        self::assertSame([2, 7], [Notices::used(), Notices::cost()]);
        self::assertSame([], $this->requests);
    }

    public function testAnOldNewsIsNotSent(): void
    {
        $order = $this->accepted();
        Orders::transition((int)$order->id, 'paid');
        Orders::transition((int)$order->id, 'shipped');
        Notices::work();
        self::assertSame([['paid', 'skipped', 'O pedido já mudou de situação'], ['shipped', 'sent', '']], self::notices());
    }

    public function testPickupHasItsOwnText(): void
    {
        $order = $this->accepted();
        Db::update('shop_orders', (int)$order->id, ['shipping_provider' => 'retirada']);
        Orders::transition((int)$order->id, 'paid');
        Orders::transition((int)$order->id, 'shipped');
        self::assertSame('pickup', self::notices()[1][0]);
    }

    public function testPixReminder(): void
    {
        Store::set('payment.pix.enabled', '1');
        Store::set('payment.pix.key', 'loja@example.com');
        $order = $this->accepted();
        $payment = Payments::start($order, 'pix:pix');
        Notices::sweep();
        self::assertSame([], self::notices());
        Db::run('UPDATE shop_payments SET created_at=DATE_SUB(NOW(), INTERVAL 31 MINUTE) WHERE id=:id', ['id' => $payment->id]);
        Notices::sweep();
        Notices::sweep();
        self::assertSame([['pix', 'queued', '']], self::notices());
        // Pagou enquanto o aviso esperava.
        Payments::confirmManually((int)$order->id, 1);
        Notices::work();
        self::assertSame('skipped', self::notices()[0][1]);
        self::assertSame(['paid', 'sent', ''], self::notices()[1]);
    }

    public function testPixReminderIgnoresWhoChoseAnotherWay(): void
    {
        $order = $this->accepted();
        foreach (['pix', 'boleto'] as $n => $method) {
            Db::insert('shop_payments', ['order_id' => $order->id, 'provider' => 'asaas', 'method' => $method, 'idempotency_key' => "k{$n}", 'amount' => '120.00', 'created_at' => date('Y-m-d H:i:s', time() - 7200)]);
        }
        Notices::sweep();
        self::assertSame([], self::notices());
    }

    public function testCartReminder(): void
    {
        $cart = $this->cart();
        Notices::sweep();
        Notices::sweep();
        Notices::work();
        self::assertSame([['cart', 'sent', '']], self::notices());
        $notice = Notices::rows('cart', '', 1, 0)[0];
        self::assertStringContainsString('e mais 2 itens no carrinho', $notice->body);
        // A semana de pausa vale mesmo com outra parada do mesmo carrinho.
        Db::run('UPDATE shop_carts SET updated_at=DATE_SUB(NOW(), INTERVAL 6 HOUR) WHERE id=:id', ['id' => $cart->id()]);
        Notices::sweep();
        self::assertCount(1, self::notices());
        self::assertSame($cart->id(), Notices::cartOf(Notices::token((int)$notice->id)));
        self::assertNull(Notices::cartOf(((int)$notice->id + 1) . substr(Notices::token((int)$notice->id), strlen((string)$notice->id))));
    }

    public function testCartReminderStopsWhenThePersonUnticksBuysOrReturns(): void
    {
        $cart = $this->cart();
        Notices::sweep();
        Contacts::cart($cart, '31987654321', false);
        Notices::work();
        self::assertSame('O cliente parou os avisos', self::notices()[0][2]);
        self::assertNull(Cart::current()->phone());

        $this->cart();
        $this->order($this->variant(), 1, null, 'outro@example.com');
        Notices::sweep();
        self::assertCount(1, self::notices(), 'Quem comprou com o mesmo celular não recebe.');

        Db::run('DELETE FROM shop_orders');
        Db::run('DELETE FROM shop_carts');
        $cart = $this->cart();
        Notices::sweep();
        Db::run('UPDATE shop_carts SET updated_at=DATE_ADD(NOW(), INTERVAL 1 MINUTE) WHERE id=:id', ['id' => $cart->id()]);
        Notices::work();
        self::assertSame('O cliente voltou à loja', self::notices()[1][2]);
    }

    public function testBuyingClearsThePhoneFromTheCart(): void
    {
        $cart = $this->cart();
        $cart->clear();
        self::assertNull(Db::value('SELECT phone FROM shop_carts WHERE id=:id', ['id' => $cart->id()]));
    }

    public function testOnlyARealNoticeReplacesTheEmail(): void
    {
        Store::set('cart.reminder.enabled', '1');
        $cart = $this->cart();
        Db::run("UPDATE shop_carts SET email='ana@example.com', updated_at=updated_at WHERE id=:id", ['id' => $cart->id()]);
        self::provider();
        Notices::sweep();
        self::assertSame(0, CartReminders::send());
        Db::run('UPDATE shop_whatsapp_notices SET simulated=1');
        self::assertSame(1, CartReminders::send());
        Db::run('DELETE FROM shop_whatsapp_notices');
        Notices::sweep();
        self::assertSame([], self::notices(), 'Lembrado por e-mail, não é lembrado de novo.');
    }

    public function testOpeningHours(): void
    {
        foreach (['from' => '9', 'until' => '20', 'sunday' => '0'] as $name => $value) {
            Store::set("whatsapp.{$name}", $value);
        }
        $at = static fn(string $time, bool $marketing = false): string => date('D H:i', Notices::opening(strtotime($time), $marketing));
        self::assertSame('Fri 15:10', $at('2027-01-01 15:10'));
        self::assertSame('Fri 09:00', $at('2027-01-01 03:00'));
        self::assertSame('Sat 09:00', $at('2027-01-01 20:00'));
        self::assertSame('Sun 09:00', $at('2027-01-02 21:00'));
        self::assertSame('Mon 09:00', $at('2027-01-02 21:00', true));
        self::assertSame('Mon 09:00', $at('2027-01-03 12:00', true));
    }

    public function testOutsideTheHoursTheNoticeWaits(): void
    {
        $order = $this->accepted();
        Orders::transition((int)$order->id, 'paid');
        $hour = (int)date('G');
        Store::set('whatsapp.from', (string)($hour < 23 ? $hour + 1 : 0));
        Store::set('whatsapp.until', $hour < 23 ? '24' : '23');
        self::assertSame(0, Notices::work());
        self::assertSame('queued', self::notices()[0][1]);
        self::assertGreaterThan(date('Y-m-d H:i:s'), Db::value('SELECT due_at FROM shop_whatsapp_notices'));
    }

    public function testMonthlyLimit(): void
    {
        Store::set('whatsapp.monthly', '1');
        foreach ([1, 2] as $_) {
            Orders::transition((int)$this->accepted()->id, 'paid');
        }
        Notices::work();
        self::assertSame(['sent', 'skipped'], array_column(self::notices(), 1));
        putenv('WHATSAPP_MONTHLY=0');
        self::assertSame(0, Notices::limit());
    }

    public function testARealSendRetriesOnlyWhenMetaSaysItDidNotLeave(): void
    {
        $sender = self::provider(static fn() => throw new RetryException('O WhatsApp pediu para esperar'));
        $order = $this->accepted();
        Orders::transition((int)$order->id, 'paid');
        for ($try = 1; $try <= 3; $try++) {
            Db::run('UPDATE shop_whatsapp_notices SET due_at=NOW()');
            Notices::work();
            self::assertSame($try < 3 ? 'queued' : 'failed', self::notices()[0][1]);
        }
        $sender->fails = static fn() => throw new \RuntimeException('Sem resposta');
        Orders::transition((int)$order->id, 'shipped');
        Notices::work();
        self::assertSame('failed', self::notices()[1][1]);
    }

    public function testASimulatedNoticeNeverBecomesReal(): void
    {
        Orders::transition((int)$this->accepted()->id, 'paid');
        $sender = self::provider();
        Notices::work();
        self::assertSame([], $sender->sent);
        self::assertSame('O modo de envio mudou', self::notices()[0][2]);
    }

    public function testRealNeedsTheApprovedText(): void
    {
        $sender = self::provider();
        Store::set('whatsapp.templates', null);
        Orders::transition((int)$this->accepted()->id, 'paid');
        Notices::work();
        self::assertSame([], $sender->sent);
        self::assertSame('A Meta ainda não aprovou este texto', self::notices()[0][2]);
    }

    public function testDeliveryAndExitComeBackFromMeta(): void
    {
        self::provider();
        $order = $this->accepted();
        Orders::transition((int)$order->id, 'paid');
        Notices::work();
        $tell = static fn(array $value): mixed => Notices::receive(['entry' => [['changes' => [['field' => 'messages', 'value' => $value + ['metadata' => ['phone_number_id' => '11']]]]]]]);
        $tell(['metadata' => ['phone_number_id' => '99'], 'statuses' => [['id' => 'wamid.1', 'status' => 'read']]]);
        self::assertSame('sent', self::notices()[0][1]);
        $tell(['statuses' => [['id' => 'wamid.1', 'status' => 'read', 'recipient_user_id' => 'BR.123']]]);
        $tell(['statuses' => [['id' => 'wamid.1', 'status' => 'delivered']]]);
        self::assertSame('read', self::notices()[0][1]);
        $tell(['messages' => [['from_user_id' => 'BR.123', 'type' => 'text', 'text' => ['body' => 'quero sair de casa com ela']]]]);
        self::assertSame(1, (int)Contacts::find(self::PHONE)->orders);
        Contacts::accept(self::PHONE, 'marketing', 'x');
        $tell(['messages' => [['from' => self::PHONE, 'type' => 'button', 'button' => ['payload' => Texts::STOP_CODE, 'text' => Texts::STOP]]]]);
        self::assertSame([1, 0], [(int)Contacts::find(self::PHONE)->orders, (int)Contacts::find(self::PHONE)->marketing]);
        // Sem o número, a pessoa é achada pelo código dela.
        $tell(['messages' => [['from_user_id' => 'BR.123', 'type' => 'text', 'text' => ['body' => ' Sair. ']]]]);
        self::assertSame(0, (int)Contacts::find(self::PHONE)->orders);
        Orders::transition((int)$order->id, 'shipped');
        self::assertCount(1, self::notices());
    }

    public function testRequestToMetaAndItsRefusals(): void
    {
        self::provider();
        Senders::use(null);
        self::assertFalse(Senders::current()->real(), 'Sem WHATSAPP_DRIVER nada é real.');
        putenv('WHATSAPP_DRIVER=meta');
        self::assertFalse(Senders::current()->real(), 'Falta ligar no painel.');
        Store::set(Senders::REAL, '1');
        self::assertTrue(Senders::current()->real());
        $code = null;
        $this->answer(static function () use (&$code): array {
            return $code ? [400, ['error' => ['code' => $code, 'message' => 'x']]] : [200, ['messages' => [['id' => 'wamid.9']]]];
        });
        self::assertSame('wamid.9', (new Meta())->send(self::PHONE, 'cart', ['Camiseta'], '5-abc'));
        $sent = $this->requests[0];
        self::assertStringStartsWith('https://graph.facebook.com/v27.0/11/messages?appsecret_proof=', $sent['url']);
        self::assertSame('Bearer tok', $sent['headers']['Authorization']);
        self::assertSame([self::PHONE, 'template', Texts::name('cart'), 'pt_BR'], [$sent['body']['to'], $sent['body']['type'], $sent['body']['template']['name'], $sent['body']['template']['language']['code']]);
        self::assertSame(['body', 'button', 'button'], array_column($sent['body']['template']['components'], 'type'));
        self::assertSame('5-abc', $sent['body']['template']['components'][1]['parameters'][0]['text']);
        foreach ([130429 => RetryException::class, 131026 => \RuntimeException::class] as $code => $class) {
            try {
                (new Meta())->send(self::PHONE, 'paid', ['Ana', 'P1'], 'x');
                self::fail('Devia recusar.');
            } catch (\RuntimeException $exception) {
                self::assertSame($class, $exception::class);
            }
        }
    }

    public function testConnectAndTemplates(): void
    {
        $typed = ['phone_id' => '11', 'waba_id' => '22', 'token' => 'tok', 'app_secret' => 'segredo'];
        $listed = [];
        $this->answer(static function (string $method, string $url, ?array $body) use (&$listed): array {
            if (str_contains($url, '/message_templates')) {
                if ($method === 'POST') {
                    $listed[] = ['name' => $body['name'], 'status' => 'PENDING', 'category' => $body['category']];
                }
                return [200, ['data' => $listed]];
            }
            return [200, ['display_phone_number' => '+55 31 90000-0000', 'verified_name' => 'Loja', 'success' => true]];
        });
        self::assertTrue(Meta::connect($typed));
        self::assertSame(['override_callback_uri' => url('/webhooks/whatsapp'), 'verify_token' => Meta::verifyToken()], $this->requests[1]['body']);
        self::assertStringNotContainsString('segredo', json_encode([Meta::status(), Db::all('SELECT payload FROM shop_credentials')]));
        Meta::submit();
        Meta::submit();
        self::assertCount(count(Texts::ALL), $listed, 'Cada texto vai uma vez só.');
        self::assertFalse(Meta::approved('pix'));
        $raw = '{"a":1}';
        self::assertTrue(Meta::validSignature($raw, 'sha256=' . hash_hmac('sha256', $raw, 'segredo')));
        self::assertFalse(Meta::validSignature($raw, 'sha256=x'));
        Meta::disconnect();
        self::assertFalse(Meta::connected());
        self::assertFalse(Meta::validSignature($raw, 'sha256=' . hash_hmac('sha256', $raw, '')));
        $this->expectException(ShopException::class);
        Meta::connect(['phone_id' => '11']);
    }

    /** As regras da Meta para um texto ser aceito. */
    public function testTemplatesFitTheRules(): void
    {
        foreach (Texts::ALL as $moment => [, , , , $samples, $button]) {
            $text = Texts::template($moment);
            self::assertSame(count($samples), preg_match_all('/\{\{\d\}\}/', $text), $moment);
            self::assertDoesNotMatchRegularExpression('/^\{\{|\}\}$/', $text);
            self::assertStringNotContainsString('{{', Texts::sample($moment));
            self::assertLessThanOrEqual(25, mb_strlen($button));
            self::assertMatchesRegularExpression('/^[a-z0-9_]+$/', Texts::name($moment));
        }
        self::assertLessThanOrEqual(60, mb_strlen(Texts::FOOTER));
    }

    public function testStopOnTheOrderPageAndErase(): void
    {
        $order = $this->accepted();
        Orders::transition((int)$order->id, 'paid');
        Contacts::leaveOrder($order);
        Notices::work();
        Orders::transition((int)$order->id, 'shipped');
        self::assertSame([['paid', 'skipped', 'O cliente parou os avisos']], self::notices());
        $this->cart();
        Contacts::erase((int)Contacts::find(self::PHONE)->id);
        self::assertSame([], self::notices());
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_carts WHERE phone IS NOT NULL'));
    }

    public function testErasingTheAccountErasesTheNumber(): void
    {
        $user = Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => 'ana@apagar.test', 'document' => '80000000009', 'password' => 'x', 'level' => 1]);
        $order = $this->accepted();
        Db::run('UPDATE shop_orders SET user_id=:u WHERE id=:id', ['u' => $user, 'id' => $order->id]);
        Orders::transition((int)$order->id, 'paid');
        Notices::work();
        Db::run("UPDATE shop_orders SET status='delivered' WHERE id=:id", ['id' => $order->id]);
        Customers::erase($user);
        self::assertNull(Contacts::find(self::PHONE));
        self::assertSame([], self::notices());
    }

    public function testPrivacyTextFollowsTheSwitches(): void
    {
        self::assertStringContainsString('responda SAIR', Policies::html('privacidade'));
        self::assertArrayNotHasKey('WhatsApp (Meta)', Policies::partners());
        self::provider();
        self::assertArrayHasKey('WhatsApp (Meta)', Policies::partners());
        foreach (Notices::SWITCHES as $moment) {
            Store::set("whatsapp.{$moment}.enabled", '0');
        }
        self::assertStringNotContainsString('WhatsApp', Policies::html('privacidade'));
    }
}
