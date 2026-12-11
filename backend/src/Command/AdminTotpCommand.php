<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:admin-totp', description: 'Set up (or reset) two-factor login for an admin user')]
class AdminTotpCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TotpAuthenticatorInterface $totpAuthenticator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Admin email');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');

        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if (null === $user) {
            $io->error(\sprintf('No user "%s".', $email));

            return Command::FAILURE;
        }

        // A fresh secret every run: this is also the lost-phone recovery path.
        $user->setTotpSecret($this->totpAuthenticator->generateSecret());
        $this->entityManager->flush();

        $io->success(\sprintf('Two-factor login is set up for "%s".', $email));
        $io->writeln([
            'Add it to your authenticator app (Aegis, 2FAS, 1Password, ...) by typing in this key:',
            '',
            '    '.$user->getTotpAuthenticationConfiguration()->getSecret(),
            '',
            'or by turning this URI into a QR code on your own machine (e.g. qrencode -t ansiutf8 \'<uri>\'):',
            '',
            '    '.$this->totpAuthenticator->getQRContent($user),
            '',
        ]);
        $io->note('Any authenticator entry from a previous run stops working now. Clear your terminal scrollback once it\'s saved.');

        return Command::SUCCESS;
    }
}
