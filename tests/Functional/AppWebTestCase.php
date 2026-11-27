<?php

namespace App\Tests\Functional;

use App\Entity\Freezer;
use App\Entity\FreezerItem;
use App\Entity\FreezerItemCategory;
use App\Entity\House;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Each test runs in a transaction rolled back afterwards (dama/doctrine-test-bundle).
 */
abstract class AppWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        // Same-origin header: what browsers send, required by stateless CSRF protection
        $this->client = static::createClient(server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function createUser(string $email, ?string $houseName = 'Test house', string $password = 'secret123'): User
    {
        $em = $this->em();
        $user = (new User())->setEmail($email)->setName(strtok($email, '@'));
        $user->setPassword(password_hash($password, \PASSWORD_BCRYPT, ['cost' => 4]));

        if ($houseName !== null) {
            $house = (new House())->setName($houseName);
            $house->addHabitant($user);
            $em->persist($house);
        }

        $em->persist($user);
        $em->flush();

        return $user;
    }

    protected function createFreezer(House $house, string $name = 'Kitchen'): Freezer
    {
        $freezer = (new Freezer())->setName($name);
        $house->addFreezer($freezer);
        $this->em()->persist($freezer);
        $this->em()->flush();

        return $freezer;
    }

    protected function createItem(Freezer $freezer, User $creator, int $quantity = 2): FreezerItem
    {
        $item = (new FreezerItem())
            ->setCategory($this->category())
            ->setDescription('Chicken curry')
            ->setQuantity($quantity)
            ->setUnit('persons')
            ->setDateExpiry(new \DateTime('+60 days'))
            ->setCreator($creator);
        $freezer->addItem($item);
        $this->em()->persist($item);
        $this->em()->flush();

        return $item;
    }

    /** Categories are inserted by migration Version20200208173152. */
    protected function category(string $name = 'cooked meal'): FreezerItemCategory
    {
        return $this->em()->getRepository(FreezerItemCategory::class)->findOneBy(['name' => $name]);
    }
}
