<?php

if (! function_exists('rupiah')) {
    function rupiah(float|int|string|null $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }
}

if (! function_exists('compact_number')) {
    function compact_number(float|int|string|null $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }
}

if (! function_exists('normalize_city')) {
    function normalize_city(?string $city): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', (string) $city) ?? '');

        if ($clean === '') {
            return 'Bogor';
        }

        $clean = preg_replace('/^kota\s+/iu', '', $clean) ?? $clean;

        return \Illuminate\Support\Str::title(mb_strtolower(trim($clean)));
    }
}

if (! function_exists('haversine_km')) {
    function haversine_km(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 2);
    }
}
