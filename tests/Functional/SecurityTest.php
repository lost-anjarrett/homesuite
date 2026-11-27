<?php

namespace App\Tests\Functional;

use App\Entity\User;

final class SecurityTest extends AppWebTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/menu/');

        self::assertResponseRedirects('/login');
    }

    public function testLoginWithLegacyArgon2iHashWorksAndRehashes(): void
    {
        $user = $this->createUser('legacy@example.com');
        // Hash format produced by the Symfony 4.3 app (argon2i encoder)
        $user->setPassword(password_hash('secret123', \PASSWORD_ARGON2I));
        $this->em()->flush();

        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['email' => 'legacy@example.com', 'password' => 'secret123']);

        self::assertResponseRedirects('/');
        $this->em()->clear();
        $reloaded = $this->em()->find(User::class, $user->getId());
        self::assertStringNotContainsString('$argon2i$', $reloaded->getPassword(), 'password is upgraded on login');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->createUser('someone@example.com');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['email' => 'someone@example.com', 'password' => 'nope']);
        $this->client->followRedirect();

        self::assertSelectorExists('.flash--error');
    }

    public function testDeactivatedUserCannotLogIn(): void
    {
        $user = $this->createUser('gone@example.com');
        $user->setActive(false);
        $this->em()->flush();

        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['email' => 'gone@example.com', 'password' => 'secret123']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'deactivated');
    }

    public function testUserWithoutHouseIsSentToHouseCreationThenHome(): void
    {
        $user = $this->createUser('new@example.com', houseName: null);
        $this->client->loginUser($user);

        $this->client->request('GET', '/freezer/');
        self::assertResponseRedirects('/new-house');

        $this->client->followRedirect();
        $this->client->submitForm('Create my house', ['name[name]' => 'My new house']);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'My new house');
    }
}
