<?php

declare(strict_types=1);

namespace Source\Services\Shop\Mail;

/** Quem entrega as campanhas. Trocar de provedor é trocar a classe que Senders::current() devolve. */
interface Sender
{
    /** Falso quando ninguém recebe nada. */
    public function real(): bool;

    /** @throws RefusedException quando o endereço não existe e não adianta repetir. @throws \RuntimeException quando vale tentar de novo. */
    public function send(Letter $letter): void;
}
