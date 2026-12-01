<?php

namespace Database\Seeders;

use App\Models\Shift;
use Illuminate\Database\Seeder;

class ShiftSeeder extends Seeder
{
    public function run(): void
    {
        $shifts = [
            [
                'code' => Shift::CODE_SHIFT_1,
                'name' => 'Shift 1',
                'start_time' => '06:00:00',
                'end_time' => '14:00:00',
                'crosses_midnight' => false,
                'is_active' => true,
            ],
            [
                'code' => Shift::CODE_SHIFT_2,
                'name' => 'Shift 2',
                'start_time' => '14:00:00',
                'end_time' => '22:30:00',
                'crosses_midnight' => false,
                'is_active' => true,
            ],
            [
                'code' => Shift::CODE_SHIFT_3,
                'name' => 'Shift 3',
                'start_time' => '22:00:00',
                'end_time' => '06:30:00',
                'crosses_midnight' => true,
                'is_active' => true,
            ],
        ];

        foreach ($shifts as $shift) {
            Shift::updateOrCreate(
                ['code' => $shift['code']],
                $shift
            );
        }
    }
}
