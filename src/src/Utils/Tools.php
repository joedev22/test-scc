<?php

namespace App\Utils;

class Tools
{
    public static function generateCode(string $prefix = '', int $length = 10)
    {
        $min = (int)str_pad('', $length, '1', STR_PAD_LEFT);
        $max = (int)str_pad('', $length, '6', STR_PAD_LEFT);

        return $prefix .'-'. random_int($min, $max);
    }

}
