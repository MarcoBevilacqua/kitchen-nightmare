<?php

namespace App\Receipts\Extraction;

/**
 * What the extractor says a printed line is.
 */
enum ExtractedLineKind: string
{
    case Item = 'item';
    case Discount = 'discount';
    case NonItem = 'non_item';
    case VoidOrReturn = 'void_or_return';
    case Unclear = 'unclear';
}
