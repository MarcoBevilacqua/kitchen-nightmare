<?php

namespace App\Enums;

/**
 * Where a Receipt is in its life: extraction queued, waiting for the owner, confirmed or failed.
 */
enum ReceiptStatus: string
{
    case Processing = 'processing';
    case ToReview = 'to_review';
    case Confirmed = 'confirmed';
    case Failed = 'failed';
}
