<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Quem responde. Trocar de empresa de IA é escrever outra classe destas. */
interface Provider
{
    /** Falso quando nada sai da loja. */
    public function real(): bool;

    /** @return ?array{name:string,keeps:string} para a política de privacidade: a empresa que recebe as conversas, e onde e por quanto tempo guarda. Só o que a documentação dela diz. */
    public function company(): ?array;

    /** @throws \Source\Services\Shop\ShopException quando não há resposta que sirva */
    public function ask(Question $question): Answer;
}
