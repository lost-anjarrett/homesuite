<?php

namespace App\Tests\Functional;

use App\Entity\Recipe;
use App\Entity\RecipeType;

final class RecipeTest extends AppWebTestCase
{
    public function testAddRecipeWithEmptyDescription(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $type = $this->em()->getRepository(RecipeType::class)->findOneBy(['name' => 'main']);

        $this->client->request('GET', '/recipes/add');
        $this->client->submitForm('Ajouter', [
            'recipe[title]' => 'Gratin dauphinois',
            'recipe[type]' => $type->getId(),
            'recipe[details]' => '',
        ]);

        self::assertResponseRedirects('/recipes/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.item-list', 'Gratin dauphinois');
    }

    public function testOtherHouseCannotEditMyRecipe(): void
    {
        $me = $this->createUser('me@example.com', 'My house');
        $recipe = (new Recipe())
            ->setTitle('Secret sauce')
            ->setType($this->em()->getRepository(RecipeType::class)->findOneBy(['name' => 'main']))
            ->setHouse($me->getHouse());
        $this->em()->persist($recipe);
        $this->em()->flush();

        $this->client->loginUser($this->createUser('intruder@example.com', 'Other house'));
        $this->client->request('GET', "/recipes/{$recipe->getId()}/update");

        self::assertResponseStatusCodeSame(403);
    }
}
