<?php

declare(strict_types=1);

namespace App\Services;

use App\Model\IPv6Prefix;
use App\Model\IPv6Rozsah;
use App\Model\IPv6Vlastnik as Vlastnik;
use App\Model\Log;
use App\Model\TextProSloupceUtf8;
use Nette\Database\DriverException;
use Nette\Database\Table\ActiveRow;
use Nette\Database\UniqueConstraintViolationException;

/** @phpstan-type Radek array{id: int, prefix: string, popis: string}
 * @phpstan-type Pridel array{id: int, prefix: string, oblastId: int, oblast: string, obsazeno: int}
 * @phpstan-type Blok array{prefix: string, cely: ?Pridel, dilky: array<string, Pridel|null>, obsazeno: int, volny: ?string}
 * @phpstan-import-type LogEntry from Log
 */
final class IPv6Sluzba
{
    /** @param list<string> $povolene */
    public function __construct(private array $povolene, private IPv6Prefix $model, private Log $log) {
    }

    /** @param list<Radek> $radky
     * @return list<Radek>
     */
    public function over(Vlastnik $typ, int $id, array $radky, ?int $oblastId = null): array {
        $puvodni = $this->model->vlastni($typ, $id);
        $vysledek = [];
        foreach ($radky as $radek) {
            $prefix = new IPv6Rozsah($radek['prefix'], ...$typ->delky());
            $text = (string) $prefix;
            $this->overRozsah($prefix);
            $popis = $this->overPopis($typ, $radek['popis']);
            if (isset($vysledek[$text])) {
                throw new \DomainException("Prefix $text je ve formuláři dvakrát. Odstraňte duplicitní řádek.");
            }
            $klic = $radek['id'];
            $stary = $puvodni[$klic] ?? null;
            $this->overRadek($typ, $id, $klic, $stary, $text);
            $this->overRodice($typ, $prefix, $oblastId);
            if ($stary !== null && $stary->prefix !== $text) {
                $this->overVolny($stary);
            }
            unset($puvodni[$klic]);
            $vysledek[$text] = ['id' => $klic, 'prefix' => $text, 'popis' => $popis];
        }
        if ($typ === Vlastnik::Oblast) {
            $this->overPrekryvy($id, $vysledek);
        }
        foreach ($puvodni as $smazany) {
            $this->overVolny($smazany);
        }
        return array_values($vysledek);
    }

    private function overRadek(Vlastnik $typ, int $id, int $klic, ?ActiveRow $stary, string $text): void {
        if ($klic !== 0 && $stary === null) {
            throw new \DomainException('Záznam IPv6 tomuto vlastníkovi nepatří. Načtěte formulář znovu.');
        }
        $kolize = $this->model->findOneBy(['prefix' => $text]);
        if ($kolize !== null && $kolize->id !== $klic) {
            throw $this->kolize($kolize, $typ, $id);
        }
    }

    /** O vlastních přídělech rozhoduje výsledný obsah formuláře, v databázi hledáme jen cizí.
     * @param array<string, Radek> $radky
     */
    private function overPrekryvy(int $id, array $radky): void {
        foreach (array_keys($radky) as $text) {
            $prefix = new IPv6Rozsah($text);
            $mensi = $prefix->delka === 44;
            $kandidati = $mensi ? [(string) $prefix->nadrazeny(40)] : $prefix->dilky();
            foreach ($kandidati as $kandidat) {
                if (isset($radky[$kandidat])) {
                    throw new \DomainException("Prefixy $text a $kandidat nelze uložit, řádky se překrývají. Upravte jeden z nich.");
                }
            }
            foreach ($this->model->podlePrefixu($kandidati) as $shoda) {
                if ($shoda->Oblast_id !== $id) {
                    $vztah = $mensi ? 'leží v prefixu' : 'překrývá prefix';
                    throw new \DomainException("Prefix $text $vztah $shoda->prefix oblasti {$shoda->Oblast->jmeno}. Zvolte jiný blok.");
                }
            }
        }
    }

