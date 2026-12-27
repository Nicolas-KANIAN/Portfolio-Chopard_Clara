<?php

declare(strict_types=1);

namespace App\Enum;

enum ProjectCategory: string
{
    case Universitaire = 'universitaire';
    case Entreprise = 'entreprise';
    case Personnel = 'personnel';

    public function label(): string
    {
        return match ($this) {
            self::Universitaire => 'Projet universitaire',
            self::Entreprise => 'Projet en entreprise',
            self::Personnel => 'Projet personnel',
        };
    }

    public function filterLabel(): string
    {
        return match ($this) {
            self::Universitaire => 'Projets universitaires',
            self::Entreprise => 'Projets en entreprise',
            self::Personnel => 'Projets personnels',
        };
    }

    public function badgeClass(): string
    {
        return 'badge--' . $this->value;
    }
}
