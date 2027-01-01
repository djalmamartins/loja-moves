<?php

declare(strict_types=1);

namespace Source\Services\Shop\Erp;

/** O ERP entendeu e recusou. Repetir não resolve: a mensagem vai para o painel e espera alguém agir. */
final class ErpException extends \RuntimeException
{
}
