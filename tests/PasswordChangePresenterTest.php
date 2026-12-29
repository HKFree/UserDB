<?php

declare(strict_types=1);

namespace Test;

use App\Model\AplikaceToken;
use App\Model\Uzivatel;
use App\Services\MailService;
use Nette\Database\Table\ActiveRow;
use Nette\Mail\SendException;
use Nette\Security\AuthenticationException;
use Tester\Assert;
use Tester\DomQuery;

require_once __DIR__ . '/bootstrap.php';

/** @testCase */
final class PasswordChangePresenterTest extends DatabaseTestCase
{
    private PermissionScenario $scenario;
    private ActiveRow $account;
    private RecordingMailer $mailer;
    private Uzivatel $users;
    private AplikaceToken $tokens;

    protected function setUp(): void {
        parent::setUp();
        $this->scenario = new PermissionScenario($this->fixtures, $this->database, $this->container);
        $this->account = $this->scenario->actors['cooperative'];
        $this->users = $this->container->getByType(Uzivatel::class);
        $this->tokens = $this->container->getByType(AplikaceToken::class);
        $this->mailer = $this->container->getByType(RecordingMailer::class);
        $this->account->update([
            'heslo_strong_hash' => $this->users->generateStrongHash('krátké'),
            'email2' => 'secondary@example.invalid',
            'regform_downloaded_password_sent' => 0,
        ]);
        $this->tokens->createAplikaceToken($this->account->id);
        $this->tokens->createAplikaceToken($this->account->id);
    }

    public function testFormForEveryRole(): void {
        foreach ($this->scenario->actors as $actor) {
            $page = $this->presenters->ui($actor->id, 'ZmenaHesla', ['id' => $this->scenario->member->id]);
            $html = DomQuery::fromHtml($page->html);
            Assert::true($html->has('.navbar-account a .fa-key'));
            Assert::contains($actor->nick, strip_tags($page->html));
            Assert::contains('UID ' . $actor->id, $page->html);
            Assert::contains('12 až 50', $page->html);
            $form = 'form[method="post"] input[type="password"]';
            Assert::count(1, $html->find($form . '[autocomplete="current-password"]'));
            Assert::count(2, $html->find($form . '[autocomplete="new-password"]'));
            Assert::false($html->has($form . '[maxlength]'));
        }
    }

    public function testRequiresLoginAndProtectedPost(): void {
        $before = $this->scenario->snapshot();
        $data = $this->data('krátké', 'platné nové heslo');
        Assert::exception(fn () => $this->presenters->ui($this->scenario->member->id, 'ZmenaHesla', [], 'POST', $data), AuthenticationException::class);
        $this->presenters->ui($this->account->id, 'ZmenaHesla', ['do' => 'hesloForm-submit'] + $data);
        $this->presenters->ui($this->account->id, 'ZmenaHesla', [], 'POST', $data, sameSite: false);
        Assert::same($before, $this->scenario->snapshot());
    }

    public function testFailuresHaveNoSideEffects(): void {
        $before = $this->scenario->snapshot();
        $valid = 'platné nové heslo';
        foreach ([
            ['test-only', $valid, $valid, 'Současné heslo není správné'],
            ['krátké', str_repeat('ž', 11), str_repeat('ž', 11), '12 až 50'],
            ['krátké', str_repeat('a', 50) . ' ', str_repeat('a', 50) . ' ', '12 až 50'],
            ['krátké', $valid, $valid . ' ', 'neshodují'],
            ['krátké', $valid . '🔑', $valid . '🔑', 'nepodporované znaky'],
        ] as [$current, $new, $again, $error]) {
            $data = ['znovu' => $again] + $this->data($current, $new);
            $result = $this->presenters->ui($this->account->id, 'ZmenaHesla', [], 'POST', $data);
            Assert::contains($error, $result->html);
            Assert::notContains($new, $result->html);
            Assert::same($before, $this->scenario->snapshot());
        }
    }

    public function testLimitsAndSamePassword(): void {
        $current = 'krátké';
        $max = ' ' . str_repeat('ě', 49);
        foreach ([str_repeat('a', 12), $max, $max] as $new) {
            $this->tokens->createAplikaceToken($this->account->id);
            $result = $this->presenters->ui($this->account->id, 'ZmenaHesla', [], 'POST', $this->data($current, $new));
            Assert::same(303, $result->status);
            Assert::same($this->account->id, (int) $result->identity?->getId());
            Assert::same(['success'], $result->flashTypes);
            $this->assertStored($this->account->id, $new);
            Assert::same(0, $this->database->table('AplikaceToken')->count('*'));
            $current = $new;
        }
        Assert::count(3, $this->mailer->messages);
        Assert::same(3, $this->database->table('Log')->count('*'));
        $before = $this->scenario->snapshot();
        $stale = $this->presenters->ui($this->account->id, 'ZmenaHesla', [], 'POST', $this->data('krátké', 'platné nové heslo'));
        Assert::contains('Současné heslo není správné', $stale->html);
        Assert::same($before, $this->scenario->snapshot());
    }