    public function overPresunAp(int $id, int $oblastId): void {
        $puvodni = $this->model->zamkniAp($id);
        if ($puvodni !== null && $puvodni !== $oblastId && $this->model->vlastni(Vlastnik::Ap, $id) !== []) {
            throw new \DomainException('Před přesunem AP do jiné oblasti nejdřív odeberte IPv6 subnety.');
        }
    }

    /** @param array<int, ActiveRow> $puvodni */
    public function otisk(array $puvodni): string {
        $data = [];
        foreach ($puvodni as $radek) {
            $data[] = [$radek->id, $radek->prefix, $radek->popis];
        }
        return $data === [] ? '' : hash('sha256', serialize($data));
    }

    /** Volá se ve stejné transakci jako uložení vlastníka.
     * @param list<Radek> $radky
     */
    public function uloz(Vlastnik $typ, int $id, array $radky, string $otisk, ?int $oblastId = null): void {
        try {
            $this->ulozZamcene($typ, $id, $radky, $otisk, $oblastId);
        } catch (DriverException $chyba) {
            // 1205 je vypršené čekání na zámek, 1213 deadlock se souběžným uložením nadřazené nebo podřízené úrovně.
            if (in_array($chyba->getDriverCode(), [1205, 1213], true) === false) {
                throw $chyba;
            }
            throw new \DomainException('Příděly IPv6 právě ukládá někdo jiný. Odešlete formulář znovu.', 0, $chyba);
        }
    }

    /** @param list<Radek> $radky */
    private function ulozZamcene(Vlastnik $typ, int $id, array $radky, string $otisk, ?int $oblastId): void {
        $puvodni = $this->model->zamkni($typ, $id);
        if ($otisk !== $this->otisk($puvodni)) {
            throw new \DomainException('Příděly IPv6 se změnily. Načtěte formulář znovu.');
        }
        $overene = $this->over($typ, $id, $radky, $oblastId);
        // I při opačném pořadí ve formulářích získají zápisy zámky prefixů ve stejném pořadí.
        usort($overene, static fn (array $a, array $b): int => strcmp($a['prefix'], $b['prefix']));
        $log = [];
        foreach ($overene as $radek) {
            $klic = $radek['id'];
            $this->ulozRadek($typ, $id, $radek, $puvodni[$klic] ?? null, $log);
            unset($puvodni[$klic]);
        }
        foreach ($puvodni as $stary) {
            $this->odeberRadek($stary, $log);
        }
        $this->log->loguj($typ->value, $id, $log);
    }

    /** @param Radek $radek
     * @param list<LogEntry> $log
     */
    private function ulozRadek(Vlastnik $typ, int $id, array $radek, ?ActiveRow $stary, array &$log): void {
        $data = ['prefix' => $radek['prefix'], 'popis' => $radek['popis']];
        try {
            if ($stary === null) {
                $klic = $this->model->pridej($typ, $id, $data);
                $this->log->logujInsert($data, "IPv6Prefix[$klic]", $log);
                if ($data['popis'] === '0') {
                    $log[] = $this->nulovyPopis($klic, 'I');
                }
            } elseif ($stary->prefix !== $data['prefix'] || $stary->popis !== $data['popis']) {
                $this->log->logujUpdate($stary->toArray(), $data, "IPv6Prefix[$stary->id]", $log);
                $stary->update($data);
            }
        } catch (UniqueConstraintViolationException) {
            $kolize = $this->model->kolizePriZapisu($radek['prefix']);
            throw $kolize === null ? new \DomainException('Prefix už je přidělený. Vyberte jiný blok.') : $this->kolize($kolize, $typ, $id);
        }
    }

