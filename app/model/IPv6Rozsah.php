<?php

declare(strict_types=1);

namespace App\Model;

final readonly class IPv6Rozsah implements \Stringable
{
    private string $adresa;
    public int $delka;

    public function __construct(string $zapis, int ...$delky) {
        $zapis = trim($zapis);
        [$this->adresa, $this->delka] = self::rozloz($zapis);
        if ($delky !== [] && in_array($this->delka, $delky, true) === false) {
            throw new \DomainException("$zapis: Zadejte IPv6 prefix s délkou /" . implode(' nebo /', $delky) . '.');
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

    /** Prvních pět bajtů stačí k řazení a počítání celých bloků /40. */
    public function cisloBloku40(): int {
        return (int) hexdec(bin2hex(substr($this->adresa, 0, 5)));
    }

    public static function zapisBloku40(int $cislo): string {
        return inet_ntop(substr(pack('J', $cislo), 3) . str_repeat("\0", 11)) . '/40';
    }

    /** @return list<string> */
    public function bloky(): array {
        return $this->rozdel(match ($this->delka) {
            40, 44 => 48,
            48 => 56,
            default => throw new \LogicException('Bloky mají jen prefixy oblastí a subnety AP.'),
        });
    }

    /** @return list<string> */
    public function dilky(): array {
        if ($this->delka !== 40) {
            throw new \LogicException('Na dílky /44 lze rozdělit jen blok /40.');
        }
        return $this->rozdel(44);
    }

    /** Přidané čtyři nebo osm bitů vždy leží v jediném bajtu.
     * @return list<string>
     */
    private function rozdel(int $delka): array {
        $adresa = $this->adresa;
        $bajt = intdiv($this->delka, 8);
        $posun = (8 - $delka % 8) % 8;
        $pocet = 1 << ($delka - $this->delka);
        $bloky = [];
        for ($i = 0; $i < $pocet; $i++) {
            $adresa[$bajt] = chr(ord($this->adresa[$bajt]) | ($i << $posun));
            $bloky[] = inet_ntop($adresa) . '/' . $delka;
        }
        return $bloky;
    }
}
