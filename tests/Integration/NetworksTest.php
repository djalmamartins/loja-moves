<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Models\Settings\Settings;
use Source\Models\User;
use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Db;
use Source\Services\Shop\Networks;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;
use Source\Services\Shop\Tracking;
use Source\Support\Access;
use Source\Support\PanelMenu;

/** Redes, códigos de anúncio e o acesso de quem cuida do marketing. */
final class NetworksTest extends ShopTestCase
{
    public function testReadsProfilesInEveryUsualForm(): void
    {
        foreach ([
            ['instagram', 'https://instagram.com/minha.loja/?hl=pt', 'https://www.instagram.com/minha.loja'],
            ['facebook', 'minhaloja', 'https://www.facebook.com/minhaloja'],
            ['facebook', 'https://www.facebook.com/profile.php?id=61550000000000&sk=about', 'https://www.facebook.com/profile.php?id=61550000000000'],
            ['tiktok', '@minha.loja', 'https://www.tiktok.com/@minha.loja'],
            ['tiktok', 'https://www.tiktok.com/@loja?lang=pt', 'https://www.tiktok.com/@loja'],
            ['youtube', 'minhaloja', 'https://www.youtube.com/@minhaloja'],
            ['youtube', 'https://youtube.com/channel/UCabcdefghijklmnopqrstuv/videos', 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv'],
            ['pinterest', 'https://br.pinterest.com/minhaloja/_saved/', 'https://www.pinterest.com/minhaloja'],
            ['linkedin', 'minha-loja', 'https://www.linkedin.com/company/minha-loja'],
            ['x', 'https://twitter.com/minhaloja', '@minhaloja'],
            ['whatsapp', '+55 31 99999-0000', '(31) 99999-0000'],
            ['whatsapp', '3133330000', '(31) 3333-0000'],
            ['whatsapp', '+351 912 345 678', '+351912345678'],
        ] as [$network, $typed, $ready]) {
            self::assertSame($ready, Networks::normalize($network, $typed), "{$network}: {$typed}");
            self::assertSame($ready, Networks::normalize($network, $ready), 'o valor pronto continua valendo');
        }
        foreach ([['instagram', 'https://outro.com/loja'], ['facebook', 'javascript:alert(1)'], ['tiktok', '"><script>'], ['youtube', 'https://evil.test/@loja'], ['whatsapp', '99999'], ['pinterest', 'minha loja'], ['instagram', '']] as [$network, $typed]) {
            self::assertNull(Networks::normalize($network, $typed), "{$network}: {$typed}");
        }
    }

    public function testSavesInThePlaceTheStoreAlreadyUses(): void
    {
        Networks::save(['instagram' => '@loja', 'whatsapp' => '31999990000', 'tiktok' => '@loja', 'x' => '@loja']);
        $saved = Settings::dados();
        self::assertSame(['https://www.instagram.com/loja', '(31) 99999-0000', '@loja', '@loja'], [$saved->social_instagram_page, $saved->site_whatsapp, $saved->social_tw_publisher, $saved->social_tw_creator]);
        self::assertSame('https://www.tiktok.com/@loja', Networks::links()['tiktok']);
        try {
            Networks::save(['tiktok' => '', 'instagram' => 'https://outro.com/x']);
            self::fail('Devia recusar.');
        } catch (ShopException $exception) {
            self::assertStringContainsString('Instagram', $exception->getMessage());
        }
        self::assertSame('https://www.tiktok.com/@loja', Networks::value('tiktok'));
        Networks::save(['tiktok' => '']);
        self::assertArrayNotHasKey('tiktok', Networks::links());
        self::assertSame('https://www.instagram.com/loja', Settings::dados()->social_instagram_page);
    }

    public function testKeepsOnlyTheIdentifier(): void
    {
        self::assertSame('G-ABC123', Tracking::normalize('analytics.ga4', ' g-abc123 '));
        self::assertSame('AW-123456789', Tracking::normalize('ads.google', '123456789'));
        self::assertSame('AW-123456789', Tracking::normalize('ads.google', 'AW-123456789/AbC-D_efG'));
        self::assertSame('AbC-D_efG', Tracking::normalize('ads.google_label', 'AW-123456789/AbC-D_efG'));
        self::assertSame(str_repeat('a', 30), Tracking::normalize('verify.meta', '<meta name="facebook-domain-verification" content="' . str_repeat('a', 30) . '" />'));
        foreach (Tracking::FIELDS as $name => $_) {
            foreach (['<script>alert(1)</script>', '"><img src=x>', "G-ABC123');alert(1)//", 'javascript:1', "GTM-ABC123\n<b>"] as $typed) {
                self::assertNull(Tracking::normalize($name, $typed), "{$name}: {$typed}");
            }
        }
    }

    public function testOldCodesStayAndHalfFilledAdsDoNotCount(): void
    {
        Store::set('analytics.ga4', 'G-ANTIGO1');
        Store::set('analytics.meta_pixel', '1234567890123');
        self::assertSame(['G-ANTIGO1', '1234567890123'], [Tracking::ids()['ga4'], Tracking::ids()['pixel']]);
        Tracking::save(['analytics.ga4' => '', 'analytics.meta_pixel' => '']);
        self::assertFalse(Tracking::active());

        Tracking::save(['ads.google_label' => 'AbC-D_efG']);
        self::assertFalse(Tracking::active());
        self::assertSame('Falta o ID do Google Ads', Tracking::state('ads.google_label')[1]);
        Tracking::save(['ads.google' => 'AW-123456789', 'ads.google_label' => '']);
        self::assertSame(['pending', 'Falta o rótulo'], Tracking::state('ads.google'));
        self::assertTrue(Tracking::active());

        try {
            Tracking::save(['ads.tiktok' => 'C1A2B3C4D5E6F7G8H9I0', 'ads.pinterest' => 'x']);
            self::fail('Devia recusar.');
        } catch (ShopException) {
            self::assertSame('', Tracking::ids()['tiktok']);
        }
        self::assertFalse(Tracking::active(Tracking::NONE + ['path' => '/', 'private' => true]));
    }

    public function testMarketingSeesOnlyItsOwnScreens(): void
    {
        $id = Db::insert('users', ['first_name' => 'Agência', 'last_name' => 'Teste', 'email' => 'agencia@marketing.test', 'document' => '80000000001', 'password' => 'x', 'level' => 2]);
        Db::run("INSERT INTO access_user_roles (user_id, role_id) SELECT :u, id FROM access_roles WHERE slug='marketing'", ['u' => $id]);
        $person = (new User())->findById($id);
        $menu = PanelMenu::visible(static fn(string $permission): bool => Access::can($permission, $person), 'loja-redes');
        self::assertSame(['dash', 'loja-redes', 'atendimento'], array_merge(...array_map(static fn(array $group): array => array_column($group['items'], 0), array_values($menu))));
        foreach (['shop.orders', 'shop.marketing', 'shop.integrations', 'users.manage', 'settings.manage', 'reports.view'] as $permission) {
            self::assertFalse(Access::can($permission, $person), $permission);
        }
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM users u WHERE u.id=:id AND NOT ' . CustomerList::TEAM, ['id' => $id]));
    }
}
