<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Uma consulta que a IA pode pedir à loja. Quem consulta é a loja, e só o resultado vai para a IA. */
final class Tool
{
    /**
     * @param array<string,array> $fields o que a IA precisa informar, em JSON Schema
     * @param \Closure(array):array $run
     */
    public function __construct(
        public readonly string $name,
        public readonly string $about,
        public readonly array $fields,
        private readonly \Closure $run,
    ) {
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => $this->fields, 'required' => array_keys($this->fields), 'additionalProperties' => false];
    }

    public function run(array $input): string
    {
        return json_encode(($this->run)($input), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
