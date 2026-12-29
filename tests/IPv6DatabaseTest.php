<?php

declare(strict_types=1);

namespace Test;

use App\Model\IPv6Prefix;
use App\Model\IPv6Vlastnik as Vlastnik;
use App\Services\IPv6Sluzba;
use Nette\Database\DriverException;
use Nette\Database\UniqueConstraintViolationException;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

/** @testCase */
final class IPv6DatabaseTest extends DatabaseTestCase
{
    public function testRazeniTabulky(): void {
        Assert::same('utf8mb4_czech_ci', $this->database->fetchField(
            "SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'IPv6Prefix'",
        ));
    }

    public function testOmezeniTabulky(): void {
        $oblast = $this->fixtures->area();
        $ap = $this->fixtures->ap($oblast->id);
        $model = $this->container->getByType(IPv6Prefix::class);
        $data = ['prefix' => '2001:db8:900::/40', 'popis' => 'Test'];
        Assert::exception(fn () => $this->database->table('IPv6Prefix')->insert($data), DriverException::class);
        Assert::exception(fn () => $this->database->table('IPv6Prefix')->insert($data + ['Oblast_id' => $oblast->id, 'Ap_id' => $ap->id]), DriverException::class);
        $model->insertRow($data + ['Oblast_id' => $oblast->id]);
        Assert::exception(fn () => $model->insertRow($data + ['Oblast_id' => $oblast->id]), UniqueConstraintViolationException::class);
    }

    public function testRozsahyPlanu(): void {
        $model = $this->container->getByType(IPv6Prefix::class);
        $log = $this->container->getByType(\App\Model\Log::class);
        $sluzba = new IPv6Sluzba(['2001:db8:1000::/40', '2001:db8:900::/40', '2001:db8:800::/39', '2001:db8::/44'], $model, $log);
        $this->fixtures->insert('IPv6Prefix', ['prefix' => '2001:db8:810::/44', 'Oblast_id' => $this->fixtures->area()->id]);
        $plan = $sluzba->plan();
        Assert::same(3, $plan['celkem']);
        Assert::same(2, $plan['volne']);
        Assert::same('2001:db8:900::/40', $plan['volny']);
        Assert::exception(fn () => $sluzba->blok('2001:db8::/40'), \DomainException::class);
        $prazdny = (new IPv6Sluzba([], $model, $log))->plan();
        Assert::same(0, $prazdny['cele']);
        Assert::same(0, $prazdny['delene']);
        Assert::same(0, $prazdny['dilku']);
        Assert::same(0, $prazdny['volne']);
        Assert::null($prazdny['volny']);
    }

    public function testPravidla(): void {
        $oblast = $this->fixtures->area();
        $ap = $this->fixtures->ap($oblast->id);
        $clen = $this->fixtures->member($ap->id);
        $sluzba = $this->container->getByType(IPv6Sluzba::class);
        $radek = ['prefix' => '2001:db8:910::/48', 'id' => 0, 'popis' => ''];
        $over = fn () => $sluzba->over(Vlastnik::Ap, $ap->id, [$radek], $oblast->id);
        Assert::exception($over, \DomainException::class, '%a%nejdřív%a%');
        Assert::exception(fn () => $sluzba->over(Vlastnik::Oblast, $oblast->id, [$radek]), \DomainException::class, '%a%/40%a%');
        Assert::exception(fn () => $sluzba->over(Vlastnik::Oblast, $oblast->id, [['prefix' => '2a01:168:900::/40'] + $radek]), \DomainException::class, '%a%2001:db8::/32%a%');
        $this->fixtures->insert('IPv6Prefix', ['Oblast_id' => $oblast->id, 'prefix' => '2001:db8:900::/40']);
        $over();
        Assert::exception(fn () => $sluzba->over(Vlastnik::Ap, $ap->id, [$radek, $radek], $oblast->id), \DomainException::class, '%a%dvakrát%a%');
        $subnet = $this->fixtures->insert('IPv6Prefix', ['Ap_id' => $ap->id, 'prefix' => $radek['prefix']]);
        Assert::exception($over, \DomainException::class, 'Prefix 2001:db8:910::/48 už u tohoto vlastníka je na jiném řádku. Upravte původní řádek.');
        $this->fixtures->insert('IPv6Prefix', ['Uzivatel_id' => $clen->id, 'prefix' => '2001:db8:910:100::/56']);
        Assert::exception(fn () => $sluzba->over(Vlastnik::Ap, $ap->id, [], $oblast->id), \DomainException::class, '%a%1%a%');
        Assert::same('2001:db8:910:300::/56', $sluzba->navrh(Vlastnik::Clen, $ap->id, ['2001:0DB8:0910:0200::/56']));
        Assert::same(1, count($sluzba->obsazene($subnet->prefix)));
    }
}

(new IPv6DatabaseTest())->run();
