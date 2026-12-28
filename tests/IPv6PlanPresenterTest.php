<?php

declare(strict_types=1);

namespace Test;

use Nette\Application\BadRequestException;
use Nette\Database\Table\ActiveRow;
use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/** @testCase */
final class IPv6PlanPresenterTest extends DatabaseTestCase
{
    private ActiveRow $oblast;
    private ActiveRow $ap;
    private int $uid;

    protected function setUp(): void {
        parent::setUp();
        $this->oblast = $this->fixtures->area();
        $this->ap = $this->fixtures->ap($this->oblast->id);
        $this->uid = $this->fixtures->member($this->ap->id)->id;
        $this->fixtures->role($this->uid, 'DRUŽSTEVNÍK');
    }

    private function plan(): string {
        return $this->presenters->ui($this->uid, 'Ipv6', ['action' => 'plan'])->html;
    }

    private function blok(string $prefix = '2001:db8:c00::/40'): string {
        return $this->presenters->ui($this->uid, 'Ipv6', ['action' => 'blok', 'prefix' => $prefix])->html;
    }

    private function pridej(string $prefix, ActiveRow $oblast): ActiveRow {
        return $this->fixtures->insert('IPv6Prefix', ['prefix' => $prefix, 'Oblast_id' => $oblast->id]);
    }

    /** @return array{ActiveRow, ActiveRow} */
    private function rozdel(): array {
        $a = $this->pridej('2001:db8:c00::/44', $this->fixtures->area());
        $b = $this->pridej('2001:db8:c10::/44', $this->oblast);
        $this->fixtures->insert('IPv6Prefix', ['prefix' => '2001:db8:c13::/48', 'Ap_id' => $this->ap->id]);
        return [$a, $b];
    }

    public function testPlanVNabidce(): void {
        $html = $this->presenters->ui($this->uid, 'Homepage')->html;
        $odkazy = DomQuery::fromHtml($html)->find('#navbar-tools a[href$="/ipv6/plan"]');
        Assert::count(1, $odkazy);
        Assert::same('Adresní plán IPv6', trim((string) $odkazy[0]));
    }

    public function testCelyADelenyBlok(): void {
        [$a, $b] = $this->rozdel();
        $this->pridej('2001:db8:1000::/40', $this->oblast);
        $cely = $this->pridej('2001:db8:900::/40', $this->fixtures->area());
        $this->fixtures->insert('IPv6Prefix', ['prefix' => '2001:db8:910::/48', 'Ap_id' => $this->fixtures->ap($cely->Oblast_id)->id]);
        $html = $this->plan();
        $dom = DomQuery::fromHtml($html);
        $radky = $dom->find('.table-scroll .ipv6-plan tbody tr');
        Assert::count(5, $radky);
        foreach ([$cely, null, $a, $b] as $i => $zaznam) {
            $radek = $radky[$i];
            $text = dom_import_simplexml($radek)->textContent;
            if ($zaznam === null) {
                Assert::contains('2001:db8:c00::/40', $text);
                Assert::contains('dělený na /44, 2 / 16', $text);
                Assert::count(16, $radek->find('.ipv6-strip[aria-label] span'));
                Assert::count(2, $radek->find('.ipv6-strip .is-used'));
                Assert::contains('/ipv6/blok?prefix=2001:db8:c00::/40', rawurldecode((string) $radek->find('a')[0]['href']));
                continue;
            }
            Assert::contains($zaznam->prefix, $text);
            Assert::contains($zaznam->Oblast->jmeno, $text);
            Assert::count(1, $radek->find('a[href$="/ap/list/' . $zaznam->Oblast_id . '"]'));
            Assert::count(1, $radek->find('a[href$="/ipv6/prehled/' . $zaznam->id . '"]'));
            Assert::contains(['1 / 256', '', '0 / 16', '1 / 16'][$i] . ' subnetů /48', $text);
        }
        Assert::contains('celý', dom_import_simplexml($radky[0])->textContent);
        Assert::count(1, $radky[0]->find('.ipv6-strip[aria-label] .is-used'));
        Assert::contains('2001:db8:1000::/40', dom_import_simplexml($radky[4])->textContent);
        Assert::notContains('2001:db8:c20::/44', $html);
    }

    public function testSouhrnPlanu(): void {
        $this->pridej('2001:db8::/44', $this->oblast);
        $this->pridej('2001:db8:10::/44', $this->oblast);
        $this->pridej('2001:db8:100::/40', $this->oblast);
        $html = $this->plan();
        $text = preg_replace('~\s+~u', ' ', strip_tags($html));
        foreach (['Bloků /40 256', 'Celých 1', 'Dělených 1', 'Evidovaných /44 2', 'Volných 254'] as $stav) {
            Assert::contains($stav, (string) $text);
        }
        Assert::count(1, DomQuery::fromHtml($html)->find('button.copy-value-button[data-copy-value="2001:db8:200::/40"]'));
    }

