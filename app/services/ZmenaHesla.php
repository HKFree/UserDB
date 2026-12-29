<?php

declare(strict_types=1);

namespace App\Services;

use App\Model\AplikaceToken;
use App\Model\Log;
use App\Model\Uzivatel;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class ZmenaHesla
{
    public function __construct(
        private Explorer $database,
        private Uzivatel $uzivatel,
        private AplikaceToken $tokeny,
        private Log $log,
    ) {
    }

    /** Vrací údaje pro oznámení, při nesprávném současném hesle null. */
    public function zmen(int $uid, #[\SensitiveParameter] string $soucasne, #[\SensitiveParameter] string $nove): ?Row {
        $ulozit = function () use ($uid, $soucasne, $nove): ?Row {
            // Souběžná změna musí ověřit heslo až po dokončení předchozí.
            $ucet = $this->database->fetch('SELECT id, jmeno, prijmeni, email, heslo_strong_hash FROM Uzivatel WHERE id = ? FOR UPDATE', $uid);
            if ($ucet === null || $ucet->heslo_strong_hash === null
                || hash_equals($ucet->heslo_strong_hash, $this->uzivatel->generateStrongHash($soucasne)) === false) {
                return null;
            }

            $this->database->table('Uzivatel')->where('id', $uid)->update([
                'heslo' => $nove,
                'heslo_hash' => $this->uzivatel->generateWeakHash($nove),
                'heslo_strong_hash' => $this->uzivatel->generateStrongHash($nove),
            ]);
            $this->tokeny->deleteTokensForUID($uid);
            $this->log->loguj('Uzivatel', $uid, [[
                'sloupec' => 'Uzivatel.zmena_hesla', 'akce' => 'U',
                'puvodni_hodnota' => null, 'nova_hodnota' => null,
            ]], $uid);
            unset($ucet->heslo_strong_hash);
            return $ucet;
        };

        // U již otevřené transakce rozhoduje o commitu a rollbacku volající.
        return $this->database->getConnection()->getPdo()->inTransaction()
            ? $ulozit()
            : $this->database->transaction($ulozit);
    }
}
