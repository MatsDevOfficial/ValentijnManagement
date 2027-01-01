<?php
declare(strict_types=1);

/** Maak de eerste beheerder aan vanaf de commandoregel (zonder standaardwachtwoord in de code). */
define('VALENTIJN_APP', true);
require_once __DIR__ . '/../src/bootstrap.php';

$first = $argv[1] ?? '';
$last = $argv[2] ?? '';
$password = $argv[3] ?? '';

if ($first === '' || $last === '') {
    fwrite(STDERR, "Gebruik: php bin/create_admin.php \"Voornaam\" \"Achternaam\"\n");
    exit(1);
}

if ($password === '' && function_exists('posix_isatty') && function_exists('exec') && posix_isatty(STDIN)) {
    fwrite(STDOUT, 'Wachtwoord: ');
    exec('stty -echo', $output, $status);
    if ($status !== 0) {
        fwrite(STDERR, "Wachtwoordprompt kon niet veilig worden gestart.\n");
        exit(1);
    }

    $promptValid = false;
    try {
        $line = fgets(STDIN);
        $password = $line === false ? '' : rtrim($line, "\r\n");
        fwrite(STDOUT, "\nHerhaal wachtwoord: ");
        $confirmation = fgets(STDIN);
        $promptValid = $password !== '' && $confirmation !== false
            && $password === rtrim($confirmation, "\r\n");
    } finally {
        exec('stty echo', $restoreOutput, $restoreStatus);
        fwrite(STDOUT, "\n");
        if ($restoreStatus !== 0) {
            fwrite(STDERR, "Terminalecho kon niet worden hersteld.\n");
            exit(1);
        }
    }
    if (!$promptValid) {
        fwrite(STDERR, "Wachtwoorden zijn leeg of komen niet overeen.\n");
        exit(1);
    }
}

if ($password === '') {
    fwrite(STDERR, "Voer dit script vanuit een terminal uit om veilig een wachtwoord in te voeren.\n");
    exit(1);
}

try {
    $id = UserRepository::create($first, $last, 'admin', $password);
    echo "Beheerder aangemaakt (id $id): $first $last\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Fout: ' . $e->getMessage() . "\n");
    exit(1);
}
