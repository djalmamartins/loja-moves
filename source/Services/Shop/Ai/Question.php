<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Um pedido à IA, sem nada que seja de um provedor só. */
final class Question
{
    /**
     * @param list<string> $photos JPEG prontos para enviar
     * @param array<string,mixed>|null $schema formato da resposta, em JSON Schema; sem ele, a resposta vem em data['text']
     * @param array<string,mixed> $facts o mesmo conteúdo do texto, para o modo simulado montar o exemplo
     * @param list<Tool> $tools
     * @param list<array{role:string,text:string}> $history mensagens anteriores, da mais antiga para a mais nova
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $rules,
        public readonly string $text,
        public readonly array $photos,
        public readonly ?array $schema,
        public readonly array $facts = [],
        public readonly array $tools = [],
        public readonly array $history = [],
    ) {
    }
}