    /** @param list<LogEntry> $log */
    private function odeberRadek(ActiveRow $stary, array &$log): void {
        $data = ['prefix' => $stary->prefix, 'popis' => $stary->popis];
        $this->log->logujDelete($data, "IPv6Prefix[$stary->id]", $log);
        if ($data['popis'] === '0') {
            $log[] = $this->nulovyPopis($stary->id, 'D');
        }
        $stary->delete();
    }

    /** Log u vložení a smazání přeskočí i text „0“, u popisu má ale význam.
     * @param 'I'|'D' $akce
     * @return array{sloupec: string, puvodni_hodnota: ?string, nova_hodnota: ?string, akce: string}
     */
    private function nulovyPopis(int $id, string $akce): array {
        return [
            'sloupec' => "IPv6Prefix[$id].popis", 'akce' => $akce,
            'puvodni_hodnota' => $akce === 'D' ? '0' : null,
            'nova_hodnota' => $akce === 'I' ? '0' : null,
        ];
    }

    public function najdi(IPv6Rozsah $prefix): ?ActiveRow {
        $kandidati = [];
        foreach ([56, 48, 44, 40] as $delka) {
            if ($prefix->delka >= $delka) {
                $kandidati[] = (string) $prefix->nadrazeny($delka);
            }
        }
        $shody = $this->model->podlePrefixu($kandidati);
        foreach ($kandidati as $text) {
            if (isset($shody[$text])) {
                return $shody[$text];
            }
        }
        return null;
    }

    /** @return array{celkem: int, cele: int, delene: int, dilku: int, volne: int, volny: ?string, bloky: list<Blok>} */
    public function plan(): array {
        $pridely = $this->pridelyOblasti();
        $bloky = [];
        foreach (array_keys($pridely) as $text) {
            $sit = (new IPv6Rozsah($text))->nadrazeny(40);
            $cislo = $sit->cisloBloku40();
            $bloky[$cislo] ??= $this->rozdelBlok($sit, $pridely);
        }
        return $this->souhrnPlanu($bloky) + ['bloky' => array_values($bloky)];
    }

    /** Začátek a první číslo za koncem každého povoleného rozsahu bloků /40.
     * @return array<int, int>
     */
    private function intervalyPlanu(): array {
        $intervaly = [];
        foreach ($this->povolene as $cidr) {
            $sit = new IPv6Rozsah($cidr);
            if ($sit->delka <= 40) {
                $od = $sit->cisloBloku40();
                $intervaly[$od] = max($intervaly[$od] ?? 0, $od + (1 << (40 - $sit->delka)));
            }
        }
        ksort($intervaly, SORT_NUMERIC);
        $konec = 0;
        foreach ($intervaly as $od => $do) {
            // Překrývající se CIDR je celý uvnitř předchozího rozsahu.
            if ($od < $konec) {
                unset($intervaly[$od]);
            } else {
                $konec = $do;
            }
        }
        return $intervaly;
    }

    /** Jen bloky /40 z povolených rozsahů. Volné bloky není třeba všechny vyjmenovat.
     * @param array<int, Blok> $bloky
     * @return array{celkem: int, cele: int, delene: int, dilku: int, volne: int, volny: ?string}
     */
    private function souhrnPlanu(array $bloky): array {
        $celkem = $cele = $delene = $dilku = 0;
        $volny = null;
        foreach ($this->intervalyPlanu() as $od => $do) {
            $celkem += $do - $od;
            foreach ($bloky as $cislo => $blok) {
                if ($cislo < $od || $cislo >= $do) {
                    continue;
                }
                if ($blok['cely'] !== null) {
                    $cele++;
                } else {
                    $delene++;
                    $dilku += $blok['obsazeno'];
                }
            }
            while ($od < $do && isset($bloky[$od])) {
                $od++;
            }
            if ($od < $do) {
                $volny ??= IPv6Rozsah::zapisBloku40($od);
            }
        }
        return [
            'celkem' => $celkem, 'cele' => $cele, 'delene' => $delene, 'dilku' => $dilku,
            'volne' => $celkem - $cele - $delene, 'volny' => $volny,
        ];
    }

