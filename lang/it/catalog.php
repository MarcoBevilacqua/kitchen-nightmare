<?php

return [
    'not_found' => 'Non trovato.',

    'import' => [
        'rows_imported' => 'Righe importate: :count',
        'rows_with_warning' => 'Righe importate con avviso: :count',
        'rows_skipped' => 'Righe saltate: :count',
        'products_created' => 'Prodotti creati: :count',
        'prices_created' => 'Prezzi creati: :count',
        'prices_updated' => 'Prezzi aggiornati: :count',
        'prices_unchanged' => 'Prezzi invariati: :count',
        'another_running' => "Un'altra importazione è in corso.",
        'file_unreadable' => 'Il file non esiste o non può essere letto.',
        'missing_field' => 'Nel file manca la colonna ":field".',
        'unexpected_error' => 'Errore imprevisto:',
        'source_too_long' => 'Il nome della fonte può avere al massimo 200 caratteri.',
        'columns' => [
            'line' => 'Riga',
            'product' => 'Prodotto',
            'province' => 'Provincia',
            'reason' => 'Motivo',
        ],
        'reasons' => [
            'invalid_month' => 'Anno o mese non validi',
            'unknown_province' => 'Provincia sconosciuta',
            'empty_product_name' => 'Nome prodotto vuoto',
            'unit_not_recognised' => 'Unità non riconosciuta',
            'invalid_average_price' => 'Prezzo medio non valido',
            'price_out_of_range' => 'Prezzo fuori intervallo',
            'duplicate_row' => 'Riga duplicata',
            'older_month_in_file' => 'Mese più vecchio per lo stesso prodotto nel file',
            'price_range_missing' => 'Avviso: prezzo minimo o massimo mancante o non valido',
            'price_range_inconsistent' => 'Avviso: prezzo minimo o massimo incoerente con la media',
        ],
    ],
];
