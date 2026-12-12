<?php

namespace App\Actions\Catalog\Import;

use RuntimeException;

/**
 * Thrown inside the import transaction when another import holds the lock, to roll it back (AC-55).
 */
class ImportRefusedException extends RuntimeException {}
