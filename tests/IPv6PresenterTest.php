<?php

declare(strict_types=1);

namespace Test;

use App\Services\PresunIpSluzba;
use Nette\Application\BadRequestException;
use Nette\Database\Connection;
use Nette\Database\ResultSet;
use Nette\Database\Table\ActiveRow;
use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/** @testCase */
final class IPv6PresenterTest extends DatabaseTestCase
{
    private ActiveRow $oblast;
    private ActiveRow $ap;
    private ActiveRow $clen;
    private ActiveRow $spravce;
    private ActiveRow $cizi;
    private ActiveRow $jineAp;

    protected function setUp(): void {
        parent::setUp();
        $this->oblast = $this->fixtures->area();
        $this->ap = $this->fixtures->ap($this->oblast->id);
        $this->clen = $this->fixtures->member($this->ap->id, ['spolek' => 0, 'druzstvo' => 1, 'smazano' => 0, 'TypClenstvi_id' => null]);
        $this->spravce = $this->fixtures->member($this->ap->id);
        $this->fixtures->role($this->spravce->id, 'SO', $this->oblast->id);
        $this->jineAp = $this->fixtures->ap($this->fixtures->area()->id);
        $this->cizi = $this->fixtures->member($this->jineAp->id);
        $this->fixtures->role($this->cizi->id, 'SO', $this->jineAp->Oblast_id);
    }

    private function pridej(string $prefix, ActiveRow $vlastnik, string $popis = ''): ActiveRow {
        $sloupec = $vlastnik->getTable()->getName() . '_id';
        return $this->fixtures->insert('IPv6Prefix', [$sloupec => $vlastnik->id, 'prefix' => $prefix, 'popis' => $popis]);
    }

    private function sit(): ActiveRow {
        return $this->pridej('2001:db8:900::/40', $this->oblast);
    }

    private function subnet(): ActiveRow {
        $this->sit();
        return $this->pridej('2001:db8:910::/48', $this->ap);
    }

    /** @return array{id: string, prefix: string, popis: string} */
    private function radek(string $text, string $popis = '', int $id = 0): array {
        return ['id' => (string) $id, 'prefix' => $text, 'popis' => $popis];
    }

    private function stranka(string $presenter, string $akce, int $id, ?int $kdo = null): string {
        return $this->presenters->ui($kdo ?? $this->spravce->id, $presenter, ['action' => $akce, 'id' => $id])->html;
    }

    /** @param 'oblast'|'ap'|'clen' $kam
     * @param array<array-key, mixed> $radky
     * @param array<string, mixed> $zmeny
     */
    private function odesli(string $kam, array $radky, bool $ulozit = true, ?int $kdo = null, array $zmeny = [], bool $novy = false): PresenterResult {
        $m = $this->clen;
        [$cil, $akce, $id, $form, $data] = match ($kam) {
            'oblast' => ['Ipv6', 'oblast', $this->oblast->id, 'oblastForm', []],
            'ap' => ['Ap', 'edit', $this->ap->id, 'apForm', [
                'aktivni' => 'on', 'jmeno' => $this->ap->jmeno, 'Oblast_id' => (string) $this->oblast->id,
                'gps' => '50.209722,15.832778', 'ulice_cp' => 'Ulice 1', 'mesto' => 'Město', 'psc' => '50002',
            ]],
            'clen' => ['Uzivatel', 'edit', $m->id, 'uzivatelForm', [
                'Ap_id' => (string) $m->Ap_id,
                'ipOtisk' => $this->container->getByType(PresunIpSluzba::class)->otiskIp($m->id),
                'TypPravniFormyUzivatele_id' => (string) $m->TypPravniFormyUzivatele_id,
                'firma_nazev' => '', 'firma_ico' => '', 'jmeno' => $m->jmeno, 'prijmeni' => $m->prijmeni,
                'datum_narozeni' => '', 'nick' => $m->nick, 'email' => $m->email, 'email2' => '', 'telefon' => $m->telefon,
                'cislo_clenske_karty' => '', 'kauce_mobil' => '0', 'ulice_cp' => $m->ulice_cp, 'mesto' => $m->mesto,
                'psc' => (string) $m->psc, 'druzstvo' => '1', 'smazano' => '0', 'spolek' => '0', 'TypClenstvi_id' => '-1',
                'poznamka' => '', 'gpg' => '', 'TechnologiePripojeni_id' => (string) $m->TechnologiePripojeni_id,
                'ZpusobPripojeni_id' => (string) $m->ZpusobPripojeni_id, 'ipsubnet' => '', 'iprange' => '',
            ]],
        };
        if ($novy) {
            $id = 0;
        }
        $post = $zmeny + $data + ['_do' => $form . '-submit', 'id' => (string) $id, 'ipv6' => $radky];
        if ($ulozit) {
            $post['save'] = 'Uložit';
        }
        if ($kdo === null && $novy === false) {
            $html = $this->stranka($cil, $akce, $id);
            if (preg_match('~name="ipv6Otisk"[^>]*value="([^"]*)"~', $html, $shoda) === 1) {
                $post['ipv6Otisk'] ??= $shoda[1];
            }
        }
        return $this->presenters->ui($kdo ?? $this->spravce->id, $cil, ['action' => $akce, 'id' => $id], 'POST', $post);
    }

    private function chyba(PresenterResult $vysledek, string $text): void {
        Assert::same(200, $vysledek->status);
        Assert::true(preg_match('~<ul class="error".*?</ul>~s', $vysledek->html, $chyby) === 1);
        Assert::contains($text, $chyby[0]);
        Assert::same(0, $this->database->table('Log')->count('*'));
    }

    private function audit(string $cil, int $id, string $akce, ?string $pred, ?string $po): void {
        Assert::same(1, $this->database->table('Log')->where([
            'tabulka' => $cil, 'tabulka_id' => $id, 'akce' => $akce, 'Uzivatel_id' => $this->spravce->id,
            'puvodni_hodnota' => $pred, 'nova_hodnota' => $po,
        ])->where('sloupec LIKE ?', 'IPv6Prefix[%')->count('*'));
    }

    /** @param array<array-key, mixed> $radky
     * @param array<string, string> $zmeny
     */
    private function novyClen(array $radky, bool $ulozit = true, ?int $kdo = null, array $zmeny = []): PresenterResult {
        return $this->odesli('clen', $radky, $ulozit, $kdo, $zmeny + [
            'nick' => 'NovýTest', 'email' => 'novy@example.invalid', 'druzstvo' => '0',
            'spolek' => '1', 'TypClenstvi_id' => (string) $this->spravce->TypClenstvi_id,
        ], novy: true);
    }

    private function bezNovehoClena(): void {
        Assert::null($this->database->table('Uzivatel')->where('nick', 'NovýTest')->fetch());
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Uzivatel_id IS NOT NULL')->count('*'));
        Assert::same([], $this->container->getByType(RecordingMailer::class)->messages);
    }

