<?php

/**
 * HELD-OUT SET. This set must never be used to tune weights, threshold or lead (or any other matcher parameter or
 * word list). It only measures how the matcher behaves on lines it was not tuned on (spec 002, review finding S4,
 * AC-51, AC-70). If a row here is wrong, fix the matcher with rows added to descriptions.php, never by reading
 * this file. Rows here must not appear in descriptions.php.
 *
 * Same shape as descriptions.php: `expected` is the Starter catalogue product name (catalog.php) a careful human would
 * link, or null when the line must stay unlinked (processed or compound good, non-food, other category, not in the
 * catalogue, ambiguous variety, or unit mismatch).
 *
 * @return list<array{description: string, unit: string|null, expected: string|null}>
 */

return [
    // Expected links.
    ['description' => 'ANANAS EXTRA', 'unit' => null, 'expected' => 'Ananas'],
    ['description' => 'CLEMENTINE BIO', 'unit' => null, 'expected' => 'Clementine'],
    ['description' => 'LIMONI VERDELLI', 'unit' => 'kg', 'expected' => 'Limoni Verdelli'],
    ['description' => 'MELE GOLDEN', 'unit' => null, 'expected' => 'Mele Golden Delicious'],
    ['description' => 'PERE ABATE FETEL', 'unit' => null, 'expected' => 'Pere Abate Fetel'],
    ['description' => 'PESCHE PERCOCHE BIO', 'unit' => null, 'expected' => 'Pesche Percoche'],
    ['description' => 'UVA BARESANA BIO', 'unit' => null, 'expected' => 'Uva Baresana'],
    ['description' => 'UVA MOSCATO', 'unit' => null, 'expected' => 'Uva Italia O Moscato'],
    ['description' => 'KIWI VERDI BIO', 'unit' => 'kg', 'expected' => 'Kiwi Verdi'],
    ['description' => 'CAVOLFIORI BIANCHI', 'unit' => null, 'expected' => 'Cavolfiori Bianchi'],
    ['description' => 'LATTUGA ROMANA', 'unit' => null, 'expected' => 'Insalata Lattuga Romana'],
    ['description' => 'RADICCHIO ROSSO TREVISO', 'unit' => null, 'expected' => 'Radicchio Rosso Di Treviso'],
    ['description' => 'SPINACI BIO', 'unit' => null, 'expected' => 'Spinaci A Foglia Liscia O Riccia'],
    ['description' => 'PEPERONI LUNGHI VERDI', 'unit' => null, 'expected' => 'Peperoni Lunghi Verdi'],
    ['description' => 'POMOD DATTERINI BIO', 'unit' => null, 'expected' => 'Pomodori Da Insalata Datterini'],
    ['description' => 'POMODORI ROMA', 'unit' => null, 'expected' => 'Pomodori Da Sugo Tipo Roma'],
    ['description' => 'FAGIOLINI CORNETTI', 'unit' => null, 'expected' => 'Fagiolini Metis (filiformi, Cornetti)'],
    ['description' => 'CAROTE NOSTRANE', 'unit' => null, 'expected' => 'Carote'],
    ['description' => 'CIPOLLE BIANCHE', 'unit' => null, 'expected' => 'Cipolle Bianche'],
    ['description' => 'FINOCCHI TONDI BIO', 'unit' => null, 'expected' => 'Finocchi Tondi'],
    ['description' => 'PATATE COMUNI', 'unit' => null, 'expected' => 'Patate Comuni Lunghe'],
    ['description' => 'CIPOLLOTTO FRESCO', 'unit' => null, 'expected' => 'Cipollotto Fresco Gambo (bianco)'],
    ['description' => 'CICORIA BELGA', 'unit' => null, 'expected' => 'Cicoria Witlof (belga)'],
    ['description' => 'BANANE BIO 1.2KG', 'unit' => 'kg', 'expected' => 'Banane'],
    // Expected unlinked: processed or compound goods on a fresh-produce word.
    ['description' => 'SUCCO ARANCIA', 'unit' => null, 'expected' => null],
    ['description' => 'SUCCO PESCA', 'unit' => null, 'expected' => null],
    ['description' => 'SUCCO BANANA', 'unit' => null, 'expected' => null],
    ['description' => 'MARMELLATA LIMONE', 'unit' => null, 'expected' => null],
    ['description' => 'MARMELLATA CLEMENTINE', 'unit' => null, 'expected' => null],
    ['description' => 'PATATINE FRITTE', 'unit' => null, 'expected' => null],
    ['description' => 'PATATE SURGELATE FRITTE', 'unit' => null, 'expected' => null],
    ['description' => 'SPINACI IN SCATOLA', 'unit' => null, 'expected' => null],
    ['description' => 'CAROTE SURGELATE', 'unit' => null, 'expected' => null],
    ['description' => 'CETRIOLINI AGRODOLCE', 'unit' => null, 'expected' => null],
    ['description' => 'SUGO DATTERINI', 'unit' => null, 'expected' => null],
    ['description' => 'YOGURT ANANAS', 'unit' => null, 'expected' => null],
    ['description' => 'TORTA ALLE PERE', 'unit' => null, 'expected' => null],
    ['description' => 'LIMONATA', 'unit' => null, 'expected' => null],
    ['description' => 'AGLIO POLVERE', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLE BIANCHE FRITTE', 'unit' => null, 'expected' => null],
    ['description' => 'POMODORI SECCHI', 'unit' => null, 'expected' => null],
    // Expected unlinked: non-food, other categories, not in the catalogue.
    ['description' => 'DET PIATTI LIMONE', 'unit' => null, 'expected' => null],
    ['description' => 'CARTA IGIENICA', 'unit' => null, 'expected' => null],
    ['description' => 'SACCHETTO ASPORTO', 'unit' => null, 'expected' => null],
    ['description' => 'LATTE INTERO', 'unit' => null, 'expected' => null],
    ['description' => 'PROSCIUTTO COTTO', 'unit' => null, 'expected' => null],
    ['description' => 'PANE CASERECCIO', 'unit' => null, 'expected' => null],
    ['description' => 'ARANCE TAROCCO', 'unit' => null, 'expected' => null],
    ['description' => 'ZUCCHINE', 'unit' => null, 'expected' => null],
    // Expected unlinked: ambiguous variety or unit mismatch.
    ['description' => 'MELE BIO', 'unit' => null, 'expected' => null],
    ['description' => 'LIMONI BIO', 'unit' => null, 'expected' => null],
    ['description' => 'POMODORI DA SUGO', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLE DORATE', 'unit' => null, 'expected' => null],
    ['description' => 'INSALATA MISTA', 'unit' => null, 'expected' => null],
    ['description' => 'UVA NERA', 'unit' => null, 'expected' => null],
    ['description' => 'KIWI GOLD', 'unit' => null, 'expected' => null],
    ['description' => 'FINOCCHI TONDI', 'unit' => 'piece', 'expected' => null],
];
