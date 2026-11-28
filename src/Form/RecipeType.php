<?php

namespace App\Form;

use App\Entity\Recipe;
use App\Entity\RecipeType as RecipeTypeEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RecipeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'recipe.title',
                'attr' => ['maxlength' => 200],
            ])
            ->add('type', EntityType::class, [
                'class' => RecipeTypeEntity::class,
                'placeholder' => 'recipe.type_placeholder',
                // type names are translation keys (recipe_type.*)
                'choice_label' => static fn (RecipeTypeEntity $type): string => 'recipe_type.'.$type->getName(),
                // EntityType does not translate its labels unless told to
                'choice_translation_domain' => 'messages',
                'label' => 'recipe.type',
            ])
            ->add('details', TextareaType::class, [
                'label' => 'recipe.details',
                'required' => false,
                'attr' => ['rows' => 10],
            ])
            ->add('url', UrlType::class, [
                'label' => 'recipe.url',
                'required' => false,
                'default_protocol' => 'https',
            ])
            ->add('comments', TextareaType::class, [
                'label' => 'recipe.comments',
                'required' => false,
                'attr' => ['rows' => 6, 'placeholder' => 'recipe.comments_placeholder'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Recipe::class,
        ]);
    }
}
