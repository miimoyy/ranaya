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
