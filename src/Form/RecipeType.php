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
                'label' => 'Title',
                'attr' => ['maxlength' => 200],
            ])
            ->add('type', EntityType::class, [
                'class' => RecipeTypeEntity::class,
                'placeholder' => 'choose a type',
                'choice_label' => 'name',
                'label' => 'Type',
            ])
            ->add('details', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => ['rows' => 10],
            ])
            ->add('url', UrlType::class, [
                'label' => 'Link to the recipe',
                'required' => false,
                'default_protocol' => 'https',
            ])
            ->add('comments', TextareaType::class, [
                'label' => 'Comments',
                'required' => false,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'e.g. reduce sugar by 20% when adding dry fruits',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Recipe::class,
        ]);
    }
}
