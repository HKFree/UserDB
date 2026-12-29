<?php

declare(strict_types=1);

namespace Test;

use Nette\Database\Table\ActiveRow;
use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/**
 * #387: the top search opens a record of the registry of other IP addresses, and the search results say
 * when an IPv4 address is not recorded anywhere, with the subnet and AP it falls into.
 */
final class OtherIpSearchPresenterTest extends DatabaseTestCase
{
    private const NOTICE = 'není v UserDB evidovaná';

    private ActiveRow $ap;
    private ActiveRow $editor;
    private ActiveRow $viewer;

    protected function setUp(): void {
        parent::setUp();
        $area = $this->fixtures->area();
        $this->ap = $this->fixtures->ap($area->id);
        $this->editor = $this->fixtures->member($this->ap->id);
        $this->fixtures->role($this->editor->id, 'SO', $area->id);
        $this->viewer = $this->fixtures->member($this->ap->id);
        $this->fixtures->role($this->viewer->id, 'KONTROLA');
    }

    public function testSearchOpensTheRegistryRecord(): void {
        $this->record('192.0.2.40', 'Server dohledu sítě');
        $this->record('192.0.2.41', 'Jiný server');

        $redirect = $this->search($this->viewer, " 192.0.2.40\t");

        Assert::same(303, $redirect->status);
        Assert::same('http://localhost/userdb/dalsi-ip/?search=192.0.2.40', $redirect->redirectUrl);

        $page = $this->presenters->ui($this->viewer->id, 'DalsiIp', ['search' => '192.0.2.40']);
        Assert::same(200, $page->status);
        $addresses = [];
        foreach (DomQuery::fromHtml($page->html)->find('td.grid-cell-ip_adresa') as $cell) {
            $addresses[] = trim(strip_tags((string) $cell->asXML()));
        }
        Assert::same(['192.0.2.40'], $addresses);
        Assert::contains('Server dohledu sítě', $page->html);
        Assert::notContains('Jiný server', $page->html);
        Assert::contains('Hledaná IP adresa: <code>192.0.2.40</code>', $page->html);
        Assert::same(['Zrušit hledání'], self::linkTexts($page->html, 'a.btn[href="/userdb/dalsi-ip/"]'));
    }

    public function testRegistryPageSaysWhenTheSearchedAddressIsNotThere(): void {
        $this->record('192.0.2.41', 'Jiný server');

        foreach (['192.0.2.40', '😀'] as $search) {
            $page = $this->presenters->ui($this->viewer->id, 'DalsiIp', ['search' => $search]);

            Assert::same(200, $page->status);
            Assert::contains('IP adresa ' . $search . ' v evidenci není.', $page->html);
            Assert::contains('Zrušit hledání', $page->html);
            Assert::notContains('Jiný server', $page->html);
        }
    }

    public function testAddressOfApStillOpensTheAp(): void {
        $this->fixtures->insert('IPAdresa', ['Ap_id' => $this->ap->id, 'ip_adresa' => '192.0.2.10']);

        $redirect = $this->search($this->viewer, '192.0.2.10');

        Assert::same('http://localhost/userdb/ap/show/' . $this->ap->id, $redirect->redirectUrl);
        Assert::notContains(self::NOTICE, $this->results($this->viewer, '192.0.2.10')->html);
    }

    public function testUnrecordedAddressInSubnetShowsSubnetAndAp(): void {
        $this->fixtures->subnet($this->ap->id, '192.0.2.0/24', '192.0.2.1');

        $redirect = $this->search($this->viewer, '192.0.2.77');
        Assert::same('http://localhost/userdb/uzivatel-list/listall?search=192.0.2.77', $redirect->redirectUrl);

        $notice = $this->notice($this->results($this->viewer, '192.0.2.77'));
        Assert::contains('IP adresa <code>192.0.2.77</code> ' . self::NOTICE, $notice);
        Assert::contains('<a href="/userdb/subnet/detail/192.0.2.#ip192.0.2.77">192.0.2.0/24</a> (Test subnet)', $notice);
        Assert::contains('na AP <a href="/userdb/ap/show/' . $this->ap->id . '">' . $this->ap->jmeno . '</a>.</p>', $notice);
        Assert::notContains('Nespadá do žádného subnetu', $notice);
    }

    public function testUnrecordedAddressOutsideSubnetsSaysSo(): void {
        $this->fixtures->subnet($this->ap->id, '192.0.2.0/24', '192.0.2.1');

        $notice = $this->notice($this->results($this->viewer, '203.0.113.5'));

        Assert::contains('IP adresa <code>203.0.113.5</code> ' . self::NOTICE, $notice);
        Assert::contains('Nespadá do žádného subnetu, který UserDB zná.', $notice);
        Assert::notContains('192.0.2.0/24', $notice);
    }

    public function testUnrecordedAddressFindsSubnetsWiderThanSlashSixteen(): void {
        $this->fixtures->subnet($this->ap->id, '10.0.0.0/8', '10.0.0.1');

        $notice = $this->notice($this->results($this->viewer, '10.99.5.7'));

        Assert::contains('Spadá do subnetu <a href="/userdb/subnet/detail/10.99.5.#ip10.99.5.7">10.0.0.0/8</a> (Test subnet)', $notice);
        Assert::notContains('Nespadá do žádného subnetu', $notice);

        // Together with a narrower subnet inside it, still from the widest.
        $this->fixtures->subnet($this->ap->id, '10.99.5.0/24', '10.99.5.1');

        $notice = $this->notice($this->results($this->viewer, '10.99.5.7'));

        Assert::contains('Spadá do více subnetů:', $notice);
        Assert::same(1, preg_match('~10\.0\.0\.0/8</a>.*10\.99\.5\.0/24</a>~s', $notice));
    }

