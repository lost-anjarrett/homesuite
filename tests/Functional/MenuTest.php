<?php

namespace App\Tests\Functional;

use App\Entity\Day;
use App\Entity\Meal;
use App\Entity\User;
use Symfony\Component\DomCrawler\Crawler;

final class MenuTest extends AppWebTestCase
{
    public function testStartsTodayAndShowsTheNextSevenDays(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $crawler = $this->client->request('GET', '/menu/');

        self::assertResponseIsSuccessful();
        $ids = $crawler->filter('section.day h2')->each(static fn ($h) => $h->attr('id'));
        self::assertCount(8, $ids);
        self::assertSame('day-'.(new \DateTime('today'))->format('Y-m-d'), $ids[0]);
        self::assertSame('day-'.(new \DateTime('today +7 days'))->format('Y-m-d'), $ids[7]);
                self::assertSelectorExists('section.day.day--today');
        self::assertSelectorTextContains('.week-pager', 'Du ');
        self::assertSelectorTextContains('.week-pager', "Aujourd'hui et les 7 jours suivants");
        self::assertSelectorTextContains('.meal', 'Matin');
    }

    public function testNavigationMovesBySevenDays(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $crawler = $this->client->request('GET', '/menu/');
        $next = $crawler->filter('.week-pager a.week-pager__btn')->last()->attr('href');
        $previous = $crawler->filter('.week-pager a.week-pager__btn')->first()->attr('href');

        self::assertSame('/menu/?from='.(new \DateTime('today +7 days'))->format('Y-m-d'), $next);
        self::assertSame('/menu/?from='.(new \DateTime('today -7 days'))->format('Y-m-d'), $previous);
    }

    public function testGivenDateIsTheFirstDay(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $wednesday = new \DateTime('wednesday next week');

        $crawler = $this->client->request('GET', '/menu/?from='.$wednesday->format('Y-m-d'));

        self::assertSame('day-'.$wednesday->format('Y-m-d'), $crawler->filter('section.day h2')->first()->attr('id'));
        self::assertSelectorCount(8, 'section.day');
        self::assertSelectorTextContains('.week-pager', "Revenir à aujourd'hui");
    }

    public function testInvalidDateFallsBackToThisWeek(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $this->client->request('GET', '/menu/?from=tomorrow%20or%20never');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.day--today');
    }

    public function testSaveOneField(): void
    {
        $me = $this->createUser('me@example.com');
        $this->client->loginUser($me);
        $token = $this->token();
        $tuesday = (new \DateTime('tomorrow'))->format('Y-m-d'); // always on the default page

        $this->save($token, $tuesday, 'lunch', 'description', '  Pasta  ');

        self::assertResponseStatusCodeSame(204);
        $meal = $this->meal($tuesday, 'lunch');
        self::assertSame('Pasta', $meal->getDescription());
        self::assertSame($me->getId(), $meal->getCreator()->getId());

        // Shown back on the page
        $this->client->request('GET', '/menu/');
        self::assertSelectorExists("#meal-$tuesday-lunch[value=Pasta]");
    }

    /**
     * Two people on the same week: each save only touches its own field.
     */
    public function testConcurrentEditsOfDifferentFieldsAreBothKept(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $token = $this->token();
        $today = (new \DateTime('today'))->format('Y-m-d');

        $this->save($token, $today, 'dinner', 'description', 'Soup');
        $this->save($token, $today, 'dinner', 'notes', 'Defrost the bread');
        $this->save($token, $today, 'lunch', 'description', 'Salad');

        $dinner = $this->meal($today, 'dinner');
        self::assertSame('Soup', $dinner->getDescription());
        self::assertSame('Defrost the bread', $dinner->getNotes());
        self::assertSame('Salad', $this->meal($today, 'lunch')->getDescription());
        self::assertCount(1, $this->em()->getRepository(Day::class)->findAll());
    }

