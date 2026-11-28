<?php

namespace App\Tests\Functional;

use App\Entity\House;
use App\Entity\Invitation;
use App\Entity\User;
use Symfony\Component\Mime\Email;

final class MembersTest extends AppWebTestCase
{
    public function testOwnerInvitesSomeoneByEmail(): void
    {
        $owner = $this->createUser('owner@example.com', 'Casa');
        $this->client->loginUser($owner);

        $this->client->request('GET', '/house/members');
        $this->client->submitForm("Envoyer l'invitation", ['house_invite[email]' => 'Partner@Example.com']);

        self::assertResponseRedirects('/house/members');
        self::assertEmailCount(1);
        $email = $this->mail();
        self::assertSame('partner@example.com', $email->getTo()[0]->getAddress());
        self::assertStringContainsString('Casa', $email->getSubject());
        self::assertMatchesRegularExpression('~/invitation/[A-Za-z0-9_-]{40,}~', $email->getHtmlBody());

        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'partner@example.com');
    }

    public function testOnlyTheOwnerManagesMembers(): void
    {
        $owner = $this->createUser('owner@example.com');
        $member = $this->createMember($owner->getHouse(), 'member@example.com');
        $this->client->loginUser($member);

        $this->client->request('GET', '/house/members');
        self::assertSelectorNotExists('form[action="/house/members/invite"]');

        $this->client->request('POST', '/house/members/invite', ['house_invite' => ['email' => 'x@example.com']]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', "/house/members/{$owner->getId()}/remove");
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', "/house/members/{$member->getId()}/owner");
        self::assertResponseStatusCodeSame(403);
        self::assertEmailCount(0);
    }

    public function testInvitingAMemberAgainIsRefused(): void
    {
        $owner = $this->createUser('owner@example.com');
        $this->createMember($owner->getHouse(), 'member@example.com');
        $this->client->loginUser($owner);

        $this->client->request('GET', '/house/members');
        $this->client->submitForm("Envoyer l'invitation", ['house_invite[email]' => 'member@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[action="/house/members/invite"]', 'fait déjà partie');
        self::assertEmailCount(0);
    }

    public function testNewPersonCreatesTheirAccountFromTheInvitation(): void
    {
        $owner = $this->createUser('owner@example.com', 'Casa');
        $link = $this->invite($owner, 'partner@example.com');
        $this->client->getCookieJar()->clear(); // the invitee is not logged in

        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[value="partner@example.com"][readonly]');

        $this->client->submitForm('Create my account', [
            'registration[name]' => 'Alex',
            'registration[plainPassword][first]' => 'long enough',
            'registration[plainPassword][second]' => 'long enough',
        ]);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Casa');
        self::assertSelectorTextContains('.habitants', 'Alex');

        // The link works once
        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404);

        // The new account can log in
        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['email' => 'partner@example.com', 'password' => 'long enough']);
        self::assertResponseRedirects('/');
    }

    public function testRegistrationChecksThePassword(): void
    {
        $link = $this->invite($this->createUser('owner@example.com'), 'partner@example.com');
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', $link, server: ['HTTP_ACCEPT_LANGUAGE' => 'fr']);
        $this->client->submitForm('Créer mon compte', [
            'registration[name]' => 'Alex',
            'registration[plainPassword][first]' => 'short',
            'registration[plainPassword][second]' => 'other',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'The two passwords are different');
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => 'partner@example.com']));
    }

    public function testExpiredOrCancelledInvitationIsRefused(): void
    {
        $owner = $this->createUser('owner@example.com');
        $link = $this->invite($owner, 'partner@example.com');

        $this->em()->getConnection()->executeStatement('UPDATE invitation SET expires_at = ?', [(new \DateTime('-1 hour'))->format('Y-m-d H:i:s')]);
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $link);

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('main', 'expired');
    }

    public function testExistingAccountWithoutHouseJoinsAfterLogin(): void
    {
        $owner = $this->createUser('owner@example.com', 'Casa');
        $partner = $this->createUser('partner@example.com', houseName: null);
        $link = $this->invite($owner, 'partner@example.com');

        // Anonymous: asked to log in first
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $link);
        self::assertSelectorTextContains('main', 'An account already exists');

        // Logged in: one click to join
        $this->client->loginUser($partner);
        $this->client->request('GET', $link);
        $this->client->submitForm('Rejoindre « Casa »');
        self::assertResponseRedirects('/');

        $this->em()->clear();
        self::assertSame($owner->getHouse()->getId(), $this->em()->find(User::class, $partner->getId())->getHouse()->getId());
    }

    public function testSomeoneAlreadyInAHouseMustLeaveItFirst(): void
    {
        $owner = $this->createUser('owner@example.com', 'Casa');
        $other = $this->createUser('other@example.com', 'Other house');
        $link = $this->invite($owner, 'other@example.com');

        $this->client->loginUser($other);
        $this->client->request('GET', $link);

        self::assertSelectorTextContains('main', 'Other house');
        $this->em()->clear();
        self::assertSame($other->getHouse()->getId(), $this->em()->find(User::class, $other->getId())->getHouse()->getId());
    }

    public function testOwnerRemovesAMemberAndHandsOverOwnership(): void
    {
        $owner = $this->createUser('owner@example.com');
        $houseId = $owner->getHouse()->getId();
        $alex = $this->createMember($owner->getHouse(), 'alex@example.com');
        $sam = $this->createMember($owner->getHouse(), 'sam@example.com');
        $this->client->loginUser($owner);

        $crawler = $this->client->request('GET', '/house/members');
        $this->client->submit($crawler->filter("form[action='/house/members/{$alex->getId()}/remove']")->form());
        self::assertResponseRedirects('/house/members');

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter("form[action='/house/members/{$sam->getId()}/owner']")->form());

        $this->em()->clear();
        self::assertNull($this->em()->find(User::class, $alex->getId())->getHouse(), 'removed, account kept');
        self::assertSame($sam->getId(), $this->em()->find(House::class, $houseId)->getOwner()->getId());
    }

    public function testRemovingRequiresCsrfToken(): void
    {
        $owner = $this->createUser('owner@example.com');
        $alex = $this->createMember($owner->getHouse(), 'alex@example.com');
        $this->client->loginUser($owner);

        $this->client->request('POST', "/house/members/{$alex->getId()}/remove", ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testMemberLeavesButOwnerMustHandOverFirst(): void
    {
        $owner = $this->createUser('owner@example.com');
        $alex = $this->createMember($owner->getHouse(), 'alex@example.com');

        $this->client->loginUser($owner);
        $this->client->request('GET', '/house/members');
        self::assertSelectorNotExists('form[action="/house/leave"]');

        $this->client->loginUser($alex);
        $this->client->request('GET', '/house/members');
        $this->client->submitForm('Quitter la maison');
        self::assertResponseRedirects('/new-house');

        $this->em()->clear();
        self::assertNull($this->em()->find(User::class, $alex->getId())->getHouse());
    }

    public function testHouseWithoutOwnerCanBeManagedByItsMembers(): void
    {
        $user = $this->createUser('me@example.com');
        $user->getHouse()->setOwner(null);
        $this->em()->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/house/members');

        self::assertSelectorExists('form[action="/house/members/invite"]');
    }

    public function testAnyMemberInvitesSomeoneToCreateTheirOwnHouse(): void
    {
        $owner = $this->createUser('owner@example.com', 'Casa');
        $member = $this->createMember($owner->getHouse(), 'member@example.com');
        $member->setName('Sam');
        $this->em()->flush();

        // A member who is not the owner can send this kind
        $this->client->loginUser($member);
        $this->client->request('GET', '/house/members');
        $this->client->submitForm('Inviter à créer sa maison', ['invite_new_house[email]' => 'friend@example.com']);
        self::assertResponseRedirects('/house/members');
        self::assertStringContainsString('Sam', $this->mail()->getSubject());
        preg_match('~https?://[^"]+(/invitation/[A-Za-z0-9_-]+)~', $this->mail()->getHtmlBody(), $match);

        // The friend opens the link: account first, then their own house
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $match[1]);
        self::assertSelectorTextContains('h1', 'Welcome to Homesuite');
        $this->client->submitForm('Create my account', [
            'registration[name]' => 'Lou',
            'registration[plainPassword][first]' => 'long enough',
            'registration[plainPassword][second]' => 'long enough',
        ]);
        self::assertResponseRedirects('/new-house');
        $this->client->followRedirect();
        $this->client->submitForm('Create my house', ['name[name]' => 'Chez Lou']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Chez Lou');

        // Who invited whom is kept
        $this->em()->clear();
        $friend = $this->em()->getRepository(User::class)->findOneBy(['email' => 'friend@example.com']);
        self::assertSame($member->getId(), $friend->getInvitedBy()->getId());
        self::assertTrue($friend->getHouse()->isOwnedBy($friend));
        self::assertNotSame($owner->getHouse()->getId(), $friend->getHouse()->getId());
        $invitation = $this->em()->getRepository(Invitation::class)->findOneBy(['email' => 'friend@example.com']);
        self::assertSame(Invitation::NEW_HOUSE, $invitation->getKind());
        self::assertSame($friend->getId(), $invitation->getAcceptedBy()->getId());

        // The inviter sees them
        $this->client->loginUser($this->em()->find(User::class, $member->getId()));
        $this->client->request('GET', '/house/members');
        self::assertSelectorTextContains('main', 'friend@example.com');
        self::assertSelectorTextContains('main', 'Chez Lou');
    }

    public function testHouseInvitationAlsoRecordsTheInviter(): void
    {
        $owner = $this->createUser('owner@example.com');
        $link = $this->invite($owner, 'partner@example.com');
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', $link);
        $this->client->submitForm('Create my account', [
            'registration[name]' => 'Alex',
            'registration[plainPassword][first]' => 'long enough',
            'registration[plainPassword][second]' => 'long enough',
        ]);

        $this->em()->clear();
        $partner = $this->em()->getRepository(User::class)->findOneBy(['email' => 'partner@example.com']);
        self::assertSame($owner->getId(), $partner->getInvitedBy()->getId());
        $invitation = $this->em()->getRepository(Invitation::class)->findOneBy(['email' => 'partner@example.com']);
        self::assertSame(Invitation::MEMBER, $invitation->getKind());
        self::assertSame($partner->getId(), $invitation->getAcceptedBy()->getId());
    }

    public function testNewHouseInvitationForAnExistingAccountIsRefused(): void
    {
        $me = $this->createUser('me@example.com');
        $this->createUser('known@example.com', 'Their house');
        $this->client->loginUser($me);

        $this->client->request('GET', '/house/members');
        $this->client->submitForm('Inviter à créer sa maison', ['invite_new_house[email]' => 'known@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[action="/invitations/new-house"]', 'déjà un compte');
        self::assertEmailCount(0);
    }

    public function testOnlyTheSenderCancelsANewHouseInvitation(): void
    {
        $sender = $this->createUser('sender@example.com');
        $this->client->loginUser($sender);
        $this->client->request('GET', '/house/members');
        $this->client->submitForm('Inviter à créer sa maison', ['invite_new_house[email]' => 'friend@example.com']);
        $invitation = $this->em()->getRepository(Invitation::class)->findOneBy(['email' => 'friend@example.com']);

        // Even the owner of the sender's house cannot cancel it
        $other = $this->createUser('other@example.com');
        $this->client->loginUser($other);
        $this->client->request('POST', "/house/invitation/{$invitation->getId()}/cancel", ['_token' => 'whatever']);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($sender);
        $crawler = $this->client->request('GET', '/house/members');
        $this->client->submit($crawler->filter("form[action='/house/invitation/{$invitation->getId()}/cancel']")->form());
        self::assertResponseRedirects('/house/members');
        $this->em()->clear();
        self::assertNull($this->em()->find(Invitation::class, $invitation->getId()));
    }

    public function testLoggedInUserOpeningANewHouseInvitationChangesNothing(): void
    {
        $sender = $this->createUser('sender@example.com');
        $this->client->loginUser($sender);
        $this->client->request('GET', '/house/members');
        $this->client->submitForm('Inviter à créer sa maison', ['invite_new_house[email]' => 'friend@example.com']);
        preg_match('~https?://[^"]+(/invitation/[A-Za-z0-9_-]+)~', $this->mail()->getHtmlBody(), $match);

        $me = $this->createUser('me@example.com', 'My house');
        $this->client->loginUser($me);
        $this->client->request('GET', $match[1]);

        self::assertSelectorTextContains('main', 'déjà un compte');
        $this->em()->clear();
        self::assertNull($this->em()->getRepository(Invitation::class)->findOneBy(['email' => 'friend@example.com'])->getAcceptedAt());
    }

    private function invite(User $owner, string $email): string
    {
        $this->client->loginUser($owner);
        $this->client->request('GET', '/house/members');
        $this->client->submitForm("Envoyer l'invitation", ['house_invite[email]' => $email]);
        self::assertResponseRedirects();

        preg_match('~https?://[^"]+(/invitation/[A-Za-z0-9_-]+)~', $this->mail()->getHtmlBody(), $match);

        return $match[1];
    }

    private function mail(): Email
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
