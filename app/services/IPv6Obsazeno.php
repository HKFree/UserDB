<?php

declare(strict_types=1);

namespace App\Services;

final class IPv6Obsazeno extends \DomainException
{
    public function __construct(string $zprava, public readonly int $id) {
        parent::__construct($zprava);
    }
}
