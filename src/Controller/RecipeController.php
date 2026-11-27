<?php

namespace App\Controller;

use App\Entity\Recipe;
use App\Entity\User;
use App\Form\RecipeType;
use App\Repository\RecipeRepository;
use App\Security\HouseVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/recipes', name: 'recipe_')]
class RecipeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(RecipeRepository $recipes, #[CurrentUser] User $user): Response
    {
        return $this->render('recipe/index.html.twig', [
            'recipes' => $recipes->findBy(['house' => $user->getHouse()], ['updatedAt' => 'DESC']),
        ]);
    }

    #[Route('/add', name: 'add', methods: ['GET', 'POST'])]
    public function add(Request $request, EntityManagerInterface $manager, #[CurrentUser] User $user): Response
    {
        $recipe = new Recipe();
        $recipe->setHouse($user->getHouse());

        return $this->handleForm($recipe, $request, $manager, 'New recipe', 'Recipe registered');
    }

    #[Route('/{id}/update', name: 'update', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    #[IsGranted(HouseVoter::MEMBER, 'recipe')]
    public function update(Recipe $recipe, Request $request, EntityManagerInterface $manager): Response
    {
        return $this->handleForm($recipe, $request, $manager, 'Update recipe', 'Recipe updated');
    }

    private function handleForm(Recipe $recipe, Request $request, EntityManagerInterface $manager, string $title, string $successMessage): Response
    {
        $form = $this->createForm(RecipeType::class, $recipe);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->persist($recipe);
            $manager->flush();
            $this->addFlash('success', $successMessage);

            return $this->redirectToRoute('recipe_home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('recipe/recipe-form.html.twig', [
            'form' => $form,
            'recipe' => $recipe,
            'title' => $title,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
