<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Extractor implementation
    |--------------------------------------------------------------------------
    |
    | Which `App\Contracts\ReceiptExtractor` reads the uploaded files (task A5 binds it).
    |
    */

    'extractor' => 'claude',

    /*
    |--------------------------------------------------------------------------
    | Upload limit
    |--------------------------------------------------------------------------
    |
    | Largest accepted receipt file, in kilobytes (AC-3). The database holds a hard ceiling of 5 MB.
    |
    */

    'max_upload_kb' => 5120,

    /*
    |--------------------------------------------------------------------------
    | Extraction provider
    |--------------------------------------------------------------------------
    |
    | `key` is stored on the user when they accept the notice (AC-50); changing
    | it makes the app ask again. `name` is shown in the notice.
    |
    */

    'provider' => [
        'key' => 'anthropic',
        'name' => 'Anthropic (Claude)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Claude
    |--------------------------------------------------------------------------
    */

    'claude' => [
        'model' => env('RECEIPT_EXTRACTION_MODEL', 'claude-opus-5-5'),
        'effort' => env('RECEIPT_EXTRACTION_EFFORT', 'medium'),
        'max_tokens' => 16000,
        'timeout_seconds' => 60,
        'max_image_edge' => 1568,
    ],

];
