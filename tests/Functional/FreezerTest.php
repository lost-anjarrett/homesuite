<?php

namespace App\Tests\Functional;

use App\Entity\FreezerItem;

final class FreezerTest extends AppWebTestCase
{
    public function testOtherHouseCannotSeeOrChangeMyFreezer(): void
    {
        $me = $this->createUser('me@example.com', 'My house');
        $freezer = $this->createFreezer($me->getHouse());
        $item = $this->createItem($freezer, $me);

        $intruder = $this->createUser('intruder@example.com', 'Other house');
        $this->client->loginUser($intruder);

        foreach ([
            ['GET', "/freezer/{$freezer->getId()}"],
            ['GET', "/freezer/{$freezer->getId()}/item/add"],
            ['POST', "/freezer/{$freezer->getId()}/item/add"],
            ['GET', "/freezer/item/{$item->getId()}/update"],
            ['POST', "/freezer/item/{$item->getId()}/update"],
            ['POST', "/freezer/item/{$item->getId()}/remove"],
        ] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403, "$method $url");
        }

        $this->em()->clear();
        self::assertNull($this->em()->find(FreezerItem::class, $item->getId())->getDateRemoval());
    }

    public function testAddItem(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add");
        $this->client->submitForm('Add', [
            'freezer_item[category]' => $this->category()->getId(),
            'freezer_item[description]' => 'Lasagna',
            'freezer_item[dateExpiry]' => (new \DateTime('+90 days'))->format('Y-m-d'),
            'freezer_item[quantity]' => '4',
            'freezer_item[unit]' => 'persons',
        ]);

        self::assertResponseRedirects("/freezer/{$freezer->getId()}");
        $this->client->followRedirect();
        self::assertSelectorTextContains('.items', 'Lasagna');
    }

    public function testInvalidItemShowsErrorsWith422(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add");
        $this->client->submitForm('Add', ['freezer_item[description]' => '']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testQuantityZeroRemovesItem(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $item = $this->createItem($freezer, $me);
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $this->client->submitForm('Save', ['freezer_item[quantity]' => '0']);

        self::assertResponseRedirects("/freezer/{$freezer->getId()}");
        $this->em()->clear();
        self::assertNotNull($this->em()->find(FreezerItem::class, $item->getId())->getDateRemoval());
    }

    public function testWithOneFreezerYouCanStillCreateASecondOne(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $this->client->loginUser($me);

        $this->client->request('GET', '/freezer/');
        self::assertResponseRedirects("/freezer/{$freezer->getId()}");
        $this->client->followRedirect();

        $this->client->clickLink('New freezer');
        $this->client->submitForm('Create', ['name[name]' => 'Garage']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.segmented .is-active', 'Garage');
        self::assertSelectorTextContains('.segmented', 'Kitchen');
    }

    public function testMoveItemToAnotherFreezer(): void
    {
        $me = $this->createUser('me@example.com');
        $kitchen = $this->createFreezer($me->getHouse(), 'Kitchen');
        $garage = $this->createFreezer($me->getHouse(), 'Garage');
        $item = $this->createItem($kitchen, $me);
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $this->client->submitForm('Save', ['freezer_item[freezer]' => $garage->getId()]);

        self::assertResponseRedirects("/freezer/{$garage->getId()}");
        $this->client->followRedirect();
        self::assertSelectorTextContains('.items', 'Chicken curry');

        $this->client->request('GET', "/freezer/{$kitchen->getId()}");
        self::assertSelectorTextContains('.items', 'This freezer is empty.');
    }

    public function testCannotMoveItemIntoAnotherHouseFreezer(): void
    {
        $me = $this->createUser('me@example.com');
        $kitchen = $this->createFreezer($me->getHouse(), 'Kitchen');
        $this->createFreezer($me->getHouse(), 'Garage');
        $item = $this->createItem($kitchen, $me);
        $foreign = $this->createFreezer($this->createUser('other@example.com', 'Other house')->getHouse(), 'Not mine');
        $this->client->loginUser($me);

        $crawler = $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $form = $crawler->selectButton('Save')->form();
        $form['freezer_item[freezer]']->disableValidation()->setValue((string) $foreign->getId());
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $this->em()->clear();
        self::assertSame($kitchen->getId(), $this->em()->find(FreezerItem::class, $item->getId())->getFreezer()->getId());
    }

    public function testRemoveRequiresValidCsrfToken(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $item = $this->createItem($freezer, $me);
        $this->client->loginUser($me);

        $this->client->request('POST', "/freezer/item/{$item->getId()}/remove", ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $this->client->submitForm('Remove from freezer');
        self::assertResponseRedirects("/freezer/{$freezer->getId()}");

        $this->em()->clear();
        self::assertNotNull($this->em()->find(FreezerItem::class, $item->getId())->getDateRemoval());
    }
}
