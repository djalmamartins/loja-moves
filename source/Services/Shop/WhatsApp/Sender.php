<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

/** Quem entrega os avisos. Trocar de provedor é trocar a classe que Senders::current() devolve. */
interface Sender
{
    /** Falso quando ninguém recebe nada. */
    public function real(): bool;

    /**
     * @param string $phone com 55 e DDD
     * @param list<string> $values valores do texto, na ordem de Texts
     * @param string $link final do endereço do botão
     * @return ?string código da mensagem no provedor
     * @throws RetryException quando o provedor garante que não entregou e vale tentar de novo. Qualquer outro erro encerra o aviso.
     */
    public function send(string $phone, string $moment, array $values, string $link): ?string;
}
