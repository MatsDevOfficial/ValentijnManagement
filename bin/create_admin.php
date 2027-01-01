<?php
declare(strict_types=1);

/** Maak de eerste beheerder aan vanaf de commandoregel (zonder standaardwachtwoord in de code). */
define('VALENTIJN_APP', true);
require_once __DIR__ . '/../src/bootstrap.php';

$first = $argv[1] ?? '';
$last = $argv[2] ?? '';
$password = $argv[3] ?? '';

if ($first === '' || $last === '' || $password === '') {
    fwrite(STDERR, "Gebruik: php bin/create_admin.php \"Voornaam\" \"Achternaam\" \"Wachtwoord\"\n");
    exit(1);
}

try {
    $id = UserRepository::create($first, $last, 'admin', $password);
    echo "Beheerder aangemaakt (id $id): $first $last\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Fout: ' . $e->getMessage() . "\n");
    exit(1);
}
