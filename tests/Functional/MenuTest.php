<?php

namespace App\Tests\Functional;

use App\Entity\Day;
use App\Entity\Meal;

final class MenuTest extends AppWebTestCase
{
    public function testMenuIsCreatedOnFirstVisitAndShowsEightDays(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $this->client->request('GET', '/menu/');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(8, 'section.day');
        self::assertSelectorExists('.day--today');
    }

    public function testInvalidOffsetDoesNotCrash(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $this->client->request('GET', '/menu/?from=tomorrow%20or%20never');

        self::assertResponseIsSuccessful();
    }

    public function testAutosaveStoresMealsIncludingNotesOnlyMeals(): void
    {
        $me = $this->createUser('me@example.com');
        $this->client->loginUser($me);

        $crawler = $this->client->request('GET', '/menu/');
        $form = $crawler->filter('form[name=planning]')->form();
        $form['planning[days][0][meals][1][description]'] = 'Pasta';
        // Day 1 only gets a note, no description: it must not be dropped
        $form['planning[days][1][meals][2][notes]'] = 'Defrost the fish';

        $this->client->submit($form, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(204);

        $this->em()->clear();
        $meals = $this->em()->getRepository(Meal::class)->findAll();
        $values = array_map(static fn (Meal $m) => [$m->getType(), $m->getDescription(), $m->getNotes(), $m->getCreator()?->getId()], $meals);

        self::assertContains(['lunch', 'Pasta', null, $me->getId()], $values);
        self::assertContains(['dinner', null, 'Defrost the fish', $me->getId()], $values);
        self::assertCount(2, $this->em()->getRepository(Day::class)->findAll(), 'empty days are not stored');
    }

    /**
     * Regression: after any regular form submit, the browser's CSRF helper has used a cookie token, and Symfony
     * then requires one on every POST of the session. Autosave must send it too (autosave_controller.js).
     */
    public function testAutosaveAfterARegularFormSubmitNeedsTheCookieToken(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        // A regular form submit, done the way csrf_protection_controller.js does it
        $crawler = $this->client->request('GET', '/freezer/new');
        $form = $crawler->selectButton('Create')->form(['name[name]' => 'Garage']);
        $this->submitWithCookieToken($form);
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', '/menu/');
        $form = $crawler->filter('form[name=planning]')->form();
        $form['planning[days][0][meals][1][description]'] = 'Pasta';

        // What the first autosave version sent: refused
        $this->client->submit($form, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(422);

        // With the cookie token, as autosave now does
        $this->submitWithCookieToken($form, ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(204);
    }

    private function submitWithCookieToken(\Symfony\Component\DomCrawler\Form $form, array $server = []): void
    {
        $token = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        foreach ($form->all() as $name => $field) {
            if (str_ends_with($name, '[_token]')) {
                $field->setValue($token);
            }
        }
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('csrf-token_'.$token, 'csrf-token'));
        $this->client->submit($form, [], $server);
    }

    /**
     * Regression: the page was tied to "today + offset", so a tab opened on Monday and saved on Thursday
     * wrote Monday's meals onto Thursday.
     */
    public function testTabLeftOpenForDaysSavesOntoTheDaysItShows(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));
        $monday = new \DateTime('today -3 days');

        // The tab was opened 3 days ago: its form posts to that start date
        $crawler = $this->client->request('GET', '/menu/?from='.$monday->format('Y-m-d'));
        $form = $crawler->filter('form[name=planning]')->form();
        self::assertStringContainsString('from='.$monday->format('Y-m-d'), $form->getUri());
        $form['planning[days][0][meals][2][description]'] = 'Soup';

        $this->client->submit($form, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        self::assertResponseStatusCodeSame(204);

        $this->em()->clear();
        $days = $this->em()->getRepository(Day::class)->findAll();
        self::assertCount(1, $days);
        self::assertSame($monday->format('Y-m-d'), $days[0]->getDate()->format('Y-m-d'));
    }

    public function testInvalidRecipeUrlIsRejected(): void
    {
        $this->client->loginUser($this->createUser('me@example.com'));

        $crawler = $this->client->request('GET', '/menu/');
        $form = $crawler->filter('form[name=planning]')->form();
        $form['planning[days][0][meals][0][recipeUrl]'] = 'azerty';

        $this->client->submit($form, [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        self::assertResponseStatusCodeSame(422);
        $errors = json_decode($this->client->getResponse()->getContent(), true)['errors'];
        // Keyed by the id of the field in the page, so the script can show the message under it
        $fieldId = $crawler->filter('[name="planning[days][0][meals][0][recipeUrl]"]')->attr('id');
        self::assertSame(['planning_days_0_meals_0_recipeUrl'], array_keys($errors));
        self::assertSame('planning_days_0_meals_0_recipeUrl', $fieldId);
        self::assertStringContainsString('not a web address', $errors[$fieldId][0]);
    }
}
