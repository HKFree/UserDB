<?php

declare(strict_types=1);

namespace App\Model;

use Nette\Security\Identity;

/**
 * Class HkfIdentity
 * @author Pavel Kriz <pavkriz@hkfree.org>
 *
 * Type-hinted non-magic API to logged user identity
 *
 * Direct properties for backward compatibility (may be removed later):
 * @property mixed $nick
 */
class HkfIdentity extends Identity
{
    /** @param array<array-key, string> $roles */
    public function __construct(int|string $id, array $roles, string $nick) {
        parent::__construct($id, $roles, ['nick' => $nick]);
    }

    public function getUid(): int {
        return (int)$this->getId();
    }

    public function getNick(): string {
        return $this->getData()['nick'];
    }
}