    public function testTabLeftOpenForDaysSavesOntoTheDaysItShows(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $monday = (new \DateTime('monday last week'))->format('Y-m-d');

        // The page of last week, opened then: its fields carry their own dates
        $crawler = $this->client->request('GET', '/menu/?from='.$monday);
        $field = $crawler->filter('input[data-field=description]')->first();
        self::assertSame($monday, $field->attr('data-date'));

        $this->save($this->token($crawler), $field->attr('data-date'), $field->attr('data-type'), 'description', 'Soup');

        $days = $this->em()->getRepository(Day::class)->findAll();
        self::assertCount(1, $days);
        self::assertSame($monday, $days[0]->getDate()->format('Y-m-d'));
    }

    public function testEmptyingAFieldClearsIt(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $token = $this->token();
        $today = (new \DateTime('today'))->format('Y-m-d');

        $this->save($token, $today, 'lunch', 'description', 'Pasta');
        $this->save($token, $today, 'lunch', 'description', '   ');

        self::assertNull($this->meal($today, 'lunch')->getDescription());
    }

    public function testRecipeUrlGetsHttpsAndIsValidated(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $token = $this->token();
        $today = (new \DateTime('today'))->format('Y-m-d');

        $this->save($token, $today, 'dinner', 'recipeUrl', 'www.marmiton.org/soupe');
        self::assertResponseStatusCodeSame(204);
        self::assertSame('https://www.marmiton.org/soupe', $this->meal($today, 'dinner')->getRecipeUrl());

        $this->save($token, $today, 'dinner', 'recipeUrl', 'azerty');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString("n'est pas une adresse web", json_decode($this->client->getResponse()->getContent(), true)['error']);
        self::assertSame('https://www.marmiton.org/soupe', $this->meal($today, 'dinner')->getRecipeUrl(), 'invalid value not stored');
    }

    public function testBadRequestsAreRefused(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $token = $this->token();
        $today = (new \DateTime('today'))->format('Y-m-d');

        $this->save($token, $today, 'brunch', 'description', 'x');
        self::assertResponseStatusCodeSame(400);
        $this->save($token, $today, 'lunch', 'creator', 'x');
        self::assertResponseStatusCodeSame(400);
        $this->save($token, '2001-01-01', 'lunch', 'description', 'x');
        self::assertResponseStatusCodeSame(400);
        $this->save('forged', $today, 'lunch', 'description', 'x');
        self::assertResponseStatusCodeSame(403);

        self::assertCount(0, $this->em()->getRepository(Meal::class)->findAll());
    }

    public function testEachHouseWritesInItsOwnMenu(): void
    {
        $other = $this->createUser('other@example.com', 'Other house');
        $this->client->loginUser($this->createUser('me@example.com'));
        $today = (new \DateTime('today'))->format('Y-m-d');

        $this->save($this->token(), $today, 'lunch', 'description', 'Mine');

        $this->em()->clear();
        $day = $this->em()->getRepository(Day::class)->findAll()[0];
        self::assertNotSame($this->em()->find(User::class, $other->getId())->getHouse()->getId(), $day->getMenu()->getHouse()->getId());
    }

    public function testEnglishInterface(): void
    {
        $user = $this->createUser('me@example.com');
        $user->setLocale('en');
        $this->em()->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/menu/');

        self::assertSelectorTextContains('.week-pager', 'Today and the next 7 days');
        self::assertSelectorTextContains('.day--today .badge', 'Today');
        self::assertSelectorTextContains('.meal', 'Morning');
    }

    private function token(?Crawler $crawler = null): string
    {
        $crawler ??= $this->client->request('GET', '/menu/');

        return $crawler->filter('[data-meal-save-token-value]')->attr('data-meal-save-token-value');
    }

    private function save(string $token, string $date, string $type, string $field, string $value): void
    {
        $this->client->request('POST', '/menu/meal', [
            '_token' => $token,
            'date' => $date,
            'type' => $type,
            'field' => $field,
            'value' => $value,
        ], server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    private function meal(string $date, string $type): Meal
    {
        $this->em()->clear();
        foreach ($this->em()->getRepository(Day::class)->findAll() as $day) {
            if ($day->getDate()->format('Y-m-d') === $date) {
                foreach ($day->getMeals() as $meal) {
                    if ($meal->getType() === $type) {
                        return $meal;
                    }
                }
            }
        }
        self::fail("No $type meal on $date");
    }
}
