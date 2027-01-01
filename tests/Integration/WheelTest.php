<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Cart;
use Source\Services\Shop\Contacts;
use Source\Services\Shop\Db;
use Source\Services\Shop\Freight;
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Landings;
use Source\Services\Shop\Orders;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wheels;
use Source\Services\Shop\WheelSpin;

/** Roleta, presente e lista de contatos. */
final class WheelTest extends ShopTestCase
{
    /** @param list<array<string,mixed>> $prizes */
    private static function wheel(array $prizes, string $mode = 'draw', array $more = [], bool $on = true): object
    {
        $wheel = Wheels::find(Wheels::create('Boas-vindas', $mode));
        [$next, $rows] = Wheels::read($wheel, $more + ['title' => 'Gire', 'button' => 'Girar', 'checked' => '1', 'prizes' => $prizes], [null, null]);
        Wheels::save($next, $rows);
        if ($on) {
            Wheels::turn($next, true);
        }
        return Wheels::find((int)$wheel->id);
    }

    private static function prize(string $label, string $kind, string $value, string $chance, array $more = []): array
    {
        return $more + ['label' => $label, 'kind' => $kind, 'value' => $value, 'chance' => $chance, 'color' => '#1f3a5f'];
    }

    /** Outra pessoa, em outro navegador e outra conexão. */
    private static function play(object $wheel, string $email, bool $marketing = false): array
    {
        static $n = 0;
        $_COOKIE = [];
        $_SERVER['REMOTE_ADDR'] = '10.0.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1);
        return WheelSpin::play((int)$wheel->id, $email, '', $marketing);
    }

    private function refused(string $part, callable $work): void
    {
        try {
            $work();
        } catch (ShopException $exception) {
            self::assertStringContainsString($part, $exception->getMessage());
            return;
        }
        self::fail("Devia recusar: {$part}");
    }

    private static function buy(int $variant, string $coupon, string $email, string $document = '52998224725'): object
    {
        $_COOKIE = [];
        $cart = Cart::current();
        $cart->add($variant, 1);
        $cart->applyCoupon($coupon);
        return Orders::place($cart, ['customer_document' => $document] + self::customer($email), Freight::quotes('30130010', $cart->summary())[0], bin2hex(random_bytes(16)), null);
    }

    public function testStartsOffAndOnlyTurnsOnWhenHonest(): void
    {
        $wheel = Wheels::find(Wheels::create('Roleta', 'draw'));
        self::assertSame('off', $wheel->state);
        self::assertNull(Wheels::popup('/'));
        $this->refused('advogado', static fn() => Wheels::turn($wheel, true));
        $this->refused('somam 60%', static fn() => self::wheel([self::prize('10%', 'percent', '10', '50'), self::prize('Nada', 'none', '', '10')]));
        $this->refused('maior que zero', static fn() => self::wheel([self::prize('90%', 'percent', '90', '0'), self::prize('Nada', 'none', '', '100')]));
        $this->refused('pelo menos um cupom', static fn() => self::wheel([self::prize('A', 'none', '', '50'), self::prize('B', 'none', '', '50')]));
        // No ar, uma edição ruim não entra.
        $live = self::wheel([self::prize('10%', 'percent', '10', '50'), self::prize('Nada', 'none', '', '50')]);
        [$next, $rows] = Wheels::read($live, ['title' => 'Gire', 'button' => 'Girar', 'checked' => '1', 'prizes' => [self::prize('10%', 'percent', '10', '40')]], [null, null]);
        $this->refused('não pode ser salva', static fn() => Wheels::save($next, $rows));
        self::assertCount(2, Wheels::prizes((int)$live->id));
    }

    public function testStartsWithCouponsOnlyAndDemoNeedsNoConfirmation(): void
    {
        $wheel = Wheels::find(Wheels::create('Roleta', 'draw'));
        $prizes = Wheels::prizes((int)$wheel->id);
        self::assertSame([], array_diff(array_column($prizes, 'kind'), ['percent', 'fixed', 'free_shipping']));
        self::assertSame(10000, array_sum(array_column($prizes, 'chance')));
        self::assertStringContainsString('Todo giro dá um cupom. O desconto varia', implode(' ', Wheels::rules($wheel, WheelSpin::odds($wheel))));
        try {
            Wheels::demo(true);
            Wheels::turn($wheel, true);
            self::assertSame('running', Wheels::find((int)$wheel->id)->state);
        } finally {
            Wheels::demo(null);
        }
        // A mesma loja, publicada: sai do ar até alguém confirmar.
        self::assertSame('off', Wheels::find((int)$wheel->id)->state);
        $this->refused('não está no ar', static fn() => self::play($wheel, 'ana@example.com'));
    }

