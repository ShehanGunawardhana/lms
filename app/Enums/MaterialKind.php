<?php

declare(strict_types=1);

namespace App\Enums;

enum MaterialKind: string
{
    case File = 'file';
    case Link = 'link';
    case Note = 'note';

    public function label(): string
    {
        return match ($this) {
            self::File => __('Uploaded File (PDF / Video / Audio / ZIP)'),
            self::Link => __('External Resource / Video Link'),
            self::Note => __('Lecture Note / Rich Content'),
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::File => __('File'),
            self::Link => __('Link'),
            self::Note => __('Note'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::File => 'bg-sky-100 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300',
            self::Link => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300',
            self::Note => 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300',
        };
    }
}
