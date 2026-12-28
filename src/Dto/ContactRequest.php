<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ContactRequest
{
    #[Assert\NotBlank(message: 'Veuillez indiquer vos nom et prénom.')]
    #[Assert\Length(min: 2, max: 120, minMessage: 'Veuillez saisir au moins {{ limit }} caractères.')]
    public ?string $fullName = null;

    #[Assert\NotBlank(message: 'Veuillez indiquer votre adresse e-mail.')]
    #[Assert\Email(message: 'Veuillez saisir une adresse e-mail valide.')]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 140)]
    public ?string $company = null;

    #[Assert\NotBlank(message: 'Veuillez préciser l’objet ou la nature du projet.')]
    #[Assert\Length(min: 3, max: 160, minMessage: 'Veuillez saisir au moins {{ limit }} caractères.')]
    public ?string $subject = null;

    #[Assert\NotBlank(message: 'Veuillez rédiger votre message.')]
    #[Assert\Length(min: 10, max: 3000, minMessage: 'Votre message doit comporter au moins {{ limit }} caractères.')]
    public ?string $message = null;

    #[Assert\IsTrue(message: 'Veuillez cocher cette case pour accepter l’utilisation de vos informations afin d’envoyer votre message.')]
    public bool $rgpdConsent = false;
}
