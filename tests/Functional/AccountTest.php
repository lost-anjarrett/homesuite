<?php

namespace App\Tests\Functional;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * Password reset, profile, admin, account creation command.
 */
final class AccountTest extends AppWebTestCase
{
    public function testForgottenPasswordIsResetFromTheEmailLink(): void
    {
        $user = $this->createUser('me@example.com');

        $this->client->request('GET', '/login');
        $this->client->clickLink('Forgot your password?');
        $this->client->submitForm('Send the link', ['email_field[email]' => 'ME@example.com']);
        self::assertResponseRedirects('/reset-password/check-email');
        self::assertEmailCount(1);

        preg_match('~https?://[^"]+(/reset-password/reset/[^"]+)~', $this->mail()->getHtmlBody(), $match);
        $this->client->request('GET', html_entity_decode($match[1]));
        // The token leaves the URL right away
        self::assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();

        $this->client->submitForm('Save the password', [
            'form[plainPassword][first]' => 'brand new password',
            'form[plainPassword][second]' => 'brand new password',
        ]);
        self::assertResponseRedirects('/login');

        $this->client->followRedirect();
        $this->client->submitForm('Sign in', ['email' => 'me@example.com', 'password' => 'brand new password']);
        self::assertResponseRedirects('/');

        // Used once only
        $this->client->request('GET', html_entity_decode($match[1]));
        $this->client->followRedirect();
        self::assertResponseRedirects('/reset-password');
    }

    public function testUnknownEmailGetsTheSameAnswerAndNoEmail(): void
    {
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Send the link', ['email_field[email]' => 'nobody@example.com']);

        self::assertResponseRedirects('/reset-password/check-email');
        self::assertEmailCount(0);
    }

    public function testProfileNameAndLanguage(): void
    {
        $user = $this->createUser('me@example.com');
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->client->submitForm('Enregistrer', ['profile[name]' => 'Camille', 'profile[locale]' => 'en']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'My profile');
        $this->em()->clear();
        self::assertSame('Camille', $this->em()->find(User::class, $user->getId())->getName());
    }

    public function testChangePasswordNeedsTheCurrentOne(): void
    {
        $user = $this->createUser('me@example.com', password: 'secret123');
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->client->submitForm('password_submit', [
            'password[currentPassword]' => 'wrong',
            'password[plainPassword][first]' => 'another password',
            'password[plainPassword][second]' => 'another password',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Mot de passe actuel incorrect');

        $this->client->submitForm('password_submit', [
            'password[currentPassword]' => 'secret123',
            'password[plainPassword][first]' => 'another password',
            'password[plainPassword][second]' => 'another password',
        ]);
        self::assertResponseRedirects('/profile');

        $this->em()->clear();
        self::assertTrue(password_verify('another password', $this->em()->find(User::class, $user->getId())->getPassword()));
    }

    public function testEmailChangeIsConfirmedByALinkSentToTheNewAddress(): void
    {
        $user = $this->createUser('me@example.com', password: 'secret123');
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->client->submitForm('email_submit', ['email[newEmail]' => 'new@example.com', 'email[currentPassword]' => 'secret123']);
        self::assertResponseRedirects('/profile');
        self::assertSame('new@example.com', $this->mail()->getTo()[0]->getAddress());

        // Not changed until confirmed
        $this->em()->clear();
        self::assertSame('me@example.com', $this->em()->find(User::class, $user->getId())->getEmail());

        preg_match('~href="(https?://[^"]+/profile/email/confirm[^"]+)"~', $this->mail()->getHtmlBody(), $match);
        $url = html_entity_decode($match[1]);

        // A tampered link is refused
        $this->client->request('GET', str_replace('new%40example.com', 'evil%40example.com', $url));
        $this->em()->clear();
        self::assertSame('me@example.com', $this->em()->find(User::class, $user->getId())->getEmail());

        $this->client->request('GET', $url);
        $this->em()->clear();
        self::assertSame('new@example.com', $this->em()->find(User::class, $user->getId())->getEmail());
    }

    public function testAdminPagesAreForAdminsOnly(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminDeactivatesAnAccountButNotTheirOwn(): void
    {
        $admin = $this->createUser('admin@example.com');
        $admin->setRoles(['ROLE_ADMIN']);
        $other = $this->createUser('other@example.com', 'Other');
        $this->em()->flush();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/admin');
        self::assertSelectorTextContains('main', 'other@example.com');
        self::assertCount(0, $crawler->filter("form[action='/admin/user/{$admin->getId()}/active']"));

        $this->client->submit($crawler->filter("form[action='/admin/user/{$other->getId()}/active']")->form());
        $this->em()->clear();
        self::assertFalse($this->em()->find(User::class, $other->getId())->isActive());
    }

    public function testCreateUserCommand(): void
    {
        $application = new Application(self::$kernel ?? self::bootKernel());
        $tester = new CommandTester($application->find('app:user:create'));
        $tester->setInputs(['a long password']);

        $tester->execute(['email' => 'First@Example.com', '--admin' => true, '--name' => 'Me']);

        $tester->assertCommandIsSuccessful();
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'first@example.com']);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertTrue(password_verify('a long password', $user->getPassword()));
    }

    public function testLoginIsThrottled(): void
    {
        $email = uniqid('throttle', true).'@example.com';
        $this->createUser($email);

        for ($i = 0; $i < 6; ++$i) {
            $this->client->request('GET', '/login');
            $this->client->submitForm('Sign in', ['email' => $email, 'password' => 'wrong']);
        }
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Too many');
    }

    private function mail(): Email
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
