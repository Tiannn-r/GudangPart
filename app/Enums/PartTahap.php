<?php

namespace App\Enums;

enum PartTahap: string
{
    case Tersedia = 'Tersedia';
    case DiTray = 'Di Tray';
    case Dirakit = 'Dirakit';
    case TF1 = 'TF1';
    case TF2 = 'TF2';
    case Receipts = 'Receipts';
    case SiapKirim = 'Siap Kirim';
    case Dikirim = 'Dikirim';

    /**
     * @return array<int, self>
     */
    public static function ordered(): array
    {
        return [
            self::Tersedia,
            self::DiTray,
            self::Dirakit,
            self::TF1,
            self::TF2,
            self::Receipts,
            self::SiapKirim,
            self::Dikirim,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::ordered());
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Tersedia => 'border-slate-200 bg-slate-100 text-slate-700',
            self::DiTray => 'border-sky-200 bg-sky-50 text-sky-700',
            self::Dirakit => 'border-indigo-200 bg-indigo-50 text-indigo-700',
            self::TF1 => 'border-violet-200 bg-violet-50 text-violet-700',
            self::TF2 => 'border-cyan-200 bg-cyan-50 text-cyan-700',
            self::Receipts => 'border-teal-200 bg-teal-50 text-teal-700',
            self::SiapKirim => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            self::Dikirim => 'border-green-300 bg-green-100 text-green-900',
        };
    }
}
