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

    public function __construct(MexSmsSender $m, Uzivatel $u) {
        $this->smsSender = $m;
        $this->uzivatel = $u;
    }

    /** @param array<array-key, int|string> $uzivateleID */
    public function posliSMS(array $uzivateleID, string $zprava): int {
        $cisla = [];
        foreach ($uzivateleID as $uid) {
            $u = $this->uzivatel->getUzivatel($uid);
            if ($u === null) {
                throw new SmsSenderException('Účastník pro odeslání SMS nebyl nalezen.');
            }
            $cisla[] = $u->telefon;
        }
        return $this->posliSmsNaCisla($cisla, $zprava);
    }

    /** @param list<string> $telefony */
    public function posliSmsNaCisla(array $telefony, string $zprava): int {
        $cisla = [];
        foreach ($telefony as $telefon) {
            if ($this->jePlatneCisloProSms($telefon)) {
                $cisla[] = $telefon;
            }
        }

        if ($cisla === []) {
            throw new SmsSenderException('Žádný z vybraných účastníků nemá platné české telefonní číslo.');
        }

        $this->smsSender->sendSMS($cisla, $zprava);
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