    public function testNovyClenBezPravaKAp(): void {
        $this->subnet();
        $this->fixtures->role($this->clen->id, 'DRUŽSTEVNÍK');
        $radek = $this->radek('2001:db8:910:100::/56');
        $chyba = 'IPv6 prefix smí novému členovi přidělit jen správce jeho AP.';
        foreach ([['add' => '1'], ['volny' => '1'], [$radek + ['remove' => '1']], [$radek, 'add' => '1'], [$radek, 'volny' => '1']] as $radky) {
            $this->chyba($this->novyClen($radky, false, $this->clen->id), $chyba);
        }
        $this->chyba($this->novyClen([$radek], true, $this->clen->id), $chyba);
        $this->bezNovehoClena();
    }

    public function testNovyClenCiziAp(): void {
        $this->subnet();
        $vysledek = $this->novyClen([$this->radek('2001:db8:910:100::/56')], zmeny: ['Ap_id' => (string) $this->jineAp->id]);
        $this->chyba($vysledek, 'IPv6 prefix smí novému členovi přidělit jen správce jeho AP.');
        $this->bezNovehoClena();
    }

    /** @return array<string, array{array<string, string>, string}> */
    public function registrace(): array {
        return [
            'spolek' => [[], 'Žádost o potvrzení registrace člena'],
            'plánovaný člen' => [['TypClenstvi_id' => '0'], 'Nový plánovaný člen'],
            'družstvo' => [
                ['spolek' => '0', 'druzstvo' => '1', 'TypClenstvi_id' => '-1', 'datum_narozeni' => '2000-01-01'],
                'Ověření adresy',
            ],
        ];
    }

    /** @dataProvider registrace
     * @param array<string, string> $zmeny
     */
    public function testNovyClenSPrefixem(array $zmeny, string $predmet): void {
        $this->subnet();
        $this->fixtures->role($this->cizi->id, 'EXTSUPPORT');
        $kdo = $zmeny === [] ? $this->spravce->id : $this->cizi->id;
        $prefix = '2001:db8:910:100::/56';
        $mailer = $this->container->getByType(RecordingMailer::class);
        $predDokoncenim = null;
        $spojeni = $this->database->getConnection();
        $puvodni = $spojeni->onQuery;
        // Test běží v nadřazené transakci, dokončení uložení proto odpovídá uvolnění savepointu.
        $spojeni->onQuery[] = static function (Connection $db, ResultSet|\Throwable $vysledek) use (&$predDokoncenim, $mailer): void {
            if ($vysledek instanceof ResultSet && str_starts_with($vysledek->getQueryString(), 'RELEASE SAVEPOINT userdb_ipv6')) {
                $predDokoncenim = count($mailer->messages);
            }
        };
        try {
            $vysledek = $this->novyClen([$this->radek($prefix)], kdo: $kdo, zmeny: $zmeny);
        } finally {
            $spojeni->onQuery = $puvodni;
        }
        $clen = $this->requireRow($this->database->table('Uzivatel')->where('nick', 'NovýTest')->fetch());
        PermissionScenario::assertRedirect($vysledek, 'uzivatel/show/' . $clen->id);
        Assert::same($this->ap->id, $clen->Ap_id);
        Assert::same($prefix, $this->database->table('IPv6Prefix')->where('Uzivatel_id', $clen->id)->fetchField('prefix'));
        Assert::same(0, $predDokoncenim);
        Assert::true(count($mailer->messages) > 0);
        Assert::contains($predmet, (string) $mailer->messages[0]->getSubject());
    }

    public function testRollbackNovehoClena(): void {
        $this->subnet();
        $this->chyba($this->novyClen([$this->radek('2001:db8:911:100::/56')]), 'nejdřív zapište subnet');
        $this->bezNovehoClena();
    }

    public function testSelhaniPoUlozeniPrefixu(): void {
        $this->subnet();
        $spojeni = $this->database->getConnection();
        $puvodni = $spojeni->onQuery;
        $zapisy = 0;
        $spojeni->onQuery[] = static function (Connection $db, ResultSet|\Throwable $vysledek) use (&$zapisy): void {
            if ($vysledek instanceof ResultSet && preg_match('~INSERT INTO .?Log\b~i', $vysledek->getQueryString()) === 1 && ++$zapisy === 2) {
                throw new \DomainException('Selhal zápis historie člena.');
            }
        };
        try {
            $vysledek = $this->novyClen([$this->radek('2001:db8:910:100::/56')]);
        } finally {
            $spojeni->onQuery = $puvodni;
        }
        $this->chyba($vysledek, 'Selhal zápis historie člena.');
        $this->bezNovehoClena();
    }

    public function testKolizeIdNovehoClena(): void {
        $this->subnet();
        $this->fixtures->member($this->ap->id, ['id' => 80001]);
        $id = $this->container->getByType(\App\Model\Uzivatel::class)->getNewID();
        $spojeni = $this->database->getConnection();
        $puvodni = $spojeni->onQuery;
        $spojeni->onQuery[] = function (Connection $db, ResultSet|\Throwable $vysledek) use ($id): void {
            if ($vysledek instanceof ResultSet && str_contains($vysledek->getQueryString(), 't1.id+1 AS Free')) {
                $this->fixtures->member($this->ap->id, ['id' => $id]);
            }
        };
        try {
            $vysledek = $this->novyClen([$this->radek('2001:db8:910:100::/56')]);
        } finally {
            $spojeni->onQuery = $puvodni;
        }
        $this->chyba($vysledek, 'Člena se nepodařilo založit, protože se ve stejnou chvíli ukládal jiný. Odešlete formulář znovu.');
        Assert::null($this->database->table('Uzivatel')->get($id));
        $this->bezNovehoClena();
    }

    public function testPresunApSeSubnetemDoCiziOblasti(): void {
        $this->pridej('2001:db8:a00::/40', $this->jineAp->Oblast);
        $vysledek = $this->odesli('ap', [$this->radek('2001:db8:a01::/48')], zmeny: ['Oblast_id' => (string) $this->jineAp->Oblast_id]);
        $this->chyba($vysledek, 'IPv6 subnet smí u AP v jiné oblasti přidat jen správce cílové oblasti.');
        Assert::same($this->oblast->id, $this->requireRow($this->database->table('Ap')->get($this->ap->id))->Oblast_id);
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Ap_id', $this->ap->id)->count('*'));
    }

    public function testNoveApSeSubnetem(): void {
        $this->sit();
        $radky = [$this->radek('2001:db8:910::/48')];
        $odeslat = fn (): PresenterResult => $this->odesli('ap', $radky, kdo: $this->cizi->id, zmeny: ['jmeno' => 'Nové AP'], novy: true);
        Assert::exception($odeslat, BadRequestException::class, null, 403);
        $this->fixtures->role($this->cizi->id, 'TECH');
        $vysledek = $odeslat();
        $ap = $this->requireRow($this->database->table('Ap')->where('jmeno', 'Nové AP')->fetch());
        PermissionScenario::assertRedirect($vysledek, 'ap/show/' . $ap->id);
        Assert::same('2001:db8:910::/48', $this->database->table('IPv6Prefix')->where('Ap_id', $ap->id)->fetchField('prefix'));
    }

