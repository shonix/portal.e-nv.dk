<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$header = file_get_contents($root . '/portal-header.js');
$failures = [];
if ($header === false) {
    $failures[] = 'Kunne ikke læse portal-header.js.';
} else {
    foreach ([
        'input[type="password"]',
        'portal-password-toggle',
        'Vis adgangskode',
        'Skjul adgangskode',
        'toggle.type = "button"',
        'input.type = visible ? "password" : "text"',
        'aria-pressed',
    ] as $needle) {
        if (!str_contains($header, $needle)) $failures[] = "portal-header.js mangler {$needle}.";
    }
}

foreach (['login.html', 'registrer.html', 'nulstil-adgangskode.html', 'min-profil.html', 'admin-brugere.html'] as $file) {
    $contents = file_get_contents($root . '/' . $file);
    if ($contents === false) {
        $failures[] = "Kunne ikke læse {$file}.";
        continue;
    }
    if (!str_contains($contents, 'type="password"')) $failures[] = "{$file} mangler et adgangskodefelt.";
    if (!str_contains($contents, 'portal-header.js')) $failures[] = "{$file} indlæser ikke den fælles adgangskodeknap.";
}

foreach (['login.html', 'registrer.html', 'nulstil-adgangskode.html'] as $file) {
    $contents = file_get_contents($root . '/' . $file);
    if ($contents !== false && !str_contains($contents, 'button[type="submit"]')) {
        $failures[] = "{$file} skal vælge formularens send-knap eksplicit, så øje-knappen ikke rammes.";
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) fwrite(STDERR, "FEJL: {$failure}\n");
    exit(1);
}

fwrite(STDOUT, "OK: Alle adgangskodefelter har en fælles, tilgængelig vis/skjul-knap.\n");
