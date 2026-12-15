<?php

declare(strict_types=1);

namespace Test;

use App\Model\HistorieKomunikace;
use App\Model\Komunikace;
use App\Services\MailService;
use App\Services\SmsSenderException;
use Nette\Mail\Message;
use Nette\Mail\SendException;
use Tracy\Debugger;
use Tracy\ILogger;
use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

final class HistorieKomunikacePresenterTest extends DatabaseTestCase
{
    private PermissionScenario $s;

    protected function setUp(): void {
        parent::setUp();
        $this->s = new PermissionScenario($this->fixtures, $this->database, $this->container);
    }

    private function detail(int $id, int $page = 1, string $actor = 'ownSo'): string {
        return $this->presenters->ui($this->s->actors[$actor]->id, 'Uzivatel', [
            'action' => 'show', 'id' => $id, 'stranaKomunikace' => (string) $page,
        ])->html;
    }

    /** @param list<int> $recipients */
    private function sendEmail(array $recipients = []): void {
        $id = $recipients === [] ? $this->s->member->id : $this->s->ap->id;
        $action = $recipients === [] ? 'email' : 'emailall';
        $this->presenters->ui($this->s->actors['ownSo']->id, 'UzivatelMailSms', [
            'action' => $action, 'id' => $id,
        ], 'POST', [
            '_do' => $action . 'Form-submit', 'id' => (string) $id, 'from' => '1',
            'prijemci' => array_map('strval', $recipients),
            'subject' => 'Výluka', 'message' => "První řádek\nDruhý řádek", 'send' => 'Odeslat',
        ]);
    }

    public function testSingleAndBulkEmailKeepOnlyTheActualRecipientsAddresses(): void {
        $s = $this->s;
        $s->actors['tech']->update(['email_invalid' => 1]);
        $s->actors['vv']->update(['email' => 'broken']);
        $s->actors['support']->update(['email' => $s->member->email]);
        $this->sendEmail();
        $row = $this->requireRow($this->database->table('Komunikace')->fetch());
        Assert::same($s->member->id, $row->Uzivatel_id);
        Assert::same("oblast{$s->area->id}@hkfree.org", $row->odesilatel);
        Assert::same($s->member->email, $row->prijemce);
        Assert::same('email', $row->kanal);
        Assert::same('odchozi', $row->smer);
        Assert::same('Výluka', $row->predmet);
        Assert::same("První řádek\nDruhý řádek", $row->text);
        Assert::type(\DateTimeInterface::class, $row->cas);

        $this->sendEmail([$s->member->id, $s->actors['support']->id, $s->actors['ownSo']->id, $s->actors['cooperative']->id]);
        $recipients = $this->database->table('Komunikace')->where('id > ?', $row->id);
        Assert::same(4, $recipients->count('*'));
        Assert::equal([
            $s->member->id => $s->member->email,
            $s->actors['support']->id => $s->member->email,
            $s->actors['ownSo']->id => $s->actors['ownSo']->email,
            $s->actors['cooperative']->id => $s->actors['cooperative']->email,
        ], $recipients->fetchPairs('Uzivatel_id', 'prijemce'));

        $oldEmail = $s->member->email;
        $s->member->update(['email' => 'changed@example.invalid']);
        $html = $this->detail($s->member->id);
        Assert::contains($oldEmail, $html);
        Assert::notContains($s->actors['cooperative']->email, $html);
    }

    public function testGatewayTimesUseTheSameClockAsManualContacts(): void {
        $zone = $this->database->fetchField('SELECT @@session.time_zone');
        $this->database->query("SET SESSION time_zone = '+00:00'");
        try {
            $start = time();
            $this->sendEmail();
            $this->container->getByType(Komunikace::class)->posliSMS([$this->s->member->id], 'Test');
            $rows = $this->database->table('Komunikace')->fetchAll();
            Assert::count(2, $rows);
            foreach ($rows as $row) {
                Assert::true($row->cas->getTimestamp() >= $start && $row->cas->getTimestamp() <= time());
            }
        } finally {
            $this->database->query('SET SESSION time_zone = ?', $zone);
        }
    }

    public function testEmptyRecipientMapIsRejectedBeforeSending(): void {
        $mail = (new Message())->setFrom('sender@example.invalid')->addTo('recipient@example.invalid');
        $service = $this->container->getByType(MailService::class);
        Assert::exception(fn () => $service->odesliUcastnikum($mail, []), \InvalidArgumentException::class);
        Assert::same([], $this->container->getByType(RecordingMailer::class)->messages);
    }