    public function testUnrecordedAddressInSeveralSubnetsListsThemAll(): void {
        $otherAp = $this->fixtures->ap($this->ap->Oblast_id);
        $this->fixtures->subnet($otherAp->id, '10.220.5.0/24', '10.220.5.1');
        $this->fixtures->subnet($this->ap->id, '10.220.0.0/16', '10.220.0.1');
        $this->fixtures->subnet($this->ap->id, '10.221.0.0/16', '10.221.0.1');

        $notice = $this->notice($this->results($this->viewer, '10.220.5.7'));

        Assert::contains('Spadá do více subnetů:', $notice);
        // From the widest subnet to the narrowest, each with its AP.
        Assert::same(1, preg_match('~10\.220\.0\.0/16</a>.*' . preg_quote($this->ap->jmeno, '~') . '</a>.*10\.220\.5\.0/24</a>.*' . preg_quote($otherAp->jmeno, '~') . '</a>~s', $notice));
        Assert::notContains('10.221.0.0/16', $notice);
    }

    public function testEditorIsOfferedToRecordTheAddressWithItPrefilled(): void {
        $notice = $this->notice($this->results($this->editor, '192.0.2.77'));

        Assert::same(['Zapsat do evidence dalších IP adres'], self::linkTexts($notice, 'a[href="/userdb/dalsi-ip/edit?ip=192.0.2.77"]'));

        $form = $this->presenters->ui($this->editor->id, 'DalsiIp', ['action' => 'edit', 'ip' => '192.0.2.77']);
        Assert::same(200, $form->status);
        $dom = DomQuery::fromHtml($form->html);
        Assert::same('192.0.2.77', (string) $dom->find('input[name="ip_adresa"]')[0]['value']);
        Assert::false(isset($dom->find('input[name="ucel"]')[0]['value']));
    }

    public function testViewerIsNotOfferedToRecordTheAddress(): void {
        $notice = $this->notice($this->results($this->viewer, '192.0.2.77'));

        Assert::contains(self::NOTICE, $notice);
        Assert::notContains('dalsi-ip/edit', $notice);
        Assert::notContains('Zapsat do evidence', $notice);
    }

    public function testWhitespaceAroundTheSearchedAddressIsIgnored(): void {
        $notice = $this->notice($this->results($this->editor, " 192.0.2.77\t"));

        Assert::contains('IP adresa <code>192.0.2.77</code> ' . self::NOTICE, $notice);
        Assert::contains('href="/userdb/dalsi-ip/edit?ip=192.0.2.77"', $notice);
    }

    /** @return array<string, array{string}> */
    public function recordedOrNotAnAddress(): array {
        return [
            'address of a member' => ['192.0.2.50'],
            'address of an AP' => ['192.0.2.10'],
            'address from the registry' => ['192.0.2.40'],
            'text' => ['server'],
            'part of an address' => ['192.0.2'],
            'address with a mask' => ['192.0.2.0/24'],
            'IPv6 address' => ['2001:db8::1'],
        ];
    }

    /** @dataProvider recordedOrNotAnAddress */
    public function testSearchResultsStayWithoutNotice(string $search): void {
        $this->fixtures->ipAddress($this->fixtures->member($this->ap->id)->id, '192.0.2.50');
        $this->fixtures->insert('IPAdresa', ['Ap_id' => $this->ap->id, 'ip_adresa' => '192.0.2.10']);
        $this->record('192.0.2.40', 'Server dohledu sítě');

        $page = $this->results($this->editor, $search);

        Assert::same(200, $page->status);
        Assert::contains('Fulltextové vyhledávání: <code>' . $search . '</code>', $page->html);
        Assert::notContains(self::NOTICE, $page->html);
        Assert::notContains('ip-neevidovana', $page->html);
    }

    public function testMemberListWithoutSearchHasNoNotice(): void {
        Assert::notContains('ip-neevidovana', $this->presenters->ui($this->editor->id, 'UzivatelList', ['action' => 'listall'])->html);
    }

    private function record(string $address, string $purpose): ActiveRow {
        return $this->fixtures->insert('DalsiIPAdresa', ['ip_adresa' => $address, 'ucel' => $purpose, 'zmeneno' => '2026-12-01 10:30:00']);
    }

    private function search(ActiveRow $actor, string $text): PresenterResult {
        return $this->presenters->ui($actor->id, 'Homepage', method: 'POST', post: [
            '_do' => 'searchForm-submit', 'search' => $text, 'send' => 'Vyhledat',
        ]);
    }

    private function results(ActiveRow $actor, string $search): PresenterResult {
        return $this->presenters->ui($actor->id, 'UzivatelList', ['action' => 'listall', 'search' => $search]);
    }

    /** @return list<string> */
    private static function linkTexts(string $html, string $selector): array {
        $texts = [];
        foreach (DomQuery::fromHtml($html)->find($selector) as $link) {
            $texts[] = trim(strip_tags((string) $link->asXML()));
        }
        return $texts;
    }

    /** The notice about an unrecorded address, as rendered. */
    private function notice(PresenterResult $page): string {
        Assert::same(200, $page->status);
        Assert::same(1, preg_match('~<div class="alert alert-info ip-neevidovana">.*?</div>~s', $page->html, $match), 'The page has no notice about an unrecorded address.');
        return $match[0] ?? '';
    }
}

(new OtherIpSearchPresenterTest())->run();
