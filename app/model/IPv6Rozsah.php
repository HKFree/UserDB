<?php

declare(strict_types=1);

namespace App\Model;

final readonly class IPv6Rozsah implements \Stringable
{
    private string $adresa;
    public int $delka;

    public function __construct(string $zapis, ?int $pozadovanaDelka = null) {
        $zapis = trim($zapis);
        [$this->adresa, $this->delka] = self::rozloz($zapis);
        if ($pozadovanaDelka !== null && $this->delka !== $pozadovanaDelka) {
            throw new \DomainException("$zapis: Zadejte IPv6 prefix s délkou /$pozadovanaDelka.");
        }
        if ($this->sit($this->delka) !== $this->adresa) {
            throw new \DomainException('Nejde o adresu sítě. Zadejte ' . $this->nadrazeny($this->delka) . '.');
        }
    }

    /** @return array{string, int} */
    private static function rozloz(string $zapis): array {
        if (preg_match('~^([a-fA-F0-9:.]+)/(0|[1-9][0-9]{0,2})$~D', $zapis, $casti) !== 1
            || (int) $casti[2] > 128 || ($adresa = inet_pton($casti[1])) === false || strlen($adresa) !== 16) {
            throw new \DomainException("$zapis: Zadejte IPv6 prefix ve tvaru adresa/délka, bez zóny a úvodních nul v délce.");
        }
        return [$adresa, (int) $casti[2]];
    }

    public static function zDotazu(string $text): ?self {
        $text = trim($text);
        if (str_contains($text, ':') === false) {
            return null;
        }
        try {
            $zapis = str_contains($text, '/') ? $text : $text . '/128';
            [$adresa, $delka] = self::rozloz($zapis);
            return new self(self::adresaSite($adresa, $delka) === $adresa ? $zapis : inet_ntop($adresa) . '/128');
        } catch (\DomainException) {
            return null;
        }
    }

    public function __toString(): string {
        return inet_ntop($this->adresa) . '/' . $this->delka;
    }

    private function sit(int $delka): string {
        return self::adresaSite($this->adresa, $delka);
    }

    private static function adresaSite(string $adresa, int $delka): string {
        $cele = intdiv($delka, 8);
        $sit = substr($adresa, 0, $cele);
        if ($delka % 8 !== 0) {
            $sit .= chr(ord($adresa[$cele]) & (255 << (8 - $delka % 8)));
        }
        return str_pad($sit, 16, "\0");
    }

    public function obsahuje(self $prefix): bool {
        return $this->delka <= $prefix->delka && $this->adresa === $prefix->sit($this->delka);
    }

    public function nadrazeny(int $delka): self {
        if ($delka < 0 || $delka > $this->delka) {
            throw new \InvalidArgumentException('Neplatná délka nadřazeného rozsahu.');
        }
        return new self(inet_ntop($this->sit($delka)) . '/' . $delka);
    }

    /** @return list<string> */
    public function bloky(): array {
        if ($this->delka !== 40 && $this->delka !== 48) {
            throw new \LogicException('Bloky mají jen prefixy oblastí a subnety AP.');
        }
        $adresa = $this->adresa;
        $bloky = [];
        for ($i = 0; $i < 256; $i++) {
            $adresa[intdiv($this->delka, 8)] = chr($i);
            $bloky[] = inet_ntop($adresa) . '/' . ($this->delka + 8);
        }
        return $bloky;
    }
}
