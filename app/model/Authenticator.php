<?php

namespace App\Model;

use Nette;
use Nette\Utils\DateTime;
use Nette\Security;

/**
 * Users authenticator.
 */
class Authenticator implements Security\IAuthenticator
{
    protected Nette\Database\Explorer $context;
    /** @var false|array{userID: int|string, userName: string} */
    private bool|array $fakeUser;

    /** @param false|array{userID: int|string, userName: string} $fakeUser */
    public function __construct(bool|array $fakeUser, Nette\Database\Explorer $ctx) {
        $this->context = $ctx;
        $this->fakeUser = $fakeUser;
    }

    /**
     * Performs an authentication.
     * @param array{int|string|null, string|null} $credentials
     * @throws Nette\Security\AuthenticationException
     */
    public function authenticate(array $credentials): HkfIdentity {
        [$userID] = $credentials;
        if (in_array($userID, [null, 0, '', '0'], true)) {
            throw new Nette\Security\AuthenticationException('User not found.');
        }
        if ((bool) $this->fakeUser) {
            $userID = $this->fakeUser["userID"];
            $nick = $this->fakeUser["userName"];
        } elseif (isset($_SERVER['HTTP_GIVENNAME'])) {
            $nick = $_SERVER['HTTP_GIVENNAME'];
        } else {
            throw new Nette\Security\AuthenticationException('User attributes not provided.');
        }
        $date = new DateTime();
        $spravcepro = $this->context->table("SpravceOblasti")->where('Uzivatel_id', $userID)->fetchAll();
        $roles = [];
        foreach ($spravcepro as $key => $value) {
            if ($value->od->getTimestamp() < $date->getTimestamp() && ($value->do === null || $value->do->getTimestamp() > $date->getTimestamp())) {
                $typ = $value->ref('TypSpravceOblasti', 'TypSpravceOblasti_id');
                $oblast = $value->ref('Oblast', 'Oblast_id');
                if ($typ === null || ($value->Oblast_id !== null && $oblast === null)) {
                    continue;
                }
                $roles[] = $oblast !== null ? $typ->text."-".$oblast->id : $typ->text;
            }
        }

        if (count($roles) < 1) {
            throw new Nette\Security\AuthenticationException('User not allowed.');
        }

        return new HkfIdentity($userID, $roles, $nick);
    }
}