    public function testDrawFollowsTheChancesShown(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '25'), self::prize('Frete', 'free_shipping', '', '5,5'), self::prize('Nada', 'none', '', '69,5')]);
        $draw = new \ReflectionMethod(WheelSpin::class, 'draw');
        $odds = WheelSpin::odds($wheel);
        self::assertSame([2500, 550, 6950], array_map(static fn(object $p): int => (int)$p->chance, $odds));
        $hits = ['10%' => 0, 'Frete' => 0, 'Nada' => 0];
        for ($i = 0; $i < 20000; $i++) {
            $hits[$draw->invoke(null, $odds)->label]++;
        }
        // Seis desvios-padrão: só falha se o sorteio estiver errado.
        foreach (['10%' => .25, 'Frete' => .055, 'Nada' => .695] as $label => $p) {
            self::assertEqualsWithDelta($p, $hits[$label] / 20000, 6 * sqrt($p * (1 - $p) / 20000), $label);
        }
    }

    public function testSoldOutPrizeLeavesAndItsChanceGoesToNoPrize(): void
    {
        $wheel = self::wheel([self::prize('50%', 'percent', '50', '20', ['quantity' => '1']), self::prize('5%', 'percent', '5', '30'), self::prize('Nada', 'none', '', '50')]);
        Db::run("UPDATE shop_wheel_prizes SET won=1 WHERE label='50%'");
        self::assertSame(['5%' => 3000, 'Nada' => 7000], array_map('intval', array_column(WheelSpin::odds($wheel), 'chance', 'label')));
        Db::run("UPDATE shop_wheel_prizes SET quantity=1, won=1 WHERE label='5%'");
        self::assertSame([], WheelSpin::odds($wheel));
        $this->refused('acabaram', static fn() => self::play($wheel, 'ana@example.com'));
        self::assertNull(Wheels::popup('/'));
    }

    public function testPrizeIsACouponForThatPersonOnly(): void
    {
        $wheel = self::wheel([self::prize('10% de desconto', 'percent', '10', '', ['days' => '5', 'min_subtotal' => '50'])], 'same');
        $won = self::play($wheel, ' Ana@Example.com ');
        self::assertTrue($won['wins']);
        self::assertMatchesRegularExpression('/^[2-9A-Z]{4}-[2-9A-Z]{4}$/', $won['code']);
        self::assertSame($won['code'], WheelSpin::waiting()?->code);
        $variant = $this->variant();
        $this->refused('e-mail que ganhou', static fn() => self::buy($variant, $won['code'], 'outra@example.com'));
        $order = self::buy($variant, $won['code'], 'ana@example.com');
        self::assertSame('10.00', $order->discount);
        $this->refused('não está mais disponível', static fn() => self::buy($variant, $won['code'], 'ana@example.com'));
        // Outro e-mail, mesmo CPF: a compra não aceita. Outro CPF passa.
        $second = self::play($wheel, 'ana2@example.com');
        $this->refused('CPF', static fn() => self::buy($variant, $second['code'], 'ana2@example.com'));
        self::assertSame('10.00', self::buy($variant, $second['code'], 'ana2@example.com', '11144477735')->discount);
        $cheap = $this->variant(5, '30.00');
        $third = self::play($wheel, 'bia@example.com');
        $this->refused('a partir de', static fn() => self::buy($cheap, $third['code'], 'bia@example.com', '39053344705'));
    }

    public function testOnePersonPlaysOnce(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '')], 'same', ['repeat' => '30']);
        self::play($wheel, 'ana.souza+loja@gmail.com');
        // O mesmo navegador, e a mesma caixa de entrada escrita de outro jeito.
        $this->refused('já participou', static fn() => WheelSpin::play((int)$wheel->id, 'nova@example.com', '', false));
        $this->refused('já participou', static fn() => self::play($wheel, 'anasouza@gmail.com'));
        $this->refused('e-mail', static fn() => self::play($wheel, 'sem-arroba'));
        Db::run('UPDATE shop_wheel_spins SET created_at=DATE_SUB(NOW(), INTERVAL 31 DAY)');
        self::assertTrue(self::play($wheel, 'anasouza@gmail.com')['wins']);
        Wheels::turn($wheel, false);
        $this->refused('não está no ar', static fn() => self::play($wheel, 'bia@example.com'));
    }

    public function testWhoPlayedNeverSeesItAgainEvenOnAnotherDevice(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '50'), self::prize('5%', 'percent', '5', '50')], 'draw', ['popup' => '1', 'again' => '1']);
        self::assertSame(1, $wheel->settings->again);
        self::assertNotNull(Wheels::popup('/'));
        self::play($wheel, 'ana@example.com');
        self::assertNull(Wheels::popup('/'));
        $_COOKIE = [];
        self::assertNotNull(Wheels::popup('/'));
        self::assertTrue(WheelSpin::played($wheel, 'Ana+x@example.com'));
        self::assertFalse(WheelSpin::played($wheel, 'bia@example.com'));
        self::assertFalse(WheelSpin::played($wheel, null));
        // Com prazo, a pessoa volta a ver quando ele passa.
        [$next, $rows] = Wheels::read($wheel, ['title' => 'Gire', 'button' => 'Girar', 'checked' => '1', 'repeat' => '7'], [null, null]);
        Db::run('UPDATE shop_wheel_spins SET created_at=DATE_SUB(NOW(), INTERVAL 8 DAY)');
        self::assertTrue(WheelSpin::played($wheel, 'ana@example.com'));
        self::assertFalse(WheelSpin::played($next, 'ana@example.com'));
    }

    public function testOldFreeNumberOfDaysBecomesTheNearestOption(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '100')], 'same');
        foreach ([5 => 7, 7 => 7, 14 => 30, 90 => 365] as $old => $new) {
            Db::run("UPDATE shop_wheels SET settings=JSON_SET(settings, '$.again', {$old})");
            self::assertSame($new, Wheels::find((int)$wheel->id)->settings->again);
        }
    }

    public function testLookIsTheMerchantsAndOnlyAcceptsColors(): void
    {
        $plain = self::wheel([self::prize('10%', 'percent', '10', '100')], 'same');
        self::assertSame('', Wheels::style($plain));
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '100')], 'same', ['colors' => ['back' => '#101010', 'rim' => 'red;}', 'x' => '#ffffff', 'button' => '#FFCC00'], 'corners' => 'round', 'won' => 'Oba', 'go' => 'Comprar', 'go_link' => '/ofertas', 'image' => '../../.env']);
        self::assertSame(['back' => '#101010', 'button' => '#ffcc00'], $wheel->settings->colors);
        self::assertSame('', $wheel->settings->image);
        $look = Wheels::look($wheel);
        // Fundo escuro puxa texto claro sozinho, e botão claro puxa letra escura.
        self::assertSame(['#ffffff', '#141218', '#ffffff'], [$look['ink'], $look['button_ink'], $look['rim']]);
        self::assertStringContainsString('--paper:#101010', Wheels::style($wheel));
        self::assertStringContainsString('--radius:24px', Wheels::style($wheel));
        self::assertSame([], preg_grep('/difícil de ler/', Wheels::warnings($wheel, Wheels::prizes((int)$wheel->id))));
        $bad = self::wheel([self::prize('10%', 'percent', '10', '100')], 'same', ['colors' => ['back' => '#ffffff', 'ink' => '#eeeeee']]);
        self::assertNotSame([], preg_grep('/difícil de ler/', Wheels::warnings($bad, Wheels::prizes((int)$bad->id))));
    }

    public function testCategoryOutOfPromotionsGetsNoDiscountAndTheRulesSaySo(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '100')], 'same');
        $said = static fn(): string => implode(' ', Wheels::rules($wheel, WheelSpin::odds($wheel)));
        self::assertStringNotContainsString('não vale para', str_replace('não valem', '', $said()));
        $sale = Db::insert('shop_categories', ['name' => 'Liquidação', 'slug' => 'liquidacao', 'no_promo' => 1]);
        $inSale = $this->variant(5, '100.00');
        Db::insert('shop_product_categories', ['product_id' => Db::value('SELECT product_id FROM shop_variants WHERE id=:v', ['v' => $inSale]), 'category_id' => $sale]);
        self::assertStringContainsString('O desconto não vale para produtos de Liquidação.', $said());
        $code = self::play($wheel, 'ana@example.com')['code'];
        $cart = Cart::current();
        $cart->add($inSale, 1);
        $cart->add($this->variant(5, '50.00'), 1);
        $cart->applyCoupon($code);
        self::assertSame(500, $cart->summary()->coupon_discount);
    }

    public function testSliceTextFitsBetweenThePointerAndTheCenter(): void
    {
        self::assertLessThan(172, WheelSpin::TEXT, 'A ponta do ponteiro chega a 172 do centro.');
        foreach ([2, 3, 6, 12] as $many) {
            $odds = array_map(static fn(int $n): object => (object)['id' => $n, 'label' => ['5%', '15% de desconto em tudo', 'Extraordinariamente bom já'][$n % 3], 'color' => '#1f3a5f'], range(0, $many - 1));
            foreach (WheelSpin::slices($odds) as $slice) {
                $inner = WheelSpin::TEXT - max(array_map('mb_strlen', $slice['lines'])) * .56 * $slice['size'];
                self::assertGreaterThan(30, $inner, 'O texto não entra no círculo do meio.');
                self::assertLessThanOrEqual(2 * $inner * tan(deg2rad(min(80, 180 / $many))) + .1, count($slice['lines']) * $slice['size'] * 1.12);
            }
        }
    }

    public function testConnectionHasALimit(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '')], 'same');
        for ($i = 0; $i < 20; $i++) {
            $_COOKIE = [];
            $_SERVER['REMOTE_ADDR'] = '10.9.9.9';
            WheelSpin::play((int)$wheel->id, "p{$i}@example.com", '', false);
        }
        $_COOKIE = [];
        $this->refused('Muitas tentativas', static fn() => WheelSpin::play((int)$wheel->id, 'p20@example.com', '', false));
    }

    public function testGiftGoesWithThePurchaseAndNeverBeyondStock(): void
    {
        $gift = $this->variant(1, '40.00');
        $wheel = self::wheel([self::prize('Brinde', 'gift', '', '60', ['variant_id' => (string)$gift]), self::prize('5%', 'percent', '5', '40')]);
        Db::run("UPDATE shop_wheel_prizes SET chance=10000 WHERE kind='gift'");
        Db::run("UPDATE shop_wheel_prizes SET chance=0 WHERE kind='percent'");
        $won = self::play($wheel, 'ana@example.com');
        self::assertSame(0, WheelSpin::giftsLeft($gift));
        self::assertSame([], WheelSpin::odds($wheel));
        $variant = $this->variant();
        $order = self::buy($variant, $won['code'], 'ana@example.com');
        self::assertSame('0.00', $order->discount);
        self::assertSame($gift, (int)Db::value('SELECT variant_id FROM shop_order_items WHERE order_id=:o AND gift=1', ['o' => $order->id]));
        self::assertSame([1, 1], $this->stock($gift));
    }

    public function testGiftSoldBeforeUseDoesNotBurnTheCoupon(): void
    {
        $gift = $this->variant(1);
        $wheel = self::wheel([self::prize('Brinde', 'gift', '', '100', ['variant_id' => (string)$gift]), self::prize('Outro', 'gift', '', '0', ['variant_id' => (string)$gift])], 'draw', [], false);
        Db::run('UPDATE shop_wheels SET active=1');
        $won = self::play($wheel, 'ana@example.com');
        Db::run('UPDATE shop_variants SET stock=0 WHERE id=:id', ['id' => $gift]);
        $variant = $this->variant();
        $this->refused('sem estoque', static fn() => self::buy($variant, $won['code'], 'ana@example.com'));
        self::assertSame(0, (int)Db::value('SELECT used FROM shop_coupons WHERE code=:c', ['c' => $won['code']]));
    }

    public function testPopupStaysAwayFromCheckout(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '')], 'same', ['popup' => '1', 'where' => 'all']);
        foreach (['/', '/produto/tenis', '/diario'] as $path) {
            self::assertSame((int)$wheel->id, (int)Wheels::popup($path)?->id, $path);
        }
        foreach (['/carrinho', '/finalizar', '/pedido/abc', '/conta', '/conta/entrar', '/p/privacidade', '/contato/sair/x'] as $path) {
            self::assertNull(Wheels::popup($path), $path);
        }
        self::play($wheel, 'ana@example.com');
        self::assertNull(Wheels::popup('/'));
    }

    public function testMarketingNeedsItsOwnYes(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '')], 'same');
        self::play($wheel, 'nao@example.com');
        self::play($wheel, 'sim@example.com', true);
        Contacts::join('novidades@example.com', '', 'newsletter', '', 'Aceito.');
        $emails = static fn(array $filter): array => array_column(Contacts::rows(Contacts::clean($filter), 50, 0), 'email');
        self::assertSame(['novidades@example.com', 'sim@example.com'], $emails(['situacao' => 'autorizou']));
        self::assertSame(['nao@example.com'], $emails(['situacao' => 'sem']));
        self::assertSame(['sim@example.com', 'nao@example.com'], $emails(['premio' => 'ganhou', 'origem' => 'wheel']));
        self::assertSame(Contacts::notice(), Db::value('SELECT notice FROM shop_contact_consents c JOIN shop_subscribers s ON s.id=c.contact_id WHERE s.email=:e', ['e' => 'sim@example.com']));

        $yes = Contacts::rows(Contacts::clean(['q' => 'sim@']), 1, 0)[0];
        $token = Contacts::exitToken($yes);
        self::assertNull(Contacts::byToken(substr($token, 0, -1) . (str_ends_with($token, '0') ? '1' : '0')));
        Contacts::leave((int)Contacts::byToken($token)->id, 'Link de saída');
        self::assertSame(['sim@example.com'], $emails(['situacao' => 'saiu']));
        // Participar sem marcar a caixa não traz a pessoa de volta.
        Contacts::join('sim@example.com', '', 'wheel', 'Boas-vindas', null);
        self::assertSame(['sim@example.com'], $emails(['situacao' => 'saiu']));

        $file = iterator_to_array(Contacts::export(Contacts::clean([])), false);
        self::assertCount(4, $file);
        self::assertSame('Não', $file[2][5]);
    }

    public function testErasingAPersonKeepsNoAddressAndNoSecondTurn(): void
    {
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '')], 'same');
        $won = self::play($wheel, 'ana@example.com', true);
        Contacts::erase((int)Db::value('SELECT id FROM shop_subscribers'));
        foreach (['shop_subscribers', 'shop_wheel_spins', 'shop_coupons'] as $table) {
            self::assertSame(0, (int)Db::value("SELECT COUNT(*) FROM {$table} WHERE email LIKE '%ana%'"), $table);
        }
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_contact_consents'));
        $variant = $this->variant();
        $this->refused('Cupom não encontrado', static fn() => self::buy($variant, $won['code'], 'ana@example.com'));
        $this->refused('já participou', static fn() => self::play($wheel, 'ana@example.com'));
    }

    public function testWarnsAboutHighPrizesAndStacking(): void
    {
        $wheel = self::wheel([self::prize('50% OFF', 'percent', '50', '10'), self::prize('Nada', 'none', '', '90')], 'draw', [], false);
        Db::insert('shop_discount_tiers', ['kind' => 'quantity', 'minimum' => '2', 'percent' => '20']);
        $said = implode(' ', Wheels::warnings($wheel, Wheels::prizes((int)$wheel->id)));
        self::assertStringContainsString('"50% OFF" é um desconto alto. Defina uma quantidade', $said);
        self::assertStringContainsString('pode sair com até 60% de desconto', $said);
    }

    public function testCapturePage(): void
    {
        $id = Landings::create('Lista VIP', 0, 'capture');
        $page = HomePage::draft($id)->page;
        self::assertTrue($page['meta']['bare']);
        self::assertSame(['capture'], array_column($page['sections'], 'type'));
        self::assertSame([], HomePage::problems($page, $id));
        $wheel = self::wheel([self::prize('10%', 'percent', '10', '')], 'same', [], false);
        $page['sections'][0]['wheel'] = (int)$wheel->id;
        self::assertStringContainsString('ligue "Boas-vindas"', HomePage::problems($page, $id)[0]);
        self::assertNull(HomePage::ready($page)[0]['wheel']);
        Wheels::turn($wheel, true);
        self::assertSame([], HomePage::problems($page, $id));
        self::assertSame((int)$wheel->id, (int)HomePage::ready($page)[0]['wheel']->id);
    }
}
