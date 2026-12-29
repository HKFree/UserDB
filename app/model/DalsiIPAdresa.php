<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Database\Context;
use Nette\Database\Table\ActiveRow;
use Nette\Security\User;
use Nette\Utils\DateTime;

/**
 * Evidence dalších IP adres: adresy serverů a služeb, které nepatří účastníkovi ani AP, a jejich účel.
 *
 * @phpstan-import-type LogEntry from Log
 */
class DalsiIPAdresa extends Table
{
    public const MAX_DELKA_UCELU = 255;

    /** @var string */
    protected $tableName = 'DalsiIPAdresa';

    public function __construct(Context $db, User $user, private readonly Log $log) {
        parent::__construct($db, $user);
    }

    /** Evidenci smí měnit SO a ZSO kterékoli oblasti, TECH a VV. Ptají se tu šablony i obsluhy úprav. */
    public function smiUpravovat(User $uzivatel): bool {
        foreach ($uzivatel->getRoles() as $role) {
            if (in_array($role, ['TECH', 'VV'], true) || str_starts_with($role, 'SO-') || str_starts_with($role, 'ZSO-')) {
                return true;
            }
        }
        return false;
    }

    /** Záznam se zadanou adresou. Text, který není IPv4 adresa, v evidenci být nemůže a do dotazu nejde. */
    public function najdiPodleAdresy(string $adresa): ?ActiveRow {
        if (filter_var($adresa, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return null;
        }
        return $this->findOneBy(['ip_adresa' => $adresa]);
    }

    /**
     * Záznamy, jejichž adresa začíná zadaným prefixem (např. "192.0.2."), podle adresy.
     * @return array<string, ActiveRow>
     */
    public function najdiZacinajici(string $prefix): array {
        return $this->findAll()->where('ip_adresa LIKE ?', $prefix . '%')->fetchPairs('ip_adresa');
    }

    /** Otisk adresy a účelu záznamu. Potvrzení smazání jím říká, který stav záznamu uživatel viděl. */
    public function otisk(ActiveRow $zaznam): string {
        return hash('sha256', $zaznam->ip_adresa . "\n" . $zaznam->ucel);
    }

    public function zapis(string $adresa, string $ucel): ActiveRow {
        $data = ['ip_adresa' => $adresa, 'ucel' => $ucel];
        $zaznam = $this->insertRow($data + $this->podpisZmeny());
        $log = [];
        $this->log->logujInsert($data, $this->tableName, $log);
        $this->log->loguj($this->tableName, $zaznam->id, $log);
        return $zaznam;
    }

    /** Záznam beze změny zůstane, jak byl: nemění se autor ani čas poslední změny a do logu se nic nezapíše. */
    public function zmen(ActiveRow $zaznam, string $adresa, string $ucel): void {
        $data = ['ip_adresa' => $adresa, 'ucel' => $ucel];
        $log = [];
        $this->log->logujUpdate($zaznam->toArray(), $data, $this->tableName, $log);
        if ($log === []) {
            return;
        }
        $zaznam->update($data + $this->podpisZmeny());
        $this->log->loguj($this->tableName, $zaznam->id, $log);
    }

    public function smaz(ActiveRow $zaznam): void {
        $id = $zaznam->id;
        $log = [];
        $this->log->logujDelete(['ip_adresa' => $zaznam->ip_adresa, 'ucel' => $zaznam->ucel], $this->tableName, $log);
        $zaznam->delete();
        $this->log->loguj($this->tableName, $id, $log);
    }

    /** @return array{zmenil_Uzivatel_id: int|string|null, zmeneno: DateTime} */
    private function podpisZmeny(): array {
        return ['zmenil_Uzivatel_id' => $this->userService->getId(), 'zmeneno' => new DateTime()];
    }
}
