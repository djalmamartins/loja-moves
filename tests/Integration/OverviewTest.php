<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Db;
use Source\Services\Shop\Overview;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** Visão geral: comparação com o período anterior e a data a partir da qual os números valem. */
final class OverviewTest extends ShopTestCase
{
    private \DateTimeImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        Db::run('DELETE FROM report_access');
        $this->today = new \DateTimeImmutable('2026-12-31');
    }

    private static function visits(string $day, int $views): void
    {
        Db::insert('report_access', ['users' => 1, 'views' => $views, 'pages' => $views * 5, 'created_at' => "{$day} 10:00:00"]);
    }

    private static function paid(string $day, int $total, string $channel = 'site'): void
    {
        Db::insert('shop_orders', ['public_token' => bin2hex(random_bytes(20)), 'channel' => $channel, 'external_id' => $channel === 'site' ? null : $day, 'status' => 'paid', 'customer_name' => 'Ana', 'subtotal' => $total, 'total' => $total, 'paid_at' => "{$day} 23:30:00"]);
    }

    public function testNumbersAgainstThePreviousPeriod(): void
    {
        self::visits('2026-12-18', 100);
        self::visits('2026-12-25', 150);
        self::visits('2026-12-31', 50);
        self::paid('2026-12-24', 50);
        self::paid('2026-12-25', 100);
        self::paid('2026-12-31', 80);
        self::paid('2026-12-31', 20, 'mercadolivre');

        $overview = Overview::read('7', $this->today);
        self::assertSame(['sales' => [20000, 5000], 'orders' => [3, 1], 'visits' => [200, 100], 'conversion' => [1.0, 1.0]], $overview->numbers(), 'O pedido do marketplace não entra na conversão.');
        self::assertSame([150, 0, 0, 0, 0, 0, 50], array_values($overview->daily()));
        self::assertSame([10000, 0, 0, 0, 0, 0, 10000], array_values($overview->sales()));
    }

    public function testVisitsAreOnlyComparedWhenTheWholePreviousPeriodWasCounted(): void
    {
        self::visits('2026-12-20', 100);
        self::visits('2026-12-30', 100);
        self::paid('2026-12-19', 50);
        $numbers = Overview::read('7', $this->today)->numbers();
        self::assertSame([5000, 100, null, null], [$numbers['sales'][1], $numbers['visits'][0], $numbers['visits'][1], $numbers['conversion'][1]]);
    }

    public function testStartDateLeavesTestsOutWithoutDeletingAnything(): void
    {
        self::visits('2026-12-26', 500);
        self::visits('2026-12-29', 40);
        self::paid('2026-12-26', 999);
        self::paid('2026-12-30', 60);
        Overview::start('2026-12-29');
        $overview = Overview::read('7', $this->today);
        self::assertSame(['sales' => [6000, null], 'orders' => [1, null], 'visits' => [40, null], 'conversion' => [2.5, null]], $overview->numbers());
        self::assertSame([0, 0, 0, 0, 40, 0, 0], array_values($overview->daily()));
        self::assertCount(7, $overview->sales());
        self::assertSame(2, (int)Db::value('SELECT COUNT(*) FROM shop_orders'));

        Overview::start('');
        self::assertSame(540, Overview::read('7', $this->today)->numbers()['visits'][0]);
        $this->expectException(ShopException::class);
        Overview::start('2999-01-01');
    }

    public function testNothingCountedYet(): void
    {
        $overview = Overview::read('x', $this->today);
        self::assertSame(['30', null], [$overview->report->period, $overview->counting]);
        self::assertSame([[0, 0], [0, 0], [0, null], [null, null]], array_values($overview->numbers()));
    }

    public function testScreenSaysWhenTestsStoppedCounting(): void
    {
        self::visits('2026-12-20', 10);
        Store::set('visits.clean_since', '2026-12-31');
        self::assertSame('2026-12-31', Overview::read('7', $this->today)->cleaned()?->format('Y-m-d'));
        Overview::start('2026-12-31');
        self::assertNull(Overview::read('7', $this->today)->cleaned());
    }

    public function testRobotsAreNotVisits(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
        self::assertFalse(Overview::customer());
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh) Safari/605';
        self::assertTrue(Overview::customer());
        unset($_SERVER['HTTP_USER_AGENT']);
    }
}
