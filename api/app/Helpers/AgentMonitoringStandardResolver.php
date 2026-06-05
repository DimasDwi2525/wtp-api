<?php

namespace App\Helpers;

use Illuminate\Support\Facades\DB;

class AgentMonitoringStandardResolver
{
    public static function resolve(array $definition, object $row, string $parameter): array
    {
        if (! isset($definition['locationMaster']) || ! isset($row->lokasi)) {
            return ['min' => null, 'max' => null];
        }

        $master = $definition['locationMaster'];
        $standard = DB::table($master['table'])
            ->where($master['key'], $row->lokasi)
            ->first();

        if (! $standard) {
            return ['min' => null, 'max' => null];
        }

        $columns = self::standardColumns($parameter);

        return [
            'min' => self::numericValue($standard->{$columns['min']} ?? null),
            'max' => self::numericValue($standard->{$columns['max']} ?? null),
        ];
    }

    private static function standardColumns(string $parameter): array
    {
        return match ($parameter) {
            'ph' => ['min' => 'ph_min', 'max' => 'ph_max'],
            'turbidity' => ['min' => null, 'max' => 'turb_max'],
            default => ['min' => null, 'max' => $parameter.'_max'],
        };
    }

    private static function numericValue(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
