<?php

declare(strict_types=1);

namespace Test;

use App\Model\IPv6Prefix;
use App\Model\IPv6Vlastnik as Vlastnik;
use App\Services\IPv6Obsazeno;
use App\Services\IPv6Sluzba;
use Nette\Database\Explorer;
use Tester\Assert;
use Tester\TestCase;

require_once __DIR__ . '/bootstrap.php';

/** Dvě spojení nad izolovanou testovací databází, obdobně jako IpTransferTransactionDatabaseTest. */
final class IPv6SoubehDatabaseTest extends TestCase
{
    private Explorer $db;
    private Explorer $druhe;
    private int $oblast;
    private int $ap;
    private int $clen;
    private int $druhyClen;

    protected function setUp(): void {
        $this->db = TestEnvironment::database();
        $this->druhe = TestEnvironment::container()->getByType(Explorer::class);
        $this->druhe->query('SET SESSION innodb_lock_wait_timeout = 1');
        TestEnvironment::invalidateSchema();
        $this->db->transaction(function (): void {
            $data = new Fixtures($this->db);
            $this->oblast = $data->area()->id;
            $this->ap = $data->ap($this->oblast)->id;
            $this->clen = $data->member($this->ap)->id;
            $this->druhyClen = $data->member($this->ap)->id;
            $data->insert('IPv6Prefix', ['Oblast_id' => $this->oblast, 'prefix' => '2001:db8:900::/40']);
            $data->insert('IPv6Prefix', ['Ap_id' => $this->ap, 'prefix' => '2001:db8:910::/48']);
        });
        $this->db->beginTransaction();
    }

    protected function tearDown(): void {
        $this->db->rollBack();
        $this->druhe->getConnection()->disconnect();
        $this->db->transaction(function (): void {
            $ids = [$this->clen, $this->druhyClen];
            $this->db->table('IPv6Prefix')->where('Uzivatel_id', $ids)->delete();
            $this->db->table('IPv6Prefix')->where('Ap_id', $this->ap)->delete();
            $this->db->table('IPv6Prefix')->where('Oblast_id', $this->oblast)->delete();
            $this->db->table('Uzivatel')->where('id', $ids)->delete();
            $this->db->table('Ap')->where('id', $this->ap)->delete();
            $this->db->table('Oblast')->where('id', $this->oblast)->delete();
        });
        $this->db->query('UPDATE migrations SET ready = 1');
    }

    public function testPridelPoNacteniSubnetu(): void {
        $container = TestEnvironment::container($this->db);
        $model = $container->getByType(IPv6Prefix::class);
        $sluzba = $container->getByType(IPv6Sluzba::class);
        $otisk = $sluzba->otisk($model->vlastni(Vlastnik::Ap, $this->ap));
        $this->druhe->table('IPv6Prefix')->insert(['Uzivatel_id' => $this->clen, 'prefix' => '2001:db8:910:100::/56']);
        Assert::exception(fn () => $sluzba->uloz(Vlastnik::Ap, $this->ap, [], $otisk, $this->oblast), IPv6Obsazeno::class);
    }

    public function testPrvniPridelJinehoClenaNeceka(): void {
        $model = TestEnvironment::container($this->db)->getByType(IPv6Prefix::class);
        Assert::same([], $model->zamkni(Vlastnik::Clen, $this->clen));
        $this->druhe->table('IPv6Prefix')->insert(['Uzivatel_id' => $this->druhyClen, 'prefix' => '2001:db8:910:200::/56']);
        Assert::same(1, $this->druhe->table('IPv6Prefix')->where('Uzivatel_id', $this->druhyClen)->count('*'));
    }
}

(new IPv6SoubehDatabaseTest())->run();
