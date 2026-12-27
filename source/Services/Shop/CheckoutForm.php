<?php

declare(strict_types=1);

namespace Source\Services\Shop;

/** Valida os dados do fechamento e devolve os campos prontos para o pedido. */
final class CheckoutForm
{
    /** @var array<string,string> campo => mensagem */
    public array $errors = [];
    /** @var array<string,?string> */
    public array $customer = [];
    public string $zipcode = '';

    public function __construct(array $input, bool $pickup)
    {
        $name = $this->text($input, 'name', 200);
        if (!preg_match('/^\S{2,}\s+\S/u', $name)) {
            $this->errors['name'] = 'Informe nome e sobrenome.';
        }
        $email = mb_strtolower($this->text($input, 'email', 190));
        if (!is_email($email)) {
            $this->errors['email'] = 'Confira o e-mail. É por ele que você acompanha o pedido.';
        }
        $document = preg_replace('/\D/', '', $this->text($input, 'document', 20));
        if (!is_document($document)) {
            $this->errors['document'] = 'CPF ou CNPJ inválido.';
        }
        $phone = preg_replace('/\D/', '', $this->text($input, 'phone', 20));
        if (!preg_match('/^[1-9]\d{9,10}$/', $phone)) {
            $this->errors['phone'] = 'Informe o celular com DDD.';
        }
        $this->customer = [
            'customer_name' => $name, 'customer_email' => $email, 'customer_document' => $document, 'customer_phone' => $phone,
            'customer_note' => $this->text($input, 'note', 500) ?: null,
        ];
        try {
            $this->zipcode = Freight::zipcode($this->text($input, 'zipcode', 10));
        } catch (ShopException $exception) {
            $this->errors['zipcode'] = $exception->getMessage();
        }
        if ($pickup) {
            return;
        }
        $required = ['street' => 'Informe a rua.', 'number' => 'Informe o número ou S/N.', 'district' => 'Informe o bairro.', 'city' => 'Informe a cidade.'];
        foreach ($required as $field => $message) {
            $this->customer["ship_{$field}"] = $this->text($input, $field, $field === 'number' ? 30 : 120);
            if ($this->customer["ship_{$field}"] === '') {
                $this->errors[$field] = $message;
            }
        }
        $this->customer['ship_complement'] = $this->text($input, 'complement', 120) ?: null;
        $this->customer['ship_zipcode'] = $this->zipcode;
        // A UF vem do CEP, que é o que definiu o preço do frete.
        $this->customer['ship_state'] = $this->zipcode ? Freight::state($this->zipcode) : null;
    }

    private function text(array $input, string $key, int $limit): string
    {
        $value = $input[$key] ?? '';
        return is_scalar($value) ? mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$value))), 0, $limit) : '';
    }
}
