<?php

declare(strict_types=1);

namespace Source\Services\Shop\Mail;

/** Um e-mail de campanha pronto para sair. $exit é o link de saída, que também vai no cabeçalho para o botão do Gmail. */
final class Letter
{
    public function __construct(
        public readonly string $email,
        public readonly string $name,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $exit = '',
    ) {
    }
}
