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
        'sendPortalMail($config, $email, $subject, $body, [], true, $htmlBody)',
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
    'api/mail.php' => [
        'function portalMailHtmlDocument',
        'function portalMailHtmlFooter',
        'function portalMeetingConfirmationHtml',
        'Tilføj mødet til din kalender</a>',
        "'contentType' => \$htmlBody !== null ? 'HTML' : 'Text'",
        '$message[\'html\'] = $htmlBody;',
        'Content-Type: multipart/alternative',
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

require_once $root . '/api/mail.php';
$htmlDocument = portalMailHtmlDocument(
    '<p>Test</p>' . portalMailHtmlFooter(['portal_base_url' => 'https://portal.e-nv.dk'], true)
);
foreach (['<!doctype html>', '<p>Test</p>', 'min-profil.html', 'privatlivspolitik.html'] as $needle) {
    if (!str_contains($htmlDocument, $needle)) {
        fwrite(STDERR, "FEJL: HTML-mailen mangler {$needle}.\n");
        exit(1);
    }
}
$confirmationHtml = portalMeetingConfirmationHtml(
    'Møde & netværk',
    '03.12.2026',
    '09:30',
    'Testvej 1 & 2',
    'https://portal.e-nv.dk/api/index.php?action=meeting-calendar&token=test-token'
);
foreach (['Tilmeldingsbekræftelse', 'Møde &amp; netværk', 'Vi glæder os til at se dig til mødet!', '03.12.2026 kl. 09:30', 'Testvej 1 &amp; 2', 'token=test-token', 'Tilføj mødet til din kalender'] as $needle) {
    if (!str_contains($confirmationHtml, $needle)) {
        fwrite(STDERR, "FEJL: Mødebekræftelsen mangler {$needle}.\n");
        exit(1);
    }
}

fwrite(STDOUT, "OK: Nye mødedeltagere får bekræftelse og en sikker ICS-kalenderfil.\n");
