<?php

return [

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

];
