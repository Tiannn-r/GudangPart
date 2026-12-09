<?php

namespace App\Enums;

enum PartPenanda: string
{
    case Hold = 'Hold';
    case Rework = 'Rework';
    case Scrap = 'Scrap';

    /**
     * @return array<int, self>
     */
    public static function ordered(): array
    {
        return [
            self::Hold,
            self::Rework,
            self::Scrap,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::ordered());
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Hold => 'border-amber-200 bg-amber-50 text-amber-800',
            self::Rework => 'border-orange-200 bg-orange-50 text-orange-800',
            self::Scrap => 'border-red-200 bg-red-50 text-red-800',
        };
    }
}
