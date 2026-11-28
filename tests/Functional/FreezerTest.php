<?php

namespace App\Tests\Functional;

use App\Entity\FreezerItem;
use App\Entity\Rack;

final class FreezerTest extends AppWebTestCase
{
    public function testOtherHouseCannotSeeOrChangeMyFreezer(): void
    {
        $me = $this->createUser('me@example.com', 'My house');
        $freezer = $this->createFreezer($me->getHouse());
        $rack = $this->rack($freezer);
        $item = $this->createItem($rack, $me);

        $this->client->loginUser($this->createUser('intruder@example.com', 'Other house'));

        foreach ([
            ['GET', "/freezer/{$freezer->getId()}"],
            ['GET', "/freezer/{$freezer->getId()}/racks"],
            ['GET', "/freezer/{$freezer->getId()}/item/add"],
            ['POST', "/freezer/{$freezer->getId()}/item/add"],
            ['POST', "/freezer/rack/{$rack->getId()}/rename"],
            ['POST', "/freezer/rack/{$rack->getId()}/delete"],
            ['GET', "/freezer/item/{$item->getId()}/update"],
            ['POST', "/freezer/item/{$item->getId()}/update"],
            ['POST', "/freezer/item/{$item->getId()}/quantity"],
            ['POST', "/freezer/item/{$item->getId()}/remove"],
        ] as [$method, $url]) {
            $this->client->request($method, $url);
            self::assertResponseStatusCodeSame(403, "$method $url");
        }

        $this->em()->clear();
        $reloaded = $this->em()->find(FreezerItem::class, $item->getId());
        self::assertNull($reloaded->getDateRemoval());
        self::assertSame(2, $reloaded->getQuantity());
    }

    public function testFreezerShowsTheSelectedRackOnly(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $this->createItem($this->rack($freezer, 0), $me, description: 'Lasagna');
        $this->createItem($this->rack($freezer, 1), $me, description: 'Green beans');
        $this->client->loginUser($me);

        // Only one freezer: /freezer/ goes straight to it, first rack selected
        $this->client->request('GET', '/freezer/');
        self::assertResponseRedirects("/freezer/{$freezer->getId()}");
        $this->client->followRedirect();
        self::assertSelectorTextContains('.segmented .is-active', 'Top');
        self::assertSelectorTextContains('.item-list', 'Lasagna');
        self::assertSelectorTextNotContains('.item-list', 'Green beans');

        $this->client->clickLink('Middle');
        self::assertSelectorTextContains('.item-list', 'Green beans');
        self::assertSelectorTextNotContains('.item-list', 'Lasagna');
    }

    public function testToEatSoonBannerListsItemsOfAllRacks(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $this->createItem($this->rack($freezer, 0), $me, description: 'Old bread', expiry: '-2 days');
        $this->createItem($this->rack($freezer, 2), $me, description: 'Fish', expiry: '+3 days');
        $this->createItem($this->rack($freezer, 1), $me, description: 'Ice cream', expiry: '+200 days');
        $this->client->loginUser($me);

        $crawler = $this->client->request('GET', "/freezer/{$freezer->getId()}");
        self::assertSelectorTextContains('.banner', '2 articles');

        $this->client->click($crawler->filter('a.banner')->link());
        self::assertSelectorTextContains('.item-list', 'Old bread');
        self::assertSelectorTextContains('.item-list', 'Fish');
        self::assertSelectorTextNotContains('.item-list', 'Ice cream');
        self::assertSelectorTextContains('.item-list', 'périmé depuis 2 jours');
    }

    public function testQuantityButtonsUseTheUnitStepAndRemoveAtZero(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $beans = $this->createItem($this->rack($freezer), $me, quantity: 200, description: 'Green beans', unit: 'grams');
        $this->client->loginUser($me);

        $crawler = $this->client->request('GET', "/freezer/{$freezer->getId()}");
        $minus = $crawler->filter("#item-{$beans->getId()} form")->first()->form();

        // Answer is the item row only, inside its Turbo Frame
        $this->client->submit($minus);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists("turbo-frame#item-{$beans->getId()} .item-row");
        self::assertSelectorTextContains('.stepper__value', '100');

        $this->client->submit($minus);
        self::assertSelectorNotExists("turbo-frame#item-{$beans->getId()} .item-row", 'row disappears at 0');

        $this->em()->clear();
        $reloaded = $this->em()->find(FreezerItem::class, $beans->getId());
        self::assertSame(0, $reloaded->getQuantity());
        self::assertNotNull($reloaded->getDateRemoval());
    }

