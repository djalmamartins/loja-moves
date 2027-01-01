<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Models\Auth;
use Source\Services\Shop\Credits;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Referrals;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Wholesale;

/** Área do cliente. */
class Account extends Base
{
    public function home(): void
    {
        $this->privatePage();
        $customer = $this->customer();
        if (!$customer) {
            redirect('/conta/entrar');
        }
        $refer = Referrals::active() && !Wholesale::active() ? Referrals::rules() : null;
        $this->page('account', ['title' => 'Minha conta', 'index' => false], [
            'refer' => $refer, 'orders' => Db::all('SELECT * FROM shop_orders WHERE user_id=:u ORDER BY id DESC LIMIT 50', ['u' => $customer->id]),
            'balance' => Credits::balance((int)$customer->id), 'credits' => Credits::of((int)$customer->id), 'reseller' => Wholesale::mode() === 'off' ? null : (Wholesale::request((int)$customer->id) ?? false),
        ]);
    }

    /** Pedido para comprar no atacado. A pessoa precisa de conta; a loja aprova no painel. */
    public function reseller(?array $data): void
    {
        if (Wholesale::mode() === 'off') {
            $this->error(['errcode' => '404']);
            return;
        }
        $customer = $this->customer();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            if ($customer) {
                $this->privatePage();
            }
            $this->page('reseller', ['title' => 'Atacado', 'description' => 'Cadastro de revendedores.'], ['request' => $customer ? Wholesale::request((int)$customer->id) : null]);
            return;
        }
        $this->submit($data, function () use ($data, $customer): array {
            if (!$customer) {
                throw new ShopException('Entre na sua conta de novo.');
            }
            $text = fn(string $key): string => preg_replace('/\s+/u', ' ', trim(strip_tags($this->field($data, $key))));
            Wholesale::ask($customer, $text('company'), $text('document'), $text('state_register'), $text('note'));
            return ['reload' => true];
        });
    }

    public function login(?array $data): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            if ($this->customer()) {
                redirect('/conta');
            }
            $this->privatePage();
            $this->page('login', ['title' => 'Entrar', 'index' => false], ['next' => in_array($_GET['ir'] ?? '', ['finalizar', 'atacado', 'indique'], true) ? $_GET['ir'] : '']);
            return;
        }
        $this->submit($data, function () use ($data): array {
            Customers::login($this->field($data, 'email'), $this->field($data, 'password'));
            return ['redirect' => url(['finalizar' => '/finalizar', 'atacado' => '/atacado', 'indique' => '/indique'][$this->field($data, 'next')] ?? '/conta')];
        });
    }

    public function register(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $person = [
                'name' => preg_replace('/\s+/u', ' ', trim(strip_tags($this->field($data, 'name')))), 'email' => mb_strtolower(trim($this->field($data, 'email'))),
                'document' => preg_replace('/\D/', '', $this->field($data, 'document')), 'phone' => preg_replace('/\D/', '', $this->field($data, 'phone')) ?: null,
            ];
            $errors = [];
            if (!preg_match('/^\S{2,}\s+\S/u', $person['name'])) {
                $errors['name'] = 'Informe nome e sobrenome.';
            }
            if (!is_email($person['email'])) {
                $errors['email'] = 'Confira o e-mail.';
            }
            if (!is_document($person['document'])) {
                $errors['document'] = 'CPF ou CNPJ inválido.';
            }
            if ($errors) {
                return ['errors' => $errors];
            }
            Customers::register($person, $this->field($data, 'password'));
            return ['redirect' => url(['atacado' => '/atacado', 'indique' => '/indique'][$this->field($data, 'next')] ?? '/conta')];
        });
    }

    public function forgot(?array $data): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $this->page('forgot', ['title' => 'Criar nova senha', 'index' => false], ['code' => null]);
            return;
        }
        $this->submit($data, function () use ($data): array {
            Customers::requestReset($this->field($data, 'email'));
            return ['success' => 'Se houver uma conta com esse e-mail, o link chega em alguns minutos.'];
        });
    }

    public function reset(array $data): void
    {
        $code = (string)$data['code'];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $this->privatePage();
            $this->page('forgot', ['title' => 'Criar nova senha', 'index' => false], ['code' => Customers::resetIsValid($code) ? $code : null, 'expired' => !Customers::resetIsValid($code)]);
            return;
        }
        $this->submit($data, function () use ($data, $code): array {
            Customers::resetPassword($code, $this->field($data, 'password'));
            return ['redirect' => url('/conta')];
        });
    }

    public function update(?array $data): void
    {
        $this->submit($data, function () use ($data): array {
            $customer = $this->customer() ?? throw new ShopException('Entre na sua conta de novo.');
            $phone = preg_replace('/\D/', '', $this->field($data, 'phone'));
            $name = preg_replace('/\s+/u', ' ', trim(strip_tags($this->field($data, 'name'))));
            if (!preg_match('/^\S{2,}\s+\S/u', $name) || ($phone !== '' && !preg_match('/^[1-9]\d{9,10}$/', $phone))) {
                throw new ShopException('Informe nome e sobrenome e um celular com DDD.');
            }
            [$first, $last] = explode(' ', $name, 2);
            Db::run('UPDATE users SET first_name=:f, last_name=:l, phone_cell=:p WHERE id=:id', ['f' => mb_substr($first, 0, 120), 'l' => mb_substr($last, 0, 160), 'p' => $phone ?: null, 'id' => $customer->id]);
            return ['success' => 'Dados salvos.'];
        });
    }

    public function logout(?array $data): void
    {
        $this->submit($data, static function (): array {
            Auth::logout();
            return ['redirect' => url('/')];
        });
    }

    private function field(?array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }
}
