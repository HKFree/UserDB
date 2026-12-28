<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Database\Table\ActiveRow;

final class IPv6Prefix extends Table
{
    protected $tableName = 'IPv6Prefix';

    /** @return array<int, ActiveRow> */
    public function vlastni(IPv6Vlastnik $vlastnik, int $id): array {
        return $this->findBy([$vlastnik->sloupec() => $id])->order('INET6_ATON(SUBSTRING_INDEX(prefix, ?, 1))', '/')->fetchAll();
    }

    /** @param list<string> $prefixy
     * @return array<string, ActiveRow>
     */
    public function podlePrefixu(array $prefixy): array {
        return $this->findBy(['prefix' => $prefixy])->fetchPairs('prefix');
    }

    /** Dávková kontrola držitelů podle Uzivatel::maIpAdresuVSubnetuCizihoAp().
     * @param list<int> $clenove
     * @param list<int> $oblasti
     * @return array<int, int>
     */
    public function drziteleVCizichSubnetech(array $clenove, array $oblasti): array {
        if ($clenove === [] || $oblasti === []) {
            return [];
        }
        $subnety = $this->connection->query('SELECT S.Ap_id, S.subnet FROM Subnet S
            JOIN Ap A ON A.id = S.Ap_id WHERE A.Oblast_id IN (?)', $oblasti);
        $podminky = [];
        $parametry = [];
        foreach ($subnety as $subnet) {
            // Stejně jako u jednotlivého člena převádí masku PHP a vlastní AP se nepočítá.
            [$sit, $maska] = explode('/', $subnet->subnet);
            $podminky[] = '(U.Ap_id != ? AND (INET_ATON(I.ip_adresa) & POWER(2, 32) - POWER(2, 32 - ?)) = INET_ATON(?))';
            array_push($parametry, $subnet->Ap_id, (int) $maska, $sit);
        }
        if ($podminky === []) {
            return [];
        }
        return $this->connection->query(
            'SELECT DISTINCT U.id FROM Uzivatel U
            JOIN IPAdresa I ON I.Uzivatel_id = U.id WHERE U.id IN (?) AND (?)',
            $clenove,
            new \Nette\Database\SqlLiteral(implode(' OR ', $podminky), $parametry),
        )->fetchPairs('id', 'id');
    }

    /** Rodič nesmí mezi ověřením a zápisem přídělu zmizet. */
    public function rodic(string $prefix): ?\Nette\Database\Row {
        return $this->connection->fetch('SELECT Ap_id, Oblast_id FROM IPv6Prefix WHERE prefix = ? LOCK IN SHARE MODE', $prefix);
    }

    /** @return array<int, ActiveRow> */
    public function zamkni(IPv6Vlastnik $typ, int $id): array {
        // Volající musí zamknout vlastníka před prvním běžným čtením v transakci,
        // jinak by vlastni() četlo starý snímek jeho řádků.
        // Zámek vlastníka místo prázdné mezery v indexu přídělů více vlastníků.
        $this->connection->fetchField('SELECT id FROM ?name WHERE id = ? FOR UPDATE', $typ->value, $id);
        $radky = $this->vlastni($typ, $id);
        if ($typ !== IPv6Vlastnik::Clen && $radky !== []) {
            $this->connection->fetchAll('SELECT id FROM IPv6Prefix WHERE id IN (?) ORDER BY id FOR UPDATE', array_keys($radky));
        }
        return $radky;
    }

    /** Běžný SELECT by neviděl příděl dokončený po otevření snímku transakce.
     * @param list<string> $bloky
     * @return list<\Nette\Database\Row>
     */
    public function obsazenePriOdebrani(array $bloky): array {
        return array_values($this->connection->fetchAll('SELECT (SELECT jmeno FROM Ap WHERE id = p.Ap_id) AS ap
            FROM IPv6Prefix p WHERE p.prefix IN (?) LOCK IN SHARE MODE', $bloky));
    }

    /** Aktuální držitel i při starším snímku transakce. */
    public function kolizePriZapisu(string $prefix): ?\Nette\Database\Row {
        return $this->connection->fetch('SELECT p.*, a.jmeno AS ap, o.jmeno AS oblast FROM IPv6Prefix p
            LEFT JOIN Ap a ON a.id = p.Ap_id LEFT JOIN Oblast o ON o.id = p.Oblast_id
            WHERE p.prefix = ? LOCK IN SHARE MODE', $prefix);
    }

    public function zamkniAp(int $id): ?int {
        return $this->connection->fetchField('SELECT Oblast_id FROM Ap WHERE id = ? FOR UPDATE', $id);
    }

    /** @template T
     * @param callable(): T $operace
     * @return T
     */
    public function atomicky(callable $operace): mixed {
        if ($this->connection->getConnection()->getPdo()->inTransaction() === false) {
            return $this->connection->transaction($operace);
        }
        $this->connection->query('SAVEPOINT userdb_ipv6');
        try {
            $vysledek = $operace();
        } catch (\Throwable $chyba) {
            $this->connection->query('ROLLBACK TO SAVEPOINT userdb_ipv6');
            throw $chyba;
        } finally {
            $this->connection->query('RELEASE SAVEPOINT userdb_ipv6');
        }
        return $vysledek;
    }

    /** @param array{prefix: string, popis: string} $data */
    public function pridej(IPv6Vlastnik $vlastnik, int $id, array $data): int {
        return $this->insertRow([$vlastnik->sloupec() => $id] + $data)->id;
    }
}
