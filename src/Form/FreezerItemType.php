<?php

namespace App\Form;

use App\Entity\FreezerItem;
use App\Entity\FreezerItemCategory;
use App\Entity\Rack;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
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
        $isNew = $item->getId() === null;

        $builder
            ->add('description', TextType::class, [
                'label' => 'item.description',
                'attr' => ['list' => 'item-suggestions', 'autocomplete' => 'off', 'autofocus' => $isNew],
            ])
            ->add('category', EntityType::class, [
                'class' => FreezerItemCategory::class,
                'query_builder' => static fn (EntityRepository $er) => $er->createQueryBuilder('c')->orderBy('c.defaultValidity'),
                'placeholder' => 'item.category_placeholder',
                // category names are translation keys (see translations/messages+intl-icu.*.yaml)
                'choice_label' => static fn (FreezerItemCategory $category): string => 'category.'.$category->getName(),
                // EntityType does not translate its labels unless told to
                'choice_translation_domain' => 'messages',
                'choice_attr' => static fn (FreezerItemCategory $category): array => [
                    'data-default-validity' => $category->getDefaultValidity(),
                ],
                'label' => 'item.category',
                'disabled' => !$isNew,
            ])
            ->add('quantity', IntegerType::class, [
                'label' => 'item.quantity',
                'attr' => ['min' => 0, 'inputmode' => 'numeric'],
            ])
            ->add('unit', ChoiceType::class, [
                'choices' => array_combine(array_map(static fn (string $u) => 'unit.'.$u, FreezerItem::UNITS), FreezerItem::UNITS),
                'label' => 'item.unit',
                'disabled' => !$isNew,
            ])
            ->add('rack', EntityType::class, [
                'class' => Rack::class,
                'choices' => $options['racks'],
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'expanded' => true,
                'label' => 'item.rack',
            ])
            ->add('dateExpiry', DateType::class, [
                'label' => 'item.expiry',
                'widget' => 'single_text',
            ]);

        if ($isNew) {
            $builder->add('addAnother', CheckboxType::class, [
                'label' => 'item.add_another',
                'mapped' => false,
                'required' => false,
                'data' => $options['add_another'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FreezerItem::class,
            'racks' => [],
            'add_another' => false,
        ]);
        $resolver->setAllowedTypes('racks', 'iterable');
        $resolver->setAllowedTypes('add_another', 'bool');
    }
}