    /** @return Blok */
    public function blok(string $zapis): array {
        $sit = new IPv6Rozsah($zapis, 40);
        $this->overRozsah($sit);
        return $this->rozdelBlok($sit, $this->pridelyOblasti($sit));
    }

    /** @return array<string, Pridel> */
    private function pridelyOblasti(?IPv6Rozsah $blok = null): array {
        $pocty = [];
        $pridely = [];
        foreach ($this->model->proPlan($blok) as $radek) {
            if ($radek->Oblast_id === null) {
                $subnet = new IPv6Rozsah($radek->prefix);
                foreach (Vlastnik::Oblast->delky() as $delka) {
                    $rodic = (string) $subnet->nadrazeny($delka);
                    $pocty[$rodic] = ($pocty[$rodic] ?? 0) + 1;
                }
            } else {
                $pridely[$radek->prefix] = $radek;
            }
        }
        $vysledek = [];
        foreach ($pridely as $text => $radek) {
            $vysledek[$text] = [
                'id' => $radek->id, 'prefix' => $text, 'oblastId' => $radek->Oblast_id,
                'oblast' => $radek->oblast, 'obsazeno' => $pocty[$text] ?? 0,
            ];
        }
        return $vysledek;
    }

    /** @param array<string, Pridel> $pridely
     * @return Blok
     */
    private function rozdelBlok(IPv6Rozsah $sit, array $pridely): array {
        $cely = $pridely[(string) $sit] ?? null;
        $dilky = [];
        $volny = null;
        $obsazeno = 0;
        if ($cely === null) {
            foreach ($sit->dilky() as $dilek) {
                $dilky[$dilek] = $pridely[$dilek] ?? null;
                if ($dilky[$dilek] === null) {
                    $volny ??= $dilek;
                } else {
                    $obsazeno++;
                }
            }
        }
        return ['prefix' => (string) $sit, 'cely' => $cely, 'dilky' => $dilky, 'obsazeno' => $obsazeno, 'volny' => $volny];
    }

    private function overPopis(Vlastnik $typ, string $popis): string {
        $popis = trim($popis);
        $pole = $typ === Vlastnik::Clen ? 'Poznámka' : 'Popis';
        if (mb_strlen($popis, 'UTF-8') > 200) {
            throw new \DomainException("$pole přesahuje 200 znaků. Zkraťte text.");
        }
        if (TextProSloupceUtf8::lzePorovnat($popis) === false) {
            throw new \DomainException("$pole obsahuje znaky, které nelze zapsat do historie. Odstraňte emoji a další čtyřbajtové znaky.");
        }
        return $popis;
    }

    private function overRozsah(IPv6Rozsah $prefix): void {
        foreach ($this->povolene as $cidr) {
            if ((new IPv6Rozsah($cidr))->obsahuje($prefix)) {
                return;
            }
        }
        if ($this->povolene === []) {
            throw new \DomainException('Není povolen žádný rozsah IPv6. Obraťte se na správce konfigurace.');
        }
        throw new \DomainException("Prefix $prefix musí ležet v některém z rozsahů " . implode(', ', $this->povolene) . '.');
    }

    private function kolize(ActiveRow|\Nette\Database\Row $radek, Vlastnik $typ, int $id): \DomainException {
        if ($radek[$typ->sloupec()] === $id) {
            return new \DomainException("Prefix $radek->prefix už u tohoto vlastníka je na jiném řádku. Upravte původní řádek.");
        }
        $kdo = match (true) {
            $radek->Oblast_id !== null => 'oblasti ' . ($radek instanceof ActiveRow ? $radek->Oblast->jmeno : $radek->oblast),
            $radek->Ap_id !== null => 'AP ' . ($radek instanceof ActiveRow ? $radek->Ap->jmeno : $radek->ap),
            default => 'členovi s ID ' . $radek->Uzivatel_id,
        };
        return new \DomainException("Prefix $radek->prefix už je přidělený $kdo. Zvolte jiný blok.");
    }

