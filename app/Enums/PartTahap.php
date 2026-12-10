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
            self::Tersedia => 'border-stage-tersedia-border bg-stage-tersedia-bg text-stage-tersedia-text',
            self::DiTray => 'border-stage-ditray-border bg-stage-ditray-bg text-stage-ditray-text',
            self::Dirakit => 'border-stage-dirakit-border bg-stage-dirakit-bg text-stage-dirakit-text',
            self::TF1 => 'border-stage-tf1-border bg-stage-tf1-bg text-stage-tf1-text',
            self::TF2 => 'border-stage-tf2-border bg-stage-tf2-bg text-stage-tf2-text',
            self::Receipts => 'border-stage-receipts-border bg-stage-receipts-bg text-stage-receipts-text',
            self::SiapKirim => 'border-stage-siapkirim-border bg-stage-siapkirim-bg text-stage-siapkirim-text',
            self::Dikirim => 'border-stage-dikirim-border bg-stage-dikirim-bg text-stage-dikirim-text',
        };
    }
}
