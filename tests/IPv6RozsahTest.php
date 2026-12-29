<?php

declare(strict_types=1);

namespace Test;

use App\Model\IPv6Rozsah;
use Tester\Assert;
use Tester\TestCase;

require_once __DIR__ . '/bootstrap.php';

/** @testCase */
final class IPv6RozsahTest extends TestCase
{
    public function testZkraceni(): void {
        $prefix = new IPv6Rozsah("\t 2001:0DB8:0910:0200:0000:0000:0000:0000/56 \n");
        Assert::same('2001:db8:910:200::/56', (string) $prefix);
        Assert::same(56, $prefix->delka);
    }

    public function testSit(): void {
        Assert::exception(fn () => new IPv6Rozsah('2001:db8:910:180::/56'), \DomainException::class, '%a%2001:db8:910:100::/56%a%');
    }

    public function testDelka(): void {
        foreach ([['2001:db8:910::/48', 56], ['2001:db8:910::/44', 48]] as [$text, $delka]) {
            Assert::exception(fn () => new IPv6Rozsah($text, $delka), \DomainException::class, "%a%/$delka%a%");
        }
    }

    public function testRozsah(): void {
        $demo = new IPv6Rozsah('2001:db8::/32');
        Assert::false($demo->obsahuje(new IPv6Rozsah('2a01:168:900::/40')));
        $sit = new IPv6Rozsah('2001:db8:800::/37');
        Assert::true($sit->obsahuje(new IPv6Rozsah('2001:db8:fff::/48')));
        Assert::false($sit->obsahuje(new IPv6Rozsah('2001:db8:1000::/48')));
        Assert::false($sit->obsahuje($demo));
        Assert::true($sit->obsahuje($sit));
    }

    public function testNeplatnyZapis(): void {
        foreach (['10.0.0.0/24', '2001:db8:910::', '2001:db8:910::/x', '2001:db8:910::/056',
            "2001:db8::\0x/32", '2001:db8::%en0/32', '2001:db8::/129', '2001:db8::/+32', '2001:db8::/32/32'] as $zapis) {
            Assert::exception(fn () => new IPv6Rozsah($zapis), \DomainException::class, '%a%adresa/délka%a%');
        }
    }

    public function testDotazSHostitelskouCasti(): void {
        Assert::same('2001:db8:910:1ab::1/128', (string) IPv6Rozsah::zDotazu(" 2001:db8:910:1ab::1/64\t"));
        Assert::same('2001:db8:910::/48', (string) IPv6Rozsah::zDotazu('2001:db8:910::/48'));
        foreach (['12:30', 'aa:bb:cc:dd:ee:ff', 'a:b@c.cz', '2001:db8::1/129', '2001:db8::1/064', '2001:db8::1/x'] as $dotaz) {
            Assert::null(IPv6Rozsah::zDotazu($dotaz));
        }
    }

    public function testVyvojoveRozsahy(): void {
        $loader = new \Nette\DI\Config\Loader();
        foreach (['local.DIST', 'flox'] as $nazev) {
            $parametry = [];
            foreach (['config', "config.$nazev"] as $soubor) {
                foreach ($loader->load(__DIR__ . "/../app/config/$soubor.neon", false) as $cast) {
                    $parametry = \Nette\Schema\Helpers::merge($cast['parameters'] ?? [], $parametry);
                }
            }
            Assert::same(['2001:db8::/32'], $parametry['ipv6PovoleneRozsahy'], $nazev);
        }
    }

    public function testDelkyVlastniku(): void {
        Assert::same([40, 44], \App\Model\IPv6Vlastnik::Oblast->delky());
        Assert::same([48], \App\Model\IPv6Vlastnik::Ap->delky());
        Assert::same([56], \App\Model\IPv6Vlastnik::Clen->delky());
    }

    public function testBloky44(): void {
        $dilky = (new IPv6Rozsah('2001:db8:c00::/40'))->dilky();
        Assert::count(16, array_unique($dilky));
        Assert::same('2001:db8:cf0::/44', $dilky[15]);
        $bloky = (new IPv6Rozsah($dilky[15]))->bloky();
        Assert::count(16, array_unique($bloky));
        Assert::same('2001:db8:cf0::/48', $bloky[0]);
        Assert::same('2001:db8:cff::/48', $bloky[15]);
    }

    public function testBloky(): void {
        $subnet = new IPv6Rozsah('2001:db8:910::/48');
        Assert::same('2001:db8:900::/40', (string) $subnet->nadrazeny(40));
        $bloky = $subnet->bloky();
        Assert::count(256, array_unique($bloky));
        Assert::same('2001:db8:910::/56', $bloky[0]);
        Assert::same('2001:db8:910:ff00::/56', $bloky[255]);
    }
}

(new IPv6RozsahTest())->run();
