<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

final class Answer
{
    /** @param array<string,mixed> $data resposta no formato pedido */
    public function __construct(
        public readonly array $data,
        public readonly string $model,
        public readonly int $input = 0,
        public readonly int $output = 0,
    ) {
    }
}
