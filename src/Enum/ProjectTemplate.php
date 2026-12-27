<?php

declare(strict_types=1);

namespace App\Enum;

enum ProjectTemplate: string
{
    case Book = 'book';
    case Editorial = 'editorial';
    case Audiovisual = 'audiovisual';
    case Web = 'web';
    case Bento = 'bento';
    case Social = 'social';
    case Magazine = 'magazine';
    case Custom = 'custom';

    public function twigTemplate(): string
    {
        return match ($this) {
            self::Book => 'project/show_book.html.twig',
            self::Editorial => 'project/show_editorial.html.twig',
            self::Audiovisual => 'project/show_audiovisual.html.twig',
            self::Web => 'project/show_web.html.twig',
            self::Bento => 'project/show_bento.html.twig',
            self::Social => 'project/show_social.html.twig',
            self::Magazine => 'project/show_magazine.html.twig',
            self::Custom => 'project/show_custom.html.twig',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Book => 'Livre feuilletable',
            self::Editorial => 'Galerie éditoriale',
            self::Audiovisual => 'Vidéo ou bande sonore',
            self::Web => 'Galerie web et écrans',
            self::Bento => 'Grille Bento créative',
            self::Social => 'Campagne Social Media',
            self::Magazine => 'Étude de cas Magazine',
            self::Custom => 'Mise en page libre',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Book => 'Flipbook double page pour un livre ou catalogue.',
            self::Editorial => 'Carrousel portrait et texte d’étude de cas.',
            self::Audiovisual => 'Lecteur vidéo 16:9 ou bande sonore détaillée.',
            self::Web => 'Aperçus grand format pour site ou maquettes.',
            self::Bento => 'Mosaïque asymétrique idéale pour shooting ou identité.',
            self::Social => 'Formats verticaux 9:16 façon Reels, TikTok et Stories.',
            self::Magazine => 'Ouverture plein cadre et rythme de dossier de presse.',
            self::Custom => 'Page construite librement avec les blocs modulaires.',
        };
    }
}
