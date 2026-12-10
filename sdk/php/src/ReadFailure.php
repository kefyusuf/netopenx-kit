<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

final class ReadFailure extends \RuntimeException
{
    public function __construct(public readonly string $kind)
    {
        parent::__construct($kind);
    }
}
