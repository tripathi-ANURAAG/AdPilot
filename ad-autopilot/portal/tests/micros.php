<?php
declare(strict_types=1);

use Portal\Services\CsvIngestor;

require dirname(__DIR__) . '/src/Services/CsvIngestor.php';

foreach ([
    ['0', 0], ['0000.000001', 1], ['10.01', 10010000],
    ['12.123456', 12123456], ['9007199254.740993', 9007199254740993],
    ['9223372036854.775807', PHP_INT_MAX],
] as [$amount, $expected]) {
    if (CsvIngestor::micros($amount) !== $expected) {
        throw new RuntimeException("Incorrect conversion for $amount");
    }
}

foreach (['', '-1', '1,000', '1e3', '1.0000009', '9223372036854.775808'] as $invalid) {
    try {
        CsvIngestor::micros($invalid);
    } catch (DomainException) {
        continue;
    }
    throw new RuntimeException("Accepted invalid amount $invalid");
}
echo "All decimal conversion checks passed.\n";
