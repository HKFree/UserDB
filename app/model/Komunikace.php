<?php

namespace App\Model;

use Nette;
use App\Services\MexSmsSender;
use App\Services\SmsSenderException;
use App\Model\Uzivatel;

/**
 * @author bkralik
 */
class Komunikace
{
    public MexSmsSender $smsSender;
    public Uzivatel $uzivatel;

    public function __construct(MexSmsSender $m, Uzivatel $u, private readonly HistorieKomunikace $historie) {
        $this->smsSender = $m;
        $this->uzivatel = $u;
    }

    /** @param array<array-key, int|string> $uzivateleID */
    public function posliSMS(array $uzivateleID, string $zprava, bool $interni = false): int {
        $cisla = [];
        foreach ($uzivateleID as $uid) {
            $u = $this->uzivatel->getUzivatel($uid);
            if ($u === null) {
                throw new SmsSenderException('Účastník pro odeslání SMS nebyl nalezen.');
            }
            $cisla[(int) $u->id] = $u->telefon ?? '';
        }
        return $this->posliSmsNaCislaPodleUid($cisla, $zprava, $interni);
    }

    /** @param array<int, string> $telefony Čísla podle ID účastníka. */
    public function posliSmsNaCislaPodleUid(array $telefony, string $zprava, bool $interni = false): int {
        $cisla = [];
        foreach ($telefony as $uid => $telefon) {
            if ($this->jePlatneCisloProSms($telefon)) {
                $cisla[$uid] = $telefon;
            }
        }

        if ($cisla === []) {
            throw new SmsSenderException('Žádný z vybraných účastníků nemá platné české telefonní číslo.');
        }

        $this->smsSender->sendSMS(array_values($cisla), $zprava);
        if ($interni === false) {
            $this->historie->zapisSms($cisla, $zprava);
        }
        return count($cisla);
    }

    public function jePlatneCisloProSms(string $telefon): bool {
        return $this->smsSender->checkCzechNumber($telefon);
    }

    /** @param int|string $uid */
    public function maValidniCislo($uid): bool {
        $u = $this->uzivatel->getUzivatel($uid);
        return $u !== null && $this->jePlatneCisloProSms($u->telefon);
    }
}
