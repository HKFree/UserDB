<?php

declare(strict_types=1);

namespace Test;

use App\Model\Authenticator;
use App\Model\HkfIdentity;
use Nette\Database\Table\ActiveRow;
use Nette\Security\AuthenticationException;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

final class AuthenticatorDatabaseTest extends DatabaseTestCase
{
    /** @var array<string, mixed> */
    private array $savedServer;
    private ActiveRow $area;
    private ActiveRow $member;
    private Authenticator $authenticator;

    protected function setUp(): void {
        parent::setUp();
        $this->savedServer = $_SERVER;
        $this->area = $this->fixtures->area();
        $ap = $this->fixtures->ap($this->area->id);
        $this->member = $this->fixtures->member($ap->id);
        $_SERVER['HTTP_GIVENNAME'] = 'Header-' . $this->member->nick;
        unset($_SERVER['HTTP_INITIALS']);
        $this->authenticator = $this->container->getByType(Authenticator::class);
    }

    protected function tearDown(): void {
        $_SERVER = $this->savedServer;
        parent::tearDown();
    }

    /** @return array<string, array{?string}> */
    public function initialsCases(): array {
        return [
            'without initials' => [null],
            'with initials' => ['ignored'],
        ];
    }

    /** @dataProvider initialsCases */
    public function testActiveAreaAndGlobalRoles(?string $initials): void {
        $this->fixtures->role($this->member->id, 'SO', $this->area->id, until: null);
        $this->fixtures->role($this->member->id, 'VV');
        if ($initials !== null) {
            $_SERVER['HTTP_INITIALS'] = $initials;
        }

        $identity = $this->authenticator->authenticate([$this->member->id, null]);
        Assert::type(HkfIdentity::class, $identity);
        Assert::same($this->member->id, $identity->getUid());
        Assert::same('Header-' . $this->member->nick, $identity->getNick());
        Assert::same(['nick' => 'Header-' . $this->member->nick], $identity->getData());
        $roles = $identity->getRoles();
        sort($roles);
        Assert::same(['SO-' . $this->area->id, 'VV'], $roles);
    }

    public function testConfiguredIdentityNeedsOnlyIdAndName(): void {
        $this->fixtures->role($this->member->id, 'VV');
        unset($_SERVER['HTTP_GIVENNAME']);
        $authenticator = new Authenticator([
            'userID' => (string) $this->member->id,
            'userName' => 'Configured identity',
        ], $this->database);
        $identity = $authenticator->authenticate(['DBG', null]);
        Assert::same($this->member->id, $identity->getUid());
        Assert::same(['VV'], $identity->getRoles());
        Assert::same('Configured identity', $identity->getNick());
        Assert::same(['nick' => 'Configured identity'], $identity->getData());
    }

    public function testInactiveRolesAreIgnored(): void {
        $this->fixtures->role($this->member->id, 'SO', $this->area->id);
        $this->fixtures->role($this->member->id, 'VV', until: '2001-01-01');
        $this->fixtures->role($this->member->id, 'TECH', from: '2090-01-01');

        $identity = $this->authenticator->authenticate([$this->member->id, null]);
        Assert::same(['SO-' . $this->area->id], $identity->getRoles());
    }

    /** @return list<array{bool, bool}> */
    public function inactiveRoleCases(): array {
        return [
            [true, false],
            [false, true],
            [true, true],
        ];
    }

    /** @dataProvider inactiveRoleCases */
    public function testOnlyInactiveRolesAreRejected(bool $expired, bool $future): void {
        if ($expired) {
            $this->fixtures->role($this->member->id, 'SO', $this->area->id, until: '2001-01-01');
        }
        if ($future) {
            $this->fixtures->role($this->member->id, 'VV', from: '2090-01-01');
        }
        Assert::exception(
            fn () => $this->authenticator->authenticate([$this->member->id, null]),
            AuthenticationException::class,
            'User not allowed.',
        );
    }

    public function testMissingGivenNameIsRejected(): void {
        $this->fixtures->role($this->member->id, 'VV');
        unset($_SERVER['HTTP_GIVENNAME']);

        Assert::exception(
            fn () => $this->authenticator->authenticate([$this->member->id, null]),
            AuthenticationException::class,
            'User attributes not provided.',
        );
    }

    public function testEmptyUserIdIsRejected(): void {
        foreach ([null, '', 0, '0'] as $id) {
            Assert::exception(
                fn () => $this->authenticator->authenticate([$id, null]),
                AuthenticationException::class,
                'User not found.',
            );
        }
        Assert::exception(fn () => $this->authenticator->authenticate(['00', null]), AuthenticationException::class, 'User not allowed.');
    }
}

(new AuthenticatorDatabaseTest())->run();
