<?php

namespace App\Tests\Integration;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\AppKernelTestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

final class UserRepositoryTest extends AppKernelTestCase
{
    public function testSavesAnUpgradedHash(): void
    {
        $user = $this->admin();

        static::getContainer()->get(UserRepository::class)->upgradePassword($user, 'new-hash');

        self::assertSame('new-hash', $this->reload(User::class, $user->getId())->getPassword());
    }

    public function testRefusesOtherUserTypes(): void
    {
        $this->expectException(UnsupportedUserException::class);

        static::getContainer()->get(UserRepository::class)->upgradePassword(
            $this->createStub(PasswordAuthenticatedUserInterface::class),
            'hash',
        );
    }

    public function testEmailsAreUnique(): void
    {
        $this->admin('same@example.com');

        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $this->admin('same@example.com');
    }
}
