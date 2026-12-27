<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Support\AppLogger;

/** Consulta de CEP no ViaCEP. Sai do servidor, então o serviço não recebe o IP do cliente. */
final class Zipcodes
{
    /** Segundos de espera pelo ViaCEP e tempo sem insistir depois de uma falha. */
    private const TIMEOUT = 4;
    private const RETRY_AFTER = 60;

    /**
     * Endereço do CEP. Em CEP de cidade, rua e bairro vêm vazios.
     *
     * @return null|array{street:string,district:string,city:string,state:string}|array{} null quando o serviço não respondeu e vazio quando o CEP não existe
     */
    public static function find(string $zipcode): ?array
    {
        $known = $_SESSION['zipcodes'][$zipcode] ?? null;
        if ($known && ($known['address'] !== null || $known['at'] > time() - self::RETRY_AFTER)) {
            return $known['address'];
        }
        $address = self::ask($zipcode);
        // A página consulta o endereço e o frete; a sessão evita repetir a mesma pergunta.
        $_SESSION['zipcodes'] = array_slice([$zipcode => ['address' => $address, 'at' => time()]] + ($_SESSION['zipcodes'] ?? []), 0, 20, true);
        return $address;
    }

    /** Só acusa quando o serviço respondeu que o CEP não existe. Na dúvida, a venda segue. */
    public static function missing(string $zipcode): bool
    {
        return self::find($zipcode) === [];
    }

    private static function ask(string $zipcode): ?array
    {
        try {
            $response = Http::send('GET', "https://viacep.com.br/ws/{$zipcode}/json/", timeout: self::TIMEOUT);
        } catch (\RuntimeException $exception) {
            AppLogger::exception($exception, 'shop', ['event_type' => 'zipcode_lookup_failed']);
            return null;
        }
        $found = $response->json;
        if ($response->status !== 200) {
            return null;
        }
        if (filter_var($found['erro'] ?? false, FILTER_VALIDATE_BOOL)) {
            return [];
        }
        if (empty($found['localidade']) || empty($found['uf'])) {
            return null;
        }
        return ['street' => (string)($found['logradouro'] ?? ''), 'district' => (string)($found['bairro'] ?? ''), 'city' => (string)$found['localidade'], 'state' => (string)$found['uf']];
    }
}
