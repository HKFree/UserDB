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

    public function testZamekOblasti(): void {
        $model = TestEnvironment::container($this->druhe)->getByType(IPv6Prefix::class);
        $zamek = 'userdb-ipv6-oblasti-' . $this->db->fetchField('SELECT DATABASE()');
        $pdo = $this->druhe->getConnection()->getPdo();
        $spojeni = $this->druhe->getConnection();
        $puvodni = $spojeni->onQuery;
        $poradi = [];
        $spojeni->onQuery[] = static function (\Nette\Database\Connection $db, \Nette\Database\ResultSet|\Throwable $vysledek) use (&$poradi, $pdo): void {
            if ($vysledek instanceof \Nette\Database\ResultSet && preg_match('~(GET_LOCK|RELEASE_LOCK)\(~', $vysledek->getQueryString(), $shoda) === 1) {
                $poradi[] = [$shoda[1], $pdo->inTransaction()];
            }
        };
        try {
            $operace = function () use ($pdo, $zamek): void {
                Assert::true($pdo->inTransaction());
                Assert::same(0, $this->db->fetchField('SELECT GET_LOCK(?, 0)', $zamek));
            };
            $model->atomickyProOblast($operace, 0);
            Assert::same(1, $this->db->fetchField('SELECT IS_FREE_LOCK(?)', $zamek));
            Assert::exception(fn () => $model->atomickyProOblast(static function (): never {
                throw new \DomainException('Chyba zápisu');
            }, 0), \DomainException::class, 'Chyba zápisu');
            Assert::same(1, $this->db->fetchField('SELECT IS_FREE_LOCK(?)', $zamek));
            Assert::same([['GET_LOCK', false], ['RELEASE_LOCK', false], ['GET_LOCK', false], ['RELEASE_LOCK', false]], $poradi);
        } finally {
            $spojeni->onQuery = $puvodni;
        }
    }

    public function testPridelPoNacteniSubnetu(): void {
        $container = TestEnvironment::container($this->db);
        $model = $container->getByType(IPv6Prefix::class);
        $sluzba = $container->getByType(IPv6Sluzba::class);
        $otisk = $sluzba->otisk($model->vlastni(Vlastnik::Ap, $this->ap));
        $this->druhe->table('IPv6Prefix')->insert(['Uzivatel_id' => $this->clen, 'prefix' => '2001:db8:910:100::/56']);
        Assert::exception(fn () => $sluzba->uloz(Vlastnik::Ap, $this->ap, [], $otisk, $this->oblast), IPv6Obsazeno::class);
    }

    public function testHledaniRodiceNezamykaMezeru(): void {
        $model = TestEnvironment::container($this->db)->getByType(IPv6Prefix::class);
        // Kandidát /44 neexistuje a leží za posledním záznamem. Jeho zamykací čtení by zamklo
        // mezeru v indexu a souběžné uložení jiného AP do ní by čekalo nebo skončilo deadlockem.
        $rodic = $model->rodic(['2001:db8:900::/40', '2001:db8:f80::/44']);
        Assert::same($this->oblast, $rodic?->Oblast_id);
        $this->druhe->table('IPv6Prefix')->insert(['Ap_id' => $this->ap, 'prefix' => '2001:db8:f85::/48']);
        Assert::same(2, $this->druhe->table('IPv6Prefix')->where('Ap_id', $this->ap)->count('*'));
        // Nalezený rodič zůstává zamčený do konce transakce.
        Assert::exception(
            fn () => $this->druhe->table('IPv6Prefix')->where('prefix', '2001:db8:900::/40')->delete(),
            \Nette\Database\DriverException::class,
        );
        Assert::null($model->rodic(['2001:db8:800::/40', '2001:db8:810::/44']));
    }

    public function testRodicPoZmeneZaSnimkem(): void {
        $model = TestEnvironment::container($this->db)->getByType(IPv6Prefix::class);
        // První běžné čtení otevře snímek transakce, ve kterém oblast drží /40.
        Assert::same(2, $this->db->fetchField('SELECT COUNT(*) FROM IPv6Prefix WHERE prefix LIKE ?', '2001:db8:9%'));
        $this->druhe->table('IPv6Prefix')->where('prefix', '2001:db8:900::/40')->delete();
        $this->druhe->table('IPv6Prefix')->insert(['Oblast_id' => $this->oblast, 'prefix' => '2001:db8:910::/44']);
        $rodic = $model->rodic(['2001:db8:900::/40', '2001:db8:910::/44']);
        Assert::same($this->oblast, $rodic?->Oblast_id);
    }

    public function testCekaniNaZamekJeChybaFormulare(): void {
        $this->db->fetchField('SELECT id FROM Uzivatel WHERE id = ? FOR UPDATE', $this->clen);
        $sluzba = TestEnvironment::container($this->druhe)->getByType(IPv6Sluzba::class);
        Assert::exception(
            fn () => $sluzba->uloz(Vlastnik::Clen, $this->clen, [], ''),
            \DomainException::class,
            'Příděly IPv6 právě ukládá někdo jiný. Odešlete formulář znovu.',
        );
    }

    public function testPrvniPridelJinehoClenaNeceka(): void {
        $model = TestEnvironment::container($this->db)->getByType(IPv6Prefix::class);
        Assert::same([], $model->zamkni(Vlastnik::Clen, $this->clen));
        $this->druhe->table('IPv6Prefix')->insert(['Uzivatel_id' => $this->druhyClen, 'prefix' => '2001:db8:910:200::/56']);
        Assert::same(1, $this->druhe->table('IPv6Prefix')->where('Uzivatel_id', $this->druhyClen)->count('*'));
    }
}

(new IPv6SoubehDatabaseTest())->run();
