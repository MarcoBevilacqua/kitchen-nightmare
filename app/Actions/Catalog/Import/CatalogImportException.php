<?php

namespace App\Actions\Catalog\Import;

use RuntimeException;

/**
 * An expected failure of the import (unreadable file, missing field). The message is already translated.
 */
class CatalogImportException extends RuntimeException {}
