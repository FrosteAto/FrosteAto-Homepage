<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;

final class UserTest extends TestCase
{
    public function testEveryUserHasRoleUserExactlyOnce(): void
    {
        self::assertSame(['ROLE_USER'], (new User())->setRoles([])->getRoles());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], (new User())->setRoles(['ROLE_ADMIN'])->getRoles());
        self::assertSame(['ROLE_USER'], array_values((new User())->setRoles(['ROLE_USER'])->getRoles()));
    }

    public function testIdentifiesByEmail(): void
    {
        $user = (new User())->setEmail('admin@example.com');

        self::assertSame('admin@example.com', $user->getUserIdentifier());
        self::assertSame('admin@example.com', $user->getTotpAuthenticationUsername());
    }

    public function testTwoFactorIsOffWithoutASecret(): void
    {
        $user = new User();

        self::assertFalse($user->isTotpAuthenticationEnabled());
        self::assertNull($user->getTotpAuthenticationConfiguration());
    }

    public function testTwoFactorUsesTheSettingsEveryAuthenticatorSupports(): void
    {
        $config = (new User())->setTotpSecret('JBSWY3DPEHPK3PXP')->getTotpAuthenticationConfiguration();

        self::assertNotNull($config);
        self::assertSame('JBSWY3DPEHPK3PXP', $config->getSecret());
        self::assertSame(TotpConfiguration::ALGORITHM_SHA1, $config->getAlgorithm());
        self::assertSame(30, $config->getPeriod());
        self::assertSame(6, $config->getDigits());
    }

    public function testClearingTheSecretTurnsTwoFactorOff(): void
    {
        $user = (new User())->setTotpSecret('JBSWY3DPEHPK3PXP')->setTotpSecret(null);

        self::assertFalse($user->isTotpAuthenticationEnabled());
    }

    public function testEraseCredentialsKeepsTheHash(): void
    {
        $user = (new User())->setPassword('$2y$hash');
        $user->eraseCredentials();

        self::assertSame('$2y$hash', $user->getPassword());
    }
}
