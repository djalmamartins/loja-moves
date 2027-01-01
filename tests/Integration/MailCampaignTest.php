<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\Contacts;
use Source\Services\Shop\Db;
use Source\Services\Shop\Mail\Letter;
use Source\Services\Shop\Mail\RefusedException;
use Source\Services\Shop\Mail\Sender;
use Source\Services\Shop\Mail\Senders;
use Source\Services\Shop\Mail\Simulated;
use Source\Services\Shop\Mail\Smtp;
use Source\Services\Shop\MailCampaigns;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\StoreMailer;
use Source\Services\Shop\Wheels;

/** Campanhas de e-mail: quem recebe, a fila e os limites. */
final class MailCampaignTest extends ShopTestCase
{
    protected function tearDown(): void
    {
        Senders::use(null);
        putenv('CAMPAIGN_MAIL_MONTHLY');
        parent::tearDown();
    }

    /** Provedor de mentira que se diz de verdade. */
    private static function provider(?\Closure $fails = null): object
    {
        $sender = new class ($fails) implements Sender {
            /** @var list<Letter> */
            public array $letters = [];

            public function __construct(public ?\Closure $fails)
            {
            }

            public function real(): bool
            {
                return true;
            }

            public function send(Letter $letter): void
            {
                $this->fails && ($this->fails)($letter);
                $this->letters[] = $letter;
            }
        };
        Senders::use($sender);
        putenv('CAMPAIGN_MAIL_PER_SECOND=50');
        return $sender;
    }

    private static function person(string $name, bool $authorised = true, bool $confirmed = true): object
    {
        $id = Contacts::join("{$name}@example.com", '', 'novidades', 'Rodapé', $authorised ? 'Quero receber ofertas.' : null);
        Db::run('UPDATE shop_subscribers SET confirmed_at=:c, confirm_due=0 WHERE id=:id', ['c' => $confirmed ? date('Y-m-d H:i:s') : null, 'id' => $id]);
        return Db::one('SELECT * FROM shop_subscribers WHERE id=:id', ['id' => $id]);
    }

    private static function campaign(array $more = []): object
    {
        $campaign = MailCampaigns::find(MailCampaigns::create('Janeiro'));
        MailCampaigns::save(MailCampaigns::read($campaign, $more + ['subject' => 'Novidades', 'title' => 'Chegou', 'text' => 'Veja.', 'button' => 'Ver', 'link' => '/loja', 'audience' => 'all']));
        return MailCampaigns::find((int)$campaign->id);
    }

