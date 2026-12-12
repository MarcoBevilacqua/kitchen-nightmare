<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default source name
    |--------------------------------------------------------------------------
    |
    | Recorded on every Reference price created or updated by `catalog:import`
    | when the `--source` option is not given.
    |
    */

    'default_source_name' => env('CATALOG_DEFAULT_SOURCE_NAME', 'MIMIT – Osservatorio prezzi e tariffe'),

    /*
    |--------------------------------------------------------------------------
    | Import chunk size
    |--------------------------------------------------------------------------
    |
    | Rows per INSERT statement during the Starter catalog import.
    |
    */

    'import_chunk_size' => (int) env('CATALOG_IMPORT_CHUNK_SIZE', 500),

];
