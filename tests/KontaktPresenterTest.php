<?php

declare(strict_types=1);

namespace Test;

use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

final class KontaktPresenterTest extends DatabaseTestCase
{
    private PermissionScenario $s;

    protected function setUp(): void {
        parent::setUp();
        $this->s = new PermissionScenario($this->fixtures, $this->database, $this->container);
    }

    /** @param array<string, string> $fields */
    private function submit(array $fields = [], string $actor = 'ownSo'): PresenterResult {
        return $this->presenters->ui($this->s->actors[$actor]->id, 'Uzivatel', [
            'action' => 'show', 'id' => $this->s->member->id,
        ], 'POST', $fields + [
            '_do' => 'kontaktForm-submit',
            'kanal' => 'telefon',
            'cas' => '2025-02-01T08:05',
            'predmet' => "  Technik\t",
            'text' => " \tDohoda\n<dnes> \n",
            'ulozit' => 'Uložit záznam',
        ]);
    }

    private function detail(string $actor = 'ownSo', int $page = 1): string {
        return $this->presenters->ui($this->s->actors[$actor]->id, 'Uzivatel', [
            'action' => 'show', 'id' => $this->s->member->id, 'stranaKomunikace' => (string) $page,
        ])->html;
    }

    public function testRecordsActorAndTimeFromDifferentSourcesAndNeverSends(): void {
        $s = $this->s;
        Assert::contains('Zapsat kontakt', $this->detail());
        $result = $this->submit([
            'Uzivatel_id' => (string) $s->otherMember->id,
            'zapsal_id' => (string) $s->actors['vv']->id,
            'smer' => 'odchozi',
        ]);
        Assert::same(303, $result->status);
        $row = $this->requireRow($this->database->table('Komunikace')->fetch());
        Assert::same($s->member->id, $row->Uzivatel_id);
        Assert::same($s->actors['ownSo']->id, $row->zapsal_id);
        Assert::same('2025-02-01 08:05', $row->cas->format('Y-m-d H:i'));
        Assert::type(\DateTimeInterface::class, $row->zapsano);
        Assert::same('Technik', $row->predmet);
        Assert::same("Dohoda\n<dnes>", $row->text);
        Assert::null($row->smer);
        Assert::null($row->odesilatel);
        Assert::null($row->prijemce);
        $html = $this->detail();
        Assert::contains('01. 02. 2025', $html);
        Assert::contains('08:05', $html);
        Assert::contains('Hovor', $html);
        Assert::contains('Ručně', $html);
        Assert::contains('Zapsal', $html);
        Assert::contains('&lt;dnes&gt;', $html);
        Assert::notContains('Dohoda', $this->detail('otherSo'));

        foreach (['email', 'sms', 'chat', 'osobne', 'jine'] as $channel) {
            Assert::same(303, $this->submit(['kanal' => $channel, 'predmet' => '  '])->status);
        }
        Assert::same(5, $this->database->table('Komunikace')->where('predmet', null)->count('*'));
        Assert::same([], $this->container->getByType(RecordingMailer::class)->messages);
        Assert::same([], $this->container->getByType(RecordingMexSmsSender::class)->calls);
    }

    public function testHiddenAndForbiddenOutsideArea(): void {
        Assert::notContains('Zapsat kontakt', $this->detail('otherSo'));
        $this->s->assertDenied(fn () => $this->submit([], 'otherSo'));
        Assert::same(0, $this->database->table('Komunikace')->count('*'));
    }

    public function testInvalidContactReopensFormWithoutWriting(): void {
        foreach ([
            ['cas' => ''], ['cas' => '2025-02-29T10:00'], ['cas' => '2025-03-30T02:15'],
            ['cas' => '2099-12-31T23:59'], ['cas' => 'nesmysl'], ['kanal' => 'fax'],
            ['text' => " \t\n "], ['predmet' => str_repeat('ž', 121)],
        ] as $invalid) {
            $result = $this->submit($invalid);
            Assert::same(200, $result->status, json_encode($invalid, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            Assert::contains('id="kontakt-chyby"', $result->html);
            Assert::same(0, $this->database->table('Komunikace')->count('*'));
        }
    }

    public function testBackdatedContactRedirectsToItsPage(): void {
        for ($i = 0; $i < 10; $i++) {
            $this->database->table('Komunikace')->insert([
                'Uzivatel_id' => $this->s->member->id, 'cas' => '2025-06-11 12:00:00',
                'kanal' => 'sms', 'smer' => 'odchozi', 'odesilatel' => 'hkfree.org',
                'prijemce' => '777123987', 'text' => 'Novější zpráva',
            ]);
        }
        $result = $this->submit();
        Assert::contains('stranaKomunikace=2', $result->redirectUrl ?? '');
        Assert::contains('#kontakt-', $result->redirectUrl ?? '');
        Assert::notContains('Dohoda', $this->detail());
        Assert::contains('Dohoda', $this->detail(page: 2));
    }
}

(new KontaktPresenterTest())->run();
