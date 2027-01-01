<?php

declare(strict_types=1);

namespace Source\Services\Shop\Mail;

/** Faz todo o caminho e não entrega nada. É o padrão. */
final class Simulated implements Sender
{
    public function real(): bool
    {
        return false;
    }

    public function send(Letter $letter): void
    {
    }
}
