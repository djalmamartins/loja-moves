<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

/** Quem responde. Trocar de empresa de IA é escrever outra classe destas. */
interface Provider
{
    /** Falso quando nada sai da loja. */
    public function real(): bool;

    /** @throws \Source\Services\Shop\ShopException quando não há resposta que sirva */
    public function ask(Question $question): Answer;
}
