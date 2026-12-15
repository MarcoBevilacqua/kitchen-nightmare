<?php

namespace App\Receipts\Matching;

/**
 * Why a description was or was not linked to a catalog product (R15).
 */
enum MatchReason
{
    case Linked;
    case NoTokens;
    case BelowThreshold;
    case NoLead;
    case UnexplainedWord;
    case FirstWordMissing;
    case UnitMismatch;
}