    private function overRodice(Vlastnik $typ, IPv6Rozsah $prefix, ?int $oblastId): void {
        if ($typ === Vlastnik::Oblast) {
            return;
        }
        if ($typ === Vlastnik::Clen) {
            $rodic = (string) $prefix->nadrazeny(48);
            if ($this->model->rodic([$rodic])?->Ap_id === null) {
                throw new \DomainException("Pro prefix $prefix nejdřív zapište subnet $rodic u AP.");
            }
            return;
        }
        $zaznam = $this->model->rodic([(string) $prefix->nadrazeny(40), (string) $prefix->nadrazeny(44)]);
        if ($zaznam === null || $zaznam->Oblast_id !== $oblastId) {
            $rozsahy = $this->model->vlastni(Vlastnik::Oblast, (int) $oblastId);
            if ($rozsahy === []) {
                throw new \DomainException('U této oblasti nejdřív zapište IPv6 prefix /40 nebo /44.');
            }
            throw new \DomainException("Subnet $prefix musí ležet v prefixech oblasti " . implode(', ', array_column($rozsahy, 'prefix')) . '.');
        }
    }

    private function overVolny(ActiveRow $radek): void {
        if ($radek->Uzivatel_id !== null) {
            return;
        }
        $obsazene = $this->model->obsazenePriOdebrani((new IPv6Rozsah($radek->prefix))->bloky());
        if ($obsazene === []) {
            return;
        }
        $duvod = $radek->Ap_id !== null
            ? 'Počet přidělených prefixů členů: ' . count($obsazene)
            : 'Subnety mají AP ' . implode(', ', array_unique(array_column($obsazene, 'ap')));
        throw new IPv6Obsazeno("Rozsah $radek->prefix nelze odebrat ani změnit. $duvod. Nejdřív přesuňte příděly.", $radek->id);
    }

    /** @return array<string, ActiveRow> */
    public function obsazene(string $prefix): array {
        return $this->model->podlePrefixu((new IPv6Rozsah($prefix))->bloky());
    }

    /** @param list<string> $rozepsane
     * @param array<string, ActiveRow>|null $obsazene
     */
    public function volny(string $prefix, array $rozepsane = [], ?array $obsazene = null): ?string {
        $sit = new IPv6Rozsah($prefix);
        $obsazene ??= $this->obsazene($prefix);
        foreach ($sit->bloky() as $i => $blok) {
            if ($i === 0 && $sit->delka === 48) {
                continue;
            }
            if (isset($obsazene[$blok]) === false && in_array($blok, $rozepsane, true) === false) {
                return $blok;
            }
        }
        return null;
    }

    /** @param list<string> $rozepsane */
    public function navrh(Vlastnik $typ, int $rodicId, array $rozepsane): string {
        $clen = $typ === Vlastnik::Clen;
        $rozsahy = $this->model->vlastni($clen ? Vlastnik::Ap : Vlastnik::Oblast, $rodicId);
        if ($rozsahy === []) {
            throw new \DomainException($clen ? 'Vyberte AP s evidovaným IPv6 subnetem.' : 'Vyberte oblast s evidovaným IPv6 prefixem.');
        }
        $vynechat = [];
        foreach ($rozepsane as $zapis) {
            try {
                $vynechat[] = (string) new IPv6Rozsah($zapis, ...$typ->delky());
            } catch (\DomainException) {
                // Návrh funguje i při rozepsaném nebo prázdném řádku.
            }
        }
        foreach ($rozsahy as $rozsah) {
            $volny = $this->volny($rozsah->prefix, $vynechat);
            if ($volny !== null) {
                return $volny;
            }
        }
        throw new \DomainException('Žádný další volný blok pro návrh nezbývá. Zkontrolujte přehled bloků.');
    }
}