    public function testPrazdnyPlan(): void {
        $html = $this->plan();
        Assert::contains('Žádná oblast nemá evidovaný IPv6 prefix.', $html);
        Assert::contains('data-copy-value="2001:db8::/40"', $html);
        Assert::count(0, DomQuery::fromHtml($html)->find('#obsah table'));
    }

    public function testPocetDotazuPlanu(): void {
        $this->rozdel();
        $this->plan();
        $spojeni = $this->database->getConnection();
        $puvodni = $spojeni->onQuery;
        $pocet = 0;
        $spojeni->onQuery[] = static function () use (&$pocet): void {
            $pocet++;
        };
        try {
            $this->plan();
            $pred = $pocet;
            for ($i = 1; $i <= 8; $i++) {
                $oblast = $this->fixtures->area();
                $this->pridej("2001:db8:{$i}00::/40", $oblast);
                $this->fixtures->insert('IPv6Prefix', ['prefix' => "2001:db8:{$i}01::/48", 'Ap_id' => $this->fixtures->ap($oblast->id)->id]);
            }
            $pocet = 0;
            $html = $this->plan();
            Assert::same($pred, $pocet);
            Assert::same(8, substr_count($html, '1 / 256 subnetů /48'));
        } finally {
            $spojeni->onQuery = $puvodni;
        }
    }

    public function testDelenyBlok(): void {
        [$a, $b] = $this->rozdel();
        $html = $this->blok();
        $dom = DomQuery::fromHtml($html);
        Assert::contains('Obsazeno 2 / 16', strip_tags($html));
        Assert::contains('Volných 14', strip_tags($html));
        Assert::count(1, $dom->find('#obsah a[href$="/ipv6/plan"]'));
        Assert::count(1, $dom->find('.ipv6-summary button[data-copy-value="2001:db8:c20::/44"]'));
        $karty = $dom->find('.ipv6-grid .ipv6-tile');
        Assert::count(16, $karty);
        foreach ($karty as $i => $karta) {
            $cislo = dechex($i);
            $prefix = "2001:db8:c{$cislo}0::/44";
            $text = dom_import_simplexml($karta)->textContent;
            Assert::same($cislo, (string) $karta->find('.ipv6-index')[0]);
            Assert::contains($prefix, $text);
            if ($i < 2) {
                $zaznam = [$a, $b][$i];
                Assert::contains('obsazený', $text);
                Assert::contains($zaznam->Oblast->jmeno, $text);
                Assert::contains("$i / 16 subnetů /48", $text);
                Assert::count(1, $karta->find('progress[value="' . $i . '"][max="16"]'));
                Assert::count(1, $karta->find('a[href$="/ap/list/' . $zaznam->Oblast_id . '"]'));
                Assert::count(1, $karta->find('a[href$="/ipv6/prehled/' . $zaznam->id . '"]'));
                Assert::count(0, $karta->find('button'));
            } else {
                Assert::contains('volný', $text);
                Assert::count(1, $karta->find('button.copy-value-button[data-copy-value="' . $prefix . '"]'));
            }
        }
    }

    public function testCelyBlok(): void {
        $sit = $this->pridej('2001:db8:900::/40', $this->oblast);
        $html = $this->blok($sit->prefix);
        Assert::contains('celý přidělený oblasti ' . $this->oblast->jmeno, strip_tags($html));
        Assert::contains('/ipv6/prehled/' . $sit->id, $html);
        Assert::count(0, DomQuery::fromHtml($html)->find('.ipv6-grid'));
        Assert::notContains('data-copy-value=', $html);
    }

    public function testBlokBezEvidence(): void {
        $html = $this->blok();
        Assert::same(16, substr_count($html, '>volný<'));
        Assert::count(16, DomQuery::fromHtml($html)->find('.ipv6-grid .copy-value-button'));
        Assert::contains('data-copy-value="2001:db8:c00::/44"', $html);
    }

    public function testNeplatnyBlok(): void {
        foreach (['', 'chyba', '2001:db8::/31', '2001:db8:c10::/40', '2001:db8:c00::/44', '2001:db8:c00::', '2a01:168:900::/40'] as $zapis) {
            Assert::exception(fn () => $this->blok($zapis), BadRequestException::class, null, 404);
        }
        Assert::contains('2001:db8:c00::/40', $this->blok(" 2001:0DB8:0C00::/40\t"));
        // Dotaz HEAD končí před vykreslením, neplatný blok proto musí odmítnout už akce.
        Assert::exception(
            fn () => $this->presenters->ui($this->uid, 'Ipv6', ['action' => 'blok', 'prefix' => 'chyba'], 'HEAD'),
            BadRequestException::class,
            null,
            404,
        );
    }
}

(new IPv6PlanPresenterTest())->run();
