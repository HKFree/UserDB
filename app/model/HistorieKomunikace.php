<?php

declare(strict_types=1);

namespace App\Model;

use App\Services\MexSmsSender;
use Nette\Database\DriverException;
use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;
use Nette\Mail\Message;
use Nette\Utils\Strings;
use Tracy\Debugger;

class HistorieKomunikace
{
    public const NA_STRANKU = 10;
    public const KANALY = [
        'telefon' => 'Hovor',
        'email' => 'E-mail',
        'sms' => 'SMS',
        'chat' => 'Chat',
        'osobne' => 'Osobně',
        'jine' => 'Jiné',
    ];

    public function __construct(private readonly Explorer $database) {
    }

    /** @return Selection<ActiveRow> */
    public function proUcastnika(int $uid): Selection {
        return $this->database->table('Komunikace')
            ->where('Uzivatel_id', $uid)
            ->order('cas DESC, id DESC');
    }

    public function zapisKontakt(
        int $uid,
        int $autor,
        \DateTimeImmutable $cas,
        string $kanal,
        string $predmet,
        string $text,
    ): int {
        $this->database->query('INSERT INTO Komunikace ?values', [
            'Uzivatel_id' => $uid,
            'zapsal_id' => $autor,
            'zapsano' => new \DateTimeImmutable(),
            'cas' => $cas,
            'kanal' => $kanal,
            'predmet' => $predmet === '' ? null : $predmet,
            'text' => $text,
        ]);
        return (int) $this->database->getInsertId();
    }

    public function strankaKontaktu(int $uid, \DateTimeImmutable $cas, int $id): int {
        $novejsi = $this->proUcastnika($uid)
            ->where('cas > ? OR (cas = ? AND id > ?)', $cas, $cas, $id)
            ->count('*');
        return intdiv($novejsi, self::NA_STRANKU) + 1;
    }

    /** @param array<int, string> $prijemci Adresy skutečně použité pro každé UID, bez kopií pro správce. */
    public function zapisEmail(Message $zprava, array $prijemci, ?string $potvrzovaciOdkaz = null): void {
        $text = $zprava->getBody();
        if ($potvrzovaciOdkaz !== null) {
            // Nette Mail vypíše odkaz v textu jako popisek i jako cíl.
            $text = str_replace([
                $potvrzovaciOdkaz . ' <' . $potvrzovaciOdkaz . '>',
                $potvrzovaciOdkaz,
            ], '[Potvrzovací odkaz skryt]', $text);
        }
        // Tlačítka v mailingu obsahují jednorázový přihlašovací kód přímo v cestě.
        $text = Strings::replace($text, '~https?://[^\s<>]+/pub/user-email-feedback/[^\s<>]+~i', '[Odkaz skryt]');
        $this->zapis($prijemci, 'email', (string) array_key_first($zprava->getFrom() ?? []), $text, $zprava->getSubject());
    }

    /** @param array<int, string> $cisla Telefonní čísla podle UID */
    public function zapisSms(array $cisla, string $text): void {
        $this->zapis($cisla, 'sms', MexSmsSender::ODESILATEL, $text, null);
    }

    /** @param array<int, string> $prijemci */
    private function zapis(array $prijemci, string $kanal, string $odesilatel, string $text, ?string $predmet): void {
        // Stejný pražský čas jako u ručních kontaktů i při jiném pásmu databázového serveru.
        $cas = new \DateTimeImmutable();
        $radky = [];
        foreach ($prijemci as $uid => $prijemce) {
            $radky[] = [
                'Uzivatel_id' => $uid,
                'kanal' => $kanal,
                'cas' => $cas,
                'smer' => 'odchozi',
                'odesilatel' => $odesilatel,
                'prijemce' => $prijemce,
                'predmet' => $predmet,
                'text' => $text,
            ];
        }
        try {
            $this->database->query('INSERT INTO Komunikace ?values', $radky);
        } catch (DriverException $e) {
            // Zpráva už odešla. Opakování by ji doručilo znovu. SQL obsahuje osobní údaje.
            $chyba = sprintf(
                'Po odeslání se nepodařilo uložit historii komunikace (%s, počet zpráv %d, SQLSTATE %s).',
                $kanal,
                count($radky),
                $e->getCode(),
            );
            try {
                Debugger::log($chyba, Debugger::ERROR);
            } catch (\Throwable) {
                error_log($chyba);
            }
        }
    }
}