    public function testQuantityRequiresCsrfToken(): void
    {
        $me = $this->createUser('me@example.com');
        $item = $this->createItem($this->rack($this->createFreezer($me->getHouse())), $me);
        $this->client->loginUser($me);

        $this->client->request('POST', "/freezer/item/{$item->getId()}/quantity", ['direction' => 'down', '_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAddItemToTheChosenRack(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $bottom = $this->rack($freezer, 2);
        $this->client->loginUser($me);

        // Opened from the "Bottom" tab: that rack is preselected
        $crawler = $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add?rack={$bottom->getId()}");
        self::assertSame((string) $bottom->getId(), $crawler->filter('input[name="freezer_item[rack]"]:checked')->attr('value'));

        $this->client->submitForm('Ajouter', [
            'freezer_item[description]' => 'Lasagna',
            'freezer_item[category]' => $this->category()->getId(),
            'freezer_item[quantity]' => '4',
            'freezer_item[unit]' => 'persons',
            'freezer_item[dateExpiry]' => (new \DateTime('+90 days'))->format('Y-m-d'),
        ]);

        self::assertResponseRedirects("/freezer/{$freezer->getId()}?rack={$bottom->getId()}");
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Lasagna');
        self::assertSelectorTextContains('.item-list', 'Lasagna');
    }

    /**
     * Regression: EntityType does not translate choice labels by default, the list showed "category.cooked meal".
     */
    public function testCategoriesAreTranslated(): void
    {
        $user = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($user->getHouse());
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add");
        $labels = $crawler->filter('select[name="freezer_item[category]"] option[value!=""]')->each(static fn ($o) => $o->text());
        self::assertContains('Plat cuisiné', $labels);
        self::assertContains('Volaille', $labels);
        self::assertEmpty(array_filter($labels, static fn (string $l) => str_starts_with($l, 'category.')));

        $user->setLocale('en');
        $this->em()->flush();
        $crawler = $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add");
        self::assertContains('Cooked meal', $crawler->filter('select[name="freezer_item[category]"] option')->each(static fn ($o) => $o->text()));

        // Same trap on the recipe types
        $crawler = $this->client->request('GET', '/recipes/add');
        $types = $crawler->filter('select[name="recipe[type]"] option[value!=""]')->each(static fn ($o) => $o->text());
        self::assertContains('Main course', $types);
        self::assertEmpty(array_filter($types, static fn (string $l) => str_starts_with($l, 'recipe_type.')));
    }

    public function testAddAnotherKeepsTheFormOpenOnTheSameRack(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $middle = $this->rack($freezer, 1);
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add");
        $this->client->submitForm('Ajouter', [
            'freezer_item[description]' => 'Bread',
            'freezer_item[category]' => $this->category('bread')->getId(),
            'freezer_item[rack]' => $middle->getId(),
            'freezer_item[addAnother]' => '1',
        ]);

        self::assertResponseRedirects("/freezer/{$freezer->getId()}/item/add?rack={$middle->getId()}&again=1");
        $crawler = $this->client->followRedirect();
        self::assertSame((string) $middle->getId(), $crawler->filter('input[name="freezer_item[rack]"]:checked')->attr('value'));
        self::assertCount(1, $crawler->filter('input[name="freezer_item[addAnother]"]:checked'));
        // Past items are suggested
        self::assertCount(1, $crawler->filter('#item-suggestions option[value="Bread"]'));
    }

    public function testMoveItemToAnotherRack(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $item = $this->createItem($this->rack($freezer, 0), $me);
        $bottom = $this->rack($freezer, 2);
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $this->client->submitForm('Enregistrer', ['freezer_item[rack]' => $bottom->getId()]);

        self::assertResponseRedirects("/freezer/{$freezer->getId()}?rack={$bottom->getId()}");
        $this->em()->clear();
        self::assertSame($bottom->getId(), $this->em()->find(FreezerItem::class, $item->getId())->getRack()->getId());
    }

    public function testCannotMoveItemIntoAnotherHouseRack(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $item = $this->createItem($this->rack($freezer), $me);
        $foreign = $this->rack($this->createFreezer($this->createUser('other@example.com', 'Other house')->getHouse()));
        $this->client->loginUser($me);

        $crawler = $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['freezer_item[rack]']->disableValidation()->setValue((string) $foreign->getId());
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $this->em()->clear();
        self::assertSame($this->rack($freezer)->getId(), $this->em()->find(FreezerItem::class, $item->getId())->getRack()->getId());
    }

    public function testInvalidItemShowsErrorsWith422(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $this->client->loginUser($me);

        $this->client->request('GET', "/freezer/{$freezer->getId()}/item/add");
        $this->client->submitForm('Ajouter', ['freezer_item[description]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Choisissez une catégorie.');
    }

    public function testRemoveRequiresValidCsrfToken(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $item = $this->createItem($this->rack($freezer), $me);
        $this->client->loginUser($me);

        $this->client->request('POST', "/freezer/item/{$item->getId()}/remove", ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', "/freezer/item/{$item->getId()}/update");
        $this->client->submitForm('Sortir du congélateur');
        self::assertResponseRedirects();

        $this->em()->clear();
        self::assertNotNull($this->em()->find(FreezerItem::class, $item->getId())->getDateRemoval());
    }

    public function testManageRacks(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse(), racks: ['Top', 'Bottom']);
        $this->createItem($this->rack($freezer, 0), $me);
        $this->client->loginUser($me);

        // Add
        $this->client->request('GET', "/freezer/{$freezer->getId()}/racks");
        $this->client->submitForm('Ajouter le tiroir', ['rack_name[name]' => 'Door']);
        $this->client->followRedirect();
        self::assertSelectorExists('input[value="Door"]');

        // Rename
        $bottom = $this->rack($freezer, 1);
        $this->client->submitForm('rename-'.$bottom->getId(), ["rack_{$bottom->getId()}[name]" => 'Lowest']);
        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('input[value="Lowest"]');

        // A rack with items cannot be deleted (no button, and refused if forced)
        $top = $this->rack($freezer, 0);
        self::assertCount(0, $crawler->filter("form[action='/freezer/rack/{$top->getId()}/delete']"));

        // An empty one can
        $this->client->submit($crawler->filter("form[action='/freezer/rack/{$bottom->getId()}/delete']")->form());
        $this->client->followRedirect();
        self::assertSelectorNotExists('input[value="Lowest"]');

        $this->em()->clear();
        self::assertNull($this->em()->find(Rack::class, $bottom->getId()));
        self::assertNotNull($this->em()->find(Rack::class, $top->getId()));
    }

    public function testCannotDeleteRackHoldingItems(): void
    {
        $me = $this->createUser('me@example.com');
        $freezer = $this->createFreezer($me->getHouse());
        $top = $this->rack($freezer, 0);
        $this->createItem($top, $me);
        $this->client->loginUser($me);

        // Token taken from another rack's delete form: the check on items must still refuse
        $crawler = $this->client->request('GET', "/freezer/{$freezer->getId()}/racks");
        $this->client->request('POST', "/freezer/rack/{$top->getId()}/delete", [
            '_token' => $crawler->filter('form[action$="/delete"] input[name=_token]')->first()->attr('value'),
        ]);

        $this->em()->clear();
        self::assertNotNull($this->em()->find(Rack::class, $top->getId()));
    }

    public function testNewFreezerStartsWithOneRack(): void
    {
        $me = $this->createUser('me@example.com');
        $this->createFreezer($me->getHouse());
        $this->client->loginUser($me);

        $this->client->request('GET', '/freezer/new');
        $this->client->submitForm('Créer', ['name[name]' => 'Garage']);
        $this->client->followRedirect();

        self::assertSelectorExists('input[value="Tiroir 1"]');
        $this->client->request('GET', '/freezer/');
        self::assertSelectorTextContains('.tiles', 'Garage');
        self::assertSelectorTextContains('.tiles', 'Kitchen');
    }
}
