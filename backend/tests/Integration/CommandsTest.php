<?php

namespace App\Tests\Integration;

use App\Entity\User;
use App\Tests\Support\AppKernelTestCase;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CommandsTest extends AppKernelTestCase
{
    private function command(string $name): CommandTester
    {
        return new CommandTester((new Application(self::$kernel))->find($name));
    }

    private function user(string $email): ?User
    {
        $this->em()->clear();

        return $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testCreatesAnAdmin(): void
    {
        $tester = $this->command('app:create-admin-user');

        $tester->setInputs([self::ADMIN_PASSWORD, self::ADMIN_PASSWORD]);
        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'new@example.com']));

        $user = $this->user('new@example.com');
        self::assertNotNull($user);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::ADMIN_PASSWORD));
        self::assertStringContainsString('run app:admin-totp new@example.com', $tester->getDisplay(), 'it says 2FA is still needed');
    }

    public function testNeverEchoesThePassword(): void
    {
        $tester = $this->command('app:create-admin-user');
        $tester->setInputs([self::ADMIN_PASSWORD, self::ADMIN_PASSWORD]);

        $tester->execute(['email' => 'new@example.com']);

        self::assertStringNotContainsString(self::ADMIN_PASSWORD, $tester->getDisplay());
    }

    public function testResetsAnExistingAdminsPasswordWithoutDuplicating(): void
    {
        $existing = $this->admin('admin@example.com');
        $tester = $this->command('app:create-admin-user');
        $newPassword = 'another long passphrase for the test 99?';

        $tester->setInputs([$newPassword, $newPassword]);
        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'admin@example.com']));

        self::assertCount(1, $this->em()->getRepository(User::class)->findAll());
        $user = $this->user('admin@example.com');
        self::assertSame($existing->getId(), $user->getId());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $newPassword));
        self::assertTrue($user->isTotpAuthenticationEnabled(), 'a password reset keeps 2FA');
        self::assertStringNotContainsString('app:admin-totp', $tester->getDisplay());
    }

    public function testRefusesMismatchedPasswords(): void
    {
        $tester = $this->command('app:create-admin-user');

        $tester->setInputs([self::ADMIN_PASSWORD, self::ADMIN_PASSWORD.'x']);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'new@example.com']));
        self::assertNull($this->user('new@example.com'));
    }

    public function testRefusesAWeakPassword(): void
    {
        $tester = $this->command('app:create-admin-user');

        $tester->setInputs(['password123', 'password123']);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'new@example.com']));
        self::assertStringContainsString('Too weak', $tester->getDisplay());
        self::assertNull($this->user('new@example.com'));
    }

    public function testSetsUpTwoFactor(): void
    {
        $this->admin(withTwoFactor: false);
        $tester = $this->command('app:admin-totp');

        self::assertSame(Command::SUCCESS, $tester->execute(['email' => 'admin@example.com']));

        $user = $this->user('admin@example.com');
        self::assertTrue($user->isTotpAuthenticationEnabled());
        $secret = $user->getTotpAuthenticationConfiguration()->getSecret();
        $display = $tester->getDisplay();
        self::assertStringContainsString($secret, $display);
        self::assertStringContainsString('otpauth://totp/', $display);
        self::assertStringContainsString('issuer=frosteato.com', $display);
        self::assertMatchesRegularExpression('/^\d{6}$/', TOTP::createFromSecret($secret)->now(), 'the secret works in an authenticator');
    }

    public function testEveryRunIssuesAFreshSecret(): void
    {
        $this->admin();
        $tester = $this->command('app:admin-totp');

        $tester->execute(['email' => 'admin@example.com']);

        $secret = $this->user('admin@example.com')->getTotpAuthenticationConfiguration()->getSecret();
        self::assertNotSame(self::TOTP_SECRET, $secret, 'lost-phone recovery: the old app entry stops working');
        self::assertGreaterThanOrEqual(26, \strlen($secret), 'at least 128 bits');
    }

    public function testTwoFactorForAnUnknownUserFails(): void
    {
        $tester = $this->command('app:admin-totp');

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'nobody@example.com']));
        self::assertStringContainsString('No user "nobody@example.com"', $tester->getDisplay());
    }
}
