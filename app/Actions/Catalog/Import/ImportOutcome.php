<?php

namespace App\Actions\Catalog\Import;

enum ImportOutcome
{
    case Completed;
    case Refused;
    case Failed;
}
