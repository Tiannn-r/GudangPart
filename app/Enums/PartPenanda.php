<?php

namespace App\Enums;

enum PartPenanda: string
{
    case Hold = 'Hold';
    case Declined = 'Declined';
    case Rework = 'Rework';
    case Scrap = 'Scrap';

    /**
     * @return array<int, self>
     */
    public static function ordered(): array
    {
        return [
            self::Hold,
            self::Declined,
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

    public function displayLabel(): string
    {
        return match ($this) {
            self::Hold, self::Rework => 'Hold',
            self::Declined => 'Declined',
            self::Scrap => 'Scrap',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Hold, self::Rework => 'border-marker-hold-border bg-marker-hold-bg text-marker-hold-text',
            self::Declined => 'border-marker-declined-border bg-marker-declined-bg text-marker-declined-text',
            self::Scrap => 'border-marker-scrap-border bg-marker-scrap-bg text-marker-scrap-text',
        };
    }

    public static function goodBadgeClasses(): string
    {
        return 'border-success-200 bg-success-50 text-success-700';
    }
}
