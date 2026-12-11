<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuses to log in any account that hasn't set up two-factor login, so a
 * password alone is never enough. Runs after the password check, so only
 * someone who already knows the password learns why.
 */
class RequireTwoFactorUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && !$user->isTotpAuthenticationEnabled()) {
            throw new CustomUserMessageAccountStatusException('Two-factor login isn\'t set up for this account yet. Run app:admin-totp on the server first.');
        }
    }
}
