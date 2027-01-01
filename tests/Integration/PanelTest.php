<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Db;
use Source\Support\PanelMenu;
use Source\Support\SupportContacts;

/** Menu do painel e lista de clientes. */
final class PanelTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Db::run("DELETE FROM users WHERE email LIKE '%@painel.test'");
    }

    protected function tearDown(): void
    {
        Db::run("DELETE FROM users WHERE email LIKE '%@painel.test'");
        parent::tearDown();
    }

    private static function person(string $name, string $role = 'user'): int
    {
        static $n = 0;
        $n++;
        $id = Db::insert('users', ['first_name' => $name, 'last_name' => 'Teste', 'email' => mb_strtolower($name) . '@painel.test', 'document' => sprintf('9%010d', $n), 'password' => 'x', 'phone_cell' => '31987650000']);
        Db::run('INSERT INTO access_user_roles (user_id, role_id) SELECT :u, id FROM access_roles WHERE slug=:s', ['u' => $id, 's' => $role]);
        return $id;
    }

    private static function pay(object $order, string $status = 'paid'): void
    {
        Db::run('UPDATE shop_orders SET status=:s, paid_at=NOW() WHERE id=:id', ['s' => $status, 'id' => $order->id]);
    }

    /** @return list<string> */
    private static function names(string $filter = '', string $search = '', string $order = 'nome'): array
    {
        return array_column(CustomerList::rows(CustomerList::clean(['filtro' => $filter, 'q' => $search, 'ordem' => $order]), 50, 0), 'name');
    }

    public function testMenuHasEveryScreenOnce(): void
    {
        $menu = PanelMenu::visible(static fn(): bool => true, 'loja-cupons');
        self::assertSame(['', 'Gestão', 'Canais de venda', 'Geral'], array_values(array_unique(array_column($menu, 'section'))));
        $keys = array_merge(...array_map(static fn(array $group): array => array_column($group['items'], 0), array_values($menu)));
        self::assertCount(55, $keys);
        self::assertSame($keys, array_unique($keys));
        self::assertSame(['promocoes'], array_keys(array_filter($menu, static fn(array $group): bool => $group['open'])));
    }

    public function testMenuShowsOnlyWhatThePersonCanOpen(): void
    {
        $menu = PanelMenu::visible(static fn(string $permission): bool => $permission === 'shop.orders', 'loja-pedidos');
        self::assertSame(['analises', 'vendas', 'clientes'], array_keys($menu));
        self::assertSame(['loja', 'loja-pedidos', 'loja-saidas', 'loja-vales', 'loja-trocas'], array_column($menu['vendas']['items'], 0));
        $role = array_column(Db::all("SELECT p.slug FROM access_permissions p JOIN access_role_permissions rp ON rp.permission_id=p.id JOIN access_roles r ON r.id=rp.role_id WHERE r.slug='sales' ORDER BY p.slug"), 'slug');
        self::assertSame(['dashboard.view', 'shop.sales', 'studio.access'], $role);
        $sales = PanelMenu::visible(static fn(string $permission): bool => in_array($permission, $role, true), 'loja-vendas');
        self::assertSame(['loja-vendas'], array_column($sales['vendas']['items'], 0));
    }

    public function testSupportShowsOnlyFilledContacts(): void
    {
        $with = static fn(array $values): array => SupportContacts::cards(static fn(string $key): string => $values[$key] ?? '');
        self::assertSame([], $with([]));
        self::assertSame([], $with(['support_guides' => 'javascript:1', 'support_email' => 'sem-arroba']));
        $cards = $with(['support_whatsapp' => '(31) 99999-0000', 'support_feedback' => 'ideias@exemplo.test']);
        self::assertSame(['Suporte', 'Sua opinião'], array_keys($cards));
        self::assertSame(['https://wa.me/5531999990000'], array_column($cards['Suporte'], 'href'));
    }

    public function testCustomersLeaveTheTeamOut(): void
    {
        self::person('Ana');
        self::person('Gerente', 'manager');
        $helper = self::person('Ajudante');
        Db::run("INSERT INTO access_user_overrides (user_id, permission_id, effect) SELECT :u, id, 'allow' FROM access_permissions WHERE slug='studio.access'", ['u' => $helper]);
        self::assertSame(['Ana Teste'], self::names('', 'painel.test'));
        self::assertNull(CustomerList::find((string)$helper));
    }

    public function testCustomerAddsUpPaidOrdersFromTheAccountAndFromTheSameEmail(): void
    {
        $ana = self::person('Ana');
        $variant = $this->variant(20);
        $first = $this->order($variant, 1, null, 'ana@painel.test');
        self::pay($first);
        $second = $this->order($variant, 2, null, 'outro@painel.test');
        Db::run('UPDATE shop_orders SET user_id=:u WHERE id=:id', ['u' => $ana, 'id' => $second->id]);
        self::pay($second, 'delivered');
        $this->order($variant, 1, null, 'ana@painel.test');
        self::pay($this->order($variant, 1, null, 'ana@painel.test'), 'refunded');

        $customer = CustomerList::find((string)$ana);
        self::assertSame(2, (int)$customer->paid);
        self::assertSame(34000, \Source\Services\Shop\Money::cents($customer->spent));
        self::assertCount(4, CustomerList::purchases($customer));
        self::assertCount(1, CustomerList::rows(CustomerList::clean([]), 50, 0));
        // O endereço de quem comprou sem conta passa a mostrar a conta com o mesmo e-mail.
        self::assertSame((string)$ana, CustomerList::find("v{$first->id}")->ref);
    }

    public function testGuestsAreGroupedByEmail(): void
    {
        self::person('Zeca');
        $variant = $this->variant(20);
        $one = $this->order($variant, 1, null, 'bia@painel.test');
        self::pay($one);
        self::pay($this->order($variant, 1, null, 'bia@painel.test'));
        $guest = CustomerList::find("v{$one->id}");
        self::assertNull($guest->account);
        self::assertSame(2, (int)$guest->paid);
        self::assertSame(['Ana Souza'], self::names('sem-conta'));
        self::assertSame(['Ana Souza'], self::names('compraram'));
        self::assertSame(['Zeca Teste'], self::names('sem-compra'));
        self::assertSame(['Ana Souza', 'Zeca Teste'], self::names('', '', 'gasto'));
        self::assertSame(['Ana Souza'], self::names('', '529.982.247-25'));
        self::assertSame([], self::names('parados'));
        Db::run('UPDATE shop_orders SET paid_at=DATE_SUB(NOW(), INTERVAL 100 DAY)');
        self::assertSame(['Ana Souza'], self::names('parados'));
        self::assertSame(2, (int)CustomerList::totals(CustomerList::clean([]))->customers);
        self::assertCount(3, iterator_to_array(CustomerList::export(CustomerList::clean([])), false));
    }

    public function testOrdersWithoutEmailAndBadReferencesFindNobody(): void
    {
        $order = $this->order($this->variant());
        Db::run("UPDATE shop_orders SET customer_email=NULL WHERE id=:id", ['id' => $order->id]);
        self::assertNull(CustomerList::find("v{$order->id}"));
        foreach (['0', 'v0', 'x1', "1' OR 1=1", '999999999'] as $ref) {
            self::assertNull(CustomerList::find($ref));
        }
        self::assertSame(0, (int)CustomerList::totals(CustomerList::clean([]))->customers);
    }
}
