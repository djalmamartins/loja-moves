<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Um pedido à IA, sem nada que seja de um provedor só. */
final class Question
{
    /**
     * @param list<string> $photos JPEG prontos para enviar
     * @param array<string,mixed> $schema formato da resposta, em JSON Schema
     * @param array<string,mixed> $facts o mesmo conteúdo do texto, para o modo simulado montar o exemplo
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $rules,
        public readonly string $text,
        public readonly array $photos,
        public readonly array $schema,
        public readonly array $facts = [],
    ) {
    }
}
