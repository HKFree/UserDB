<?php

declare(strict_types=1);

namespace Test;

use Nette\Application\BadRequestException;
use Nette\Database\Table\ActiveRow;
use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/**
 * Evidence dalších IP adres (#387): the page, who may change it, what a record must contain,
 * the confirmed delete and the audit log.
 */
final class OtherIpRegistryPresenterTest extends DatabaseTestCase
{
    private const TABLE = 'DalsiIPAdresa';
    private const EDITORS = ['so', 'zso', 'tech', 'vv'];
    private const VIEWERS = ['kontrola', 'support'];

    private ActiveRow $ap;
    /** @var array<string, ActiveRow> */
    private array $actors = [];

    protected function setUp(): void {
        parent::setUp();
        $area = $this->fixtures->area();
        $this->ap = $this->fixtures->ap($area->id);
        $roles = ['so' => 'SO', 'zso' => 'ZSO', 'tech' => 'TECH', 'vv' => 'VV', 'kontrola' => 'KONTROLA', 'support' => 'EXTSUPPORT'];
        foreach ($roles as $key => $role) {
            $this->actors[$key] = $this->fixtures->member($this->ap->id);
            $this->fixtures->role($this->actors[$key]->id, $role, in_array($role, ['SO', 'ZSO'], true) ? $area->id : null);
        }
    }

    public function testRecordsAreListedInNumericOrderWithAuthorAndTime(): void {
        $this->record('192.0.2.10', 'Monitoring sítě');
        $this->record('192.0.2.9', 'Zálohovací server');

        $page = $this->page('kontrola');

        Assert::same(200, $page->status);
        Assert::same(['192.0.2.9', '192.0.2.10'], $this->cellTexts($page, 'ip_adresa'));
        Assert::same(['Zálohovací server', 'Monitoring sítě'], $this->cellTexts($page, 'ucel'));
        Assert::contains($this->actors['so']->nick, $page->html);
        Assert::contains('1. 12. 2026 10:30', $page->html);
        Assert::notContains('Zatím tu není žádná IP adresa.', $page->html);
    }

    public function testTableFiltersByAddressAndPurposeAndSortsBothWays(): void {
        $this->record('192.0.2.10', 'Monitoring sítě');
        $this->record('192.0.2.9', 'Zálohovací server');
        $this->record('198.51.100.9', 'Časový server');
        $grid = fn (array $parameters): array => $this->cellTexts($this->presenters->ui($this->actors['kontrola']->id, 'DalsiIp', $parameters), 'ip_adresa');

        Assert::same(['192.0.2.9', '192.0.2.10'], $grid(['grid-filter' => ['ip_adresa' => '192.0.2.']]));
        // The purpose is found regardless of diacritics and letter case.
        Assert::same(['192.0.2.9'], $grid(['grid-filter' => ['ucel' => 'ZALOHOVACI']]));
        Assert::same(['198.51.100.9', '192.0.2.10', '192.0.2.9'], $grid(['grid-sort' => ['ip_adresa' => 'desc']]));
        Assert::same(['198.51.100.9', '192.0.2.10', '192.0.2.9'], $grid(['grid-sort' => ['ucel' => 'asc']]));
    }

    public function testRecordWhoseAuthorNoLongerExistsSaysSo(): void {
        $this->fixtures->insert(self::TABLE, ['ip_adresa' => '192.0.2.30', 'ucel' => 'Server po bývalém správci', 'zmenil_Uzivatel_id' => null, 'zmeneno' => '2026-12-01 10:30:00']);

        Assert::same(['neznámý'], $this->cellTexts($this->page('kontrola'), 'zmenil'));
    }

    public function testEmptyRegistrySaysSo(): void {
        $page = $this->page('kontrola');

        Assert::same(200, $page->status);
        Assert::contains('Zatím tu není žádná IP adresa.', $page->html);
    }

