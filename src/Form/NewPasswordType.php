<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A new password, typed twice. Not mapped: controllers hash it.
 */
class NewPasswordType extends AbstractType
{
    public const MIN_LENGTH = 8;

    public function getParent(): string
    {
        return RepeatedType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'password.mismatch',
            'first_options' => [
                'label' => 'password.new',
                'attr' => ['autocomplete' => 'new-password', 'minlength' => self::MIN_LENGTH],
                'help' => 'password.rules',
                'help_translation_parameters' => ['min' => self::MIN_LENGTH],
            ],
            'second_options' => [
                'label' => 'password.repeat',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'constraints' => [
                new Assert\NotBlank(message: 'password.blank'),
                new Assert\Length(min: self::MIN_LENGTH, max: 4096, minMessage: 'password.too_short'),
            ],
        ]);
    }
}
