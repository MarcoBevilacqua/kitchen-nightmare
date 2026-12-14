<?php

namespace App\Enums;

/**
 * How the quantity of a line was obtained (R2).
 */
enum QuantitySource: string
{
    case Explicit = 'explicit';
    case Estimated = 'estimated';
    case UserEntered = 'user_entered';
    case Unknown = 'unknown';
}