    public function testToolsMenuOffersTheRegistryToEveryone(): void {
        foreach (['kontrola', 'so'] as $actor) {
            $home = $this->presenters->ui($this->actors[$actor]->id, 'Homepage');
            Assert::contains('<a href="/userdb/dalsi-ip/">Evidence dalších IP adres</a>', $home->html);
        }
    }

    /** @return array<string, array{string}> */
    public function editors(): array {
        return array_combine(self::EDITORS, array_map(static fn (string $actor): array => [$actor], self::EDITORS));
    }

    /** @return array<string, array{string}> */
    public function viewers(): array {
        return array_combine(self::VIEWERS, array_map(static fn (string $actor): array => [$actor], self::VIEWERS));
    }

    /** @dataProvider editors */
    public function testEditorSeesAddEditAndDelete(string $actor): void {
        $record = $this->record('192.0.2.20', 'Dohledový server');

        $page = $this->page($actor);

        Assert::contains('href="/userdb/dalsi-ip/edit"', $page->html);
        Assert::contains('href="/userdb/dalsi-ip/edit/' . $record->id . '"', $page->html);
        Assert::contains('href="/userdb/dalsi-ip/delete/' . $record->id . '"', $page->html);
    }

    /** @dataProvider viewers */
    public function testViewerSeesRecordsWithoutControls(string $actor): void {
        $this->record('192.0.2.20', 'Dohledový server');

        $page = $this->page($actor);

        Assert::same(['192.0.2.20'], $this->cellTexts($page, 'ip_adresa'));
        Assert::contains('Dohledový server', $page->html);
        Assert::notContains('dalsi-ip/edit', $page->html);
        Assert::notContains('dalsi-ip/delete', $page->html);
    }