    public function testTlacitkaBezPrava(): void {
        $subnet = $this->subnet();
        $prefix = $this->pridej('2001:db8:910:100::/56', $this->clen);
        foreach (['ap' => $subnet, 'clen' => $prefix] as $cil => $zaznam) {
            $radek = $this->radek($zaznam->prefix, '', $zaznam->id);
            foreach ([['add' => '1'], [$radek + ['remove' => '1']]] as $radky) {
                Assert::exception(fn () => $this->odesli($cil, $radky, false, $this->cizi->id), BadRequestException::class, null, 403);
            }
            Assert::same($zaznam->prefix, $this->requireRow($this->database->table('IPv6Prefix')->get($zaznam->id))->prefix);
        }
    }

    public function testPlnaOblast(): void {
        $sit = $this->sit();
        $dalsiAp = $this->fixtures->ap($this->oblast->id);
        $radky = [];
        foreach ((new \App\Model\IPv6Rozsah($sit->prefix))->bloky() as $prefix) {
            $radky[] = ['Ap_id' => $dalsiAp->id, 'prefix' => $prefix];
        }
        $this->database->table('IPv6Prefix')->insert($radky);
        $vysledek = $this->odesli('ap', ['volny' => '1'], false);
        $this->chyba($vysledek, 'Žádný další volný blok');
        Assert::notContains('ipv6[0][prefix]', $vysledek->html);
    }

    public function testOblastBezAp(): void {
        $oblast = $this->fixtures->area();
        $this->pridej('2001:db8:b00::/40', $oblast);
        $html = $this->stranka('Ap', 'list', $oblast->id);
        Assert::contains('oblast ' . $oblast->jmeno, $html);
        Assert::contains('2001:db8:b00::/40', $html);
        Assert::notContains('Chyba, zadaná oblast', $html);
        Assert::contains('Chyba, zadaná oblast neexistuje.', $this->stranka('Ap', 'list', -999));
    }

    public function testFormularJenNaAkciOblast(): void {
        $post = ['_do' => 'oblastForm-submit', 'save' => 'Uložit', 'ipv6' => [$this->radek('2001:db8:900::/40')]];
        $odeslat = fn (string $akce, int $id): PresenterResult => $this->presenters->ui(
            $this->spravce->id,
            'Ipv6',
            ['action' => $akce, 'id' => $id],
            'POST',
            $post,
        );
        Assert::exception(fn () => $odeslat('prehled', $this->oblast->id), BadRequestException::class, null, 404);
        Assert::exception(fn () => $odeslat('oblast', -999), BadRequestException::class, null, 404);
        $this->fixtures->role($this->spravce->id, 'VV');
        Assert::exception(fn () => $odeslat('prehled', -999), BadRequestException::class, null, 404);
        Assert::exception(fn () => $odeslat('oblast', -999), BadRequestException::class, null, 404);
        Assert::same(0, $this->database->table('IPv6Prefix')->count('*'));
    }

    public function testZaporneIdOblasti(): void {
        $this->database->query('INSERT INTO Oblast', ['id' => -20, 'jmeno' => 'Technická', 'datum_zalozeni' => '2000-01-01 00:00:00']);
        $this->oblast = $this->requireRow($this->database->table('Oblast')->get(-20));
        $this->fixtures->role($this->spravce->id, 'VV');
        $prefix = '2001:db8:b00::/40';
        Assert::same(303, $this->odesli('oblast', [$this->radek($prefix)])->status);
        $id = $this->database->table('IPv6Prefix')->where('Oblast_id', -20)->fetchField('id');
        $html = $this->stranka('Ipv6', 'oblast', -20);
        Assert::contains('value="' . $prefix . '"', $html);
        Assert::same(303, $this->odesli('oblast', [$this->radek($prefix, 'Změna', $id)])->status);
        Assert::same('Změna', $this->requireRow($this->database->table('IPv6Prefix')->get($id))->popis);
    }

    public function testPoradiZapisu(): void {
        $this->subnet();
        $radky = [$this->radek('2001:0DB8:0910:0200::/56'), $this->radek('2001:db8:910:1000::/56')];
        Assert::same(303, $this->odesli('clen', $radky)->status);
        $ulozene = $this->database->table('IPv6Prefix')->where('Uzivatel_id', $this->clen->id)->order('id')->fetchPairs(null, 'prefix');
        Assert::same(['2001:db8:910:1000::/56', '2001:db8:910:200::/56'], $ulozene);
    }

    public function testVlastniPrefixNaJinemRadku(): void {
        $this->subnet();
        $prvni = $this->pridej('2001:db8:910:100::/56', $this->clen);
        $druhy = $this->pridej('2001:db8:910:200::/56', $this->clen);
        foreach ([$prvni->id, 0] as $id) {
            $this->chyba(
                $this->odesli('clen', [$this->radek($druhy->prefix, '', $id)]),
                "Prefix $druhy->prefix už u tohoto vlastníka je na jiném řádku. Upravte původní řádek."
            );
        }
    }

    public function testChybnyRadek(): void {
        $this->subnet();
        $prvni = $this->radek('2001:db8:910:100::/56');
        $this->chyba($this->odesli('clen', [$prvni, $this->radek(" 2001:db8::/48\t")]), '2001:db8::/48: Zadejte IPv6 prefix s délkou /56.');
        $this->chyba($this->odesli('clen', [$prvni, $this->radek(' <chyba> ')]), '&lt;chyba&gt;: Zadejte IPv6 prefix ve tvaru');
    }

    public function testPoznamkaNaDetailu(): void {
        $this->subnet();
        $prefix = $this->pridej('2001:db8:910:100::/56', $this->clen, 'Soukromá poznámka');
        foreach ([$this->spravce, $this->cizi] as $kdo) {
            $html = $this->stranka('Uzivatel', 'show', $this->clen->id, $kdo->id);
            Assert::true(preg_match('~<table class="table table-striped ipv6-table">.*?</table>~s', $html, $tabulka) === 1);
            Assert::contains($prefix->prefix, $tabulka[0]);
            Assert::contains($this->ap->jmeno, $tabulka[0]);
            Assert::same($kdo === $this->spravce, str_contains($tabulka[0], '<th>Poznámka</th>'));
            Assert::same($kdo === $this->spravce, str_contains($html, $prefix->popis));
        }
    }

    public function testNeznameAp(): void {
        $prefix = $this->pridej('2001:db8:910:100::/56', $this->clen);
        $html = $this->stranka('Uzivatel', 'show', $this->clen->id);
        Assert::contains($prefix->prefix, $html);
        Assert::contains('neznámé AP', $html);
    }

    public function testPocetDotazuPrehledu(): void {
        $subnet = $this->subnet();
        $pocty = [];
        for ($i = 1; $i <= 40; $i++) {
            $ap = $this->fixtures->ap($this->jineAp->Oblast_id);
            $clen = $this->fixtures->member($ap->id);
            $this->pridej('2001:db8:910:' . dechex($i) . '00::/56', $clen);
            if ($i === 8 || $i === 40) {
                $this->stranka('Ipv6', 'prehled', $subnet->id);
                $pocty[] = $this->dotazyPrehledu($subnet->id, $i);
            }
        }
        Assert::same($pocty[0], $pocty[1]);
    }

