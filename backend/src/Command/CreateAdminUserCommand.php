<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\PasswordStrength;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:create-admin-user', description: 'Create (or reset the password of) an admin user for the /admin panel')]
class CreateAdminUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            // No password argument on purpose: an argument lands in shell
            // history and is visible in `ps` while the command runs.
            ->addArgument('email', InputArgument::REQUIRED, 'Admin email (used to log in)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');
        $password = (string) $io->askHidden('Password');
        if ($password !== (string) $io->askHidden('Repeat password')) {
            $io->error('The passwords don\'t match.');

            return Command::FAILURE;
        }

        $violations = $this->validator->validate($password, new PasswordStrength(minScore: PasswordStrength::STRENGTH_STRONG));
        if (\count($violations) > 0) {
            $io->error('Too weak: use a long random passphrase from a password manager.');

            return Command::FAILURE;
        }

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email])
            ?? new User();

        $user->setEmail($email);
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(sprintf('Admin user "%s" is ready.', $email));
        if (!$user->isTotpAuthenticationEnabled()) {
            $io->note(sprintf('Login needs two-factor first: run app:admin-totp %s', $email));
        }

        return Command::SUCCESS;
    }
}
