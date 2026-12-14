<?php

namespace App\Enums;

/**
 * Why a Receipt is `failed` (AC-21).
 */
enum ReceiptFailureReason: string
{
    case Unreadable = 'unreadable';
    case ExtractionFailed = 'extraction_failed';
}