    private function dotazyPrehledu(int $id, int $obsazeno): int {
        $spojeni = $this->database->getConnection();
        $puvodni = $spojeni->onQuery;
        $pocet = 0;
        $spojeni->onQuery[] = static function () use (&$pocet): void {
            $pocet++;
        };
        try {
            $html = $this->stranka('Ipv6', 'prehled', $id);
            Assert::same($obsazeno, substr_count($html, '>obsazený<'));
            return $pocet;
        } finally {
            $spojeni->onQuery = $puvodni;
        }
    }

    public function testHledatSamotnySubnet(): void {
        $subnet = $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->clen);
        $vysledek = $this->hledat($subnet->prefix);
        Assert::contains('/ap/show/' . $this->ap->id, (string) $vysledek->redirectUrl);
        Assert::same(["Hledaný výraz je subnet AP $subnet->prefix."], $vysledek->flashes);
        Assert::same(["Hledaný výraz spadá do subnetu AP $subnet->prefix."], $this->hledat('2001:db8:910::/55')->flashes);
        Assert::contains('není přidělená členovi', implode(' ', $this->hledat('2001:db8:910::/56')->flashes));
    }

    public function testHledatPrefixOblasti(): void {
        $sit = $this->sit();
        Assert::same(["Hledaný výraz je prefix oblasti $sit->prefix."], $this->hledat($sit->prefix)->flashes);
        Assert::same(["Hledaný výraz spadá do prefixu oblasti $sit->prefix."], $this->hledat('2001:db8:910::/47')->flashes);
        $hlaska = implode(' ', $this->hledat('2001:db8:910::/48')->flashes);
        Assert::contains('žádnému AP', $hlaska);
        Assert::notContains('členovi', $hlaska);
    }

    public function testHistorieBezId(): void {
        $subnet = $this->subnet();
        Assert::same(303, $this->odesli('ap', [$this->radek($subnet->prefix, 'Změna', $subnet->id)])->status);
        $historie = $this->historie($this->stranka('Ap', 'show', $this->ap->id));
        Assert::contains("Popis IPv6 subnetu $subnet->prefix", $historie);
        Assert::same(303, $this->odesli('ap', [])->status);
        $historie = $this->historie($this->stranka('Ap', 'show', $this->ap->id));
        Assert::contains('>Popis IPv6 subnetu<', $historie);
        Assert::contains('>IPv6 subnet<', $historie);
        Assert::notContains('#' . $subnet->id, $historie);
    }

    public function testPridaniOblasti(): void {
        $radky = [$this->radek('2001:db8:900::/40', ' Hlavní '), $this->radek('2001:db8:a00::/40')];
        $this->chyba($this->odesli('oblast', [$radky[0], $radky[0]]), 'dvakrát');
        Assert::same(303, $this->odesli('oblast', $radky)->status);
        $html = $this->stranka('Ap', 'list', $this->oblast->id, $this->cizi->id);
        foreach (['2001:db8:900::/40', 'Hlavní', '2001:db8:a00::/40', '/ipv6/prehled/'] as $text) {
            Assert::contains($text, $html);
        }
        $this->audit('Oblast', $this->oblast->id, 'I', null, '2001:db8:900::/40');
    }

    public function testCiziOblast(): void {
        $this->sit();
        Assert::notContains('/ipv6/oblast/', $this->stranka('Ap', 'list', $this->oblast->id, $this->cizi->id));
        Assert::exception(fn () => $this->stranka('Ipv6', 'oblast', $this->oblast->id, $this->cizi->id), BadRequestException::class, null, 403);
        Assert::exception(fn () => $this->odesli('oblast', [], true, $this->cizi->id), BadRequestException::class, null, 403);
        Assert::same(1, $this->database->table('IPv6Prefix')->count('*'));
    }

    public function testObsazenyZamekOblasti(): void {
        $druhe = TestEnvironment::container()->getByType(\Nette\Database\Explorer::class);
        $zamek = 'userdb-ipv6-oblasti-' . $druhe->fetchField('SELECT DATABASE()');
        Assert::same(1, $druhe->fetchField('SELECT GET_LOCK(?, 0)', $zamek));
        try {
            $vysledek = $this->odesli('oblast', [$this->radek('2001:db8:900::/40')]);
            $this->chyba($vysledek, 'Prefixy oblastí právě ukládá někdo jiný. Odešlete formulář znovu.');
            Assert::same(0, $this->database->table('IPv6Prefix')->count('*'));
        } finally {
            $druhe->query('DO RELEASE_LOCK(?)', $zamek);
        }
    }

    public function testDelkaOblasti(): void {
        $this->chyba($this->odesli('oblast', [$this->radek(" 2001:db8:900::/42\t")]), '2001:db8:900::/42: Zadejte IPv6 prefix s délkou /40 nebo /44.');
        Assert::same(0, $this->database->table('IPv6Prefix')->count('*'));
    }

    public function testFormularOblasti(): void {
        $this->sit();
        $html = $this->stranka('Ipv6', 'oblast', $this->oblast->id);
        Assert::contains('IPv6 prefix /40 nebo /44', $html);
        Assert::contains('Zadejte adresu sítě s délkou /40 nebo /44. Prefix, ve kterém už jsou subnety AP, nejde odebrat ani změnit; jeho popis upravit lze.', $html);
        Assert::contains('<th>Prefix</th>', $this->stranka('Ap', 'list', $this->oblast->id));
    }

    public function testOblasti44(): void {
        $this->fixtures->role($this->spravce->id, 'VV');
        foreach (['c00' => $this->oblast, 'c10' => $this->jineAp->Oblast] as $cast => $oblast) {
            $this->oblast = $oblast;
            Assert::same(303, $this->odesli('oblast', [$this->radek(" 2001:0DB8:0$cast::/44\t", 'Dílek')])->status);
            $html = $this->stranka('Ap', 'list', $oblast->id, $this->cizi->id);
            Assert::contains("2001:db8:$cast::/44", $html);
            Assert::contains('Dílek', $html);
            Assert::contains('0 / 16', $html);
            Assert::contains('/ipv6/blok?prefix=2001:db8:c00::/40', rawurldecode($html));
        }
    }

    public function testUvnitrCiziho40(): void {
        $oblast = $this->jineAp->Oblast;
        $this->pridej('2001:db8:900::/40', $oblast);
        $this->chyba($this->odesli('oblast', [$this->radek('2001:db8:910::/44')]), "leží v prefixu 2001:db8:900::/40 oblasti $oblast->jmeno");
        Assert::same(1, $this->database->table('IPv6Prefix')->count('*'));
    }

    public function testNadCizim44(): void {
        $oblast = $this->jineAp->Oblast;
        $this->pridej('2001:db8:c10::/44', $oblast);
        $this->chyba($this->odesli('oblast', [$this->radek('2001:db8:c00::/40')]), "překrývá prefix 2001:db8:c10::/44 oblasti $oblast->jmeno");
        Assert::same(1, $this->database->table('IPv6Prefix')->count('*'));
    }

    public function testPrekryvRadku(): void {
        $radky = [$this->radek('2001:db8:c00::/40'), $this->radek('2001:db8:c10::/44')];
        foreach ([$radky, array_reverse($radky)] as $poradi) {
            $this->chyba($this->odesli('oblast', $poradi), 'řádky se překrývají');
        }
        Assert::same(0, $this->database->table('IPv6Prefix')->count('*'));
    }

    public function testVyslednyStavOblasti(): void {
        $sit = $this->sit();
        $dilek = $this->radek('2001:db8:910::/44');
        $this->chyba($this->odesli('oblast', [$this->radek($sit->prefix, '', $sit->id), $dilek]), 'řádky se překrývají');
        Assert::same(303, $this->odesli('oblast', [$dilek, $this->radek('2001:db8:920::/44')])->status);
        Assert::same(
            ['2001:db8:910::/44', '2001:db8:920::/44'],
            $this->database->table('IPv6Prefix')->order('prefix')->fetchPairs(null, 'prefix'),
        );
        Assert::same(303, $this->odesli('oblast', [$this->radek($sit->prefix)])->status);
        Assert::same([$sit->prefix], $this->database->table('IPv6Prefix')->fetchPairs(null, 'prefix'));
    }

    public function testObsazenyPrefix44(): void {
        $sit = $this->pridej('2001:db8:c10::/44', $this->oblast);
        $this->pridej('2001:db8:c1f::/48', $this->ap);
        foreach ([[], [$this->radek('2001:db8:c20::/44', '', $sit->id)]] as $radky) {
            $this->chyba($this->odesli('oblast', $radky), $this->ap->jmeno);
        }
        Assert::same(303, $this->odesli('oblast', [$this->radek($sit->prefix, 'Změna', $sit->id)])->status);
        Assert::same('Změna', $this->requireRow($this->database->table('IPv6Prefix')->get($sit->id))->popis);
    }

    public function testNerozdeliObsazeny40(): void {
        $this->subnet();
        $this->chyba($this->odesli('oblast', [$this->radek('2001:db8:910::/44')]), $this->ap->jmeno);
        Assert::same('2001:db8:900::/40', $this->database->table('IPv6Prefix')->where('Oblast_id', $this->oblast->id)->fetchField('prefix'));
    }

    public function testSubnetV44(): void {
        $this->pridej('2001:db8:c10::/44', $this->oblast);
        $this->pridej('2001:db8:c20::/44', $this->jineAp->Oblast);
        $this->chyba($this->odesli('ap', [$this->radek('2001:db8:c23::/48')]), '2001:db8:c10::/44');
        Assert::same(303, $this->odesli('ap', [$this->radek('2001:db8:c13::/48')])->status);
        Assert::same(['2001:db8:c13::/48'], $this->database->table('IPv6Prefix')->where('Ap_id', $this->ap->id)->fetchPairs(null, 'prefix'));
    }

    public function testNavrhZ44(): void {
        $sit = $this->pridej('2001:db8:c10::/44', $this->oblast);
        $this->pridej('2001:db8:c10::/48', $this->ap);
        $this->dvaNavrhy('ap', '2001:db8:c11::/48', '2001:db8:c12::/48');
        for ($i = 1; $i <= 15; $i++) {
            $this->pridej('2001:db8:c1' . dechex($i) . '::/48', $this->ap);
        }
        $this->chyba($this->odesli('ap', ['volny' => '1'], false), 'Žádný další volný blok');
        Assert::contains('Žádný volný blok nezbývá.', $this->stranka('Ipv6', 'prehled', $sit->id));
    }

    public function testPrehled44(): void {
        $sit = $this->pridej('2001:db8:c10::/44', $this->oblast);
        $this->pridej('2001:db8:c13::/48', $this->ap);
        $html = $this->stranka('Ipv6', 'prehled', $sit->id, $this->cizi->id);
        Assert::count(16, DomQuery::fromHtml($html)->find('.ipv6-table tbody tr'));
        Assert::same(15, substr_count($html, '>volný<'));
        Assert::same(1, substr_count($html, '>obsazený<'));
        foreach ([$this->ap->jmeno, '1 / 16', 'Volných bloků <strong>15', '2001:db8:c1f::/48', '/ipv6/blok?prefix=2001:db8:c00::/40'] as $text) {
            Assert::contains($text, rawurldecode($html));
        }
        Assert::contains('1 / 16', $this->stranka('Ap', 'list', $this->oblast->id));
    }

    public function testHledatOblast44(): void {
        $sit = $this->pridej('2001:db8:c10::/44', $this->oblast);
        $this->pridej('2001:db8:c13::/48', $this->ap);
        $vysledek = $this->hledat('2001:db8:c12::1');
        Assert::contains('/ipv6/prehled/' . $sit->id, (string) $vysledek->redirectUrl);
        Assert::same(["Adresa není přidělená členovi ani žádnému AP. Spadá do prefixu oblasti $sit->prefix."], $vysledek->flashes);
        Assert::same(["Hledaný výraz je prefix oblasti $sit->prefix."], $this->hledat('2001:0DB8:0C10::/44')->flashes);
        Assert::same(["Hledaný výraz spadá do prefixu oblasti $sit->prefix."], $this->hledat('2001:db8:c10::/45')->flashes);
        Assert::contains('/ap/show/' . $this->ap->id, (string) $this->hledat('2001:db8:c13::1')->redirectUrl);
    }

    public function testNavigacePlanu(): void {
        $sit = $this->sit();
        foreach ([$this->stranka('Ap', 'list', $this->oblast->id), $this->stranka('Ipv6', 'prehled', $sit->id)] as $html) {
            Assert::count(1, DomQuery::fromHtml($html)->find('#obsah a[href$="/ipv6/plan"]'));
            Assert::notContains('/ipv6/blok?', $html);
        }
    }

    public function testKolizeOblasti(): void {
        $this->pridej('2001:db8:900::/40', $this->jineAp->Oblast);
        $this->chyba($this->odesli('oblast', [$this->radek('2001:db8:900::/40')]), $this->jineAp->Oblast->jmeno);
        $this->chyba($this->odesli('oblast', [$this->radek('2a01:168:900::/40')]), '2001:db8::/32');
    }

    public function testPrazdnaOblast(): void {
        $html = $this->stranka('Ap', 'list', $this->oblast->id);
        Assert::contains('Oblast nemá evidovaný žádný IPv6 prefix', $html);
        Assert::contains('/ipv6/oblast/' . $this->oblast->id, $html);
    }

    public function testObsazenaOblast(): void {
        $oblast = $this->sit();
        $this->pridej('2001:db8:910::/48', $this->ap);
        foreach ([[], [$this->radek('2001:db8:a00::/40', '', $oblast->id)]] as $radky) {
            $this->chyba($this->odesli('oblast', $radky), $this->ap->jmeno);
        }
        Assert::same($oblast->prefix, $this->requireRow($this->database->table('IPv6Prefix')->get($oblast->id))->prefix);
    }

    public function testSubnetAp(): void {
        $this->sit();
        $radek = $this->radek('2001:db8:910::/48', 'Páteř');
        Assert::same(303, $this->odesli('ap', [$radek, $this->radek('2001:db8:911::/48')])->status);
        $html = $this->stranka('Ap', 'show', $this->ap->id);
        foreach (['2001:db8:910::/48', 'Páteř', '0 / 256', '/ipv6/prehled/', 'IPv6 subnet'] as $text) {
            Assert::contains($text, $html);
        }
        $this->audit('Ap', $this->ap->id, 'I', null, $radek['prefix']);
        $historie = $this->historie($html);
        $zmeny = [];
        foreach (DomQuery::fromHtml($historie)->find('tr') as $tr) {
            $bunky = array_map(static fn (DomQuery $td): string => dom_import_simplexml($td)->textContent, $tr->find('td'));
            $zmeny[] = array_slice($bunky, 1);
        }
        Assert::contains([$this->spravce->nick, 'IPv6 subnet', '----', $radek['prefix']], $zmeny);
        Assert::notContains('IPv6 subnet #', $historie);
    }

    public function testMimoOblast(): void {
        $radky = [$this->radek('2001:db8:a00::/48')];
        $this->chyba($this->odesli('ap', $radky), 'U této oblasti nejdřív zapište IPv6 prefix /40 nebo /44.');
        $this->sit();
        $this->chyba($this->odesli('ap', $radky), '2001:db8:900::/40');
        $this->chyba($this->odesli('ap', [$this->radek('2001:db8:910::/44')]), '/48');
    }

    public function testKolizeAp(): void {
        $this->sit();
        $jine = $this->fixtures->ap($this->oblast->id);
        $radek = $this->radek('2001:db8:910::/48');
        $this->chyba($this->odesli('ap', [$radek, $radek]), 'dvakrát');
        $this->pridej($radek['prefix'], $jine);
        $this->chyba($this->odesli('ap', [$radek]), $jine->jmeno);
    }

    public function testPrazdneAp(): void {
        Assert::contains('AP nemá evidovaný žádný IPv6 subnet', $this->stranka('Ap', 'show', $this->ap->id));
        Assert::same(303, $this->odesli('ap', [])->status);
    }

    public function testCiziAp(): void {
        $this->sit();
        $radky = [$this->radek('2001:db8:910::/48')];
        Assert::exception(fn () => $this->odesli('ap', $radky, true, $this->cizi->id), BadRequestException::class, null, 403);
        Assert::exception(fn () => $this->odesli('ap', $radky, true, $this->cizi->id, ['jmeno' => '']), BadRequestException::class, null, 403);
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Ap_id', $this->ap->id)->count('*'));
        Assert::notContains('ipv6[volny]', $this->stranka('Ap', 'edit', $this->ap->id, $this->cizi->id));
        Assert::exception(fn () => $this->odesli('ap', ['volny' => '1'], false, $this->cizi->id), BadRequestException::class, null, 403);
    }

    public function testObsazenySubnet(): void {
        $subnet = $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->clen);
        foreach ([[], [$this->radek('2001:db8:911::/48', '', $subnet->id)]] as $radky) {
            $vysledek = $this->odesli('ap', $radky);
            $this->chyba($vysledek, 'přidělených prefixů členů: 1');
            Assert::contains('/ipv6/prehled/' . $subnet->id, $vysledek->html);
        }
        Assert::same($subnet->prefix, $this->requireRow($this->database->table('IPv6Prefix')->get($subnet->id))->prefix);
    }

    public function testSmazaniSubnetu(): void {
        $this->subnet();
        Assert::same(303, $this->odesli('ap', [])->status);
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Ap_id', $this->ap->id)->count('*'));
        $this->audit('Ap', $this->ap->id, 'D', '2001:db8:910::/48', null);
    }

    public function testPresunAp(): void {
        $this->fixtures->role($this->spravce->id, 'VV');
        $this->subnet();
        $post = ['_do' => 'noveapForm-submit', 'send' => 'Vytvořit', 'id' => (string) $this->ap->id,
            'Oblast_id' => (string) $this->jineAp->Oblast_id, 'jmeno' => 'Přesunuté AP'];
        $this->chyba($this->presenters->ui($this->spravce->id, 'SpravaOblasti', ['action' => 'noveap', 'id' => $this->ap->id], 'POST', $post), 'odeberte IPv6 subnety');
        $this->chyba($this->odesli('ap', [], zmeny: ['Oblast_id' => $post['Oblast_id']]), 'odeberte IPv6 subnety');
        Assert::same($this->oblast->id, $this->requireRow($this->database->table('Ap')->get($this->ap->id))->Oblast_id);
    }

    public function testSousedniPrefix(): void {
        $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->cizi);
        $radek = $this->radek(" 2001:0DB8:0910:0200:0000:0000:0000:0000/56 \t", ' Doma ');
        Assert::same(303, $this->odesli('clen', [$radek])->status);
        $prefix = '2001:db8:910:200::/56';
        $this->audit('Uzivatel', $this->clen->id, 'I', null, $prefix);
        Assert::same('Doma', $this->database->table('IPv6Prefix')->where('prefix', $prefix)->fetchField('popis'));
        Assert::contains($prefix, $this->stranka('Uzivatel', 'show', $this->clen->id));
    }

    public function testKolizeClena(): void {
        $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->cizi);
        $radek = $this->radek('2001:0db8:0910:0100:0000:0000:0000:0000/56');
        $this->chyba($this->odesli('clen', [$radek]), 'členovi s ID ' . $this->cizi->id);
        $dalsi = $this->radek('2001:db8:910:200::/56');
        $this->chyba($this->odesli('clen', [$dalsi, $dalsi]), 'dvakrát');
        $this->chyba($this->odesli('clen', [$this->radek('2001:db8:910:180::/56')]), '2001:db8:910:100::/56');
        $this->chyba($this->odesli('clen', [$this->radek('2001:db8:910::/48')]), '/56');
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Uzivatel_id', $this->clen->id)->count('*'));
    }

    public function testJineAp(): void {
        $this->pridej('2001:db8:900::/40', $this->jineAp->Oblast);
        $this->pridej('2001:db8:910::/48', $this->jineAp);
        Assert::same(303, $this->odesli('clen', [$this->radek('2001:db8:910:100::/56', 'Chata')])->status);
        $html = $this->stranka('Uzivatel', 'show', $this->clen->id);
        Assert::true(preg_match('~<tr[^>]*>[^<]*<td[^>]*>[^<]*2001:db8:910:100::/56.*?</tr>~s', $html, $radek) === 1);
        Assert::contains('Chata', $radek[0]);
        Assert::contains($this->jineAp->jmeno, $radek[0]);
    }

    public function testMimoSubnet(): void {
        $this->sit();
        $this->chyba($this->odesli('clen', [$this->radek('2001:db8:910::/56')]), 'nejdřív zapište subnet');
    }

    public function testPrazdnyClen(): void {
        Assert::contains('Člen nemá přidělený žádný IPv6 prefix', $this->stranka('Uzivatel', 'show', $this->clen->id));
        Assert::same(303, $this->odesli('clen', [])->status);
    }

    public function testCiziClen(): void {
        $this->subnet();
        $radky = [$this->radek('2001:db8:910:100::/56')];
        Assert::exception(fn () => $this->odesli('clen', $radky, true, $this->cizi->id), BadRequestException::class, null, 403);
        Assert::exception(fn () => $this->odesli('clen', $radky, true, $this->cizi->id, ['jmeno' => '']), BadRequestException::class, null, 403);
        Assert::exception(fn () => $this->odesli('clen', ['volny' => '1'], false, $this->cizi->id), BadRequestException::class, null, 403);
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Uzivatel_id', $this->clen->id)->count('*'));
    }

    public function testBezNovychPrav(): void {
        $this->pridej('2001:db8:900::/40', $this->jineAp->Oblast);
        $this->pridej('2001:db8:910::/48', $this->jineAp);
        $this->pridej('2001:db8:910:100::/56', $this->clen);
        Assert::contains('2001:db8:910:100::/56', $this->stranka('Uzivatel', 'show', $this->clen->id, $this->cizi->id));
        Assert::notContains('frm-uzivatelForm', $this->stranka('Uzivatel', 'edit', $this->clen->id, $this->cizi->id));
        Assert::exception(fn () => $this->odesli('clen', [], true, $this->cizi->id), BadRequestException::class, null, 403);
        Assert::same(1, $this->database->table('IPv6Prefix')->where('Uzivatel_id', $this->clen->id)->count('*'));
    }

    public function testHistorieClena(): void {
        $this->subnet();
        $prvni = $this->pridej('2001:db8:910:100::/56', $this->clen, 'Původní');
        $druhy = $this->pridej('2001:db8:910:200::/56', $this->clen);
        Assert::same(303, $this->odesli('clen', [$this->radek($prvni->prefix, 'Nová', $prvni->id)])->status);
        $this->audit('Uzivatel', $this->clen->id, 'U', 'Původní', 'Nová');
        $this->audit('Uzivatel', $this->clen->id, 'D', $druhy->prefix, null);
        $historie = $this->historie($this->stranka('Uzivatel', 'show', $this->clen->id));
        foreach (['Původní', 'Nová', "Poznámka k IPv6 prefixu $prvni->prefix", '>IPv6 prefix<', $this->spravce->nick, $druhy->prefix] as $udaj) {
            Assert::contains($udaj, $historie);
        }
    }

    private function historie(string $html): string {
        Assert::true(preg_match('~<table class="table table-striped logstable">.*?</table>~s', $html, $shoda) === 1);
        return $shoda[0];
    }

    public function testNavrhClena(): void {
        $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->cizi);
        $this->pridej('2001:db8:910:200::/56', $this->cizi);
        $this->dvaNavrhy('clen', '2001:db8:910:300::/56', '2001:db8:910:400::/56');
    }

    public function testNavrhAp(): void {
        $this->sit();
        $this->dvaNavrhy('ap', '2001:db8:900::/48', '2001:db8:901::/48');
    }

    /** @param 'ap'|'clen' $cil */
    private function dvaNavrhy(string $cil, string $prvni, string $druhy): void {
        $pocet = $this->database->table('IPv6Prefix')->count('*');
        $radky = ['volny' => 'Přidat volný'];
        foreach ([$prvni, $druhy] as $index => $navrh) {
            $vysledek = $this->odesli($cil, $radky, false, zmeny: ['jmeno' => '']);
            Assert::same(200, $vysledek->status);
            Assert::contains('name="ipv6[' . $index . '][prefix]"', $vysledek->html);
            Assert::contains('value="' . $navrh . '"', $vysledek->html);
            Assert::contains('value="' . $prvni . '"', $vysledek->html);
            $radky[] = $this->radek($navrh);
        }
        Assert::same($pocet, $this->database->table('IPv6Prefix')->count('*'));
        Assert::same(0, $this->database->table('Log')->count('*'));
    }

    public function testBezNavrhu(): void {
        foreach (['ap' => 'Vyberte oblast', 'clen' => 'Vyberte AP'] as $cil => $chyba) {
            $vysledek = $this->odesli($cil, ['volny' => '1'], false);
            $this->chyba($vysledek, $chyba);
            Assert::notContains('ipv6[0][prefix]', $vysledek->html);
        }
        $this->subnet();
        $this->chyba($this->odesli('clen', ['volny' => '1'], false, zmeny: ['Ap_id' => (string) $this->jineAp->id]), 'Vyberte AP');
    }

    public function testPrehled(): void {
        $subnet = $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->clen, 'Vlastní poznámka');
        $this->pridej('2001:db8:910:200::/56', $this->cizi, 'Cizí poznámka');
        $html = $this->stranka('Ipv6', 'prehled', $subnet->id);
        Assert::contains('Vlastní poznámka', $html);
        Assert::notContains('Cizí poznámka', $html);
        Assert::same(254, substr_count($html, '>volný<'));
        Assert::same(2, substr_count($html, '>obsazený<'));
        Assert::contains('data-copy-value="2001:db8:910:300::/56"', $html);
        Assert::contains('síť zařízení AP', $html);
        foreach ([$this->clen, $this->cizi] as $clen) {
            Assert::contains($clen->id . ' · ' . $clen->nick, $html);
        }
        Assert::contains('/uzivatel/show/' . $this->clen->id, $html);
        Assert::notContains('/uzivatel/show/' . $this->cizi->id . '"', $html);
    }

    public function testPrehledOblasti(): void {
        $sit = $this->sit();
        $this->pridej('2001:db8:910::/48', $this->ap, 'Pro AP');
        foreach ([$this->spravce, $this->cizi] as $kdo) {
            $html = $this->stranka('Ipv6', 'prehled', $sit->id, $kdo->id);
            Assert::same(255, substr_count($html, '>volný<'));
            Assert::contains('Pro AP', $html);
            Assert::contains($this->ap->jmeno, $html);
            Assert::same($kdo === $this->spravce, str_contains($html, '/ap/show/' . $this->ap->id . '"'));
        }
    }

    public function testPrazdnyAPlny(): void {
        $subnet = $this->subnet();
        Assert::same(256, substr_count($this->stranka('Ipv6', 'prehled', $subnet->id), '>volný<'));
        $radky = [];
        for ($i = 0; $i < 256; $i++) {
            $radky[] = ['Uzivatel_id' => $this->cizi->id, 'prefix' => '2001:db8:910:' . ($i === 0 ? '' : dechex($i) . '00:') . ':/56'];
        }
        $this->database->table('IPv6Prefix')->insert($radky);
        $html = $this->stranka('Ipv6', 'prehled', $subnet->id);
        Assert::same(256, substr_count($html, '>obsazený<'));
        Assert::contains('Žádný volný blok', $html);
        $this->chyba($this->odesli('clen', ['volny' => '1'], false), 'Žádný další volný blok');
    }

    public function testNenalezeno(): void {
        $this->subnet();
        $prefix = $this->pridej('2001:db8:910::/56', $this->clen);
        foreach ([$prefix->id, $prefix->id + 1] as $id) {
            Assert::exception(fn () => $this->stranka('Ipv6', 'prehled', $id), BadRequestException::class, null, 404);
        }
    }

    private function hledat(string $text): PresenterResult {
        return $this->presenters->ui($this->spravce->id, 'Homepage', method: 'POST', post: [
            '_do' => 'searchForm-submit', 'search' => $text, 'send' => 'Vyhledat',
        ]);
    }

    public function testHledatClena(): void {
        $this->subnet();
        $this->pridej('2001:db8:910:100::/56', $this->clen);
        $jiny = $this->fixtures->member($this->ap->id, ['spolek' => 0, 'druzstvo' => 1, 'smazano' => 0, 'TypClenstvi_id' => null]);
        $this->fixtures->insert('Smlouva', ['id' => $this->clen->id, 'uzivatel_id' => $jiny->id, 'typ' => 'ucastnicka']);
        $stranky = new MemberListPages($this->presenters, $this->spravce->id);
        foreach ([' 2001:db8:910:1ab::1 ', '2001:0DB8:910:100::/56', '2001:db8:910:1ab::1/64'] as $dotaz) {
            $url = (string) $this->hledat($dotaz)->redirectUrl;
            Assert::contains('/uzivatel-list/listall?search=', $url);
            $html = $stranky->follow($url);
            Assert::contains('/uzivatel/show/' . $this->clen->id, $html);
            Assert::notContains('/uzivatel/show/' . $jiny->id, $html);
        }
    }

    public function testHledatAp(): void {
        $subnet = $this->subnet();
        $vysledek = $this->hledat('2001:db8:910::123');
        Assert::contains('/ap/show/' . $this->ap->id, (string) $vysledek->redirectUrl);
        Assert::contains($subnet->prefix, implode(' ', $vysledek->flashes));
        Assert::contains('není přidělená členovi', implode(' ', $vysledek->flashes));
    }

    public function testHledatOblast(): void {
        $sit = $this->sit();
        $vysledek = $this->hledat('2001:db8:910::123');
        Assert::contains('/ipv6/prehled/' . $sit->id, (string) $vysledek->redirectUrl);
        Assert::contains('žádnému AP', implode(' ', $vysledek->flashes));
    }

    public function testMimoEvidenci(): void {
        Assert::contains('není v evidenci IPv6', implode(' ', $this->hledat('2001:db8:ffff::1')->flashes));
        foreach (['192.0.2.1', 'text', '2001:db8::/x', '12:30', 'aa:bb:cc:dd:ee:ff', 'a:b@c.cz'] as $text) {
            Assert::contains('/uzivatel-list/listall?search=' . rawurlencode($text), (string) $this->hledat($text)->redirectUrl);
        }
    }

    public function testCiziRadekAZastaralyFormular(): void {
        $this->subnet();
        $cizi = $this->pridej('2001:db8:910:100::/56', $this->cizi);
        $this->chyba($this->odesli('clen', [$this->radek($cizi->prefix, 'Změna', $cizi->id)]), 'nepatří');
        $this->pridej('2001:db8:910:200::/56', $this->clen);
        $this->chyba($this->odesli('clen', [], zmeny: ['ipv6Otisk' => '']), 'se změnily');
        Assert::same(2, $this->database->table('IPv6Prefix')->where('Uzivatel_id IS NOT NULL')->count('*'));
    }

    public function testNulovaPoznamka(): void {
        $this->subnet();
        $radek = $this->radek('2001:db8:910:100::/56', ' 0 ');
        Assert::same(303, $this->odesli('clen', [$radek])->status);
        $this->audit('Uzivatel', $this->clen->id, 'I', null, '0');
        Assert::same(303, $this->odesli('clen', [])->status);
        $this->audit('Uzivatel', $this->clen->id, 'D', '0', null);
    }

    public function testDelkaPopisu(): void {
        $this->sit();
        $popis = str_repeat('ž', 200);
        $prefix = '2001:db8:910::/48';
        $this->chyba($this->odesli('ap', [$this->radek($prefix, $popis . 'á')]), '200 znaků');
        Assert::same(303, $this->odesli('ap', [$this->radek($prefix, " $popis ")])->status);
        Assert::same($popis, $this->database->table('IPv6Prefix')->where('prefix', $prefix)->fetchField('popis'));
    }

    public function testZruseniPlanovanehoClena(): void {
        $this->clen->update(['druzstvo' => 0, 'spolek' => 1, 'TypClenstvi_id' => 0, 'money_aktivni' => 0]);
        $this->subnet();
        $prefix = $this->pridej('2001:db8:910:100::/56', $this->clen);
        $zmeny = ['spolek' => '1', 'druzstvo' => '0', 'TypClenstvi_id' => '1'];
        $this->chyba($this->odesli('clen', [$this->radek($prefix->prefix, '', $prefix->id)], zmeny: $zmeny), 'odeberte jeho IPv6 prefixy');
        Assert::same(303, $this->odesli('clen', [], zmeny: $zmeny)->status);
        Assert::null($this->database->table('IPv6Prefix')->get($prefix->id));
        Assert::null($this->database->table('Uzivatel')->get($this->clen->id));
    }

    public function testNeulozitelnyPopis(): void {
        $this->sit();
        $this->chyba($this->odesli('ap', [$this->radek('2001:db8:910::/48', '📡')]), 'znaky');
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Ap_id', $this->ap->id)->count('*'));
    }

    public function testNavrhSerazenyPodleAdresy(): void {
        $this->sit();
        $this->pridej('2001:db8:9ff::/48', $this->ap);
        $this->pridej('2001:db8:910::/48', $this->ap);
        $this->dvaNavrhy('clen', '2001:db8:910:100::/56', '2001:db8:910:200::/56');
    }

    public function testSoubeh(): void {
        $this->subnet();
        $spojeni = $this->database->getConnection();
        $puvodni = $spojeni->onQuery;
        $vlozeno = false;
        $spojeni->onQuery[] = function (Connection $db, ResultSet|\Throwable $vysledek) use (&$vlozeno): void {
            if ($vlozeno === false && $vysledek instanceof ResultSet && preg_match('~INSERT INTO .?IPv6Prefix~i', $vysledek->getQueryString()) === 1) {
                $vlozeno = true;
                $db->query('INSERT INTO IPv6Prefix', ['Uzivatel_id' => $this->cizi->id, 'prefix' => '2001:db8:910:200::/56']);
            }
        };
        try {
            $vysledek = $this->odesli('clen', [$this->radek('2001:db8:910:100::/56'), $this->radek('2001:db8:910:200::/56')]);
        } finally {
            $spojeni->onQuery = $puvodni;
        }
        Assert::true($vlozeno);
        $this->chyba($vysledek, 'členovi s ID ' . $this->cizi->id);
        Assert::same(0, $this->database->table('IPv6Prefix')->where('Uzivatel_id', $this->clen->id)->count('*'));
    }
}

(new IPv6PresenterTest())->run();
