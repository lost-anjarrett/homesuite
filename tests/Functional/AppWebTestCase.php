<?php

namespace App\Tests\Functional;

use App\Entity\Freezer;
use App\Entity\FreezerItem;
use App\Entity\FreezerItemCategory;
use App\Entity\House;
use App\Entity\Rack;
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
            $house->setOwner($user);
            $em->persist($house);
        }

        $em->persist($user);
        $em->flush();

        return $user;
    }

    /** A second person in an existing house (not owner) */
    protected function createMember(House $house, string $email): User
    {
        $member = $this->createUser($email, houseName: null);
        $house->addHabitant($member);
        $this->em()->flush();

        return $member;
    }

    /**
     * @param list<string> $racks rack names, in order
     */
    protected function createFreezer(House $house, string $name = 'Kitchen', array $racks = ['Top', 'Middle', 'Bottom']): Freezer
    {
        $freezer = (new Freezer())->setName($name);
        $house->addFreezer($freezer);
        foreach ($racks as $rackName) {
            $freezer->addRack((new Rack())->setName($rackName));
        }
        $this->em()->persist($freezer);
        $this->em()->flush();

        return $freezer;
    }

    protected function rack(Freezer $freezer, int $index = 0): Rack
    {
        return $freezer->getRacks()->get($index);
    }

    protected function createItem(
        Rack $rack,
        User $creator,
        int $quantity = 2,
        string $description = 'Chicken curry',
        string $unit = 'persons',
        string $expiry = '+60 days',
    ): FreezerItem {
        $item = (new FreezerItem())
            ->setCategory($this->category())
            ->setDescription($description)
            ->setQuantity($quantity)
            ->setUnit($unit)
            ->setDateExpiry(new \DateTime($expiry))
            ->setCreator($creator);
        $rack->addItem($item);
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
