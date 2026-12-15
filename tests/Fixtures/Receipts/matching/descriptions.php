<?php

/**
 * Realistic abbreviated Italian receipt descriptions with the product a careful human would link (spec 002 task A9,
 * AC-51, AC-53, AC-70). `expected` is the Starter catalogue product name (catalog.php) or null when the line must stay
 * unlinked: not in the catalogue, ambiguous between varieties, brand-only, or the stated unit does not match (AC-53).
 * `unit` is the unit stated on the line (already normalised to kg, l or piece) or null.
 *
 * @return list<array{description: string, unit: string|null, expected: string|null}>
 */

return [
    ['description' => 'BANANE CHIQUITA', 'unit' => null, 'expected' => 'Banane'],
    ['description' => 'BANANE', 'unit' => 'kg', 'expected' => 'Banane'],
    ['description' => 'ANANAS', 'unit' => null, 'expected' => 'Ananas'],
    ['description' => 'CLEMENTINE', 'unit' => null, 'expected' => 'Clementine'],
    ['description' => 'MELE GOLD DEL', 'unit' => null, 'expected' => 'Mele Golden Delicious'],
    ['description' => 'MELE ROSSE DELICIOUS', 'unit' => null, 'expected' => 'Mele Delicious Rosse'],
    ['description' => 'PERE ABATE', 'unit' => null, 'expected' => 'Pere Abate Fetel'],
    ['description' => 'PESCHE PERCOCHE', 'unit' => null, 'expected' => 'Pesche Percoche'],
    ['description' => 'PESCHE PASTA GIALLA', 'unit' => 'kg', 'expected' => 'Pesche Pasta Gialla'],
    ['description' => 'UVA BARESANA', 'unit' => null, 'expected' => 'Uva Baresana'],
    ['description' => 'UVA ITALIA', 'unit' => null, 'expected' => 'Uva Italia O Moscato'],
    ['description' => 'KIWI VERDI', 'unit' => null, 'expected' => 'Kiwi Verdi'],
    ['description' => 'CAVOLFIORE', 'unit' => null, 'expected' => 'Cavolfiori Bianchi'],
    ['description' => 'INSAL ROMANA', 'unit' => null, 'expected' => 'Insalata Lattuga Romana'],
    ['description' => 'LATTUGA CAPPUCCIA', 'unit' => null, 'expected' => 'Insalata Lattuga Cappuccia'],
    ['description' => 'CICORIA CATALOGNA', 'unit' => null, 'expected' => 'Cicoria Catalogna'],
    ['description' => 'RADICCHIO TREVISO', 'unit' => null, 'expected' => 'Radicchio Rosso Di Treviso'],
    ['description' => 'SPINACI', 'unit' => null, 'expected' => 'Spinaci A Foglia Liscia O Riccia'],
    ['description' => 'PEPERONI QUADRATI', 'unit' => null, 'expected' => 'Peperoni Quadrati'],
    ['description' => 'CETRIOLI', 'unit' => null, 'expected' => 'Cetrioli'],
    ['description' => 'POMOD DATTERINI', 'unit' => null, 'expected' => 'Pomodori Da Insalata Datterini'],
    ['description' => 'POM CILIEGINO', 'unit' => null, 'expected' => 'Pomodori Da Insalata Ciliegini Rossi A Grappolo'],
    ['description' => 'POMODORI SAN MARZANO', 'unit' => null, 'expected' => 'Pomodori Da Sugo Tipo San Marzano'],
    ['description' => 'FAGIOLINI', 'unit' => null, 'expected' => 'Fagiolini Metis (filiformi, Cornetti)'],
    ['description' => 'CAROTE', 'unit' => 'kg', 'expected' => 'Carote'],
    ['description' => 'CAROTE BIO', 'unit' => null, 'expected' => 'Carote'],
    ['description' => 'CIPOLLE ROSSE TROPEA', 'unit' => null, 'expected' => 'Cipolle Rosse'],
    ['description' => 'FINOCCHI', 'unit' => null, 'expected' => 'Finocchi Tondi'],
    ['description' => 'PATATE', 'unit' => null, 'expected' => 'Patate Comuni Lunghe'],
    ['description' => 'CIPOLLOTTO', 'unit' => null, 'expected' => 'Cipollotto Fresco Gambo (bianco)'],
    ['description' => 'LIMONI GIALLI', 'unit' => 'kg', 'expected' => 'Limoni Gialli'],
    ['description' => 'AGLIO', 'unit' => null, 'expected' => 'Agli Bianchi Secchi'],
    ['description' => 'PATATE GIAL', 'unit' => null, 'expected' => 'Patate Comuni Lunghe'],
    // Expected unlinked from here on.
    ['description' => 'LAT PS INT', 'unit' => null, 'expected' => null],
    ['description' => 'PASTA DE CECCO', 'unit' => null, 'expected' => null],
    ['description' => 'LIMONI', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLE', 'unit' => null, 'expected' => null],
    ['description' => 'PESCHE', 'unit' => null, 'expected' => null],
    ['description' => 'MELE', 'unit' => null, 'expected' => null],
    ['description' => 'UVA', 'unit' => null, 'expected' => null],
    ['description' => 'INSALATA', 'unit' => null, 'expected' => null],
    ['description' => 'PEPERONI', 'unit' => null, 'expected' => null],
    ['description' => 'CICORIA', 'unit' => null, 'expected' => null],
    ['description' => 'POMODORI', 'unit' => null, 'expected' => null],
    ['description' => 'BIO', 'unit' => null, 'expected' => null],
    ['description' => 'COOP', 'unit' => null, 'expected' => null],
    ['description' => 'MOZZARELLA GALBANI', 'unit' => null, 'expected' => null],
    ['description' => 'ACQUA NATURALE 1.5L', 'unit' => null, 'expected' => null],
    ['description' => 'CAFFE\' LAVAZZA', 'unit' => null, 'expected' => null],
    ['description' => 'OLIO EXTRA VERGINE', 'unit' => null, 'expected' => null],
    ['description' => 'KIWI VERDI', 'unit' => 'piece', 'expected' => null],
    ['description' => 'BANANE', 'unit' => 'piece', 'expected' => null],
    ['description' => 'ANANAS', 'unit' => 'piece', 'expected' => null],
];
