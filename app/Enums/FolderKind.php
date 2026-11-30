<?php

namespace App\Enums;

/**
 * Nature d'un dossier de l'arborescence (lot 2.2).
 */
enum FolderKind: string
{
    case Space = 'space';
    case Section = 'section';
    case Model = 'model';
    case Client = 'client';
    case Permanent = 'permanent';
    case Exercises = 'exercises';
    case Exercise = 'exercise';
    case Category = 'category';
    case Free = 'free';
    case Inbox = 'inbox';

    public function label(): string
    {
        return match ($this) {
            self::Space => 'Espace',
            self::Section => 'Rubrique interne',
            self::Model => 'Modèle',
            self::Client => 'Dossier client',
            self::Permanent => 'Dossier permanent',
            self::Exercises => 'Exercices',
            self::Exercise => 'Exercice',
            self::Category => 'Rubrique',
            self::Free => 'Dossier ajouté',
            self::Inbox => 'À classer',
        };
    }
}
