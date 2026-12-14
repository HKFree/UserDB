<?php

declare(strict_types=1);

namespace Test;

use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/** @testCase */
final class ApRecipientsPresenterTest extends DatabaseTestCase
{
    private PermissionScenario $scenario;

    protected function setUp(): void {
        parent::setUp();
        $this->scenario = new PermissionScenario($this->fixtures, $this->database, $this->container);
    }

    /** @return list<array{string}> */
    public function channels(): array {
        return [['emailall'], ['smsall']];
    }

    /** @dataProvider channels */
    public function testSuggestionsAreLimitedToTheManagedApAndChannel(string $action): void {
        $s = $this->scenario;
        $emailOnly = $this->fixtures->member($s->ap->id, ['spolek' => 1, 'telefon' => '+421000000001']);
        $smsOnly = $this->fixtures->member($s->ap->id, ['spolek' => 1, 'email_invalid' => 1]);
        $inactive = $this->fixtures->member($s->ap->id, ['spolek' => 0, 'druzstvo' => 0]);
        $parameters = ['action' => $action, 'id' => $s->ap->id];
        $page = $this->presenters->ui($s->actors['ownSo']->id, 'UzivatelMailSms', $parameters);
        $html = DomQuery::fromHtml($page->html);
        $options = 'select.ap-recipients option';
        foreach ([$s->member, $action === 'emailall' ? $emailOnly : $smsOnly] as $member) {
            $selected = $html->find($options . '[value="' . $member->id . '"][selected]');
            Assert::count(1, $selected);
            Assert::contains($member->jmeno . ' ' . $member->prijmeni, (string) $selected[0]);
            Assert::contains($action === 'emailall' ? $member->email : $member->telefon, (string) $selected[0]);
        }
        foreach ([$s->otherMember, $inactive, $action === 'emailall' ? $smsOnly : $emailOnly] as $excluded) {
            Assert::false($html->has($options . '[value="' . $excluded->id . '"]'));
        }

        $denied = $this->presenters->ui($s->actors['otherSo']->id, 'UzivatelMailSms', $parameters);
        Assert::contains('Na tuto operaci nemáte oprávnění!', $denied->html);
        Assert::notContains('ap-recipients', $denied->html);
        Assert::notContains($s->member->jmeno, $denied->html);
    }

    /** @dataProvider channels */
    public function testOnlySelectedMembersReceiveTheMessageOnce(string $action): void {
        $member = $this->scenario->member;
        $result = $this->submit($action, [(string) $member->id, (string) $member->id]);
        PermissionScenario::assertRedirect($result, 'uzivatel-list/list/' . $this->scenario->ap->id);
        $messages = $this->container->getByType(RecordingMailer::class)->messages;
        $calls = $this->container->getByType(RecordingMexSmsSender::class)->calls;
        $history = $this->database->table('Komunikace');
        Assert::same(1, $history->count('*'));
        $contact = $action === 'emailall' ? $member->email : $member->telefon;
        Assert::same([$member->id => $contact], $history->fetchPairs('Uzivatel_id', 'prijemce'));
        if ($action === 'emailall') {
            Assert::count(1, $messages);
            Assert::null($messages[0]->getHeader('To'));
            Assert::null($messages[0]->getHeader('Cc'));
            Assert::same([$member->email => null], $messages[0]->getHeader('Bcc'));
            Assert::same([], $calls);
        } else {
            Assert::same([], $messages);
            Assert::same([[[$member->telefon], 'Zpráva']], $calls);
        }
    }

    /** @dataProvider channels */
    public function testEmptySelectionDoesNotRestoreDefaults(string $action): void {
        $result = $this->submit($action, []);
        Assert::same(200, $result->status);
        Assert::contains('Vyberte alespoň jednoho příjemce.', $result->html);
        Assert::false(DomQuery::fromHtml($result->html)->has('select.ap-recipients option[selected]'));
        $this->assertNothingSent();
    }

    /** @dataProvider channels */
    public function testRejectsTheEntireSelectionWhenOneMemberIsNoLongerEligible(string $action): void {
        $s = $this->scenario;
        $moved = $this->fixtures->member($s->ap->id, ['spolek' => 1]);
        $this->presenters->ui($s->actors['ownSo']->id, 'UzivatelMailSms', ['action' => $action, 'id' => $s->ap->id]);
        $moved->update(['Ap_id' => $this->fixtures->ap($s->area->id)->id]);
        $inactive = $this->fixtures->member($s->ap->id, ['spolek' => 0, 'druzstvo' => 0]);
        $invalid = $this->fixtures->member($s->ap->id, ['spolek' => 1, 'email' => 'neplatny', 'telefon' => '12345']);
        $flagged = $this->fixtures->member($s->ap->id, ['spolek' => 1, 'email_invalid' => 1, 'telefon' => 'missing']);
        foreach ([$moved, $s->otherMember, $inactive, $invalid, $flagged] as $excluded) {
            $result = $this->submit($action, [(string) $s->member->id, (string) $excluded->id]);
            Assert::same(200, $result->status);
            Assert::contains('Zkontrolujte výběr příjemců', $result->html);
            Assert::contains('Zpráva</textarea>', $result->html);
            $selected = DomQuery::fromHtml($result->html)->find('select.ap-recipients option[selected]');
            Assert::count(1, $selected);
            Assert::same((string) $s->member->id, (string) $selected[0]['value']);
            $this->assertNothingSent();
        }
    }

    /** @dataProvider channels */
    public function testMalformedSelectionIsNotSilentlyShortened(string $action): void {
        $s = $this->scenario;
        $result = $this->submit($action, [(string) $s->member->id, [(string) $s->otherMember->id]]);
        Assert::same(200, $result->status);
        Assert::contains('Zkontrolujte výběr příjemců', $result->html);
        $this->assertNothingSent();
    }

    /** @param list<string|list<string>> $ids */
    private function submit(string $action, array $ids): PresenterResult {
        $s = $this->scenario;
        $post = [
            '_do' => $action . 'Form-submit', 'from' => '1', 'subject' => 'Test',
            'message' => 'Zpráva', 'send' => 'Odeslat',
        ];
        if ($ids !== []) {
            $post['prijemci'] = $ids;
        }
        return $this->presenters->ui($s->actors['ownSo']->id, 'UzivatelMailSms', ['action' => $action, 'id' => $s->ap->id], 'POST', $post);
    }

    private function assertNothingSent(): void {
        Assert::same(0, $this->database->table('Komunikace')->count('*'));
        Assert::same([], $this->container->getByType(RecordingMailer::class)->messages);
        Assert::same([], $this->container->getByType(RecordingMexSmsSender::class)->calls);
    }
}

(new ApRecipientsPresenterTest())->run();
