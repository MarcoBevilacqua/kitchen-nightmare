<?php

namespace App\Enums;

/**
 * The unit a catalog price is expressed in: EUR per kg, per litre or per piece (R4).
 */
enum CatalogUnit: string
{
    case Kg = 'kg';
    case L = 'l';
    case Piece = 'piece';
}
