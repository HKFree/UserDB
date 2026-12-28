<?php

declare(strict_types=1);

namespace App\Model;

enum IPv6Vlastnik: string
{
    case Oblast = 'Oblast';
    case Ap = 'Ap';
    case Clen = 'Uzivatel';

    public function delka(): int {
        return match ($this) {
            self::Oblast => 40,
            self::Ap => 48,
            self::Clen => 56,
        };
    }

    public function sloupec(): string {
        return $this->value . '_id';
    }
}