    /** @dataProvider viewers */
    public function testViewerCannotOpenOrSubmitAnything(string $actor): void {
        $record = $this->record('192.0.2.20', 'Dohledový server');
        $uid = $this->actors[$actor]->id;
        $save = ['_do' => 'dalsiIpForm-submit', 'ip_adresa' => '192.0.2.21', 'ucel' => 'Bez oprávnění', 'save' => 'Uložit'];
        $delete = ['_do' => 'smazatForm-submit', 'otisk' => $this->confirmation('so', $record->id), 'smazat' => 'Smazat'];
        $requests = [
            'new form' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['action' => 'edit']),
            'edit form' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['action' => 'edit', 'id' => $record->id]),
            'save new' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['action' => 'edit'], 'POST', $save),
            'save edit' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['action' => 'edit', 'id' => $record->id], 'POST', $save),
            'delete page' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['action' => 'delete', 'id' => $record->id]),
            'delete' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['action' => 'delete', 'id' => $record->id], 'POST', $delete),
            // The forms answer on every action of the presenter, so the list must not let them through either.
            'save through the list' => fn () => $this->presenters->ui($uid, 'DalsiIp', [], 'POST', $save),
            'invalid save through the list' => fn () => $this->presenters->ui($uid, 'DalsiIp', [], 'POST', ['ip_adresa' => '192.0.2.999'] + $save),
            'delete through the list' => fn () => $this->presenters->ui($uid, 'DalsiIp', ['id' => $record->id], 'POST', $delete),
        ];
        $before = $this->snapshot();

        foreach ($requests as $name => $request) {
            Assert::exception($request, BadRequestException::class, 'Nemáte oprávnění.', 403);
            Assert::same($before, $this->snapshot(), "A denied request ($name) changed the registry or the log.");
        }
    }

    /** @dataProvider editors */
    public function testEditorAddsRecordAndIsShownAsItsAuthor(string $actor): void {
        $form = $this->presenters->ui($this->actors[$actor]->id, 'DalsiIp', ['action' => 'edit']);
        Assert::same(200, $form->status);
        Assert::contains('id="frm-dalsiIpForm"', $form->html);

        $result = $this->save($actor, '192.0.2.50', 'Server pro správu sítě');

        PermissionScenario::assertRedirect($result, 'dalsi-ip/');
        Assert::same(['IP adresa 192.0.2.50 je zapsaná v evidenci.'], $result->flashes);
        Assert::same(['success'], $result->flashTypes);
        $stored = $this->requireRow($this->database->table(self::TABLE)->where('ip_adresa', '192.0.2.50')->fetch());
        Assert::same('Server pro správu sítě', $stored->ucel);
        Assert::same($this->actors[$actor]->id, $stored->zmenil_Uzivatel_id);
        self::assertJustNow($stored->zmeneno);

        $page = $this->page('kontrola');
        Assert::same(['192.0.2.50'], $this->cellTexts($page, 'ip_adresa'));
        Assert::contains('Server pro správu sítě', $page->html);
        Assert::contains($this->actors[$actor]->nick, $page->html);
    }

    /** @return array<string, array{string, string, string}> */
    public function invalidRecords(): array {
        return [
            'address out of range' => ['192.0.2.999', 'Server', 'IP adresa 192.0.2.999 není platná IPv4 adresa. Zadejte ji ve tvaru 192.0.2.10.'],
            'not an address' => ['server.example', 'Server', 'IP adresa server.example není platná IPv4 adresa. Zadejte ji ve tvaru 192.0.2.10.'],
            'IPv6 address' => ['2001:db8::1', 'Server', 'IP adresa 2001:db8::1 není platná IPv4 adresa. Zadejte ji ve tvaru 192.0.2.10.'],
            'missing address' => ['', 'Server', 'Vyplňte IP adresu.'],
            'missing purpose' => ['192.0.2.50', '', 'Vyplňte účel, ať je zřejmé, k čemu adresa slouží.'],
            'purpose of spaces only' => ['192.0.2.50', "  \t ", 'Vyplňte účel, ať je zřejmé, k čemu adresa slouží.'],
            'purpose too long' => ['192.0.2.50', str_repeat('ž', 256), 'Účel může mít nejvýše 255 znaků. Zkraťte ho.'],
            // The audit log keeps three-byte characters at most; the registry must not hold what the log would lose.
            'purpose with an emoji' => ['192.0.2.50', 'Dohled sítě 📡', 'Účel obsahuje znak, který evidence neumí uložit (například emoji). Smažte ho.'],
        ];
    }

    /** @dataProvider invalidRecords */
    public function testInvalidRecordIsRejected(string $address, string $purpose, string $error): void {
        $before = $this->snapshot();

        $result = $this->save('so', $address, $purpose);

        Assert::same(200, $result->status);
        Assert::null($result->redirectUrl);
        Assert::contains(htmlspecialchars($error), $result->html);
        Assert::same($before, $this->snapshot());
    }

    /** @return array<string, array{string, string}> */
    public function paddedRecords(): array {
        return [
            'spaces' => [' 192.0.2.50 ', '  Server pro správu sítě '],
            'tab and line end from the clipboard' => ["192.0.2.50\t\r\n", "\tServer pro správu sítě\n"],
            'non-breaking space' => ["\u{A0}192.0.2.50", "Server pro správu sítě\u{A0}"],
        ];
    }

    /** @dataProvider paddedRecords */
    public function testWhitespaceAroundAddressAndPurposeIsIgnored(string $address, string $purpose): void {
        $result = $this->save('so', $address, $purpose);

        PermissionScenario::assertRedirect($result, 'dalsi-ip/');
        $stored = $this->database->table(self::TABLE)->fetchAll();
        Assert::count(1, $stored);
        $saved = $this->requireRow(reset($stored) ?: null);
        Assert::same('192.0.2.50', $saved->ip_adresa);
        Assert::same('Server pro správu sítě', $saved->ucel);
    }

    public function testLongestPurposeIsStoredWhole(): void {
        $purpose = str_repeat('ž', 255);

        PermissionScenario::assertRedirect($this->save('so', '192.0.2.50', $purpose), 'dalsi-ip/');

        Assert::same($purpose, $this->requireRow($this->database->table(self::TABLE)->where('ip_adresa', '192.0.2.50')->fetch())->ucel);
    }

    public function testAddressAlreadyInTheRegistryIsRejected(): void {
        $this->record('192.0.2.50', 'Původní záznam');
        $before = $this->snapshot();

        $result = $this->save('so', ' 192.0.2.50 ', 'Druhý záznam');

        Assert::same(200, $result->status);
        Assert::contains('IP adresa 192.0.2.50 v evidenci už je. Najdete ji horním hledáním a účel upravíte u jejího záznamu.', $result->html);
        Assert::same($before, $this->snapshot());
    }

    /** @return array<string, array{string}> */
    public function owners(): array {
        return ['member' => ['Uzivatel_id'], 'AP' => ['Ap_id']];
    }

    /** @dataProvider owners */
    public function testAddressOfMemberOrApIsRejected(string $ownerColumn): void {
        $ownerId = $ownerColumn === 'Uzivatel_id' ? $this->fixtures->member($this->ap->id)->id : $this->ap->id;
        $this->fixtures->insert('IPAdresa', [$ownerColumn => $ownerId, 'ip_adresa' => '192.0.2.50']);
        $before = $this->snapshot();

        $result = $this->save('so', '192.0.2.50', 'Server');

        Assert::same(200, $result->status);
        Assert::contains('IP adresa 192.0.2.50 je už zapsaná u účastníka nebo AP. Najdete ji horním hledáním.', $result->html);
        Assert::same($before, $this->snapshot());
    }

    public function testEditKeepsAddressAndChangesPurposeAndAuthor(): void {
        $record = $this->record('192.0.2.60', 'Původní účel');
        $form = $this->presenters->ui($this->actors['tech']->id, 'DalsiIp', ['action' => 'edit', 'id' => $record->id]);
        $dom = DomQuery::fromHtml($form->html);
        Assert::same('192.0.2.60', (string) $dom->find('input[name="ip_adresa"]')[0]['value']);
        Assert::same('Původní účel', (string) $dom->find('input[name="ucel"]')[0]['value']);

        $result = $this->save('tech', '192.0.2.60', 'Nový účel', $record->id);

        PermissionScenario::assertRedirect($result, 'dalsi-ip/');
        Assert::same(['IP adresa 192.0.2.60 je zapsaná v evidenci.'], $result->flashes);
        $stored = $this->requireRow($this->database->table(self::TABLE)->get($record->id));
        Assert::same('Nový účel', $stored->ucel);
        Assert::same($this->actors['tech']->id, $stored->zmenil_Uzivatel_id);
        self::assertJustNow($stored->zmeneno);
        Assert::same(1, $this->database->table(self::TABLE)->count('*'));
    }

    public function testEditCannotTakeAddressOfAnotherRecord(): void {
        $this->record('192.0.2.60', 'První');
        $second = $this->record('192.0.2.61', 'Druhý');
        $before = $this->snapshot();

        $result = $this->save('so', '192.0.2.60', 'Druhý', $second->id);

        Assert::same(200, $result->status);
        Assert::contains('IP adresa 192.0.2.60 v evidenci už je.', $result->html);
        Assert::same($before, $this->snapshot());
    }

    public function testUnknownRecordLeadsBackToTheList(): void {
        foreach (['edit', 'delete'] as $action) {
            $result = $this->presenters->ui($this->actors['so']->id, 'DalsiIp', ['action' => $action, 'id' => 999999]);

            PermissionScenario::assertRedirect($result, 'dalsi-ip/', 302);
            Assert::same(['Záznam v evidenci už není. Někdo ho nejspíš smazal.'], $result->flashes);
            Assert::same(['danger'], $result->flashTypes);
        }
    }

    public function testOpeningDeletePageDeletesNothing(): void {
        $record = $this->record('192.0.2.70', 'Server k smazání');
        $before = $this->snapshot();

        $page = $this->presenters->ui($this->actors['so']->id, 'DalsiIp', ['action' => 'delete', 'id' => $record->id]);

        Assert::same(200, $page->status);
        Assert::contains('192.0.2.70', $page->html);
        Assert::contains('Server k smazání', $page->html);
        Assert::contains('id="frm-smazatForm"', $page->html);
        Assert::same($before, $this->snapshot());
    }

    public function testDeleteNeedsTheSubmittedConfirmation(): void {
        $record = $this->record('192.0.2.70', 'Server k smazání');
        $before = $this->snapshot();

        // A request from another site comes without the same-site cookie and is not a confirmation.
        $this->delete('so', $record->id, sameSite: false);
        Assert::same($before, $this->snapshot());
        // Neither is a request that does not come from the delete page of this record.
        $this->delete('so', $record->id, confirmed: '');
        Assert::same($before, $this->snapshot());

        $result = $this->delete('so', $record->id);

        PermissionScenario::assertRedirect($result, 'dalsi-ip/');
        Assert::same(['IP adresa 192.0.2.70 je z evidence smazaná.'], $result->flashes);
        Assert::same(['success'], $result->flashTypes);
        Assert::null($this->database->table(self::TABLE)->get($record->id));
        Assert::contains('Zatím tu není žádná IP adresa.', $this->page('so')->html);
    }

    /** @return array<string, array{string, string}> */
    public function changesMadeMeanwhile(): array {
        return ['another address' => ['192.0.2.71', 'Server k smazání'], 'another purpose' => ['192.0.2.70', 'Nový server v provozu']];
    }

    /** @dataProvider changesMadeMeanwhile */
    public function testDeleteOfRecordChangedMeanwhileAsksToConfirmAgain(string $address, string $purpose): void {
        $record = $this->record('192.0.2.70', 'Server k smazání');
        $confirmed = $this->confirmation('so', $record->id);
        // Another editor reuses the record before the confirmation arrives.
        $this->save('tech', $address, $purpose, $record->id);
        $before = $this->snapshot();

        $result = $this->delete('so', $record->id, confirmed: $confirmed);

        PermissionScenario::assertRedirect($result, 'dalsi-ip/delete/' . $record->id);
        Assert::same(['Záznam se mezitím změnil. Zkontrolujte ho a smazání potvrďte znovu.'], $result->flashes);
        Assert::same(['warning'], $result->flashTypes);
        Assert::same($before, $this->snapshot());

        // The page now shows the changed record; confirming it deletes the record.
        PermissionScenario::assertRedirect($this->delete('so', $record->id), 'dalsi-ip/');
        Assert::null($this->database->table(self::TABLE)->get($record->id));
    }

    public function testCreateIsWrittenToTheAuditLog(): void {
        $this->save('zso', '192.0.2.50', 'Server pro správu sítě');
        $record = $this->requireRow($this->database->table(self::TABLE)->where('ip_adresa', '192.0.2.50')->fetch());

        Assert::same([
            ['DalsiIPAdresa.ip_adresa', null, '192.0.2.50', 'I'],
            ['DalsiIPAdresa.ucel', null, 'Server pro správu sítě', 'I'],
        ], $this->logEntries($record->id, $this->actors['zso']->id));
    }

    public function testChangedPurposeIsWrittenToTheAuditLogWithOldAndNewValue(): void {
        $record = $this->record('192.0.2.60', 'Původní účel');

        $this->save('tech', '192.0.2.60', 'Nový účel', $record->id);

        Assert::same([['DalsiIPAdresa.ucel', 'Původní účel', 'Nový účel', 'U']], $this->logEntries($record->id, $this->actors['tech']->id));
    }

    public function testSaveWithoutChangeKeepsAuthorAndWritesNoLog(): void {
        $record = $this->record('192.0.2.60', 'Původní účel');
        $before = $this->snapshot();

        PermissionScenario::assertRedirect($this->save('tech', '192.0.2.60', 'Původní účel', $record->id), 'dalsi-ip/');

        Assert::same($before, $this->snapshot());
    }

    public function testDeleteKeepsAddressAndPurposeInTheAuditLog(): void {
        $record = $this->record('192.0.2.70', 'Server k smazání');

        $this->delete('vv', $record->id);

        Assert::same([
            ['DalsiIPAdresa.ip_adresa', '192.0.2.70', null, 'D'],
            ['DalsiIPAdresa.ucel', 'Server k smazání', null, 'D'],
        ], $this->logEntries($record->id, $this->actors['vv']->id));
    }

    private function record(string $address, string $purpose): ActiveRow {
        return $this->fixtures->insert(self::TABLE, [
            'ip_adresa' => $address,
            'ucel' => $purpose,
            'zmenil_Uzivatel_id' => $this->actors['so']->id,
            'zmeneno' => '2026-12-01 10:30:00',
        ]);
    }

    private function page(string $actor): PresenterResult {
        return $this->presenters->ui($this->actors[$actor]->id, 'DalsiIp');
    }

    private function save(string $actor, string $address, string $purpose, ?int $id = null): PresenterResult {
        return $this->presenters->ui(
            $this->actors[$actor]->id,
            'DalsiIp',
            ['action' => 'edit'] + ($id === null ? [] : ['id' => $id]),
            'POST',
            ['_do' => 'dalsiIpForm-submit', 'ip_adresa' => $address, 'ucel' => $purpose, 'save' => 'Uložit'],
        );
    }

    /** Confirms the delete page of the record; $confirmed replaces what the page asked the editor to confirm. */
    private function delete(string $actor, int $id, bool $sameSite = true, ?string $confirmed = null): PresenterResult {
        return $this->presenters->ui(
            $this->actors[$actor]->id,
            'DalsiIp',
            ['action' => 'delete', 'id' => $id],
            'POST',
            ['_do' => 'smazatForm-submit', 'otisk' => $confirmed ?? $this->confirmation($actor, $id), 'smazat' => 'Smazat'],
            $sameSite,
        );
    }

    /** The hidden field of the delete page: which state of the record the editor confirms. */
    private function confirmation(string $actor, int $id): string {
        $page = $this->presenters->ui($this->actors[$actor]->id, 'DalsiIp', ['action' => 'delete', 'id' => $id]);
        $fields = DomQuery::fromHtml($page->html)->find('input[type="hidden"][name="otisk"]');
        Assert::count(1, $fields, 'The delete page does not say which state of the record it confirms.');
        return (string) $fields[0]['value'];
    }

    /** @return list<string> */
    private function cellTexts(PresenterResult $page, string $column): array {
        $texts = [];
        foreach (DomQuery::fromHtml($page->html)->find('td.grid-cell-' . $column) as $cell) {
            $texts[] = trim(strip_tags((string) $cell->asXML()));
        }
        return $texts;
    }

    /**
     * Log entries of one record, all written by the expected author at one moment.
     * @return list<array{string, string|null, string|null, string}>
     */
    private function logEntries(int $recordId, int $authorId): array {
        $entries = [];
        $moments = [];
        foreach ($this->database->table('Log')->where('tabulka', self::TABLE)->where('tabulka_id', $recordId)->order('sloupec') as $row) {
            Assert::same($authorId, $row->Uzivatel_id);
            self::assertJustNow($row->datum);
            $moments[$row->datum->format('Y-m-d H:i:s')] = true;
            $entries[] = [$row->sloupec, $row->puvodni_hodnota, $row->nova_hodnota, $row->akce];
        }
        Assert::true(count($moments) <= 1, 'The entries of one change do not share one moment.');
        return $entries;
    }

    /** The stored time is the time of the request this test has just made; the database keeps whole seconds. */
    private static function assertJustNow(mixed $moment): void {
        Assert::true($moment instanceof \DateTimeInterface);
        Assert::true(abs(time() - $moment->getTimestamp()) <= 5, 'The stored time is not the time of the change.');
    }

    /** @return array{string, string} */
    private function snapshot(): array {
        $state = [];
        foreach ([self::TABLE, 'Log'] as $table) {
            $rows = array_map(static fn (ActiveRow $row): array => $row->toArray(), $this->database->table($table)->order('id')->fetchAll());
            $state[] = json_encode($rows, JSON_THROW_ON_ERROR);
        }
        return $state;
    }
}

(new OtherIpRegistryPresenterTest())->run();
