<?php

/**
 * FAIL-SAFE rules (spec 002, Review 4 S4, user decision): a wrong automatic link is permanent, so an unknown word blocks
 * the link. Every description token must be explained by a token of the product name or by a harmless label (bio, igp,
 * extra, fresco, italia, a region, sfuso, cat, vaschetta...); brands are not harmless. The first word of the product name
 * must be explained too; an abbreviation prefix needs 4 letters; near-spelling does not bridge different products.
 * Rows below that a careful human would link but the rules refuse are `null` and marked "missed link".
 *
 * Realistic abbreviated Italian receipt descriptions with the product a careful human would link (spec 002 task A9,
 * AC-51, AC-53, AC-70). `expected` is the Starter catalogue product name (catalog.php) or null when the line must stay
 * unlinked: not in the catalogue, ambiguous between varieties, brand-only, or the stated unit does not match (AC-53).
 * `unit` is the unit stated on the line (already normalised to kg, l or piece) or null.
 *
 * @return list<array{description: string, unit: string|null, expected: string|null}>
 */

return [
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
    ['description' => 'CICORIA CATALOGNA', 'unit' => null, 'expected' => 'Cicoria Catalogna'],
    ['description' => 'RADICCHIO TREVISO', 'unit' => null, 'expected' => 'Radicchio Rosso Di Treviso'],
    ['description' => 'SPINACI', 'unit' => null, 'expected' => 'Spinaci A Foglia Liscia O Riccia'],
    ['description' => 'PEPERONI QUADRATI', 'unit' => null, 'expected' => 'Peperoni Quadrati'],
    ['description' => 'CETRIOLI', 'unit' => null, 'expected' => 'Cetrioli'],
    ['description' => 'POMOD DATTERINI', 'unit' => null, 'expected' => 'Pomodori Da Insalata Datterini'],
    ['description' => 'POMODORI SAN MARZANO', 'unit' => null, 'expected' => 'Pomodori Da Sugo Tipo San Marzano'],
    ['description' => 'FAGIOLINI', 'unit' => null, 'expected' => 'Fagiolini Metis (filiformi, Cornetti)'],
    ['description' => 'CAROTE', 'unit' => 'kg', 'expected' => 'Carote'],
    ['description' => 'CAROTE BIO', 'unit' => null, 'expected' => 'Carote'],
    ['description' => 'FINOCCHI', 'unit' => null, 'expected' => 'Finocchi Tondi'],
    ['description' => 'PATATE', 'unit' => null, 'expected' => 'Patate Comuni Lunghe'],
    ['description' => 'CIPOLLOTTO', 'unit' => null, 'expected' => 'Cipollotto Fresco Gambo (bianco)'],
    ['description' => 'LIMONI GIALLI', 'unit' => 'kg', 'expected' => 'Limoni Gialli'],
    ['description' => 'AGLIO', 'unit' => null, 'expected' => 'Agli Bianchi Secchi'],
    // Abbreviations of 4 letters or more still link (rule 3).
    ['description' => 'PESC PERCOCHE', 'unit' => null, 'expected' => 'Pesche Percoche'],
    ['description' => 'PESC PASTA GIAL', 'unit' => null, 'expected' => 'Pesche Pasta Gialla'],
    ['description' => 'PATAT COMUNI', 'unit' => null, 'expected' => 'Patate Comuni Lunghe'],
    ['description' => 'SPIN FOGLIA', 'unit' => null, 'expected' => 'Spinaci A Foglia Liscia O Riccia'],
    ['description' => 'POMOD SAN MARZ', 'unit' => null, 'expected' => 'Pomodori Da Sugo Tipo San Marzano'],
    // Harmless labels never block (rule 1).
    ['description' => 'CAROTE ITALIA', 'unit' => null, 'expected' => 'Carote'],
    ['description' => 'CAROTE SFUSE', 'unit' => null, 'expected' => 'Carote'],
    ['description' => 'CAROTE CAT I', 'unit' => null, 'expected' => 'Carote'],
    ['description' => 'LIMONI GIALLI SICILIA', 'unit' => 'kg', 'expected' => 'Limoni Gialli'],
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
    // Processed or compound goods built on a fresh-produce word (S4, Review 3): not the fresh product.
    ['description' => 'SUCCO ANANAS', 'unit' => null, 'expected' => null],
    ['description' => 'ANANAS SCIROPPATO', 'unit' => null, 'expected' => null],
    ['description' => 'TORTA CAROTE', 'unit' => null, 'expected' => null],
    ['description' => 'SUCCO CAROTE', 'unit' => null, 'expected' => null],
    ['description' => 'CETRIOLI SOTTACETO', 'unit' => null, 'expected' => null],
    ['description' => 'CLEMENTINE SUCCO', 'unit' => null, 'expected' => null],
    ['description' => 'SUCCO MELA', 'unit' => null, 'expected' => null],
    ['description' => 'CONFETTURA PESCHE', 'unit' => null, 'expected' => null],
    ['description' => 'YOGURT BANANA', 'unit' => null, 'expected' => null],
    ['description' => 'TORTA MELE', 'unit' => null, 'expected' => null],
    ['description' => 'GELATO LIMONE', 'unit' => null, 'expected' => null],
    ['description' => 'PATATE SURGELATE', 'unit' => null, 'expected' => null],
    ['description' => 'SPINACI SURGELATI', 'unit' => null, 'expected' => null],
    ['description' => 'CHIPS PATATE', 'unit' => null, 'expected' => null],
    ['description' => 'PASSATA POMODORO', 'unit' => null, 'expected' => null],
    ['description' => 'FAGIOLINI SCATOLA', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLE SOTTACETO', 'unit' => null, 'expected' => null],
    ['description' => 'INSALATA RISO', 'unit' => null, 'expected' => null],
    // Review 4 wrong links (S4): an unexplained word, or a different product, must block the link.
    ['description' => 'PASTA', 'unit' => null, 'expected' => null],
    ['description' => 'PASTA GIALLA', 'unit' => null, 'expected' => null],
    ['description' => 'FINOCCHIONA', 'unit' => null, 'expected' => null],
    ['description' => 'FINOCCHIETTO', 'unit' => null, 'expected' => null],
    ['description' => 'FAGIOLI', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLE ROSSE IN AGRODOLCE', 'unit' => null, 'expected' => null],
    ['description' => 'CETRIOLI AGRODOLCE', 'unit' => null, 'expected' => null],
    ['description' => 'ANANAS CANDITO', 'unit' => null, 'expected' => null],
    ['description' => 'POMODORI CILIEGINI LATTINA', 'unit' => null, 'expected' => null],
    ['description' => 'POMODORI PERINI', 'unit' => null, 'expected' => null],
    ['description' => 'PESCHE PASTA BIANCA', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLOTTO ROSSO', 'unit' => null, 'expected' => null],
    // Review 4 doubtful: cut or bagged goods, unexplained words.
    ['description' => 'CAROTE GRATTUGIATE', 'unit' => null, 'expected' => null],
    ['description' => 'CAROTE JULIENNE', 'unit' => null, 'expected' => null],
    ['description' => 'CAROTE A RONDELLE', 'unit' => null, 'expected' => null],
    ['description' => 'ANANAS A FETTE', 'unit' => null, 'expected' => null],
    ['description' => 'ANANAS PEZZI', 'unit' => null, 'expected' => null],
    ['description' => 'ANANAS DEL MONTE', 'unit' => null, 'expected' => null],
    // Brand-only extra word: not harmless, a missed link on purpose (user decision; was linked to Banane).
    ['description' => 'BANANE CHIQUITA', 'unit' => null, 'expected' => null],
    // Missed links by the fail-safe rules (a human would link these).
    // Rule 3: a 3-letter abbreviation is not a prefix (N13): PAT, PES, SPI, POM, CIP are unexplained.
    ['description' => 'PAT COMUNI', 'unit' => null, 'expected' => null],
    ['description' => 'PAT COM LUNGHE', 'unit' => null, 'expected' => null],
    ['description' => 'PES PERCOCHE', 'unit' => null, 'expected' => null],
    ['description' => 'PES PASTA GIALLA', 'unit' => null, 'expected' => null],
    ['description' => 'SPI FOGLIA', 'unit' => null, 'expected' => null],
    ['description' => 'POM SAN MAR', 'unit' => null, 'expected' => null],
    ['description' => 'POM SAN MARZ', 'unit' => null, 'expected' => null],
    ['description' => 'POM CILIEGINO', 'unit' => null, 'expected' => null],
    ['description' => 'CIP BIANCHE', 'unit' => null, 'expected' => null],
    // Rule 2: the first word of the product name (Insalata) is not in the description.
    ['description' => 'LATTUGA CAPPUCCIA', 'unit' => null, 'expected' => null],
    // S4 remainder (Review 5): a one-letter difference in the middle of a short word must not link (this is "must not
    // link", not an accepted miss): near-spelling is allowed only at the end of the word.
    ['description' => 'PEPE', 'unit' => null, 'expected' => null],
    ['description' => 'PERLE', 'unit' => null, 'expected' => null],
    ['description' => 'MIELE', 'unit' => null, 'expected' => null],
    ['description' => 'PESCE', 'unit' => null, 'expected' => null],
    // Rule 1: "gial" is not in "Patate Comuni Lunghe"; "tropea" is an origin but not in the harmless list.
    ['description' => 'PATATE GIAL', 'unit' => null, 'expected' => null],
    ['description' => 'CIPOLLE ROSSE TROPEA', 'unit' => null, 'expected' => null],
];