    private static function launch(array $more = []): object
    {
        $campaign = self::campaign($more);
        MailCampaigns::schedule($campaign, null);
        MailCampaigns::work();
        return MailCampaigns::find((int)$campaign->id);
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

    public function testNothingLeavesWithoutAProvider(): void
    {
        self::assertInstanceOf(Simulated::class, Senders::current());
        self::person('ana', true, false);
        self::person('bia', false);
        $campaign = self::launch();
        self::assertSame('done', $campaign->status);
        self::assertSame(1, (int)$campaign->simulated);
        $result = MailCampaigns::results($campaign);
        self::assertSame([1, 1], [(int)$result->total, (int)$result->sent]);
        $this->refused('simulado', static fn() => Contacts::askAll());
    }

    public function testOnlyWhoAuthorisedAndConfirmedReceives(): void
    {
        $sender = self::provider();
        self::person('ana');
        self::person('semaviso', false);
        self::person('semconfirmar', true, false);
        $blocked = self::person('devolvido');
        Contacts::block((int)$blocked->id, 'devolvido');
        $left = self::person('saiu');
        Contacts::leave((int)$left->id, 'Painel');
        self::person('lembretes');
        Db::run("UPDATE shop_subscribers SET consent_at=DATE_SUB(NOW(), INTERVAL 1 DAY)");
        StoreMailer::optout(StoreMailer::optoutToken('lembretes@example.com'));
        self::assertSame(1, MailCampaigns::unconfirmed());
        $campaign = self::launch();
        self::assertSame(['ana@example.com'], array_column($sender->letters, 'email'));
        self::assertSame('done', $campaign->status);
        MailCampaigns::work();
        self::assertCount(1, $sender->letters, 'Cada pessoa recebe uma vez.');
    }

    public function testAudiencesAndThePersonalCoupon(): void
    {
        $sender = self::provider();
        $ana = self::person('ana');
        self::person('bia');
        $wheel = Wheels::create('Roleta', 'draw');
        Db::insert('shop_coupons', ['code' => 'ANAX-2345', 'type' => 'percent', 'value' => '10.00', 'active' => 1, 'wheel_id' => $wheel, 'email' => $ana->email]);
        self::assertSame([2, 1, 0, 2], array_map(MailCampaigns::count(...), ['all', 'prize', 'buyers', 'new']));
        self::launch(['audience' => 'prize']);
        self::assertCount(1, $sender->letters);
        self::assertStringContainsString('ANAX-2345', $sender->letters[0]->html);
        // O cupom de uma pessoa não serve numa campanha para todos.
        $this->refused('ANAX-2345', static fn() => MailCampaigns::schedule(self::campaign(['coupon' => 'ANAX-2345']), null));
    }

    public function testWhoLeavesWhileWaitingIsSkipped(): void
    {
        $sender = self::provider();
        $people = [self::person('ana'), self::person('bia')];
        $campaign = self::campaign();
        MailCampaigns::schedule($campaign, null);
        MailCampaigns::work(1);
        Contacts::leave((int)$people[1]->id, 'Link de saída');
        MailCampaigns::work();
        self::assertCount(1, $sender->letters);
        $result = MailCampaigns::results(MailCampaigns::find((int)$campaign->id));
        self::assertSame([1, 1, 'Saiu do público'], [(int)$result->sent, (int)$result->skipped, $result->reasons[0]->reason]);
    }

    public function testWeeklyAndMonthlyLimits(): void
    {
        $sender = self::provider();
        self::person('ana');
        self::launch();
        self::launch();
        $third = self::launch();
        self::assertCount(2, $sender->letters);
        self::assertSame(1, (int)MailCampaigns::results($third)->skipped);
        putenv('CAMPAIGN_MAIL_MONTHLY=2');
        $this->refused('neste mês', static fn() => MailCampaigns::schedule(self::campaign(), null));
    }

    public function testScheduleCancelAndCopy(): void
    {
        $sender = self::provider();
        self::person('ana');
        $campaign = self::campaign();
        $this->refused('já passou', static fn() => MailCampaigns::schedule($campaign, '2020-01-01 10:00:00'));
        MailCampaigns::schedule($campaign, date('Y-m-d H:i:s', time() + 86400));
        MailCampaigns::work();
        self::assertSame([], $sender->letters);
        $this->refused('Duplique', static fn() => MailCampaigns::save($campaign));
        MailCampaigns::cancel($campaign);
        self::assertSame('draft', MailCampaigns::find((int)$campaign->id)->status);
        MailCampaigns::schedule($campaign, null);
        $this->refused('já foi', static fn() => MailCampaigns::schedule($campaign, null));
        MailCampaigns::work();
        $this->refused('terminou', static fn() => MailCampaigns::cancel($campaign));
        $this->refused('rascunho', static fn() => MailCampaigns::remove($campaign));
        $copy = MailCampaigns::find(MailCampaigns::copy(MailCampaigns::find((int)$campaign->id)));
        self::assertSame(['draft', 'Novidades', 'Chegou'], [$copy->status, $copy->subject, $copy->content->title]);
    }

    public function testFailuresRetryBlockAndStop(): void
    {
        $gone = self::person('sumiu');
        $sender = self::provider(static function (Letter $letter): void {
            throw str_starts_with($letter->email, 'sumiu') ? new RefusedException('550 5.1.1') : new \RuntimeException('fora do ar');
        });
        for ($n = 1; $n <= 12; $n++) {
            self::person("p{$n}");
        }
        $campaign = self::launch();
        self::assertSame('paused', $campaign->status);
        self::assertStringContainsString('falharam', $campaign->note);
        self::assertSame('devolvido', Db::value('SELECT blocked_reason FROM shop_subscribers WHERE id=:id', ['id' => $gone->id]));
        $sender->fails = null;
        MailCampaigns::pause($campaign, false);
        Db::run('UPDATE shop_mail_sends SET next_at=NULL');
        MailCampaigns::work();
        self::assertCount(12, $sender->letters);
        self::assertSame('done', MailCampaigns::find((int)$campaign->id)->status);
    }

    public function testASimulatedCampaignNeverBecomesReal(): void
    {
        self::person('ana');
        self::person('bia');
        $campaign = self::campaign();
        MailCampaigns::schedule($campaign, null);
        MailCampaigns::work(1);
        $sender = self::provider();
        MailCampaigns::work();
        self::assertSame([], $sender->letters);
        self::assertSame('paused', MailCampaigns::find((int)$campaign->id)->status);
        MailCampaigns::cancel($campaign);
        self::assertSame('cancelled', MailCampaigns::find((int)$campaign->id)->status);
    }

    public function testClicksAreSignedAndExitIsCounted(): void
    {
        $sender = self::provider();
        $ana = self::person('ana');
        $campaign = self::launch();
        $letter = $sender->letters[0];
        preg_match('~/email/([^?"]+)\?para=([^"]+)"~', $letter->html, $part);
        $link = rawurldecode($part[2]);
        self::assertSame('/loja', $link);
        self::assertNotNull(MailCampaigns::clicked($part[1], $link));
        self::assertNull(MailCampaigns::clicked($part[1], 'https://golpe.example/'));
        parse_str((string)parse_url($letter->exit, PHP_URL_QUERY), $query);
        MailCampaigns::exited((int)$query['e'], (int)$ana->id + 1);
        self::assertSame(0, (int)MailCampaigns::results($campaign)->gone);
        MailCampaigns::exited((int)$query['e'], (int)$ana->id);
        $result = MailCampaigns::results($campaign);
        self::assertSame([1, 1], [(int)$result->clicked, (int)$result->gone]);
    }

    public function testConfirmationIsAskedOnceWithItsOwnLink(): void
    {
        $sender = self::provider();
        $ana = self::person('ana', true, false);
        self::assertSame(1, Contacts::askAll());
        MailCampaigns::work();
        MailCampaigns::work();
        self::assertCount(1, $sender->letters);
        self::assertStringContainsString(Contacts::confirmToken($ana), $sender->letters[0]->html);
        self::assertSame(0, Contacts::askAll());
        self::assertFalse(Contacts::confirm(Contacts::exitToken($ana), true));
        self::assertSame(0, MailCampaigns::count('all'));
        self::assertTrue(Contacts::confirm(Contacts::confirmToken($ana), true));
        self::assertSame(1, MailCampaigns::count('all'));
    }

    public function testTextIsEscaped(): void
    {
        $this->variant();
        $html = MailCampaigns::preview(self::campaign(['title' => 'A & "B"', 'text' => "Linha 1\nLinha 2", 'products' => 'latest']));
        self::assertStringContainsString('A &amp; &quot;B&quot;', $html);
        self::assertStringContainsString("Linha 1<br />\nLinha 2", $html);
        self::assertStringContainsString('/produto/', $html);
    }

    /** O provedor SMTP, contra um servidor de mentira. */
    public function testSmtpCarriesTheOneClickExit(): void
    {
        $folder = sys_get_temp_dir() . '/campanha-' . bin2hex(random_bytes(4));
        mkdir($folder);
        $free = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr((string)stream_socket_get_name($free, false), ':'), 1);
        fclose($free);
        $server = proc_open([PHP_BINARY, dirname(__DIR__) . '/Platform/smtp.php', (string)$port, $folder], [], $pipes);
        $keys = ['CAMPAIGN_MAIL_HOST' => '127.0.0.1', 'CAMPAIGN_MAIL_PORT' => $port, 'CAMPAIGN_MAIL_SECURE' => 'none', 'CAMPAIGN_MAIL_FROM' => 'ofertas@loja.test'];
        try {
            foreach ($keys as $key => $value) {
                putenv("{$key}={$value}");
            }
            for ($try = 0; $try < 50 && !($up = @fsockopen('127.0.0.1', $port)); $try++) {
                usleep(50000);
            }
            fclose($up);
            self::assertTrue(Smtp::ready());
            (new Smtp())->send(new Letter('ana@example.com', 'Ana', 'Olá', '<p>Oi</p>', 'https://loja.test/contato/sair/x'));
            $message = (string)file_get_contents(glob("{$folder}/*.eml")[0]);
            self::assertStringContainsString('List-Unsubscribe: <https://loja.test/contato/sair/x>', $message);
            self::assertStringContainsString('List-Unsubscribe-Post: List-Unsubscribe=One-Click', $message);
        } finally {
            proc_terminate($server);
            array_map(putenv(...), array_keys($keys));
            array_map(unlink(...), glob("{$folder}/*"));
            rmdir($folder);
        }
    }
}