    public function testAdminCannotTargetAnotherUser(): void {
        $admin = $this->scenario->actors['ownSo'];
        $old = 'původní heslo';
        $new = 'nové heslo správce';
        $admin->update(['heslo_strong_hash' => $this->users->generateStrongHash($old), 'email2' => 'secondary@example.invalid']);
        $this->tokens->createAplikaceToken($admin->id);
        $this->tokens->createAplikaceToken($admin->id);
        $foreign = ['id' => $this->account->id, 'uid' => $this->account->id];
        $before = $this->scenario->snapshot();
        $denied = $this->presenters->ui($admin->id, 'ZmenaHesla', $foreign, 'POST', $foreign + $this->data('krátké', $new));
        Assert::contains('Současné heslo není správné', $denied->html);
        Assert::same($before, $this->scenario->snapshot());

        $result = $this->presenters->ui($admin->id, 'ZmenaHesla', $foreign, 'POST', $foreign + $this->data($old, $new));
        Assert::same(303, $result->status);
        $this->assertStored($admin->id, $new, 1);
        Assert::equal($this->account->toArray(), $this->requireRow($this->users->find($this->account->id))->toArray());
        Assert::same([$this->account->id, $this->account->id], $this->database->table('AplikaceToken')->fetchPairs(null, 'Uzivatel_id'));

        Assert::same(1, $this->database->table('Log')->count('*'));
        $log = $this->requireRow($this->database->table('Log')->fetch());
        Assert::same('Uzivatel', $log->tabulka);
        Assert::same($admin->id, (int) $log->tabulka_id);
        Assert::same($admin->id, $log->Uzivatel_id);
        Assert::same('Uzivatel.zmena_hesla', $log->sloupec);
        Assert::null($log->puvodni_hodnota);
        Assert::null($log->nova_hodnota);
        Assert::count(1, $this->mailer->messages);
        $message = $this->mailer->messages[0];
        Assert::same([$admin->email => null], $message->getHeader('To'));
        Assert::null($message->getHeader('Cc'));
        Assert::null($message->getHeader('Bcc'));
        Assert::contains('Změna hesla', $message->getSubject() ?? '');
        Assert::same('127.0.0.1', $log->ip_adresa);
        Assert::contains('z IP adresy ' . $log->ip_adresa, $message->getBody());
        Assert::contains('Pokud jste heslo neměnili, obraťte se ihned na představenstvo družstva.', $message->getBody());
        Assert::notContains('mobilní aplikac', $message->getBody());
        $history = $this->requireRow($this->database->table('Komunikace')->fetch());
        Assert::same($admin->id, $history->Uzivatel_id);
        Assert::same($message->getBody(), $history->text);
        foreach ([$old, $new] as $password) {
            foreach ([$password, $this->users->generateStrongHash($password), $this->users->generateWeakHash($password)] as $secret) {
                Assert::notContains($secret, $message->getSubject() . $message->getBody());
            }
        }
    }

    public function testNotificationWithoutRemoteAddress(): void {
        $account = $this->database->fetch('SELECT id, email FROM Uzivatel WHERE id = ?', $this->account->id);
        Assert::true($account !== null);
        $this->container->getByType(MailService::class)->oznamZmenuHesla($account, null);
        Assert::contains('IP adresa nebyla dostupná.', $this->mailer->messages[0]->getBody());
    }

    public function testMailFailureDoesNotUndoChange(): void {
        $this->mailer->failure = new SendException('Offline');
        $this->assertChangeWithoutEmail();
    }

    public function testInvalidPrimaryAddressDoesNotUseSecondary(): void {
        $this->account->update(['email' => 'invalid']);
        $this->assertChangeWithoutEmail();
    }

    private function assertChangeWithoutEmail(): void {
        $new = 'platné nové heslo';
        $result = $this->presenters->ui($this->account->id, 'ZmenaHesla', [], 'POST', $this->data('krátké', $new));
        Assert::same(['success', 'warning'], $result->flashTypes);
        $this->assertStored($this->account->id, $new);
        Assert::same([], $this->mailer->messages);
        Assert::same(0, $this->database->table('Komunikace')->count('*'));
        Assert::same(1, $this->database->table('Log')->count('*'));
    }

    private function assertStored(int $uid, string $password, int $registrationFlag = 0): void {
        $user = $this->requireRow($this->users->find($uid));
        Assert::same($password, $user->heslo);
        Assert::same($this->users->generateWeakHash($password), $user->heslo_hash);
        Assert::same($this->users->generateStrongHash($password), $user->heslo_strong_hash);
        Assert::same($registrationFlag, $user->regform_downloaded_password_sent);
    }

    /** @return array<string, string> */
    private function data(string $current, string $new): array {
        return ['_do' => 'hesloForm-submit', 'soucasne' => $current, 'nove' => $new, 'znovu' => $new];
    }
}

(new PasswordChangePresenterTest())->run();
