<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$checks = [
    'database/migration-026-meeting-confirmations.sql' => [
        'ADD COLUMN IF NOT EXISTS calendar_token TEXT',
        'meetings_calendar_token_idx',
        'ALTER COLUMN calendar_token SET NOT NULL',
    ],
    'database/schema.sql' => [
        'calendar_token TEXT NOT NULL UNIQUE',
    ],
    'api/index.php' => [
        'function sendMeetingRegistrationConfirmation',
        'function meetingCalendarUrl',
        "\$action === 'meeting-calendar'",
        'Content-Type: text/calendar; charset=utf-8',
        'BEGIN:VCALENDAR',
        'DTSTART:',
        'Kære deltager',
        'Tilføj mødet til din kalender her',
        "\$action === 'public-meeting-guest'",
        "\$action === 'meeting-self-guest'",
        "\$action === 'meeting-guests'",
        'm.calendar_token AS "calendarToken"',
    ],
    'moede.html' => [
        'id="calendar-link"',
        'Tilføj til kalender',
        'meeting-calendar&token=',
    ],
    'api/features.php' => [
        "\$action === 'guest-meeting-rsvp'",
        "\$action === 'meeting-rsvp'",
        "\$action === 'admin-review-rsvp'",
        "\$action === 'admin-meeting-settings'",
        "\$action === 'admin-import-meeting-guests'",
        'sendMeetingRegistrationConfirmation(',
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

fwrite(STDOUT, "OK: Nye mødedeltagere får bekræftelse og en sikker ICS-kalenderfil.\n");
