<?php

namespace App\Command;

use App\Entity\User;
use App\Form\NewPasswordType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * The only way to create an account without an invitation: the very first one, or an admin.
 */
#[AsCommand(name: 'app:user:create', description: 'Create an account (asks for the password)')]
final class CreateUserCommand
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Email address, used to log in')] string $email,
        #[Option(description: 'Grant the super-admin role')] bool $admin = false,
        #[Option(description: 'First name shown in the app')] ?string $name = null,
        #[Option(description: 'Interface language: fr or en')] string $locale = 'fr',
    ): int {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Invalid email address.');

            return Command::INVALID;
        }
        if ($this->users->findOneBy(['email' => $email]) !== null) {
            $io->error("An account already exists for $email.");

            return Command::FAILURE;
        }
        if (!\in_array($locale, User::LOCALES, true)) {
            $io->error('Language must be one of: '.implode(', ', User::LOCALES));

            return Command::INVALID;
        }

        $password = (string) $io->askHidden('Password', static function (?string $value): string {
            if (mb_strlen((string) $value) < NewPasswordType::MIN_LENGTH) {
                throw new \RuntimeException(sprintf('At least %d characters.', NewPasswordType::MIN_LENGTH));
            }

            return (string) $value;
        });

        $user = (new User())->setEmail($email)->setName($name)->setLocale($locale);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        if ($admin) {
            $user->setRoles(['ROLE_ADMIN']);
        }
        $this->manager->persist($user);
        $this->manager->flush();

        $io->success(sprintf('Account %s created%s. On first login it will be asked to create its house.', $email, $admin ? ' (admin)' : ''));

        return Command::SUCCESS;
    }
}