    public function testHistoryWriteFailureDoesNotTurnHandoffIntoSendFailure(): void {
        $logger = new class () implements ILogger {
            /** @var list<string> */
            public array $errors = [];

            public function log(mixed $value, string $level = self::INFO): void {
                if ($level === self::ERROR && is_string($value)) {
                    $this->errors[] = $value;
                }
            }
        };
        $original = Debugger::getLogger();
        Debugger::setLogger($logger);
        try {
            // Účastník mohl být mezi předáním a zápisem odstraněn. Cizí klíč zápis odmítne.
            $address = 'recipient@example.invalid';
            $mail = (new Message())->setFrom('sender@example.invalid')->addTo($address)
                ->setSubject('Výluka')->setBody('Soukromý text');
            $this->container->getByType(MailService::class)->odesliUcastnikum($mail, [2147483647 => $address]);
            $this->container->getByType(HistorieKomunikace::class)->zapisSms([2147483647 => '777123987'], 'Soukromý text');
        } finally {
            Debugger::setLogger($original);
        }
        Assert::count(1, $this->container->getByType(RecordingMailer::class)->messages);
        Assert::same(0, $this->database->table('Komunikace')->count('*'));
        Assert::count(2, $logger->errors);
        foreach (['recipient@example.invalid', '777123987', 'Soukromý text'] as $private) {
            Assert::notContains($private, implode(' ', $logger->errors));
        }
    }

    public function testFailuresAreNotRecorded(): void {
        $this->container->getByType(RecordingMailer::class)->failure = new SendException('Offline');
        Assert::exception(fn () => $this->sendEmail([$this->s->member->id]), SendException::class, 'Offline');
        $this->container->getByType(RecordingMexSmsSender::class)->failure = new SmsSenderException('Offline');
        $model = $this->container->getByType(Komunikace::class);
        Assert::exception(fn () => $model->posliSMS([$this->s->member->id], 'Test'), SmsSenderException::class);
        Assert::same(0, $this->database->table('Komunikace')->count('*'));
    }

    public function testFailedApiSmsLeavesHistoryEmptyAndDoesNotExposeException(): void {
        $key = $this->fixtures->apiKey($this->s->ap->id);
        $this->container->getByType(RecordingMexSmsSender::class)->failure = new SmsSenderException('Internal gateway details');
        $response = $this->presenters->api(
            'Api:Komunikace',
            ['apikey' . $key->id, $key->klic],
            ['action' => 'sendSMS'],
            'POST',
            ['uid' => (string) $this->s->member->id, 'text' => 'Z API'],
        );
        Assert::same(-3, $response->json['resultNumeric']);
        Assert::notContains('Internal gateway details', $response->json['reason']);
        Assert::notContains('Stack trace', $response->json['reason']);
        Assert::same(0, $this->database->table('Komunikace')->count('*'));
    }

    public function testApiAndBulkSmsKeepIdsEvenForSharedNumbers(): void {
        $s = $this->s;
        $key = $this->fixtures->apiKey($s->ap->id);
        $send = fn (int $id) => $this->presenters->api(
            'Api:Komunikace',
            ['apikey' . $key->id, $key->klic],
            ['action' => 'sendSMS'],
            'POST',
            ['uid' => (string) $id, 'text' => 'Z API']
        );
        Assert::same(-1, $send($s->otherMember->id)->json['resultNumeric']);
        $s->actors['tech']->update(['telefon' => 'missing']);
        Assert::same(-4, $send($s->actors['tech']->id)->json['resultNumeric']);
        Assert::same(1, $send($s->member->id)->json['resultNumeric']);
        $row = $this->requireRow($this->database->table('Komunikace')->fetch());
        Assert::same('sms', $row->kanal);
        Assert::same('odchozi', $row->smer);
        Assert::same('hkfree.org', $row->odesilatel);
        Assert::same($s->member->id, $row->Uzivatel_id);
        Assert::same('Z API', $row->text);
        Assert::null($row->predmet);

        $sms = $this->container->getByType(Komunikace::class);
        Assert::same(2, $sms->posliSMS([$s->member->id, $s->actors['tech']->id, $s->actors['vv']->id], 'Hromadná'));
        $s->member->update(['telefon' => '777111222']);
        $history = $this->database->table('Komunikace');
        Assert::same(3, $history->count('*'));
        Assert::equal(
            [$s->member->id => '777000000', $s->actors['vv']->id => '777000000'],
            $history->where('text', 'Hromadná')->fetchPairs('Uzivatel_id', 'prijemce')
        );
    }

    public function testConfirmationLinkOnlyGoesToTheMemberAndCopiesDoNotEnterHistory(): void {
        $mail = $this->container->getByType(MailService::class);
        $member = $this->s->member;
        $so = $this->s->actors['ownSo'];
        $link = 'https://example.invalid/confirm/private-token';
        $mail->sendSpolekConfirmationRequest($member, $so, $link);
        $mail->sendSpolekConfirmationRequestCopy($member, $so);
        $mail->sendDruzstvoConfirmationRequest($member, $so, $link);
        $messages = $this->container->getByType(RecordingMailer::class)->messages;
        Assert::contains($link, $messages[0]->getHtmlBody());
        Assert::contains($link, $messages[2]->getBody());
        $rows = $this->database->table('Komunikace')->fetchAll();
        Assert::count(2, $rows);
        foreach ($rows as $row) {
            Assert::same($member->id, $row->Uzivatel_id);
            Assert::notContains('private-token', $row->text);
            Assert::contains('Dobrý den', $row->text);
        }
        Assert::notContains('private-token', $this->detail($member->id));
    }

