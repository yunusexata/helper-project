<?php

namespace App\Enums;

enum HelperJobdeskRequestType: string
{
    case UrusanKantor = 'Urusan Kantor';
    case InstruksiPakNovi = 'Instruksi Pak Novi';

    /**
     * Return all valid string values for validation rules.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
