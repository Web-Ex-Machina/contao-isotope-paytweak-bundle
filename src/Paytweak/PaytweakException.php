<?php

declare(strict_types=1);

namespace ContaoIsotopePaytweakBundle\Paytweak;

class PaytweakException extends \RuntimeException
{
    public function __construct(string $message, public readonly string|null $apiCode = null, \Throwable|null $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
