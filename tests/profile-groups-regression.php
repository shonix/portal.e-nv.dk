<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'api/index.php' => [
        "json_build_object(\\'id\\', group_rows.id::text, \\'name\\', group_rows.name)",
        "\$partner['groups'] = json_decode",
        'JOIN group_members gm',
    ],
    'partner-profil.html' => [
        '<dt>Grupper</dt>',
        'id="groups"',
        'partner.groups || []',
        'gruppe.html?id=',
        'class="group-link"',
    ],
];

$failures = [];
foreach ($checks as $file => $needles) {
    $contents = file_get_contents($root . '/' . $file);
    if ($contents === false) {
        $failures[] = "Kunne ikke læse {$file}.";
        continue;
    }
    foreach ($needles as $needle) {
        if (!str_contains($contents, $needle)) $failures[] = "{$file} mangler {$needle}.";
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) fwrite(STDERR, "FEJL: {$failure}\n");
    exit(1);
}

fwrite(STDOUT, "OK: Partnerprofiler viser deres grupper med links til gruppesiderne.\n");
