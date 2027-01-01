<?php

declare(strict_types=1);

namespace Source\Services\Shop\WhatsApp;

/** A mensagem não saiu, por um motivo passageiro. */
final class RetryException extends \RuntimeException
{
}