    public function testIncomingMessagesOrderEmptyAndRestrictedDetail(): void {
        $s = $this->s;
        $empty = $this->detail($s->member->id);
        Assert::contains('Zatím žádná komunikace.', $empty);
        Assert::notContains('stranaKomunikace=', $empty);
        $emptyPanel = DomQuery::fromHtml($empty);
        Assert::false($emptyPanel->has('#komunikace[open]'));
        $emptyCounts = $emptyPanel->find('#komunikace > summary small');
        Assert::count(1, $emptyCounts);
        Assert::same('0 záznamů', (string) $emptyCounts[0]);
        $history = $this->database->table('Komunikace');
        $history->insert([
            'Uzivatel_id' => $s->member->id, 'cas' => '2026-03-12 10:17:00', 'kanal' => 'email', 'smer' => 'prichozi',
            'odesilatel' => 'old@example.invalid', 'prijemce' => 'help@example.invalid', 'predmet' => 'Příchozí e-mail',
            'text' => '<script>textZpravy()</script>',
        ]);
        $history->insert([
            'Uzivatel_id' => $s->member->id, 'cas' => '2026-03-11 13:15:00', 'kanal' => 'sms', 'smer' => 'prichozi',
            'odesilatel' => '777123987', 'prijemce' => '777555333', 'text' => 'Příchozí SMS',
        ]);
        $html = $this->detail($s->member->id);
        Assert::match('%A%id="member-ip"%A%id="komunikace"%A%Příchozí e-mail%A%Příchozí SMS%A%Události z IDS%A%', $html);
        Assert::contains('&lt;script&gt;textZpravy()&lt;/script&gt;', $html);
        Assert::notContains('<script>textZpravy()', $html);
        Assert::match('%A%Od%A%old@example.invalid%A%Komu%A%help@example.invalid%A%Od%A%777123987%A%Komu%A%777555333%A%', $html);
        $other = $this->detail($s->otherMember->id, actor: 'vv');
        Assert::contains('Zatím žádná komunikace.', $other);
        Assert::notContains('textZpravy', $other);
        $denied = $this->detail($s->member->id, 2, 'otherSo');
        Assert::notContains('id="komunikace"', $denied);
        Assert::notContains('id="zapsat-kontakt"', $denied);
        Assert::notContains('textZpravy', $denied);

        $dom = DomQuery::fromHtml($html);
        Assert::count(1, $dom->find('details#komunikace.log-panel'));
        Assert::same('2 záznamy', (string) $dom->find('#komunikace > summary small')[0]);
        Assert::false($dom->has('#komunikace[open], #komunikace details[open]'));
        Assert::true($dom->has('button#zapsat-kontakt'));
        Assert::false($dom->has('#komunikace #zapsat-kontakt'));
    }

    public function testOnlyTenRowsAreSentToBrowserAndLastPageIsClamped(): void {
        $id = $this->s->member->id;
        for ($i = 1; $i <= 21; $i++) {
            $this->database->table('Komunikace')->insert([
                'Uzivatel_id' => $id, 'cas' => '2026-06-11 12:00:00', 'kanal' => 'sms', 'smer' => 'odchozi',
                'odesilatel' => 'hkfree.org', 'prijemce' => '777123987', 'text' => sprintf('Zpráva-%02d', $i),
            ]);
        }
        $first = $this->detail($id, 0);
        Assert::same(10, substr_count($first, '<time datetime='));
        Assert::match('%A%Zpráva-21%A%Zpráva-12%A%Starší%A%', $first);
        Assert::notContains('Zpráva-11', $first);
        Assert::contains('stranaKomunikace=2#komunikace', $first);
        $second = $this->detail($id, 2);
        Assert::same(10, substr_count($second, '<time datetime='));
        Assert::match('%A%Zpráva-11%A%Zpráva-02%A%', $second);
        Assert::notContains('Zpráva-01', $second);
        Assert::notContains('Zpráva-12', $second);
        $last = $this->detail($id, 999);
        Assert::same(1, substr_count($last, '<time datetime='));
        Assert::contains('Strana 3 z 3', $last);
        Assert::contains('Zpráva-01', $last);
        Assert::notContains('stranaKomunikace=4', $last);
    }
}

(new HistorieKomunikacePresenterTest())->run();
