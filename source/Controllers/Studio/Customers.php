<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Models\User;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Csv;
use Source\Services\Shop\CustomerList;
use Source\Services\Shop\Customers as Accounts;
use Source\Services\Shop\ShopException;
use Source\Support\Audit;

/** Clientes da loja, com o que cada um comprou. A equipe fica em Usuários. */
class Customers extends Shop
{
    public function customers(): void
    {
        $user = $this->guard('users.manage');
        $filters = CustomerList::clean($_GET);
        $totals = CustomerList::totals($filters);
        $pager = $this->pagination('/painel/loja/clientes', (int)$totals->customers);
        echo $this->view->render('components/loja/customers', $this->viewData('Clientes', 'loja-clientes', $user, [
            'customers' => CustomerList::rows($filters, $pager->limit(), $pager->offset()), 'filters' => $filters, 'totals' => $totals, 'paginator' => $pager->render('studio-pagination'),
        ]));
    }

    public function customersFile(): void
    {
        $this->guard('users.manage');
        $filters = CustomerList::clean($_GET);
        // A busca pode ser um CPF ou e-mail: o registro guarda só que houve busca.
        Audit::record('export', 'shop_customers', 0, [], ['filtro' => $filters['filtro'], 'com_busca' => $filters['q'] !== '']);
        Csv::send('clientes-' . date('Y-m-d') . '.csv', CustomerList::export($filters));
    }

    public function customer(array $data): void
    {
        $user = $this->guard('users.manage');
        $ref = (string)($data['ref'] ?? '');
        $customer = CustomerList::find($ref);
        if (!$customer) {
            redirect('/painel/loja/clientes');
        }
        if ($customer->account && $ref !== (string)$customer->account) {
            redirect("/painel/loja/cliente/{$customer->account}");
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $customer): array {
                if ($data['action'] !== 'erase' || !$customer->account) {
                    throw new ShopException('Ação desconhecida.');
                }
                Accounts::erase((int)$customer->account);
                // O registro guarda que houve a exclusão, sem repetir os dados apagados.
                Audit::record('delete', 'shop_customers', (int)$customer->account);
                $this->message->success('Conta apagada. Os pedidos continuam guardados.')->flash();
                return ['redirect' => url('/painel/loja/clientes')];
            });
            return;
        }
        $account = $customer->account ? (new User())->findById((int)$customer->account) : null;
        echo $this->view->render('components/loja/customer', $this->viewData($customer->name, 'loja-clientes', $user, [
            'customer' => $customer, 'orders' => CustomerList::purchases($customer), 'address' => $account?->address('main'), 'credit' => Credits::balance($account ? (int)$account->id : null),
        ]));
    }
}
