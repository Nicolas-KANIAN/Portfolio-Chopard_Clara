<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ContactRequest;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fullName', TextType::class, [
                'label' => 'Nom et prénom *',
                'attr' => [
                    'placeholder' => 'Ex. Camille Laurent',
                    'autocomplete' => 'name',
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail *',
                'attr' => [
                    'placeholder' => 'camille@maison-exemple.fr',
                    'autocomplete' => 'email',
                ],
            ])
            ->add('company', TextType::class, [
                'label' => 'Entreprise ou organisation (optionnel)',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Maison, agence ou organisation',
                    'autocomplete' => 'organization',
                ],
            ])
            ->add('subject', TextType::class, [
                'label' => 'Objet du message *',
                'attr' => [
                    'placeholder' => 'Ex. Alternance septembre 2027, projet ou collaboration',
                ],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Votre message *',
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'Parlez-moi de votre projet, de votre structure ou de vos disponibilités.',
                ],
            ])
            ->add('rgpdConsent', CheckboxType::class, [
                'label' => 'J’accepte que les informations saisies soient utilisées exclusivement par Clara Chopard afin de répondre à ma demande. *',
            ])
            // Piège anti-bot (honeypot) invisible pour les utilisateurs humains
            ->add('website', TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Ne pas remplir ce champ',
                'attr' => [
                    'tabindex' => '-1',
                    'autocomplete' => 'off',
                    'aria-hidden' => 'true',
                ],
            ])
            // Horodatage signé HMAC pour contrôle de temps minimal de remplissage
            ->add('issuedAt', HiddenType::class, [
                'mapped' => false,
                'data' => $options['issued_at'],
            ])
            ->add('issuedSig', HiddenType::class, [
                'mapped' => false,
                'data' => $options['issued_sig'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ContactRequest::class,
            'csrf_protection' => true,
            'csrf_token_id' => 'contact_reservation',
            'issued_at' => '',
            'issued_sig' => '',
        ]);
    }
}
