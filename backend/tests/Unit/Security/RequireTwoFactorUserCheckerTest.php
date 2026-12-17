<?php

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\RequireTwoFactorUserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class RequireTwoFactorUserCheckerTest extends TestCase
{
    public function testRefusesAnAdminWithoutTwoFactorAfterThePasswordCheck(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('Two-factor login isn\'t set up');

        (new RequireTwoFactorUserChecker())->checkPostAuth((new User())->setEmail('a@example.com'));
    }

    public function testLetsAnAdminWithTwoFactorThrough(): void
    {
        $this->expectNotToPerformAssertions();

        (new RequireTwoFactorUserChecker())->checkPostAuth((new User())->setTotpSecret('JBSWY3DPEHPK3PXP'));
    }

    public function testSaysNothingBeforeThePasswordIsChecked(): void
    {
        $this->expectNotToPerformAssertions();

        // Otherwise a stranger could learn which accounts lack 2FA.
        (new RequireTwoFactorUserChecker())->checkPreAuth(new User());
    }

    public function testIgnoresOtherUserTypes(): void
    {
        $this->expectNotToPerformAssertions();

        (new RequireTwoFactorUserChecker())->checkPostAuth(new InMemoryUser('x', 'y'));
    }
}
