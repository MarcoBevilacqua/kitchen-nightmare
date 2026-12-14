<?php

namespace App\Enums;

/**
 * Discount and Non-item lines are never stored (AC-16, AC-17), so only these two kinds exist.
 */
enum ReceiptLineKind: string
{
    case Item = 'item';
    case Unrecognised = 'unrecognised';
}
