<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

/** Faz todo o caminho e não entrega nada. É o padrão. */
final class Simulated implements Sender
{
    public function real(): bool
    {
        return false;
    }

    public function send(string $phone, string $moment, array $values, string $link): ?string
    {
        return null;
    }
}
