<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

final readonly class Record implements \JsonSerializable
{
    public function __construct(public string $code, public string $name)
    {
    }

    public function jsonSerialize(): array
    {
        return ['code' => $this->code, 'name' => $this->name];
    }
}
