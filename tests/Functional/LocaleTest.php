<?php

namespace App\Tests\Functional;

use App\Entity\User;

final class LocaleTest extends AppWebTestCase
{
    public function testFrenchByDefault(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $this->client->request('GET', '/');

        self::assertSelectorTextContains('.tabbar', 'Congélateur');
        self::assertSelectorExists('html[lang=fr]');
    }

    public function testEachUserGetsTheirLanguage(): void
    {
        $user = $this->createUser('me@example.com');
        $user->setLocale('en');
        $this->em()->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/');

        self::assertSelectorTextContains('.tabbar', 'Freezer');
        self::assertSelectorExists('html[lang=en]');
    }

    public function testSwitchLanguageFromTheHousePage(): void
    {
        $user = $this->createUser('me@example.com');
        $this->client->loginUser($user);

        $this->client->request('GET', '/');
        $this->client->submitForm('English');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.tabbar', 'Freezer');
        $this->em()->clear();
        self::assertSame('en', $this->em()->find(User::class, $user->getId())->getLocale());
    }

    public function testUnknownLanguageIsIgnored(): void
    {
        $user = $this->createUser('me@example.com');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/');
        $token = $crawler->filter('form[action="/settings/locale"] input[name=_token]')->attr('value');
        $this->client->request('POST', '/settings/locale', ['locale' => 'xx', '_token' => $token]);

        $this->em()->clear();
        self::assertSame('fr', $this->em()->find(User::class, $user->getId())->getLocale());
    }

    public function testLoginPageFollowsTheBrowserLanguage(): void
    {
        $this->client->request('GET', '/login', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9,en;q=0.5']);
        self::assertSelectorTextContains('button[type=submit]', 'Se connecter');

        $this->client->request('GET', '/login', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);
        self::assertSelectorTextContains('button[type=submit]', 'Sign in');
    }

    public function testRenameHouseAndFreezer(): void
    {
        $user = $this->createUser('me@example.com', 'Casa de Popol');
        $freezer = $this->createFreezer($user->getHouse());
        $this->client->loginUser($user);

        $this->client->request('GET', '/');
        $this->client->submitForm('Renommer', ['house[name]' => 'Chez nous']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Chez nous');

        $this->client->request('GET', "/freezer/{$freezer->getId()}/racks");
        $this->client->submitForm('rename-freezer', ['freezer[name]' => 'Grand congélo']);
        $this->client->request('GET', "/freezer/{$freezer->getId()}");
        self::assertSelectorTextContains('h1', 'Grand congélo');

        // Empty name refused, old name kept
        $this->client->request('GET', '/');
        $this->client->submitForm('Renommer', ['house[name]' => '']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Chez nous');
        self::assertSelectorExists('.flash--error');
    }

    public function testNewHouseComesWithAFreezer(): void
    {
        $this->client->loginUser($this->createUser('new@example.com', houseName: null));

        $this->client->request('GET', '/new-house');
        $this->client->submitForm('Créer ma maison', ['name[name]' => 'Casa']);
        $this->client->request('GET', '/freezer/');
        $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'Congélateur');
        self::assertSelectorTextContains('.segmented', 'Tiroir 1');
    }
}
