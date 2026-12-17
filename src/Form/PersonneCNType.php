<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

class PersonneCNType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => ['placeholder' => 'NOM'],
                'constraints' => [new NotBlank()],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'attr' => ['placeholder' => 'Prénom'],
                'constraints' => [new NotBlank()],
            ])
            ->add('expo', ChoiceType::class, [
                'label' => 'Exposition',
                'choices' => ['Oui' => true, 'Non' => false],
                'choice_value' => static fn(?bool $choice): string => $choice === null ? '' : ($choice ? '1' : '0'),
                'placeholder' => 'Choisir',
                'constraints' => [new NotNull(message: 'Choisissez une réponse.')],
            ])
            ->add('conf', ChoiceType::class, [
                'label' => 'Conférence',
                'choices' => ['Oui' => true, 'Non' => false],
                'choice_value' => static fn(?bool $choice): string => $choice === null ? '' : ($choice ? '1' : '0'),
                'placeholder' => 'Choisir',
                'constraints' => [new NotNull(message: 'Choisissez une réponse.')],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            if ($form->get('expo')->getData() === false && $form->get('conf')->getData() === false) {
                $form->get('conf')->addError(new FormError('Une personne ne peut pas répondre « Non » à la fois à l\'exposition et à la conférence.'));
            }
        });
    }
}
