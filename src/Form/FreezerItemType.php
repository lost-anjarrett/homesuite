<?php

namespace App\Form;

use App\Entity\Freezer;
use App\Entity\FreezerItem;
use App\Entity\FreezerItemCategory;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class FreezerItemType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var FreezerItem $item */
        $item = $options['data'];
        $isPersisted = $item->getId() !== null;

        $builder
            ->add('category', EntityType::class, [
                'class' => FreezerItemCategory::class,
                'query_builder' => static fn (EntityRepository $er) => $er->createQueryBuilder('c')->orderBy('c.name'),
                'placeholder' => 'choose a category',
                'choice_label' => 'name',
                'choice_attr' => static fn (FreezerItemCategory $category): array => [
                    'data-default-validity' => $category->getDefaultValidity(),
                ],
                'label' => 'Category',
                'disabled' => $isPersisted,
            ])
            ->add('description', TextType::class, [
                'label' => 'Description',
                'attr' => ['placeholder' => 'e.g. chicken curry'],
            ])
            ->add('dateExpiry', DateType::class, [
                'label' => 'Expires on',
                'widget' => 'single_text',
            ])
            ->add('quantity', IntegerType::class, [
                'label' => 'Quantity',
                'attr' => ['min' => 0, 'inputmode' => 'numeric'],
                'help' => $isPersisted ? 'Set to 0 to remove the item from the freezer.' : null,
            ])
            ->add('unit', ChoiceType::class, [
                'choices' => FreezerItem::UNITS,
                'label' => 'Unit',
                'disabled' => $isPersisted,
            ]);

        if (\count($options['freezers']) > 1) {
            $builder->add('freezer', EntityType::class, [
                'class' => Freezer::class,
                'choices' => $options['freezers'],
                'choice_label' => 'name',
                'label' => 'Freezer',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FreezerItem::class,
            'freezers' => [],
        ]);
        $resolver->setAllowedTypes('freezers', 'iterable');
    }
}
