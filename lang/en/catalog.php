<?php

return [
    'not_found' => 'Not found.',

    'import' => [
        'rows_imported' => 'Rows imported: :count',
        'rows_with_warning' => 'Rows imported with a warning: :count',
        'rows_skipped' => 'Rows skipped: :count',
        'products_created' => 'Products created: :count',
        'prices_created' => 'Prices created: :count',
        'prices_updated' => 'Prices updated: :count',
        'prices_unchanged' => 'Prices unchanged: :count',
        'another_running' => 'Another import is running.',
        'file_unreadable' => 'The file does not exist or cannot be read.',
        'missing_field' => 'The file has no ":field" column.',
        'unexpected_error' => 'Unexpected error:',
        'source_too_long' => 'The source name must be at most 200 characters.',
        'columns' => [
            'line' => 'Line',
            'product' => 'Product',
            'province' => 'Province',
            'reason' => 'Reason',
        ],
        'reasons' => [
            'invalid_month' => 'Invalid year or month',
            'unknown_province' => 'Unknown province',
            'empty_product_name' => 'Empty product name',
            'unit_not_recognised' => 'Unit not recognised',
            'invalid_average_price' => 'Invalid average price',
            'price_out_of_range' => 'Price out of range',
            'duplicate_row' => 'Duplicate row',
            'older_month_in_file' => 'Older month for the same product in the file',
            'price_range_missing' => 'Warning: min or max price missing or invalid',
            'price_range_inconsistent' => 'Warning: min or max price inconsistent with the average',
        ],
    ],
];
