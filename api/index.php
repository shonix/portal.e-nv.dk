<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$userId = (int) ($_SESSION['user_id'] ?? 0);

function required(array $body, array $fields): void
{
    foreach ($fields as $field) {
        if (trim((string) ($body[$field] ?? '')) === '') respond(['error' => "Missing required field: $field."], 422);
    }
}

function nullable(array $body, string $field): ?string
{
    $value = trim((string) ($body[$field] ?? ''));
    return $value === '' ? null : $value;
}

function idList(array $body, string $multiField, string $singleField = ''): array
{
    $values = $body[$multiField] ?? [];
    if (!is_array($values)) {
        $values = [$values];
    }
    if (!$values && $singleField !== '' && trim((string) ($body[$singleField] ?? '')) !== '') {
        $values = [$body[$singleField]];
    }
    $ids = [];
    foreach ($values as $value) {
        $id = (int) $value;
        if ($id > 0) $ids[$id] = $id;
    }
    return array_values($ids);
}

function syncMeetingGroups(PDO $pdo, int $meetingId, array $groupIds): void
{
    $pdo->prepare('DELETE FROM meeting_groups WHERE meeting_id = :meeting_id')->execute(['meeting_id' => $meetingId]);
    $insert = $pdo->prepare(
        'INSERT INTO meeting_groups (meeting_id, group_id) VALUES (:meeting_id, :group_id) ON CONFLICT DO NOTHING'
    );
    foreach ($groupIds as $groupId) {
        $insert->execute(['meeting_id' => $meetingId, 'group_id' => (int) $groupId]);
    }
}

function missingGroupLabels(PDO $pdo, int $groupId): array
{
    $statement = $pdo->prepare(
        'SELECT l.id::text, l.name
         FROM partner_labels l
         WHERE NOT EXISTS (
             SELECT 1
             FROM group_members gm
             JOIN users u ON u.id = gm.user_id
             JOIN partners p ON p.user_id = u.id
               OR (p.user_id IS NULL AND LOWER(TRIM(p.email)) = LOWER(TRIM(u.email)))
             JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
             WHERE gm.group_id = :group_id
               AND ppl.label_id = l.id
         )
         ORDER BY l.name'
    );
    $statement->execute(['group_id' => $groupId]);
    return $statement->fetchAll();
}

function representedGroupLabels(PDO $pdo, int $groupId): array
{
    $statement = $pdo->prepare(
        'SELECT l.id::text, l.name
         FROM partner_labels l
         WHERE EXISTS (
             SELECT 1
             FROM group_members gm
             JOIN users u ON u.id = gm.user_id
             JOIN partners p ON p.user_id = u.id
               OR (p.user_id IS NULL AND LOWER(TRIM(p.email)) = LOWER(TRIM(u.email)))
             JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
             WHERE gm.group_id = :group_id
               AND ppl.label_id = l.id
         )
         ORDER BY l.name'
    );
    $statement->execute(['group_id' => $groupId]);
    return $statement->fetchAll();
}

function manualPartnerNames(?string $text): array
{
    $text = trim((string) $text);
    if ($text === '') return [];
    $parts = preg_split('/[\r\n,;]+/', $text) ?: [];
    $names = [];
    foreach ($parts as $part) {
        $name = trim(preg_replace('/\s+/', ' ', $part) ?: '');
        if ($name !== '') $names[$name] = $name;
    }
    return array_values($names);
}

function accountInvitationUrl(string $token): string
{
    global $config;
    return portalBaseUrl($config)
        . '/registrer.html?token=' . urlencode($token);
}

function passwordResetUrl(string $token): string
{
    global $config;
    return portalBaseUrl($config)
        . '/nulstil-adgangskode.html?token=' . urlencode($token);
}

function profilePictureDirectory(array $config): string
{
    return (string) ($config['profile_picture_dir'] ?? (dirname(__DIR__, 2) . '/portal-private/profile-pictures'));
}

function profileCoverDirectory(array $config): string
{
    return (string) ($config['profile_cover_dir'] ?? (dirname(__DIR__, 2) . '/portal-private/profile-covers'));
}

function groupPictureDirectory(array $config): string
{
    return (string) ($config['group_picture_dir'] ?? (dirname(__DIR__, 2) . '/portal-private/group-pictures'));
}

function meetingPictureDirectory(array $config): string
{
    return (string) ($config['meeting_picture_dir'] ?? (dirname(__DIR__, 2) . '/portal-private/meeting-pictures'));
}

function profilePictureUrl(array $partner): ?string
{
    if (empty($partner['profilePictureStoredName']) || empty($partner['id'])) return null;
    return 'api/index.php?action=profile-picture&partnerId=' . urlencode((string) $partner['id'])
        . '&v=' . urlencode((string) $partner['profilePictureStoredName']);
}

function profileCoverUrl(array $partner): ?string
{
    if (empty($partner['profileCoverStoredName']) || empty($partner['id'])) return null;
    return 'api/index.php?action=profile-cover&partnerId=' . urlencode((string) $partner['id'])
        . '&v=' . urlencode((string) $partner['profileCoverStoredName']);
}

function attachProfilePictureUrl(?array &$partner): void
{
    if (!$partner) return;
    $partner['profileImageUrl'] = profilePictureUrl($partner);
    $partner['profileCoverImageUrl'] = profileCoverUrl($partner);
    unset($partner['profilePictureStoredName']);
    unset($partner['profileCoverStoredName']);
}

function attachProfilePictureUrls(array &$partners): void
{
    foreach ($partners as &$partner) {
        attachProfilePictureUrl($partner);
    }
    unset($partner);
}

function groupCoverUrl(array $group): ?string
{
    if (empty($group['coverImageStoredName']) || empty($group['id'])) return null;
    return 'api/index.php?action=group-picture&groupId=' . urlencode((string) $group['id'])
        . '&v=' . urlencode((string) $group['coverImageStoredName']);
}

function attachGroupCoverUrl(?array &$group): void
{
    if (!$group) return;
    $group['coverImageUrl'] = groupCoverUrl($group);
    unset($group['coverImageStoredName']);
}

function attachGroupCoverUrls(array &$groups): void
{
    foreach ($groups as &$group) attachGroupCoverUrl($group);
    unset($group);
}

function meetingCoverUrl(array $meeting): ?string
{
    if (empty($meeting['coverImageStoredName']) || empty($meeting['id'])) return null;
    return 'api/index.php?action=meeting-picture&meetingId=' . urlencode((string) $meeting['id'])
        . '&v=' . urlencode((string) $meeting['coverImageStoredName']);
}

function attachMeetingCoverUrl(?array &$meeting): void
{
    if (!$meeting) return;
    $meeting['coverImageUrl'] = meetingCoverUrl($meeting);
    unset($meeting['coverImageStoredName']);
}

function attachMeetingCoverUrls(array &$meetings): void
{
    foreach ($meetings as &$meeting) attachMeetingCoverUrl($meeting);
    unset($meeting);
}

function meetingByKey(PDO $pdo, string $meetingKey): ?array
{
    $meeting = $pdo->prepare(
        'SELECT id, id::text AS "idText", slug, title, status,
                meeting_date::text AS "date", to_char(meeting_time, \'HH24:MI\') AS "time", to_char(ends_at, \'HH24:MI\') AS "effectiveEndTime",
                address, calendar_token AS "calendarToken",
                (SELECT COUNT(*) FROM meeting_groups mg WHERE mg.meeting_id = meetings.id)::int AS "groupCount"
         FROM meetings
         WHERE (:numeric_id > 0 AND id = :numeric_id) OR slug = :slug'
    );
    $numericId = ctype_digit($meetingKey) ? (int) $meetingKey : 0;
    $meeting->execute(['numeric_id' => $numericId, 'slug' => $meetingKey]);
    return $meeting->fetch() ?: null;
}

function meetingEndTime(array $body): ?string
{
    $end = nullable($body, 'endTime');
    if ($end === null) return null;
    if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $end) || $end === substr((string) $body['time'], 0, 5)) {
        respond(['error' => 'Vælg en gyldig sluttid, der er forskellig fra starttiden.'], 422);
    }
    return $end;
}

function meetingCalendarUrl(array $config, string $calendarToken): string
{
    return portalBaseUrl($config) . '/api/index.php?action=meeting-calendar&token=' . urlencode($calendarToken);
}

function sendMeetingRegistrationConfirmation(PDO $pdo, array $config, int $meetingId, string $email): array
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'error' => 'Ugyldig e-mailadresse.'];
    }
    $statement = $pdo->prepare(
        'SELECT title, meeting_date::text AS date, to_char(meeting_time, \'HH24:MI\') AS time, to_char(ends_at, \'HH24:MI\') AS "effectiveEndTime",
                address, calendar_token AS "calendarToken"
         FROM meetings WHERE id = :id'
    );
    $statement->execute(['id' => $meetingId]);
    $meeting = $statement->fetch();
    if (!$meeting) return ['sent' => false, 'error' => 'Mødet findes ikke.'];

    $subjectTitle = (string) preg_replace('/[\r\n]+/', ' ', (string) $meeting['title']);
    $subject = 'Mødebekræftelse: ' . $subjectTitle;
    $dateText = (new DateTimeImmutable((string) $meeting['date']))->format('d.m.Y');
    $calendarUrl = meetingCalendarUrl($config, (string) $meeting['calendarToken']);
    $timeRange = $meeting['time'] . '–' . $meeting['effectiveEndTime'];
    $body = "Kære deltager,\n\n" .
        'Vi glæder os til at se dig til mødet den ' . $dateText .
        ' kl. ' . $timeRange . ' på ' . (string) $meeting['address'] . "!\n\n" .
        "Tilføj mødet til din kalender her:\n" .
        $calendarUrl .
        "\n\nVenlig hilsen\nEjendomsnetværket";
    $htmlBody = portalMeetingConfirmationHtml(
        $subjectTitle,
        $dateText,
        $timeRange,
        (string) $meeting['address'],
        $calendarUrl
    );
    return sendPortalMail($config, $email, $subject, $body, [], true, $htmlBody);
}

function escapeIcsText(string $value): string
{
    return str_replace(["\\", ";", ",", "\r\n", "\r", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n", "\\n"], $value);
}

function selfGuestProfile(PDO $pdo, int $userId): ?array
{
    $statement = $pdo->prepare(
        'SELECT u.email, profile.name, profile.company
         FROM users u
         LEFT JOIN LATERAL (
             SELECT candidate.name, candidate.company
             FROM partners candidate
             WHERE candidate.user_id = u.id
                OR (candidate.user_id IS NULL AND LOWER(TRIM(candidate.email)) = LOWER(TRIM(u.email)))
             ORDER BY candidate.user_id NULLS LAST, candidate.id
             LIMIT 1
         ) profile ON TRUE
         WHERE u.id = :user_id'
    );
    $statement->execute(['user_id' => $userId]);
    return $statement->fetch() ?: null;
}

function hasMeetingAccess(PDO $pdo, array $meeting, int $userId): bool
{
    if (($_SESSION['role'] ?? null) === 'admin' || (int) $meeting['groupCount'] === 0) return true;
    $access = $pdo->prepare(
        'SELECT 1
         FROM meeting_groups mg
         JOIN group_members gm ON gm.group_id = mg.group_id
         WHERE mg.meeting_id = :meeting_id AND gm.user_id = :user_id'
    );
    $access->execute(['meeting_id' => (int) $meeting['id'], 'user_id' => $userId]);
    return (bool) $access->fetchColumn();
}

function requireMeetingAccess(PDO $pdo, array $meeting, int $userId): void
{
    if (!hasMeetingAccess($pdo, $meeting, $userId)) {
        respond(['error' => 'Du har ikke adgang til dette møde.'], 403);
    }
}

if ($method === 'POST' && $action === 'login') {
    $body = requestBody();
    $submittedPassword = (string) ($body['password'] ?? '');
    $statement = $pdo->prepare('SELECT id, email, password_hash, role, account_status FROM users WHERE email = :email');
    $statement->execute(['email' => strtolower(trim((string) ($body['email'] ?? '')))]);
    $user = $statement->fetch();
    $passwordHash = $user
        ? (string) $user['password_hash']
        : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $passwordMatches = password_verify($submittedPassword, $passwordHash);
    if (!$user || $user['account_status'] !== 'active' || !$passwordMatches) {
        respond(['error' => 'Invalid email or password.'], 401);
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];
    respond(['ok' => true, 'role' => $user['role']]);
}

if ($method === 'POST' && $action === 'register') {
    $body = requestBody();
    required($body, ['token', 'password']);
    if (strlen((string) $body['password']) < 10) {
        respond(['error' => 'Password must contain at least 10 characters.'], 422);
    }
    $invite = $pdo->prepare(
        'SELECT id, email FROM invitations
         WHERE token_hash = :token_hash AND used_at IS NULL
         -- Re-enable this later if user invitations should expire again:
         -- AND expires_at > NOW()
         FOR UPDATE'
    );
    $pdo->beginTransaction();
    $invite->execute(['token_hash' => hash('sha256', (string) $body['token'])]);
    $invitation = $invite->fetch();
    if (!$invitation) {
        $pdo->rollBack();
        respond(['error' => 'Invitation is invalid or has already been used.'], 422);
    }
    $email = strtolower(trim((string) $invitation['email']));
    $existingStatement = $pdo->prepare(
        'SELECT id, role, account_status FROM users WHERE email = :email FOR UPDATE'
    );
    $existingStatement->execute(['email' => $email]);
    $existingUser = $existingStatement->fetch();
    try {
        if ($existingUser) {
            if ($existingUser['account_status'] === 'active') {
                $pdo->rollBack();
                respond(['error' => 'An account with this email already exists.'], 409);
            }
            $statement = $pdo->prepare(
                "UPDATE users
                 SET password_hash = :password_hash, account_status = 'active'
                 WHERE id = :id
                 RETURNING id, role"
            );
            $statement->execute([
                'id' => (int) $existingUser['id'],
                'password_hash' => password_hash((string) $body['password'], PASSWORD_DEFAULT),
            ]);
        } else {
            $statement = $pdo->prepare(
                "INSERT INTO users (email, password_hash, role, account_status)
                 VALUES (:email, :password_hash, 'member', 'active')
                 RETURNING id, role"
            );
            $statement->execute([
                'email' => $email,
                'password_hash' => password_hash((string) $body['password'], PASSWORD_DEFAULT),
            ]);
        }
    } catch (PDOException $error) {
        $pdo->rollBack();
        if ($error->getCode() === '23505') respond(['error' => 'An account with this email already exists.'], 409);
        throw $error;
    }
    $user = $statement->fetch();
    $pdo->prepare('UPDATE invitations SET used_at = NOW() WHERE id = :id')->execute(['id' => (int) $invitation['id']]);
    $pdo->commit();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];
    respond(['ok' => true, 'role' => $user['role']], 201);
}

if ($method === 'POST' && $action === 'password-reset-request') {
    $startedAt = microtime(true);
    $body = requestBody();
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $token = null;
    $recipient = null;

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pdo->beginTransaction();
        try {
            $userStatement = $pdo->prepare(
                "SELECT id, email FROM users
                 WHERE email = :email AND account_status = 'active'
                 FOR UPDATE"
            );
            $userStatement->execute(['email' => $email]);
            $targetUser = $userStatement->fetch();

            if ($targetUser) {
                $limitStatement = $pdo->prepare(
                    "SELECT COUNT(*)::int AS hourly_count,
                            COALESCE(EXTRACT(EPOCH FROM (NOW() - MAX(created_at))), 999999)::int AS seconds_since_latest
                     FROM password_reset_tokens
                     WHERE user_id = :user_id AND created_at > NOW() - INTERVAL '1 hour'"
                );
                $limitStatement->execute(['user_id' => (int) $targetUser['id']]);
                $limits = $limitStatement->fetch();
                $allowed = (int) ($limits['hourly_count'] ?? 0) < 5
                    && (int) ($limits['seconds_since_latest'] ?? 999999) >= 120;

                if ($allowed) {
                    $token = bin2hex(random_bytes(32));
                    $statement = $pdo->prepare(
                        "INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                         VALUES (:user_id, :token_hash, NOW() + INTERVAL '1 hour')"
                    );
                    $statement->execute([
                        'user_id' => (int) $targetUser['id'],
                        'token_hash' => hash('sha256', $token),
                    ]);
                    $recipient = (string) $targetUser['email'];
                }
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    if ($token !== null && $recipient !== null) {
        sendPortalMail(
            $config,
            $recipient,
            'Nulstil din adgangskode til Partnerportalen',
            "Hej\n\nVi har modtaget en anmodning om at nulstille din adgangskode til Partnerportalen.\n\n" .
            "Vælg en ny adgangskode her:\n" . passwordResetUrl($token) .
            "\n\nLinket udløber efter 60 minutter og kan kun bruges én gang. Hvis du ikke bad om et nyt link, " .
            "kan du se bort fra denne e-mail; din adgangskode er ikke blevet ændret.\n\n" .
            "Venlig hilsen\nEjendomsnetværket"
        );
    }

    // Keep the public response similar for known and unknown addresses.
    $remainingDelay = 1.0 - (microtime(true) - $startedAt);
    if ($remainingDelay > 0) usleep((int) ($remainingDelay * 1000000));
    respond([
        'ok' => true,
        'message' => 'Hvis der findes en konto med e-mailadressen, er der sendt et nulstillingslink.',
    ]);
}

if ($method === 'GET' && $action === 'password-reset-info') {
    $token = trim((string) ($_GET['token'] ?? ''));
    if ($token === '') respond(['error' => 'Nulstillingslinket mangler.'], 422);
    $statement = $pdo->prepare(
        'SELECT 1 FROM password_reset_tokens
         WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()'
    );
    $statement->execute(['token_hash' => hash('sha256', $token)]);
    if (!$statement->fetchColumn()) {
        respond(['error' => 'Nulstillingslinket er ugyldigt, udløbet eller allerede brugt.'], 422);
    }
    respond(['valid' => true]);
}

if ($method === 'POST' && $action === 'password-reset') {
    $body = requestBody();
    required($body, ['token', 'password']);
    $password = (string) $body['password'];
    if (strlen($password) < 10) {
        respond(['error' => 'Adgangskoden skal være mindst 10 tegn.'], 422);
    }
    $pdo->beginTransaction();
    try {
        $tokenHash = hash('sha256', (string) $body['token']);
        $lookup = $pdo->prepare(
            'SELECT user_id FROM password_reset_tokens
             WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()'
        );
        $lookup->execute(['token_hash' => $tokenHash]);
        $reset = $lookup->fetch();
        if (!$reset) {
            $pdo->rollBack();
            respond(['error' => 'Nulstillingslinket er ugyldigt, udløbet eller allerede brugt.'], 422);
        }

        // Keep the user-to-token lock order consistent with admin password changes.
        $userStatement = $pdo->prepare(
            "SELECT id, email FROM users
             WHERE id = :id AND account_status = 'active'
             FOR UPDATE"
        );
        $userStatement->execute(['id' => (int) $reset['user_id']]);
        $targetUser = $userStatement->fetch();
        if (!$targetUser) {
            $pdo->rollBack();
            respond(['error' => 'Nulstillingslinket er ugyldigt, udløbet eller allerede brugt.'], 422);
        }

        $statement = $pdo->prepare(
            'SELECT id, user_id FROM password_reset_tokens
             WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW()
             FOR UPDATE'
        );
        $statement->execute(['token_hash' => $tokenHash]);
        $reset = $statement->fetch();
        if (!$reset) {
            $pdo->rollBack();
            respond(['error' => 'Nulstillingslinket er ugyldigt, udløbet eller allerede brugt.'], 422);
        }
        $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id')->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => (int) $reset['user_id'],
        ]);
        $pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = NOW()
             WHERE user_id = :user_id AND used_at IS NULL'
        )->execute(['user_id' => (int) $reset['user_id']]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    sendPortalMail(
        $config,
        (string) $targetUser['email'],
        'Din adgangskode til Partnerportalen er ændret',
        "Hej\n\nDin adgangskode til Partnerportalen er blevet ændret.\n\n" .
        "Hvis du ikke selv foretog ændringen, skal du hurtigst muligt kontakte administrator Ayumi Mayer på ayumi@ep-dk.dk.\n\n" .
        "Venlig hilsen\nEjendomsnetværket"
    );
    respond(['ok' => true]);
}

if ($method === 'GET' && $action === 'admin-invitations') {
    requireAdmin();
    $invitations = $pdo->query(
        'SELECT id::text, email, admin_token AS "adminToken",
                expires_at::text AS "expiresAt", used_at::text AS "usedAt",
                created_at::text AS "createdAt"
         FROM invitations ORDER BY created_at DESC'
    )->fetchAll();
    foreach ($invitations as &$invitation) {
        $invitation['url'] = $invitation['adminToken']
            ? accountInvitationUrl((string) $invitation['adminToken'])
            : null;
        unset($invitation['adminToken']);
    }
    unset($invitation);
    respond(['invitations' => $invitations]);
}

if ($method === 'POST' && $action === 'admin-invitations') {
    requireAdmin();
    $body = requestBody();
    required($body, ['email']);
    $email = strtolower(trim((string) $body['email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['error' => 'E-mailadressen er ugyldig.'], 422);
    }
    $accountStatement = $pdo->prepare('SELECT id, account_status FROM users WHERE email = :email');
    $accountStatement->execute(['email' => $email]);
    $account = $accountStatement->fetch();
    if ($account && $account['account_status'] === 'active') {
        respond(['error' => 'Brugeren har allerede en aktiv konto.'], 409);
    }
    $token = bin2hex(random_bytes(32));
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            "INSERT INTO invitations (email, token_hash, admin_token, expires_at)
             VALUES (:email, :token_hash, :admin_token, NOW() + INTERVAL '7 days')
             RETURNING id::text, email, expires_at::text AS \"expiresAt\""
        );
        $statement->execute([
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'admin_token' => $token,
        ]);
        $invitation = $statement->fetch();
        if ($account) {
            $pdo->prepare("UPDATE users SET account_status = 'invited' WHERE id = :id")
                ->execute(['id' => (int) $account['id']]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    $invitation['url'] = accountInvitationUrl($token);
    $subject = 'Velkommen til Partnerportalen - Ejendomsnetværket';
    $message = "Kære Partner,\n\n" .
        "Du er nu oprettet som bruger i Partnerportalen - Ejendomsnetværket.\n" .
        "Her kan du tilgå din netværksgruppe og se partnere samt virksomheder i gruppen.\n" .
        "Partnerportalen kan også findes via https://e-nv.dk/\n\n" .
        "Derudover kan du tilgå alle landets møder via forsiden og dele linket til mødet - " .
        "selv med dem, som ikke er partnere.\n\n" .
        "OBS: Tryk på linket og udfyld dine informationer:\n" .
        $invitation['url'] .
        "\n\nDu skal være logget ind for at se din netværksgruppe.\n" .
        "Kommunikation vil fortsat foregå via e-mail, og Partnerportalen sender ikke notifikationer for nu.\n\n" .
        "Vedhæftet er en guide til, hvordan du føjer portalen til din mobiltelefons hjemmeskærm for nem adgang til web-appen :-)\n\n" .
        "Send os venligst feedback, hvis du har kommentarer eller ønsker.\n\n" .
        "Med Netværkshilsen,\nAyumi\nBackoffice og Kommunikation\nayumi@ep-dk.dk";
    $mailResult = sendPortalMail($config, $email, $subject, $message, [[
        'path' => dirname(__DIR__) . '/assets/Partnerportalen-guide-til-oprettelse.pdf',
        'name' => 'Partnerportalen - guide til oprettelse.pdf',
        'content_type' => 'application/pdf',
    ]]);
    $invitation['emailSent'] = $mailResult['sent'];
    $invitation['emailError'] = $mailResult['error'];
    respond(['invitation' => $invitation], 201);
}

if ($method === 'POST' && $action === 'delete-my-account') {
    requireLogin();
    $body = requestBody();
    required($body, ['password']);

    $accountStatement = $pdo->prepare(
        'SELECT u.id, u.email, u.password_hash, u.role,
                p.profile_picture_stored_name AS "profilePictureStoredName",
                p.profile_cover_stored_name AS "profileCoverStoredName"
         FROM users u
         LEFT JOIN partners p ON p.user_id = u.id
         WHERE u.id = :id'
    );
    $accountStatement->execute(['id' => $userId]);
    $account = $accountStatement->fetch();
    if (!$account || !password_verify((string) $body['password'], (string) $account['password_hash'])) {
        respond(['error' => 'Adgangskoden er forkert.'], 401);
    }

    if ($account['role'] === 'admin') {
        $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
        if ($adminCount <= 1) {
            respond(['error' => 'Den sidste administrator kan ikke slette sin egen bruger.'], 422);
        }
    }

    $pendingPictures = [];
    $pictures = [
        [
            'name' => trim((string) ($account['profilePictureStoredName'] ?? '')),
            'directory' => profilePictureDirectory($config),
            'label' => 'Profilbilledet',
        ],
        [
            'name' => trim((string) ($account['profileCoverStoredName'] ?? '')),
            'directory' => profileCoverDirectory($config),
            'label' => 'Coverbilledet',
        ],
    ];
    foreach ($pictures as $picture) {
        if ($picture['name'] === '') continue;
        $path = $picture['directory'] . DIRECTORY_SEPARATOR . basename($picture['name']);
        if (!is_file($path)) continue;
        $pendingPath = $path . '.deleting-' . bin2hex(random_bytes(8));
        if (!rename($path, $pendingPath)) {
            foreach ($pendingPictures as $pendingPicture) {
                rename($pendingPicture['pending'], $pendingPicture['original']);
            }
            respond(['error' => $picture['label'] . ' kunne ikke klargøres til sletning.'], 500);
        }
        $pendingPictures[] = ['original' => $path, 'pending' => $pendingPath];
    }

    $pdo->beginTransaction();
    try {
        $deleteGuests = $pdo->prepare(
            'DELETE FROM meeting_guests
             WHERE registered_user_id = :user_id OR LOWER(email) = LOWER(:email)'
        );
        $deleteGuests->execute(['user_id' => $userId, 'email' => (string) $account['email']]);

        $deleteInvitations = $pdo->prepare('DELETE FROM invitations WHERE LOWER(email) = LOWER(:email)');
        $deleteInvitations->execute(['email' => (string) $account['email']]);

        $deleteGuestInvitations = $pdo->prepare(
            'DELETE FROM meeting_guest_invitations WHERE LOWER(email) = LOWER(:email)'
        );
        $deleteGuestInvitations->execute(['email' => (string) $account['email']]);

        $deleteUser = $pdo->prepare('DELETE FROM users WHERE id = :id');
        $deleteUser->execute(['id' => $userId]);
        if ($deleteUser->rowCount() !== 1) {
            throw new RuntimeException('Account deletion did not remove exactly one user.');
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($pendingPictures as $pendingPicture) {
            if (is_file($pendingPicture['pending'])) {
                rename($pendingPicture['pending'], $pendingPicture['original']);
            }
        }
        throw $error;
    }

    foreach ($pendingPictures as $pendingPicture) {
        if (is_file($pendingPicture['pending']) && !unlink($pendingPicture['pending'])) {
            error_log('[account deletion] Unable to remove profile image: ' . $pendingPicture['pending']);
        }
    }

    $cookieParameters = session_get_cookie_params();
    session_unset();
    session_destroy();
    if (ini_get('session.use_cookies')) {
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookieParameters['path'],
            'domain' => $cookieParameters['domain'],
            'secure' => $cookieParameters['secure'],
            'httponly' => $cookieParameters['httponly'],
            'samesite' => $cookieParameters['samesite'] ?? 'Lax',
        ]);
    }
    respond(['ok' => true]);
}

if ($method === 'POST' && $action === 'logout') {
    session_destroy();
    respond(['ok' => true]);
}

if ($method === 'GET' && $action === 'session') {
    $email = null;
    if (isset($_SESSION['user_id'])) {
        $statement = $pdo->prepare('SELECT email FROM users WHERE id = :id');
        $statement->execute(['id' => (int) $_SESSION['user_id']]);
        $email = $statement->fetchColumn() ?: null;
    }
    respond(['loggedIn' => isset($_SESSION['user_id']), 'id' => isset($_SESSION['user_id']) ? (string) $_SESSION['user_id'] : null, 'role' => $_SESSION['role'] ?? null, 'email' => $email]);
}

if ($method === 'GET' && $action === 'meeting-calendar') {
    $token = trim((string) ($_GET['token'] ?? ''));
    if ($token === '' || strlen($token) > 128) respond(['error' => 'Kalenderlinket er ugyldigt.'], 422);
    $statement = $pdo->prepare(
        'SELECT id, slug, title, meeting_date::text AS date,
                to_char(meeting_time, \'HH24:MI:SS\') AS time, ends_at::text AS "endsAt", address, status
         FROM meetings WHERE calendar_token = :token'
    );
    $statement->execute(['token' => $token]);
    $meeting = $statement->fetch();
    if (!$meeting) respond(['error' => 'Kalenderlinket findes ikke.'], 404);

    $timezone = new DateTimeZone('Europe/Copenhagen');
    $startsAt = new DateTimeImmutable($meeting['date'] . ' ' . $meeting['time'], $timezone);
    $endsAt = new DateTimeImmutable($meeting['endsAt'], $timezone);
    $startsUtc = $startsAt->setTimezone(new DateTimeZone('UTC'));
    $endsUtc = $endsAt->setTimezone(new DateTimeZone('UTC'));
    $meetingUrl = portalBaseUrl($config) . '/moede.html?id=' . urlencode((string) $meeting['slug']);
    $calendar = implode("\r\n", [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Ejendomsnetværket//Partnerportalen//DA',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:meeting-' . (int) $meeting['id'] . '@portal.e-nv.dk',
        'DTSTAMP:' . gmdate('Ymd\\THis\\Z'),
        'DTSTART:' . $startsUtc->format('Ymd\\THis\\Z'),
        'DTEND:' . $endsUtc->format('Ymd\\THis\\Z'),
        'SUMMARY:' . escapeIcsText((string) $meeting['title']),
        'LOCATION:' . escapeIcsText((string) $meeting['address']),
        'URL:' . escapeIcsText($meetingUrl),
        'STATUS:' . ($meeting['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
        'END:VEVENT',
        'END:VCALENDAR',
        '',
    ]);
    $downloadName = preg_replace('/[^a-z0-9-]+/i', '-', (string) $meeting['slug']) ?: 'moede';
    header_remove('Content-Type');
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $downloadName . '.ics"');
    header('Content-Length: ' . strlen($calendar));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    session_write_close();
    echo $calendar;
    exit;
}

if ($method === 'POST' && in_array($action, ['profile-picture', 'admin-profile-picture'], true)) {
    $targetUserId = $userId;
    if ($action === 'admin-profile-picture') {
        requireAdmin();
        $targetUserId = (int) ($_POST['userId'] ?? 0);
        if ($targetUserId <= 0) respond(['error' => 'Vælg en bruger.'], 422);
    } else {
        requireLogin();
    }
    $file = $_FILES['file'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        respond(['error' => 'Vælg et profilbillede.'], 422);
    }
    $maxSize = (int) ($config['profile_picture_max_bytes'] ?? 2 * 1024 * 1024);
    if ((int) $file['size'] > $maxSize) respond(['error' => 'Profilbilledet er for stort.'], 422);
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'],
    ];
    if (!isset($allowed[$extension])) respond(['error' => 'Brug JPG, PNG eller WebP.'], 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']) ?: 'application/octet-stream';
    if (!in_array($mime, $allowed[$extension], true) || !getimagesize((string) $file['tmp_name'])) {
        respond(['error' => 'Filen ligner ikke et gyldigt billede.'], 422);
    }
    $partnerStatement = $pdo->prepare(
        'SELECT id::text, profile_picture_stored_name AS "profilePictureStoredName",
                profile_cover_stored_name AS "profileCoverStoredName"
         FROM partners WHERE user_id = :user_id'
    );
    $partnerStatement->execute(['user_id' => $targetUserId]);
    $partner = $partnerStatement->fetch();
    if (!$partner) respond(['error' => 'Gem profilen, før du uploader et profilbillede.'], 422);
    $directory = profilePictureDirectory($config);
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        respond(['error' => 'Uploadmappen kunne ikke oprettes.'], 500);
    }
    $directory = realpath($directory) ?: '';
    if ($directory === '') respond(['error' => 'Uploadmappen kunne ikke valideres.'], 500);
    $storedName = bin2hex(random_bytes(20)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        respond(['error' => 'Profilbilledet kunne ikke gemmes.'], 500);
    }
    $oldName = (string) ($partner['profilePictureStoredName'] ?? '');
    try {
        $pdo->prepare(
            'UPDATE partners
             SET profile_picture_stored_name = :stored_name,
                 profile_picture_mime_type = :mime_type,
                 profile_picture_size = :file_size
             WHERE id = :id'
        )->execute([
            'stored_name' => $storedName,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
            'id' => (int) $partner['id'],
        ]);
    } catch (Throwable $exception) {
        @unlink($destination);
        throw $exception;
    }
    if ($oldName !== '') {
        $oldPath = $directory . DIRECTORY_SEPARATOR . basename($oldName);
        if (is_file($oldPath)) @unlink($oldPath);
    }
    $partner['profilePictureStoredName'] = $storedName;
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'POST' && $action === 'admin-delete-profile-picture') {
    requireAdmin();
    $body = requestBody();
    required($body, ['userId']);
    $targetUserId = (int) $body['userId'];
    $existing = $pdo->prepare(
        'SELECT id, profile_picture_stored_name AS "profilePictureStoredName",
                profile_cover_stored_name AS "profileCoverStoredName"
         FROM partners WHERE user_id = :user_id'
    );
    $existing->execute(['user_id' => $targetUserId]);
    $partner = $existing->fetch();
    if (!$partner) respond(['error' => 'Profilen findes ikke.'], 404);
    $storedName = (string) ($partner['profilePictureStoredName'] ?? '');
    $pdo->prepare(
        'UPDATE partners
         SET profile_picture_stored_name = NULL,
             profile_picture_mime_type = NULL,
             profile_picture_size = NULL
         WHERE id = :id'
    )->execute(['id' => (int) $partner['id']]);
    if ($storedName !== '') {
        $path = profilePictureDirectory($config) . DIRECTORY_SEPARATOR . basename($storedName);
        if (is_file($path)) @unlink($path);
    }
    $partner['profilePictureStoredName'] = null;
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'GET' && $action === 'profile-picture') {
    requireLogin();
    $partnerId = (int) ($_GET['partnerId'] ?? 0);
    if ($partnerId <= 0) respond(['error' => 'Partner is required.'], 422);
    $statement = $pdo->prepare(
        'SELECT p.id, p.profile_picture_stored_name, p.profile_picture_mime_type, p.profile_picture_size
         FROM partners p
         WHERE p.id = :partner_id
           AND p.profile_picture_stored_name IS NOT NULL'
    );
    $statement->execute(['partner_id' => $partnerId]);
    $picture = $statement->fetch();
    if (!$picture) respond(['error' => 'Profilbilledet findes ikke.'], 404);
    $path = profilePictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $picture['profile_picture_stored_name']);
    if (!is_file($path)) respond(['error' => 'Profilbilledet mangler på serveren.'], 404);
    header_remove('Content-Type');
    header('Content-Type: ' . $picture['profile_picture_mime_type']);
    header('Content-Length: ' . (string) $picture['profile_picture_size']);
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    session_write_close();
    readfile($path);
    exit;
}

if ($method === 'POST' && in_array($action, ['profile-cover', 'admin-profile-cover'], true)) {
    $targetUserId = $userId;
    if ($action === 'admin-profile-cover') {
        requireAdmin();
        $targetUserId = (int) ($_POST['userId'] ?? 0);
        if ($targetUserId <= 0) respond(['error' => 'Vælg en bruger.'], 422);
    } else {
        requireLogin();
    }
    $file = $_FILES['file'] ?? null;
    $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        respond(['error' => 'Coverbilledet er større end serveren tillader.'], 422);
    }
    if (!$file || $uploadError !== UPLOAD_ERR_OK) {
        respond(['error' => 'Vælg et coverbillede.'], 422);
    }
    $maxSize = (int) ($config['profile_cover_max_bytes'] ?? 5 * 1024 * 1024);
    if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxSize) {
        respond(['error' => 'Coverbilledet er tomt eller større end 5 MB.'], 422);
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'],
    ];
    if (!isset($allowed[$extension])) respond(['error' => 'Brug JPG, PNG eller WebP.'], 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']) ?: 'application/octet-stream';
    if (!in_array($mime, $allowed[$extension], true) || !getimagesize((string) $file['tmp_name'])) {
        respond(['error' => 'Filen ligner ikke et gyldigt billede.'], 422);
    }
    $partnerStatement = $pdo->prepare(
        'SELECT id::text, profile_picture_stored_name AS "profilePictureStoredName",
                profile_cover_stored_name AS "profileCoverStoredName"
         FROM partners WHERE user_id = :user_id'
    );
    $partnerStatement->execute(['user_id' => $targetUserId]);
    $partner = $partnerStatement->fetch();
    if (!$partner) respond(['error' => 'Gem profilen, før du uploader et coverbillede.'], 422);
    $directory = profileCoverDirectory($config);
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        respond(['error' => 'Uploadmappen kunne ikke oprettes.'], 500);
    }
    $directory = realpath($directory) ?: '';
    if ($directory === '') respond(['error' => 'Uploadmappen kunne ikke valideres.'], 500);
    $storedName = bin2hex(random_bytes(20)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        respond(['error' => 'Coverbilledet kunne ikke gemmes.'], 500);
    }
    $oldName = (string) ($partner['profileCoverStoredName'] ?? '');
    try {
        $pdo->prepare(
            'UPDATE partners
             SET profile_cover_stored_name = :stored_name,
                 profile_cover_mime_type = :mime_type,
                 profile_cover_size = :file_size
             WHERE id = :id'
        )->execute([
            'stored_name' => $storedName,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
            'id' => (int) $partner['id'],
        ]);
    } catch (Throwable $exception) {
        @unlink($destination);
        throw $exception;
    }
    if ($oldName !== '') {
        $oldPath = $directory . DIRECTORY_SEPARATOR . basename($oldName);
        if (is_file($oldPath)) @unlink($oldPath);
    }
    $partner['profileCoverStoredName'] = $storedName;
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'POST' && in_array($action, ['delete-profile-cover', 'admin-delete-profile-cover'], true)) {
    $targetUserId = $userId;
    if ($action === 'admin-delete-profile-cover') {
        requireAdmin();
        $body = requestBody();
        required($body, ['userId']);
        $targetUserId = (int) $body['userId'];
        if ($targetUserId <= 0) respond(['error' => 'Vælg en bruger.'], 422);
    } else {
        requireLogin();
    }
    $existing = $pdo->prepare(
        'SELECT id, profile_picture_stored_name AS "profilePictureStoredName",
                profile_cover_stored_name AS "profileCoverStoredName"
         FROM partners WHERE user_id = :user_id'
    );
    $existing->execute(['user_id' => $targetUserId]);
    $partner = $existing->fetch();
    if (!$partner) respond(['error' => 'Profilen findes ikke.'], 404);
    $storedName = (string) ($partner['profileCoverStoredName'] ?? '');
    $pdo->prepare(
        'UPDATE partners
         SET profile_cover_stored_name = NULL,
             profile_cover_mime_type = NULL,
             profile_cover_size = NULL
         WHERE id = :id'
    )->execute(['id' => (int) $partner['id']]);
    if ($storedName !== '') {
        $path = profileCoverDirectory($config) . DIRECTORY_SEPARATOR . basename($storedName);
        if (is_file($path)) @unlink($path);
    }
    $partner['profileCoverStoredName'] = null;
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'GET' && $action === 'profile-cover') {
    requireLogin();
    $partnerId = (int) ($_GET['partnerId'] ?? 0);
    if ($partnerId <= 0) respond(['error' => 'Partner is required.'], 422);
    $statement = $pdo->prepare(
        'SELECT profile_cover_stored_name, profile_cover_mime_type, profile_cover_size
         FROM partners
         WHERE id = :partner_id AND profile_cover_stored_name IS NOT NULL'
    );
    $statement->execute(['partner_id' => $partnerId]);
    $picture = $statement->fetch();
    if (!$picture) respond(['error' => 'Coverbilledet findes ikke.'], 404);
    $path = profileCoverDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $picture['profile_cover_stored_name']);
    if (!is_file($path)) respond(['error' => 'Coverbilledet mangler på serveren.'], 404);
    header_remove('Content-Type');
    header('Content-Type: ' . $picture['profile_cover_mime_type']);
    header('Content-Length: ' . (string) $picture['profile_cover_size']);
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    session_write_close();
    readfile($path);
    exit;
}

if ($method === 'POST' && $action === 'admin-meeting-picture') {
    requireAdmin();
    $meetingId = (int) ($_POST['meetingId'] ?? 0);
    $file = $_FILES['file'] ?? null;
    if ($meetingId <= 0 || !$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        respond(['error' => 'Vælg et møde og et billede.'], 422);
    }
    $maxSize = (int) ($config['meeting_picture_max_bytes'] ?? 5 * 1024 * 1024);
    if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxSize) {
        respond(['error' => 'Billedet er tomt eller større end 5 MB.'], 422);
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'],
    ];
    if (!isset($allowed[$extension])) respond(['error' => 'Brug JPG, PNG eller WebP.'], 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']) ?: 'application/octet-stream';
    $dimensions = getimagesize((string) $file['tmp_name']);
    if (!in_array($mime, $allowed[$extension], true) || !$dimensions) {
        respond(['error' => 'Filen ligner ikke et gyldigt billede.'], 422);
    }
    $width = (int) ($dimensions[0] ?? 0);
    $height = (int) ($dimensions[1] ?? 0);
    if ($width < 600 || $height < 300) {
        respond(['error' => 'Billedet skal være mindst 600 × 300 pixels.'], 422);
    }
    if ($width > 12000 || $height > 12000 || $width * $height > 60000000) {
        respond(['error' => 'Billedets dimensioner er for store.'], 422);
    }
    $meetingStatement = $pdo->prepare(
        'SELECT id::text, cover_image_stored_name AS "coverImageStoredName"
         FROM meetings WHERE id = :id'
    );
    $meetingStatement->execute(['id' => $meetingId]);
    $meeting = $meetingStatement->fetch();
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);
    $directory = meetingPictureDirectory($config);
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        respond(['error' => 'Uploadmappen kunne ikke oprettes.'], 500);
    }
    $directory = realpath($directory) ?: '';
    if ($directory === '') respond(['error' => 'Uploadmappen kunne ikke valideres.'], 500);
    $storedName = bin2hex(random_bytes(20)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        respond(['error' => 'Billedet kunne ikke gemmes.'], 500);
    }
    $oldName = (string) ($meeting['coverImageStoredName'] ?? '');
    try {
        $pdo->prepare(
            'UPDATE meetings
             SET cover_image_stored_name = :stored_name,
                 cover_image_mime_type = :mime_type,
                 cover_image_size = :file_size
             WHERE id = :id'
        )->execute([
            'stored_name' => $storedName,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
            'id' => $meetingId,
        ]);
    } catch (Throwable $exception) {
        @unlink($destination);
        throw $exception;
    }
    if ($oldName !== '') {
        $oldPath = $directory . DIRECTORY_SEPARATOR . basename($oldName);
        if (is_file($oldPath)) @unlink($oldPath);
    }
    $meeting['coverImageStoredName'] = $storedName;
    attachMeetingCoverUrl($meeting);
    respond(['meeting' => $meeting]);
}

if ($method === 'POST' && $action === 'admin-delete-meeting-picture') {
    requireAdmin();
    $body = requestBody();
    required($body, ['meetingId']);
    $existing = $pdo->prepare('SELECT cover_image_stored_name FROM meetings WHERE id = :id');
    $existing->execute(['id' => (int) $body['meetingId']]);
    $storedName = $existing->fetchColumn();
    if ($storedName === false) respond(['error' => 'Mødet findes ikke.'], 404);
    $pdo->prepare(
        'UPDATE meetings
         SET cover_image_stored_name = NULL, cover_image_mime_type = NULL, cover_image_size = NULL
         WHERE id = :id'
    )->execute(['id' => (int) $body['meetingId']]);
    if ($storedName) {
        $path = meetingPictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $storedName);
        if (is_file($path)) @unlink($path);
    }
    respond(['ok' => true]);
}

if ($method === 'GET' && $action === 'meeting-picture') {
    $meetingId = (int) ($_GET['meetingId'] ?? 0);
    if ($meetingId <= 0) respond(['error' => 'Møde er påkrævet.'], 422);
    $statement = $pdo->prepare(
        'SELECT cover_image_stored_name, cover_image_mime_type, cover_image_size
         FROM meetings WHERE id = :id AND cover_image_stored_name IS NOT NULL'
    );
    $statement->execute(['id' => $meetingId]);
    $picture = $statement->fetch();
    if (!$picture) respond(['error' => 'Mødebilledet findes ikke.'], 404);
    $path = meetingPictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $picture['cover_image_stored_name']);
    if (!is_file($path)) respond(['error' => 'Mødebilledet mangler på serveren.'], 404);
    header_remove('Content-Type');
    header('Content-Type: ' . $picture['cover_image_mime_type']);
    header('Content-Length: ' . (string) $picture['cover_image_size']);
    header('Cache-Control: public, max-age=86400, immutable');
    header('X-Content-Type-Options: nosniff');
    session_write_close();
    readfile($path);
    exit;
}

if ($method === 'POST' && $action === 'admin-group-picture') {
    requireAdmin();
    $groupId = (int) ($_POST['groupId'] ?? 0);
    $file = $_FILES['file'] ?? null;
    if ($groupId <= 0 || !$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        respond(['error' => 'Vælg en gruppe og et billede.'], 422);
    }
    $maxSize = (int) ($config['group_picture_max_bytes'] ?? 5 * 1024 * 1024);
    if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxSize) {
        respond(['error' => 'Billedet er tomt eller større end 5 MB.'], 422);
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $allowed = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'],
    ];
    if (!isset($allowed[$extension])) respond(['error' => 'Brug JPG, PNG eller WebP.'], 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']) ?: 'application/octet-stream';
    $dimensions = getimagesize((string) $file['tmp_name']);
    if (!in_array($mime, $allowed[$extension], true) || !$dimensions) {
        respond(['error' => 'Filen ligner ikke et gyldigt billede.'], 422);
    }
    $width = (int) ($dimensions[0] ?? 0);
    $height = (int) ($dimensions[1] ?? 0);
    if ($width < 400 || $height < 200) {
        respond(['error' => 'Billedet skal være mindst 400 × 200 pixels.'], 422);
    }
    if ($width > 12000 || $height > 12000 || $width * $height > 60000000) {
        respond(['error' => 'Billedets dimensioner er for store.'], 422);
    }
    $groupStatement = $pdo->prepare(
        'SELECT id::text, cover_image_stored_name AS "coverImageStoredName"
         FROM groups WHERE id = :id'
    );
    $groupStatement->execute(['id' => $groupId]);
    $group = $groupStatement->fetch();
    if (!$group) respond(['error' => 'Gruppen findes ikke.'], 404);
    $directory = groupPictureDirectory($config);
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        respond(['error' => 'Uploadmappen kunne ikke oprettes.'], 500);
    }
    $directory = realpath($directory) ?: '';
    if ($directory === '') respond(['error' => 'Uploadmappen kunne ikke valideres.'], 500);
    $storedName = bin2hex(random_bytes(20)) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
        respond(['error' => 'Billedet kunne ikke gemmes.'], 500);
    }
    $oldName = (string) ($group['coverImageStoredName'] ?? '');
    try {
        $pdo->prepare(
            'UPDATE groups
             SET cover_image_stored_name = :stored_name,
                 cover_image_mime_type = :mime_type,
                 cover_image_size = :file_size
             WHERE id = :id'
        )->execute([
            'stored_name' => $storedName,
            'mime_type' => $mime,
            'file_size' => (int) $file['size'],
            'id' => $groupId,
        ]);
    } catch (Throwable $exception) {
        @unlink($destination);
        throw $exception;
    }
    if ($oldName !== '') {
        $oldPath = $directory . DIRECTORY_SEPARATOR . basename($oldName);
        if (is_file($oldPath)) @unlink($oldPath);
    }
    $group['coverImageStoredName'] = $storedName;
    attachGroupCoverUrl($group);
    respond(['group' => $group]);
}

if ($method === 'POST' && $action === 'admin-delete-group-picture') {
    requireAdmin();
    $body = requestBody();
    required($body, ['groupId']);
    $statement = $pdo->prepare(
        'UPDATE groups
         SET cover_image_stored_name = NULL, cover_image_mime_type = NULL, cover_image_size = NULL
         WHERE id = :id RETURNING cover_image_stored_name'
    );
    $existing = $pdo->prepare('SELECT cover_image_stored_name FROM groups WHERE id = :id');
    $existing->execute(['id' => (int) $body['groupId']]);
    $storedName = $existing->fetchColumn();
    if ($storedName === false) respond(['error' => 'Gruppen findes ikke.'], 404);
    $statement->execute(['id' => (int) $body['groupId']]);
    if ($storedName) {
        $path = groupPictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $storedName);
        if (is_file($path)) @unlink($path);
    }
    respond(['ok' => true]);
}

if ($method === 'GET' && $action === 'group-picture') {
    $groupId = (int) ($_GET['groupId'] ?? 0);
    if ($groupId <= 0) respond(['error' => 'Gruppe er påkrævet.'], 422);
    $statement = $pdo->prepare(
        'SELECT cover_image_stored_name, cover_image_mime_type, cover_image_size
         FROM groups WHERE id = :id AND cover_image_stored_name IS NOT NULL'
    );
    $statement->execute(['id' => $groupId]);
    $picture = $statement->fetch();
    if (!$picture) respond(['error' => 'Gruppebilledet findes ikke.'], 404);
    $path = groupPictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $picture['cover_image_stored_name']);
    if (!is_file($path)) respond(['error' => 'Gruppebilledet mangler på serveren.'], 404);
    header_remove('Content-Type');
    header('Content-Type: ' . $picture['cover_image_mime_type']);
    header('Content-Length: ' . (string) $picture['cover_image_size']);
    header('Cache-Control: public, max-age=86400, immutable');
    header('X-Content-Type-Options: nosniff');
    session_write_close();
    readfile($path);
    exit;
}

if ($method === 'GET' && $action === 'groups') {
    $groups = $pdo->query(
        'SELECT g.id::text, g.name, g.address, g.description,
                g.cover_image_stored_name AS "coverImageStoredName",
                COUNT(gm.user_id)::int AS "memberCount"
         FROM groups g LEFT JOIN group_members gm ON gm.group_id = g.id
         GROUP BY g.id ORDER BY g.name'
    )->fetchAll();
    attachGroupCoverUrls($groups);
    respond(['groups' => $groups]);
}

if ($method === 'GET' && $action === 'my-groups') {
    requireLogin();
    if (($_SESSION['role'] ?? null) === 'admin') {
        $groups = $pdo->query(
            'SELECT id::text, name, address, description,
                    cover_image_stored_name AS "coverImageStoredName"
             FROM groups ORDER BY name'
        )->fetchAll();
        attachGroupCoverUrls($groups);
        respond(['groups' => $groups]);
    }
    $statement = $pdo->prepare(
        'SELECT g.id::text, g.name, g.address, g.description,
                g.cover_image_stored_name AS "coverImageStoredName"
         FROM groups g JOIN group_members gm ON gm.group_id = g.id
         WHERE gm.user_id = :user_id ORDER BY g.name'
    );
    $statement->execute(['user_id' => $userId]);
    $groups = $statement->fetchAll();
    attachGroupCoverUrls($groups);
    respond(['groups' => $groups]);
}

if ($method === 'GET' && $action === 'meetings') {
    $meetings = $pdo->query(
        'SELECT m.id::text, m.slug, m.title, m.meeting_date::text AS "date",
                to_char(m.meeting_time, \'HH24:MI\') AS "time", to_char(m.ends_at, \'HH24:MI\') AS "effectiveEndTime", to_char(m.meeting_end_time, \'HH24:MI\') AS "endTime", m.address,
                m.calendar_token AS "calendarToken",
                m.cover_image_stored_name AS "coverImageStoredName",
                CASE
                    WHEN m.status = \'cancelled\' THEN \'cancelled\'
                    WHEN m.ends_at < (CURRENT_TIMESTAMP AT TIME ZONE \'Europe/Copenhagen\') THEN \'held\'
                    ELSE m.status
                END AS status,
                m.partners_text AS "partners", m.program_text AS "program",
                m.location_text AS "location", m.files_text AS "files",
                m.guests_text AS "guests", m.invite_text AS "invite",
                MIN(g.id)::text AS "groupId",
                COALESCE(json_agg(DISTINCT g.id::text) FILTER (WHERE g.id IS NOT NULL), \'[]\'::json) AS "groupIds",
                COALESCE(string_agg(DISTINCT g.name, \', \' ORDER BY g.name), \'\') AS "groupName",
                COALESCE(string_agg(DISTINCT g.name, \', \' ORDER BY g.name), \'\') AS "groupNames",
                m.rsvp_approval_mode AS "approvalMode"
         FROM meetings m
         LEFT JOIN meeting_groups mg ON mg.meeting_id = m.id
         LEFT JOIN groups g ON g.id = mg.group_id
         GROUP BY m.id
         ORDER BY m.meeting_date DESC, m.meeting_time DESC'
    )->fetchAll();
    foreach ($meetings as &$meeting) {
        $meeting['groupIds'] = json_decode((string) $meeting['groupIds'], true) ?: [];
        attachMeetingCoverUrl($meeting);
    }
    unset($meeting);
    respond(['meetings' => $meetings]);
}

if ($method === 'GET' && $action === 'labels') {
    requireLogin();
    respond(['labels' => $pdo->query('SELECT id::text, name FROM partner_labels ORDER BY name')->fetchAll()]);
}

if ($method === 'GET' && $action === 'admin-labels') {
    requireAdmin();
    $search = trim((string) ($_GET['search'] ?? ''));
    $usage = (string) ($_GET['usage'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $pageSize = min(100, max(5, (int) ($_GET['pageSize'] ?? 10)));
    $offset = ($page - 1) * $pageSize;
    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = 'LOWER(l.name) LIKE LOWER(:search)';
        $params['search'] = '%' . $search . '%';
    }
    if ($usage === 'used') {
        $where[] = 'EXISTS (SELECT 1 FROM partner_profile_labels ppl WHERE ppl.label_id = l.id)';
    } elseif ($usage === 'unused') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM partner_profile_labels ppl WHERE ppl.label_id = l.id)';
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $count = $pdo->prepare('SELECT COUNT(*) FROM partner_labels l' . $whereSql);
    foreach ($params as $key => $value) {
        $count->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $count->execute();
    $total = (int) $count->fetchColumn();
    $labels = $pdo->prepare(
        'SELECT l.id::text, l.name, COUNT(DISTINCT ppl.partner_id)::int AS "profileCount"
         FROM partner_labels l
         LEFT JOIN partner_profile_labels ppl ON ppl.label_id = l.id'
         . $whereSql .
        ' GROUP BY l.id
          ORDER BY LOWER(l.name), l.id
          LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $labels->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $labels->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $labels->bindValue(':offset', $offset, PDO::PARAM_INT);
    $labels->execute();
    respond([
        'labels' => $labels->fetchAll(),
        'total' => $total,
        'page' => $page,
        'pageSize' => $pageSize,
    ]);
}

if ($method === 'GET' && $action === 'partners') {
    requireLogin();
    $partners = $pdo->query(
        'SELECT p.id::text, p.slug, p.name, p.linkedin_url AS "linkedin", p.industry, p.company,
                 p.company_url AS "companyUrl", p.email, p.phone, p.biography,
                 p.profile_picture_stored_name AS "profilePictureStoredName",
                 p.profile_cover_stored_name AS "profileCoverStoredName",
                 COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels,
                 COALESCE((
                    SELECT string_agg(DISTINCT g.name, \', \' ORDER BY g.name)
                    FROM users profile_owner
                    JOIN group_members gm ON gm.user_id = profile_owner.id
                    JOIN groups g ON g.id = gm.group_id
                    WHERE profile_owner.id = p.user_id
                       OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
                 ), \'\') AS "groupNames"
         FROM partners p
         LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
         LEFT JOIN partner_labels l ON l.id = ppl.label_id
         GROUP BY p.id ORDER BY p.name'
    )->fetchAll();
    attachProfilePictureUrls($partners);
    respond(['partners' => $partners]);
}

if ($method === 'GET' && $action === 'group-partners') {
    requireLogin();
    $groupId = (int) ($_GET['groupId'] ?? 0);
    if ($groupId <= 0) respond(['error' => 'Group is required.'], 422);
    $group = $pdo->prepare(
        'SELECT g.id::text, g.name, g.address, g.description,
                g.cover_image_stored_name AS "coverImageStoredName",
                COUNT(gm.user_id)::int AS "memberCount"
         FROM groups g LEFT JOIN group_members gm ON gm.group_id = g.id
         WHERE g.id = :group_id GROUP BY g.id'
    );
    $group->execute(['group_id' => $groupId]);
    $partners = $pdo->prepare(
        'SELECT p.id::text, p.slug, p.name, p.linkedin_url AS "linkedin",
                 p.industry, p.company, p.company_url AS "companyUrl", p.email, p.phone, p.biography,
                 p.profile_picture_stored_name AS "profilePictureStoredName",
                 p.profile_cover_stored_name AS "profileCoverStoredName",
                 COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels
         FROM partners p
         JOIN users profile_owner ON profile_owner.id = p.user_id
           OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
         JOIN group_members gm ON gm.user_id = profile_owner.id
         LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
         LEFT JOIN partner_labels l ON l.id = ppl.label_id
         WHERE gm.group_id = :group_id GROUP BY p.id ORDER BY p.name'
    );
    $partners->execute(['group_id' => $groupId]);
    $partnerRows = $partners->fetchAll();
    attachProfilePictureUrls($partnerRows);
    $groupRow = $group->fetch() ?: null;
    attachGroupCoverUrl($groupRow);
    respond([
        'group' => $groupRow,
        'partners' => $partnerRows,
        'representedLabels' => representedGroupLabels($pdo, $groupId),
        'missingLabels' => missingGroupLabels($pdo, $groupId),
    ]);
}

if ($method === 'GET' && $action === 'meeting-partners') {
    requireLogin();
    $meetingKey = trim((string) ($_GET['id'] ?? ''));
    if ($meetingKey === '') respond(['error' => 'Meeting is required.'], 422);
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $pageSize = min(25, max(5, (int) ($_GET['pageSize'] ?? 8)));
    $offset = ($page - 1) * $pageSize;
    $search = trim((string) ($_GET['search'] ?? ''));
    $labelId = (int) ($_GET['labelId'] ?? 0);
    $meeting = $pdo->prepare(
        'SELECT id, id::text AS "idText", slug, title, partners_text AS "manualPartners",
                (SELECT COUNT(*) FROM meeting_groups mg WHERE mg.meeting_id = meetings.id)::int AS "groupCount"
         FROM meetings
         WHERE (:numeric_id > 0 AND id = :numeric_id) OR slug = :slug'
    );
    $numericId = ctype_digit($meetingKey) ? (int) $meetingKey : 0;
    $meeting->execute(['numeric_id' => $numericId, 'slug' => $meetingKey]);
    $meeting = $meeting->fetch();
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);
    if (($_SESSION['role'] ?? null) !== 'admin' && (int) $meeting['groupCount'] > 0) {
        $access = $pdo->prepare(
            'SELECT 1
             FROM meeting_groups mg
             JOIN group_members gm ON gm.group_id = mg.group_id
             WHERE mg.meeting_id = :meeting_id AND gm.user_id = :user_id'
        );
        $access->execute(['meeting_id' => (int) $meeting['id'], 'user_id' => $userId]);
        if (!$access->fetchColumn()) respond(['error' => 'Du har ikke adgang til dette mødes partnere.'], 403);
    }
    if ((int) $meeting['groupCount'] > 0) {
        $where = [];
        $params = ['meeting_id' => (int) $meeting['id']];
        if ($search !== '') {
            $where[] = '(LOWER(p.name) LIKE LOWER(:search)
                OR LOWER(p.company) LIKE LOWER(:search)
                OR LOWER(p.email) LIKE LOWER(:search)
                OR EXISTS (
                    SELECT 1 FROM partner_profile_labels spl
                    JOIN partner_labels sl ON sl.id = spl.label_id
                    WHERE spl.partner_id = p.id AND LOWER(sl.name) LIKE LOWER(:search)
                ))';
            $params['search'] = '%' . $search . '%';
        }
        if ($labelId > 0) {
            $where[] = 'EXISTS (
                SELECT 1 FROM partner_profile_labels fpl
                WHERE fpl.partner_id = p.id AND fpl.label_id = :label_id
            )';
            $params['label_id'] = $labelId;
        }
        $whereSql = $where ? ' AND ' . implode(' AND ', $where) : '';
        $meetingPartnerSql =
            '(
                EXISTS (
                    SELECT 1
                    FROM group_members eligible_member
                    JOIN meeting_groups eligible_group ON eligible_group.group_id = eligible_member.group_id
                    WHERE eligible_group.meeting_id = :meeting_id
                      AND eligible_member.user_id = profile_owner.id
                )
                OR EXISTS (
                    SELECT 1
                    FROM meeting_guests self_guest
                    WHERE self_guest.meeting_id = :meeting_id
                      AND self_guest.registered_user_id = profile_owner.id
                )
            )';
        $baseSql =
            ' FROM partners p
              JOIN users profile_owner ON profile_owner.id = p.user_id
                OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
              WHERE ' . $meetingPartnerSql . $whereSql;
        $listSql =
            ' FROM partners p
              JOIN users profile_owner ON profile_owner.id = p.user_id
                OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
              LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
              LEFT JOIN partner_labels l ON l.id = ppl.label_id
              WHERE ' . $meetingPartnerSql . $whereSql;
        $count = $pdo->prepare('SELECT COUNT(DISTINCT p.id)::int' . $baseSql);
        foreach ($params as $key => $value) {
            $count->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();
        $partners = $pdo->prepare(
            'SELECT p.id::text, p.slug, p.name, p.company, p.email,
                    p.linkedin_url AS "linkedin", p.company_url AS "companyUrl",
                    p.profile_picture_stored_name AS "profilePictureStoredName",
                    p.profile_cover_stored_name AS "profileCoverStoredName",
                    COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels'
            . $listSql .
            ' GROUP BY p.id
              ORDER BY p.name
              LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $partners->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $partners->bindValue(':limit', $pageSize, PDO::PARAM_INT);
        $partners->bindValue(':offset', $offset, PDO::PARAM_INT);
        $partners->execute();
        $labels = $pdo->prepare(
            'SELECT DISTINCT l.id::text, l.name
             FROM partner_labels l
             JOIN partner_profile_labels ppl ON ppl.label_id = l.id
             JOIN partners p ON p.id = ppl.partner_id
             JOIN users profile_owner ON profile_owner.id = p.user_id
               OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
             WHERE (
                 EXISTS (
                     SELECT 1
                     FROM group_members eligible_member
                     JOIN meeting_groups eligible_group ON eligible_group.group_id = eligible_member.group_id
                     WHERE eligible_group.meeting_id = :meeting_id
                       AND eligible_member.user_id = profile_owner.id
                 )
                 OR EXISTS (
                     SELECT 1
                     FROM meeting_guests self_guest
                     WHERE self_guest.meeting_id = :meeting_id
                       AND self_guest.registered_user_id = profile_owner.id
                 )
             )
             ORDER BY l.name'
        );
        $labels->execute(['meeting_id' => (int) $meeting['id']]);
        $partnerRows = $partners->fetchAll();
        attachProfilePictureUrls($partnerRows);
        respond([
            'source' => 'groups',
            'partners' => $partnerRows,
            'labels' => $labels->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }

    $profileWhere = [];
    $profileParams = ['meeting_id' => (int) $meeting['id']];
    if ($search !== '') {
        $profileWhere[] = '(LOWER(p.name) LIKE LOWER(:search)
            OR LOWER(p.company) LIKE LOWER(:search)
            OR LOWER(p.email) LIKE LOWER(:search)
            OR EXISTS (
                SELECT 1 FROM partner_profile_labels spl
                JOIN partner_labels sl ON sl.id = spl.label_id
                WHERE spl.partner_id = p.id AND LOWER(sl.name) LIKE LOWER(:search)
            ))';
        $profileParams['search'] = '%' . $search . '%';
    }
    if ($labelId > 0) {
        $profileWhere[] = 'EXISTS (
            SELECT 1 FROM partner_profile_labels fpl
            WHERE fpl.partner_id = p.id AND fpl.label_id = :label_id
        )';
        $profileParams['label_id'] = $labelId;
    }
    $profileWhereSql = $profileWhere ? ' AND ' . implode(' AND ', $profileWhere) : '';
    $selfProfiles = $pdo->prepare(
        'SELECT p.id::text, p.slug, p.name, p.company, p.email,
                p.linkedin_url AS "linkedin", p.company_url AS "companyUrl",
                p.profile_picture_stored_name AS "profilePictureStoredName",
                p.profile_cover_stored_name AS "profileCoverStoredName",
                COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels
         FROM partners p
         JOIN users profile_owner ON profile_owner.id = p.user_id
           OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
         LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
         LEFT JOIN partner_labels l ON l.id = ppl.label_id
         WHERE EXISTS (
             SELECT 1
             FROM meeting_guests self_guest
             WHERE self_guest.meeting_id = :meeting_id
               AND self_guest.registered_user_id = profile_owner.id
         )' . $profileWhereSql . '
         GROUP BY p.id
         ORDER BY p.name'
    );
    foreach ($profileParams as $key => $value) {
        $selfProfiles->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $selfProfiles->execute();
    $profileRows = $selfProfiles->fetchAll();
    attachProfilePictureUrls($profileRows);

    $manual = array_map(fn($name) => ['name' => $name, 'unmatched' => true], manualPartnerNames($meeting['manualPartners'] ?? null));
    if ($search !== '') {
        $manual = array_values(array_filter($manual, fn($row) => stripos($row['name'], $search) !== false));
    }
    if ($labelId > 0) $manual = [];
    $combined = array_merge($profileRows, $manual);
    usort($combined, fn($left, $right) => strcasecmp((string) $left['name'], (string) $right['name']));

    $labels = $pdo->prepare(
        'SELECT DISTINCT l.id::text, l.name
         FROM partner_labels l
         JOIN partner_profile_labels ppl ON ppl.label_id = l.id
         JOIN partners p ON p.id = ppl.partner_id
         JOIN users profile_owner ON profile_owner.id = p.user_id
           OR (p.user_id IS NULL AND LOWER(TRIM(profile_owner.email)) = LOWER(TRIM(p.email)))
         WHERE EXISTS (
             SELECT 1
             FROM meeting_guests self_guest
             WHERE self_guest.meeting_id = :meeting_id
               AND self_guest.registered_user_id = profile_owner.id
         )
         ORDER BY l.name'
    );
    $labels->execute(['meeting_id' => (int) $meeting['id']]);
    $total = count($combined);
    respond([
        'source' => 'manual-and-guests',
        'partners' => array_slice($combined, $offset, $pageSize),
        'labels' => $labels->fetchAll(),
        'total' => $total,
        'page' => $page,
        'pageSize' => $pageSize,
    ]);
}

if ($method === 'POST' && $action === 'public-meeting-guest') {
    $body = requestBody();
    if (trim((string) ($body['website'] ?? '')) !== '') {
        respond(['registered' => true], 201);
    }
    required($body, ['meetingId', 'name', 'company', 'email']);
    $meeting = meetingByKey($pdo, trim((string) $body['meetingId']));
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);
    if ($meeting['status'] === 'cancelled') respond(['error' => 'Du kan ikke tilmelde dig et aflyst møde.'], 422);

    $name = trim((string) $body['name']);
    $company = trim((string) $body['company']);
    $email = strtolower(trim((string) $body['email']));
    if (strlen($name) > 160 || strlen($company) > 160 || strlen($email) > 254) {
        respond(['error' => 'Navn, firma eller e-mail er for langt.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['error' => 'E-mailadressen er ikke gyldig.'], 422);
    }

    $now = time();
    $attempts = array_values(array_filter(
        is_array($_SESSION['public_guest_registration_attempts'] ?? null)
            ? $_SESSION['public_guest_registration_attempts']
            : [],
        fn($timestamp) => is_int($timestamp) && $timestamp > $now - 600
    ));
    if (count($attempts) >= 5) {
        respond(['error' => 'Der er foretaget for mange tilmeldinger. Prøv igen senere.'], 429);
    }
    $attempts[] = $now;
    $_SESSION['public_guest_registration_attempts'] = $attempts;

    $createdGuest = false;
    $pdo->beginTransaction();
    try {
        $meetingLock = $pdo->prepare('SELECT id FROM meetings WHERE id = :id FOR UPDATE');
        $meetingLock->execute(['id' => (int) $meeting['id']]);
        $existing = $pdo->prepare(
            'SELECT id
             FROM meeting_guests
             WHERE meeting_id = :meeting_id
               AND LOWER(TRIM(email)) = LOWER(TRIM(:email))
             ORDER BY id
             LIMIT 1'
        );
        $existing->execute(['meeting_id' => (int) $meeting['id'], 'email' => $email]);
        $existingGuestId = $existing->fetchColumn();

        if (!$existingGuestId) {
            $save = $pdo->prepare(
                'INSERT INTO meeting_guests (meeting_id, name, company, email)
                 VALUES (:meeting_id, :name, :company, :email)'
            );
            $save->execute([
                'meeting_id' => (int) $meeting['id'],
                'name' => $name,
                'company' => $company,
                'email' => $email,
            ]);
            $createdGuest = true;
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    $emailDelivery = $createdGuest
        ? sendMeetingRegistrationConfirmation($pdo, $config, (int) $meeting['id'], $email)
        : null;
    respond(['registered' => true, 'emailDelivery' => $emailDelivery], 201);
}

if ($method === 'GET' && $action === 'meeting-self-guest') {
    requireLogin();
    $meetingKey = trim((string) ($_GET['id'] ?? ''));
    if ($meetingKey === '') respond(['error' => 'Møde er påkrævet.'], 422);
    $meeting = meetingByKey($pdo, $meetingKey);
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);

    $registration = $pdo->prepare(
        'SELECT id::text AS "guestId"
         FROM meeting_guests
         WHERE meeting_id = :meeting_id AND registered_user_id = :user_id'
    );
    $registration->execute(['meeting_id' => (int) $meeting['id'], 'user_id' => $userId]);
    $registered = $registration->fetch();
    $profile = selfGuestProfile($pdo, $userId);
    $name = trim((string) ($profile['name'] ?? ''));
    $company = trim((string) ($profile['company'] ?? ''));

    respond(['selfRegistration' => [
        'registered' => (bool) $registered,
        'guestId' => $registered['guestId'] ?? null,
        'profileComplete' => $name !== '' && $company !== '',
        'canManageGuests' => hasMeetingAccess($pdo, $meeting, $userId),
        'name' => $name,
        'company' => $company,
        'email' => (string) ($profile['email'] ?? ''),
    ]]);
}

if ($method === 'POST' && $action === 'meeting-self-guest') {
    requireLogin();
    $body = requestBody();
    required($body, ['meetingId']);
    $meeting = meetingByKey($pdo, trim((string) $body['meetingId']));
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);
    if ($meeting['status'] === 'cancelled') respond(['error' => 'Du kan ikke tilmelde dig et aflyst møde.'], 422);

    $profile = selfGuestProfile($pdo, $userId);
    $name = trim((string) ($profile['name'] ?? ''));
    $company = trim((string) ($profile['company'] ?? ''));
    $email = strtolower(trim((string) ($profile['email'] ?? '')));
    if ($name === '' || $company === '') {
        respond(['error' => 'Udfyld navn og virksomhed på din profil, før du tilmelder dig.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['error' => 'Din profil har ikke en gyldig e-mailadresse.'], 422);
    }

    $createdGuest = false;
    $pdo->beginTransaction();
    try {
        $existing = $pdo->prepare(
            'SELECT id FROM meeting_guests
             WHERE meeting_id = :meeting_id AND registered_user_id = :user_id
             FOR UPDATE'
        );
        $existing->execute(['meeting_id' => (int) $meeting['id'], 'user_id' => $userId]);
        $guestId = $existing->fetchColumn();

        if (!$guestId) {
            $matchingGuest = $pdo->prepare(
                'SELECT id FROM meeting_guests
                 WHERE meeting_id = :meeting_id
                   AND registered_user_id IS NULL
                   AND LOWER(TRIM(email)) = LOWER(TRIM(:email))
                 ORDER BY (added_by = :user_id) DESC, created_at, id
                 LIMIT 1
                 FOR UPDATE'
            );
            $matchingGuest->execute([
                'meeting_id' => (int) $meeting['id'],
                'email' => $email,
                'user_id' => $userId,
            ]);
            $guestId = $matchingGuest->fetchColumn();
        }

        if ($guestId) {
            $save = $pdo->prepare(
                'UPDATE meeting_guests
                 SET registered_user_id = :registered_user_id, name = :name, company = :company, email = :email
                 WHERE id = :id
                 RETURNING id::text, name, company, email, created_at AS "createdAt"'
            );
            $save->execute([
                'registered_user_id' => $userId,
                'name' => $name,
                'company' => $company,
                'email' => $email,
                'id' => (int) $guestId,
            ]);
        } else {
            $createdGuest = true;
            $save = $pdo->prepare(
                'INSERT INTO meeting_guests
                    (meeting_id, added_by, registered_user_id, name, company, email)
                 VALUES
                    (:meeting_id, :added_by, :registered_user_id, :name, :company, :email)
                 ON CONFLICT (meeting_id, registered_user_id)
                    WHERE registered_user_id IS NOT NULL
                 DO UPDATE SET name = EXCLUDED.name, company = EXCLUDED.company, email = EXCLUDED.email
                 RETURNING id::text, name, company, email, created_at AS "createdAt"'
            );
            $save->execute([
                'meeting_id' => (int) $meeting['id'],
                'added_by' => $userId,
                'registered_user_id' => $userId,
                'name' => $name,
                'company' => $company,
                'email' => $email,
            ]);
        }
        $guest = $save->fetch();
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
    $emailDelivery = $createdGuest
        ? sendMeetingRegistrationConfirmation($pdo, $config, (int) $meeting['id'], $email)
        : null;
    respond(['registered' => true, 'guest' => $guest, 'emailDelivery' => $emailDelivery], 201);
}

if ($method === 'GET' && $action === 'meeting-guests') {
    requireLogin();
    $meetingKey = trim((string) ($_GET['id'] ?? ''));
    if ($meetingKey === '') respond(['error' => 'Meeting is required.'], 422);
    $meeting = meetingByKey($pdo, $meetingKey);
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);
    requireMeetingAccess($pdo, $meeting, $userId);
    $statement = $pdo->prepare(
        'SELECT mg.id::text, mg.name, mg.company, mg.email, mg.created_at AS "createdAt",
                mg.added_by::text AS "addedByUserId",
                (
                    SELECT p.name
                    FROM partners p
                    JOIN users u ON u.id = mg.added_by
                    WHERE p.user_id = mg.added_by
                       OR (p.user_id IS NULL AND LOWER(TRIM(p.email)) = LOWER(TRIM(u.email)))
                    ORDER BY p.user_id NULLS LAST, p.id
                    LIMIT 1
                ) AS "addedByName"
         FROM meeting_guests mg
         WHERE mg.meeting_id = :meeting_id
         ORDER BY mg.created_at DESC, mg.name'
    );
    $statement->execute(['meeting_id' => (int) $meeting['id']]);
    respond(['guests' => $statement->fetchAll()]);
}

if ($method === 'POST' && $action === 'meeting-guests') {
    requireLogin();
    $body = requestBody();
    required($body, ['meetingId', 'name', 'company', 'email']);
    $meeting = meetingByKey($pdo, trim((string) $body['meetingId']));
    if (!$meeting) respond(['error' => 'Mødet findes ikke.'], 404);
    if ($meeting['status'] === 'cancelled') respond(['error' => 'Du kan ikke tilføje gæster til et aflyst møde.'], 422);
    $email = strtolower(trim((string) $body['email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['error' => 'Gæstens e-mail er ikke gyldig.'], 422);
    $statement = $pdo->prepare(
        'INSERT INTO meeting_guests (meeting_id, added_by, name, company, email)
         VALUES (:meeting_id, :added_by, :name, :company, :email)
         RETURNING id::text, name, company, email, created_at AS "createdAt"'
    );
    $statement->execute([
        'meeting_id' => (int) $meeting['id'],
        'added_by' => $userId,
        'name' => trim((string) $body['name']),
        'company' => trim((string) $body['company']),
        'email' => $email,
    ]);
    $guest = $statement->fetch();
    $emailDelivery = sendMeetingRegistrationConfirmation($pdo, $config, (int) $meeting['id'], $email);
    respond(['guest' => $guest, 'emailDelivery' => $emailDelivery], 201);
}

if ($method === 'GET' && $action === 'partner-detail') {
    requireLogin();
    $partnerId = (int) ($_GET['id'] ?? 0);
    $slug = trim((string) ($_GET['slug'] ?? ''));
    if ($partnerId <= 0 && $slug === '') respond(['error' => 'Partner is required.'], 422);
    $statement = $pdo->prepare(
        'SELECT p.id::text, p.slug, p.name, p.linkedin_url AS "linkedin",
                p.industry, p.company, p.company_url AS "companyUrl", p.email, p.phone, p.biography,
                p.profile_picture_stored_name AS "profilePictureStoredName",
                p.profile_cover_stored_name AS "profileCoverStoredName",
                COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels,
                COALESCE((
                    SELECT json_agg(json_build_object(\'id\', group_rows.id::text, \'name\', group_rows.name) ORDER BY group_rows.name)
                    FROM (
                        SELECT DISTINCT g.id, g.name
                        FROM users membership_user
                        JOIN group_members gm ON gm.user_id = membership_user.id
                        JOIN groups g ON g.id = gm.group_id
                        WHERE membership_user.id = p.user_id
                           OR (p.user_id IS NULL AND LOWER(TRIM(membership_user.email)) = LOWER(TRIM(p.email)))
                    ) group_rows
                ), \'[]\'::json) AS groups
         FROM partners p
         LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
         LEFT JOIN partner_labels l ON l.id = ppl.label_id
         WHERE ((:partner_id > 0 AND p.id = :partner_id) OR (:partner_id = 0 AND p.slug = :slug))
         GROUP BY p.id'
    );
    $statement->execute([
        'partner_id' => $partnerId,
        'slug' => $slug,
    ]);
    $partner = $statement->fetch() ?: null;
    if ($partner) $partner['groups'] = json_decode((string) $partner['groups'], true) ?: [];
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'GET' && $action === 'my-profile') {
    requireLogin();
    $preferenceStatement = $pdo->prepare(
        'SELECT CASE WHEN bulletin_emails_enabled THEN 1 ELSE 0 END
         FROM users
         WHERE id = :id'
    );
    $preferenceStatement->execute(['id' => $userId]);
    $preferenceValue = $preferenceStatement->fetchColumn();
    $bulletinEmailsEnabled = $preferenceValue === false || (int) $preferenceValue === 1;
    $statement = $pdo->prepare(
        'SELECT p.id::text, p.slug, p.name, p.linkedin_url AS "linkedin", p.industry, p.company,
                p.company_url AS "companyUrl", p.email, p.phone, p.biography,
                p.profile_picture_stored_name AS "profilePictureStoredName",
                p.profile_cover_stored_name AS "profileCoverStoredName",
                COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels,
                COALESCE(json_agg(DISTINCT l.id::text) FILTER (WHERE l.id IS NOT NULL), \'[]\'::json) AS "labelIds",
                COALESCE((
                    SELECT json_agg(json_build_object(\'id\', group_rows.id::text, \'name\', group_rows.name) ORDER BY group_rows.name)
                    FROM (
                        SELECT DISTINCT g.id, g.name
                        FROM group_members gm
                        JOIN groups g ON g.id = gm.group_id
                        WHERE gm.user_id = p.user_id
                    ) group_rows
                ), \'[]\'::json) AS groups
         FROM partners p
         LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
         LEFT JOIN partner_labels l ON l.id = ppl.label_id
         WHERE p.user_id = :user_id GROUP BY p.id'
    );
    $statement->execute(['user_id' => $userId]);
    $partner = $statement->fetch() ?: null;
    if ($partner) {
        $partner['labelIds'] = json_decode((string) $partner['labelIds'], true) ?: [];
        $partner['groups'] = json_decode((string) $partner['groups'], true) ?: [];
        attachProfilePictureUrl($partner);
    }
    respond(['partner' => $partner, 'bulletinEmailsEnabled' => $bulletinEmailsEnabled]);
}

if ($method === 'POST' && $action === 'my-profile') {
    requireLogin();
    $body = requestBody();
    required($body, ['name']);
    $emailStatement = $pdo->prepare('SELECT email FROM users WHERE id = :id');
    $emailStatement->execute(['id' => $userId]);
    $loginEmail = $emailStatement->fetchColumn();
    if (!$loginEmail) {
        respond(['error' => 'Brugerens e-mail kunne ikke findes.'], 400);
    }
    $linkExisting = $pdo->prepare(
        'UPDATE partners AS partner
         SET user_id = :user_id
         WHERE partner.user_id IS NULL
           AND LOWER(TRIM(partner.email)) = LOWER(TRIM(:email))
           AND NOT EXISTS (
               SELECT 1 FROM partners AS existing WHERE existing.user_id = :existing_user_id
           )'
    );
    $linkExisting->execute(['user_id' => $userId, 'email' => $loginEmail, 'existing_user_id' => $userId]);
    $statement = $pdo->prepare(
        'INSERT INTO partners (user_id, slug, name, linkedin_url, industry, company, company_url, email, phone, biography)
         VALUES (:user_id, :slug, :name, :linkedin, :industry, :company, :company_url, :email, :phone, :biography)
         ON CONFLICT (user_id) DO UPDATE SET slug = EXCLUDED.slug, name = EXCLUDED.name, linkedin_url = EXCLUDED.linkedin_url,
           industry = EXCLUDED.industry, company = EXCLUDED.company, company_url = EXCLUDED.company_url,
           email = EXCLUDED.email, phone = EXCLUDED.phone, biography = EXCLUDED.biography
         RETURNING id::text, slug,
                   profile_picture_stored_name AS "profilePictureStoredName",
                   profile_cover_stored_name AS "profileCoverStoredName"'
    );
    $statement->execute([
        'user_id' => $userId, 'slug' => slugify((string) $body['name']) . '-' . $userId,
        'name' => trim((string) $body['name']), 'linkedin' => nullable($body, 'linkedin'),
        'industry' => nullable($body, 'industry'), 'company' => nullable($body, 'company'),
        'company_url' => nullable($body, 'companyUrl'), 'email' => $loginEmail,
        'phone' => nullable($body, 'phone'), 'biography' => nullable($body, 'biography'),
    ]);
    $partner = $statement->fetch();
    $pdo->prepare('DELETE FROM partner_profile_labels WHERE partner_id = :partner_id')->execute(['partner_id' => (int) $partner['id']]);
    $insertLabel = $pdo->prepare('INSERT INTO partner_profile_labels (partner_id, label_id) VALUES (:partner_id, :label_id) ON CONFLICT DO NOTHING');
    foreach (($body['labelIds'] ?? []) as $labelId) {
        $insertLabel->execute(['partner_id' => (int) $partner['id'], 'label_id' => (int) $labelId]);
    }
    if (array_key_exists('bulletinEmailsEnabled', $body)) {
        $preferenceStatement = $pdo->prepare(
            'UPDATE users SET bulletin_emails_enabled = :enabled WHERE id = :id'
        );
        $preferenceStatement->bindValue(
            ':enabled',
            $body['bulletinEmailsEnabled'] === true,
            PDO::PARAM_BOOL
        );
        $preferenceStatement->bindValue(':id', $userId, PDO::PARAM_INT);
        $preferenceStatement->execute();
    }
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'GET' && $action === 'admin-profile') {
    requireAdmin();
    $targetUserId = (int) ($_GET['userId'] ?? 0);
    if ($targetUserId <= 0) respond(['error' => 'Bruger er påkrævet.'], 422);
    $userStatement = $pdo->prepare('SELECT id::text, email FROM users WHERE id = :id');
    $userStatement->execute(['id' => $targetUserId]);
    $targetUser = $userStatement->fetch();
    if (!$targetUser) respond(['error' => 'Brugeren findes ikke.'], 404);
    $statement = $pdo->prepare(
        'SELECT p.id::text, p.slug, p.name, p.linkedin_url AS "linkedin", p.industry, p.company,
                p.company_url AS "companyUrl", p.email, p.phone, p.biography,
                p.profile_picture_stored_name AS "profilePictureStoredName",
                p.profile_cover_stored_name AS "profileCoverStoredName",
                COALESCE(string_agg(DISTINCT l.name, \', \' ORDER BY l.name), \'\') AS labels,
                COALESCE(json_agg(DISTINCT l.id::text) FILTER (WHERE l.id IS NOT NULL), \'[]\'::json) AS "labelIds"
         FROM partners p
         LEFT JOIN partner_profile_labels ppl ON ppl.partner_id = p.id
         LEFT JOIN partner_labels l ON l.id = ppl.label_id
         WHERE p.user_id = :user_id GROUP BY p.id'
    );
    $statement->execute(['user_id' => $targetUserId]);
    $partner = $statement->fetch() ?: null;
    if ($partner) {
        $partner['labelIds'] = json_decode((string) $partner['labelIds'], true) ?: [];
        attachProfilePictureUrl($partner);
    }
    respond(['user' => $targetUser, 'partner' => $partner]);
}

if ($method === 'POST' && $action === 'admin-profile') {
    requireAdmin();
    $body = requestBody();
    required($body, ['userId', 'name']);
    $targetUserId = (int) $body['userId'];
    $emailStatement = $pdo->prepare('SELECT email FROM users WHERE id = :id');
    $emailStatement->execute(['id' => $targetUserId]);
    $loginEmail = $emailStatement->fetchColumn();
    if (!$loginEmail) respond(['error' => 'Brugeren findes ikke.'], 404);
    $linkExisting = $pdo->prepare(
        'UPDATE partners AS partner
         SET user_id = :user_id
         WHERE partner.user_id IS NULL
           AND LOWER(TRIM(partner.email)) = LOWER(TRIM(:email))
           AND NOT EXISTS (
               SELECT 1 FROM partners AS existing WHERE existing.user_id = :existing_user_id
           )'
    );
    $linkExisting->execute(['user_id' => $targetUserId, 'email' => $loginEmail, 'existing_user_id' => $targetUserId]);
    $statement = $pdo->prepare(
        'INSERT INTO partners (user_id, slug, name, linkedin_url, industry, company, company_url, email, phone, biography)
         VALUES (:user_id, :slug, :name, :linkedin, :industry, :company, :company_url, :email, :phone, :biography)
         ON CONFLICT (user_id) DO UPDATE SET slug = EXCLUDED.slug, name = EXCLUDED.name, linkedin_url = EXCLUDED.linkedin_url,
           industry = EXCLUDED.industry, company = EXCLUDED.company, company_url = EXCLUDED.company_url,
           email = EXCLUDED.email, phone = EXCLUDED.phone, biography = EXCLUDED.biography
         RETURNING id::text, slug,
                   profile_picture_stored_name AS "profilePictureStoredName",
                   profile_cover_stored_name AS "profileCoverStoredName"'
    );
    $statement->execute([
        'user_id' => $targetUserId,
        'slug' => slugify((string) $body['name']) . '-' . $targetUserId,
        'name' => trim((string) $body['name']),
        'linkedin' => nullable($body, 'linkedin'),
        'industry' => nullable($body, 'industry'),
        'company' => nullable($body, 'company'),
        'company_url' => nullable($body, 'companyUrl'),
        'email' => $loginEmail,
        'phone' => nullable($body, 'phone'),
        'biography' => nullable($body, 'biography'),
    ]);
    $partner = $statement->fetch();
    $pdo->prepare('DELETE FROM partner_profile_labels WHERE partner_id = :partner_id')->execute(['partner_id' => (int) $partner['id']]);
    $insertLabel = $pdo->prepare('INSERT INTO partner_profile_labels (partner_id, label_id) VALUES (:partner_id, :label_id) ON CONFLICT DO NOTHING');
    foreach (($body['labelIds'] ?? []) as $labelId) {
        $insertLabel->execute(['partner_id' => (int) $partner['id'], 'label_id' => (int) $labelId]);
    }
    attachProfilePictureUrl($partner);
    respond(['partner' => $partner]);
}

if ($method === 'GET' && $action === 'admin-users') {
    requireAdmin();
    $search = trim((string) ($_GET['search'] ?? ''));
    $role = (string) ($_GET['role'] ?? '');
    $accountStatus = (string) ($_GET['accountStatus'] ?? '');
    $groupFilter = trim((string) ($_GET['groupId'] ?? ''));
    $groupId = (int) $groupFilter;
    $requestedUserId = (int) ($_GET['userId'] ?? 0);
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $pageSize = min(500, max(5, (int) ($_GET['pageSize'] ?? 10)));
    $offset = ($page - 1) * $pageSize;
    $where = [];
    $params = ['limit' => $pageSize, 'offset' => $offset];
    if ($search !== '') {
        $where[] = '(LOWER(u.email) LIKE LOWER(:search) OR LOWER(p.name) LIKE LOWER(:search) OR LOWER(p.company) LIKE LOWER(:search))';
        $params['search'] = '%' . $search . '%';
    }
    if ($role === 'admin' || $role === 'member') {
        $where[] = 'u.role = :role';
        $params['role'] = $role;
    }
    if (in_array($accountStatus, ['unclaimed', 'invited', 'active'], true)) {
        $where[] = 'u.account_status = :account_status';
        $params['account_status'] = $accountStatus;
    }
    if ($groupId > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM group_members gm_filter WHERE gm_filter.user_id = u.id AND gm_filter.group_id = :filter_group_id)';
        $params['filter_group_id'] = $groupId;
    } elseif ($groupFilter === 'none') {
        $where[] = 'NOT EXISTS (SELECT 1 FROM group_members gm_filter WHERE gm_filter.user_id = u.id)';
    }
    if ($requestedUserId > 0) {
        $where[] = 'u.id = :requested_user_id';
        $params['requested_user_id'] = $requestedUserId;
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $count = $pdo->prepare(
        "SELECT COUNT(DISTINCT u.id)::int
         FROM users u
         LEFT JOIN partners p ON p.user_id = u.id
           OR (p.user_id IS NULL AND LOWER(TRIM(p.email)) = LOWER(TRIM(u.email)))
         $whereSql"
    );
    foreach ($params as $key => $value) {
        if ($key !== 'limit' && $key !== 'offset') $count->bindValue(':' . $key, $value);
    }
    $count->execute();
    $total = (int) $count->fetchColumn();
    $users = $pdo->prepare(
        'SELECT u.id::text, u.email, u.role, u.account_status AS "accountStatus",
                COALESCE(string_agg(DISTINCT g.name, \', \' ORDER BY g.name), \'\') AS groups,
                COALESCE(json_agg(DISTINCT gm.group_id::text) FILTER (WHERE gm.group_id IS NOT NULL), \'[]\'::json) AS "groupIds",
                p.id::text AS "profileId", p.slug AS "profileSlug", p.name AS "profileName"
         FROM users u
         LEFT JOIN group_members gm ON gm.user_id = u.id
         LEFT JOIN groups g ON g.id = gm.group_id
         LEFT JOIN partners p ON p.user_id = u.id
           OR (p.user_id IS NULL AND LOWER(TRIM(p.email)) = LOWER(TRIM(u.email)))
         ' . $whereSql . '
         GROUP BY u.id, p.id
         ORDER BY u.email
         LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $users->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $users->execute();
    $users = $users->fetchAll();
    foreach ($users as &$user) {
        $user['groupIds'] = json_decode((string) $user['groupIds'], true) ?: [];
    }
    unset($user);
    respond(['users' => $users, 'total' => $total, 'page' => $page, 'pageSize' => $pageSize]);
}

if ($method === 'POST' && $action === 'admin-users') {
    requireAdmin();
    $body = requestBody();
    required($body, ['email', 'password']);
    $statement = $pdo->prepare(
        "INSERT INTO users (email, password_hash, role, account_status)
         VALUES (:email, :password_hash, :role, 'active')
         RETURNING id::text, email, role, account_status AS \"accountStatus\""
    );
    $statement->execute([
        'email' => strtolower(trim((string) $body['email'])),
        'password_hash' => password_hash((string) $body['password'], PASSWORD_DEFAULT),
        'role' => ($body['role'] ?? 'member') === 'admin' ? 'admin' : 'member',
    ]);
    $user = $statement->fetch();
    foreach (($body['groupIds'] ?? []) as $groupId) {
        $link = $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:group_id, :user_id) ON CONFLICT DO NOTHING');
        $link->execute(['group_id' => (int) $groupId, 'user_id' => (int) $user['id']]);
    }
    respond(['user' => $user], 201);
}

if ($method === 'POST' && $action === 'admin-unclaimed-profile') {
    requireAdmin();
    $body = requestBody();
    required($body, ['email', 'name']);
    $email = strtolower(trim((string) $body['email']));
    $name = trim((string) $body['name']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(['error' => 'E-mailadressen er ugyldig.'], 422);
    }
    if (strlen($name) > 300) respond(['error' => 'Navnet er for langt.'], 422);
    $groupIds = idList($body, 'groupIds');
    $labelIds = idList($body, 'labelIds');

    $pdo->beginTransaction();
    try {
        $duplicate = $pdo->prepare(
            'SELECT 1 FROM users WHERE LOWER(email) = LOWER(:user_email)
             UNION ALL
             SELECT 1 FROM partners WHERE LOWER(TRIM(email)) = LOWER(TRIM(:profile_email))
             LIMIT 1'
        );
        $duplicate->execute(['user_email' => $email, 'profile_email' => $email]);
        if ($duplicate->fetchColumn()) {
            $pdo->rollBack();
            respond(['error' => 'Der findes allerede en bruger eller profil med denne e-mailadresse.'], 409);
        }

        $userStatement = $pdo->prepare(
            "INSERT INTO users (email, password_hash, role, account_status)
             VALUES (:email, :password_hash, 'member', 'unclaimed')
             RETURNING id::text, email, role, account_status AS \"accountStatus\""
        );
        $userStatement->execute([
            'email' => $email,
            'password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        ]);
        $newUser = $userStatement->fetch();
        $newUserId = (int) $newUser['id'];

        $partnerStatement = $pdo->prepare(
            'INSERT INTO partners
                (user_id, slug, name, linkedin_url, company, company_url, email, phone, biography)
             VALUES
                (:user_id, :slug, :name, :linkedin, :company, :company_url, :email, :phone, :biography)
             RETURNING id::text, slug, name'
        );
        $partnerStatement->execute([
            'user_id' => $newUserId,
            'slug' => slugify($name) . '-' . $newUserId,
            'name' => $name,
            'linkedin' => nullable($body, 'linkedin'),
            'company' => nullable($body, 'company'),
            'company_url' => nullable($body, 'companyUrl'),
            'email' => $email,
            'phone' => nullable($body, 'phone'),
            'biography' => nullable($body, 'biography'),
        ]);
        $partner = $partnerStatement->fetch();

        $groupStatement = $pdo->prepare(
            'INSERT INTO group_members (group_id, user_id)
             VALUES (:group_id, :user_id) ON CONFLICT DO NOTHING'
        );
        foreach ($groupIds as $groupId) {
            $groupStatement->execute(['group_id' => $groupId, 'user_id' => $newUserId]);
        }
        $labelStatement = $pdo->prepare(
            'INSERT INTO partner_profile_labels (partner_id, label_id)
             VALUES (:partner_id, :label_id) ON CONFLICT DO NOTHING'
        );
        foreach ($labelIds as $labelId) {
            $labelStatement->execute(['partner_id' => (int) $partner['id'], 'label_id' => $labelId]);
        }
        $pdo->commit();
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error->getCode() === '23505') {
            respond(['error' => 'Der findes allerede en bruger eller profil med disse oplysninger.'], 409);
        }
        throw $error;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    respond(['user' => $newUser, 'partner' => $partner], 201);
}

if ($method === 'POST' && $action === 'admin-update-user') {
    requireAdmin();
    $body = requestBody();
    required($body, ['userId', 'email']);
    $targetUserId = (int) $body['userId'];
    $role = ($body['role'] ?? 'member') === 'admin' ? 'admin' : 'member';
    $password = trim((string) ($body['password'] ?? ''));
    if ($targetUserId === $userId && $role !== 'admin') {
        respond(['error' => 'Du kan ikke fjerne din egen administratorrolle.'], 422);
    }
    if ($password !== '') {
        respond(['error' => 'Adgangskoder kan kun ændres via et personligt nulstillingslink.'], 422);
    }
    $pdo->beginTransaction();
    try {
        $existingStatement = $pdo->prepare(
            'SELECT email, account_status FROM users WHERE id = :id FOR UPDATE'
        );
        $existingStatement->execute(['id' => $targetUserId]);
        $existingUser = $existingStatement->fetch();
        if (!$existingUser) {
            $pdo->rollBack();
            respond(['error' => 'Brugeren findes ikke.'], 404);
        }
        $updatedEmail = strtolower(trim((string) $body['email']));
        $emailChanged = strcasecmp((string) $existingUser['email'], $updatedEmail) !== 0;
        $nextStatus = $emailChanged && $existingUser['account_status'] === 'invited'
            ? 'unclaimed'
            : (string) $existingUser['account_status'];
        $statement = $pdo->prepare(
            'UPDATE users
             SET email = :email, role = :role, account_status = :account_status
             WHERE id = :id
             RETURNING id::text, email, role, account_status AS "accountStatus"'
        );
        $statement->execute([
            'id' => $targetUserId,
            'email' => $updatedEmail,
            'role' => $role,
            'account_status' => $nextStatus,
        ]);
        $userRow = $statement->fetch();
        if (!$userRow) {
            $pdo->rollBack();
            respond(['error' => 'Brugeren findes ikke.'], 404);
        }
        $pdo->prepare('UPDATE partners SET email = :email WHERE user_id = :user_id')->execute([
            'email' => $updatedEmail,
            'user_id' => $targetUserId,
        ]);
        if ($emailChanged && $existingUser['account_status'] === 'invited') {
            $pdo->prepare(
                'UPDATE invitations SET used_at = NOW()
                 WHERE LOWER(email) = LOWER(:email) AND used_at IS NULL'
            )->execute(['email' => (string) $existingUser['email']]);
        }
        $delete = $pdo->prepare('DELETE FROM group_members WHERE user_id = :user_id');
        $delete->execute(['user_id' => $targetUserId]);
        $insert = $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:group_id, :user_id) ON CONFLICT DO NOTHING');
        foreach (($body['groupIds'] ?? []) as $groupId) {
            $insert->execute(['group_id' => (int) $groupId, 'user_id' => $targetUserId]);
        }
        $pdo->commit();
    } catch (PDOException $error) {
        $pdo->rollBack();
        if ($error->getCode() === '23505') respond(['error' => 'E-mailen er allerede i brug.'], 409);
        throw $error;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
    respond(['user' => $userRow]);
}

if ($method === 'POST' && $action === 'admin-password-reset-link') {
    requireAdmin();
    $body = requestBody();
    required($body, ['userId']);
    $targetUserId = (int) $body['userId'];
    $token = bin2hex(random_bytes(32));
    $pdo->beginTransaction();
    try {
        $userStatement = $pdo->prepare(
            "SELECT id, email FROM users
             WHERE id = :id AND account_status = 'active'
             FOR UPDATE"
        );
        $userStatement->execute(['id' => $targetUserId]);
        $targetUser = $userStatement->fetch();
        if (!$targetUser) {
            $pdo->rollBack();
            respond(['error' => 'Kun aktive brugere kan få et nulstillingslink.'], 422);
        }
        $pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = NOW()
             WHERE user_id = :user_id AND used_at IS NULL'
        )->execute(['user_id' => $targetUserId]);
        $statement = $pdo->prepare(
            "INSERT INTO password_reset_tokens (user_id, token_hash, created_by, expires_at)
             VALUES (:user_id, :token_hash, :created_by, NOW() + INTERVAL '1 hour')
             RETURNING (EXTRACT(EPOCH FROM expires_at) * 1000)::bigint::text AS \"expiresAt\""
        );
        $statement->execute([
            'user_id' => $targetUserId,
            'token_hash' => hash('sha256', $token),
            'created_by' => $userId,
        ]);
        $reset = $statement->fetch();
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    $resetUrl = passwordResetUrl($token);
    $mailResult = sendPortalMail(
        $config,
        (string) $targetUser['email'],
        'Nulstil din adgangskode til Partnerportalen',
        "Hej\n\nDer er oprettet et link til at nulstille din adgangskode til Partnerportalen.\n\n" .
        "Vælg en ny adgangskode her:\n" . $resetUrl .
        "\n\nLinket udløber efter 60 minutter. Hvis du ikke forventede denne e-mail, kan du se bort fra den.\n\n" .
        "Venlig hilsen\nEjendomsnetværket"
    );
    respond([
        'url' => $resetUrl,
        'expiresAt' => $reset['expiresAt'],
        'email' => $targetUser['email'],
        'emailSent' => $mailResult['sent'],
        'emailError' => $mailResult['error'],
    ], 201);
}

if ($method === 'POST' && $action === 'admin-user-groups') {
    requireAdmin();
    $body = requestBody();
    required($body, ['userId']);
    $pdo->beginTransaction();
    try {
        $delete = $pdo->prepare('DELETE FROM group_members WHERE user_id = :user_id');
        $delete->execute(['user_id' => (int) $body['userId']]);
        $insert = $pdo->prepare('INSERT INTO group_members (group_id, user_id) VALUES (:group_id, :user_id) ON CONFLICT DO NOTHING');
        foreach (($body['groupIds'] ?? []) as $groupId) {
            $insert->execute(['group_id' => (int) $groupId, 'user_id' => (int) $body['userId']]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        respond(['error' => 'Membership update failed.'], 500);
    }
    respond(['ok' => true]);
}

if ($method === 'POST' && $action === 'admin-delete-user') {
    requireAdmin();
    $body = requestBody();
    required($body, ['userId']);
    $targetUserId = (int) $body['userId'];
    if ($targetUserId === $userId) {
        respond(['error' => 'Du kan ikke slette din egen bruger.'], 422);
    }
    $pictures = $pdo->prepare(
        'SELECT p.profile_picture_stored_name AS "profilePictureStoredName",
                p.profile_cover_stored_name AS "profileCoverStoredName"
         FROM partners p WHERE p.user_id = :id'
    );
    $pictures->execute(['id' => $targetUserId]);
    $profilePictures = $pictures->fetch() ?: [];
    $statement = $pdo->prepare('DELETE FROM users WHERE id = :id');
    $statement->execute(['id' => $targetUserId]);
    $storedFiles = [
        [profilePictureDirectory($config), (string) ($profilePictures['profilePictureStoredName'] ?? '')],
        [profileCoverDirectory($config), (string) ($profilePictures['profileCoverStoredName'] ?? '')],
    ];
    foreach ($storedFiles as [$directory, $storedName]) {
        if ($storedName === '') continue;
        $path = $directory . DIRECTORY_SEPARATOR . basename($storedName);
        if (is_file($path)) @unlink($path);
    }
    respond(['ok' => true]);
}

if ($method === 'POST' && $action === 'admin-groups') {
    requireAdmin();
    $body = requestBody();
    required($body, ['name']);
    $name = trim((string) $body['name']);
    $address = trim((string) ($body['address'] ?? ''));
    $description = trim((string) ($body['description'] ?? ''));
    if (strlen($name) > 160 || strlen($address) > 300 || strlen($description) > 1200) {
        respond(['error' => 'Navn, adresse eller beskrivelse er for lang.'], 422);
    }
    $statement = $pdo->prepare(
        'INSERT INTO groups (name, address, description)
         VALUES (:name, :address, :description)
         RETURNING id::text, name, address, description'
    );
    $statement->execute([
        'name' => $name,
        'address' => $address !== '' ? $address : null,
        'description' => $description !== '' ? $description : null,
    ]);
    respond(['group' => $statement->fetch()], 201);
}

if ($method === 'POST' && $action === 'admin-update-group') {
    requireAdmin();
    $body = requestBody();
    required($body, ['groupId', 'name']);
    $name = trim((string) $body['name']);
    $address = trim((string) ($body['address'] ?? ''));
    $description = trim((string) ($body['description'] ?? ''));
    if (strlen($name) > 160 || strlen($address) > 300 || strlen($description) > 1200) {
        respond(['error' => 'Navn, adresse eller beskrivelse er for lang.'], 422);
    }
    $statement = $pdo->prepare(
        'UPDATE groups SET name = :name, address = :address, description = :description
         WHERE id = :id RETURNING id::text, name, address, description'
    );
    $statement->execute([
        'id' => (int) $body['groupId'],
        'name' => $name,
        'address' => $address !== '' ? $address : null,
        'description' => $description !== '' ? $description : null,
    ]);
    $group = $statement->fetch();
    if (!$group) respond(['error' => 'Gruppen findes ikke.'], 404);
    respond(['group' => $group]);
}

if ($method === 'POST' && $action === 'admin-delete-group') {
    requireAdmin();
    $body = requestBody();
    required($body, ['groupId']);
    $picture = $pdo->prepare('SELECT cover_image_stored_name FROM groups WHERE id = :id');
    $picture->execute(['id' => (int) $body['groupId']]);
    $storedName = $picture->fetchColumn();
    $statement = $pdo->prepare('DELETE FROM groups WHERE id = :id');
    $statement->execute(['id' => (int) $body['groupId']]);
    if ($storedName) {
        $path = groupPictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $storedName);
        if (is_file($path)) @unlink($path);
    }
    respond(['ok' => true]);
}

if ($method === 'POST' && $action === 'admin-labels') {
    requireAdmin();
    $body = requestBody();
    required($body, ['name']);
    $statement = $pdo->prepare('INSERT INTO partner_labels (name) VALUES (:name) RETURNING id::text, name');
    $statement->execute(['name' => trim((string) $body['name'])]);
    respond(['label' => $statement->fetch()], 201);
}

if ($method === 'POST' && $action === 'admin-delete-label') {
    requireAdmin();
    $body = requestBody();
    required($body, ['labelId']);
    $statement = $pdo->prepare('DELETE FROM partner_labels WHERE id = :label_id');
    $statement->execute(['label_id' => (int) $body['labelId']]);
    respond(['ok' => true]);
}

if ($method === 'POST' && $action === 'admin-meetings') {
    requireAdmin();
    $body = requestBody();
    required($body, ['title', 'date', 'time', 'address']);
    $endTime = meetingEndTime($body);
    $groupIds = idList($body, 'groupIds', 'groupId');
    $pdo->beginTransaction();
    $statement = $pdo->prepare(
        'INSERT INTO meetings (slug, title, meeting_date, meeting_time, meeting_end_time, address, status, group_id, partners_text, program_text, location_text, files_text, guests_text, invite_text, rsvp_approval_mode)
         VALUES (:slug, :title, :meeting_date, :meeting_time, :meeting_end_time, :address, :status, :group_id, :partners, :program, :location, :files, :guests, :invite, :approval_mode)
         RETURNING id::text, slug'
    );
    $statement->execute([
        'slug' => slugify((string) $body['title']) . '-' . time(), 'title' => trim((string) $body['title']),
        'meeting_date' => $body['date'], 'meeting_time' => $body['time'], 'meeting_end_time' => $endTime, 'address' => trim((string) $body['address']),
        'status' => $body['status'] ?? 'upcoming', 'group_id' => $groupIds[0] ?? null,
        'partners' => nullable($body, 'partners'), 'program' => nullable($body, 'program'),
        'location' => nullable($body, 'location'), 'files' => nullable($body, 'files'),
        'guests' => nullable($body, 'guests'), 'invite' => nullable($body, 'invite'),
        'approval_mode' => ($body['approvalMode'] ?? 'automatic') === 'manual' ? 'manual' : 'automatic',
    ]);
    $meeting = $statement->fetch();
    syncMeetingGroups($pdo, (int) $meeting['id'], $groupIds);
    $pdo->commit();
    respond(['meeting' => $meeting], 201);
}

if ($method === 'POST' && $action === 'admin-update-meeting') {
    requireAdmin();
    $body = requestBody();
    required($body, ['meetingId', 'title', 'date', 'time', 'address']);
    $endTime = meetingEndTime($body);
    $groupIds = idList($body, 'groupIds', 'groupId');
    $pdo->beginTransaction();
    $statement = $pdo->prepare(
        'UPDATE meetings SET title = :title, meeting_date = :meeting_date, meeting_time = :meeting_time, meeting_end_time = :meeting_end_time,
             address = :address, status = :status, group_id = :group_id, partners_text = :partners,
             program_text = :program, location_text = :location, files_text = :files,
             guests_text = :guests, invite_text = :invite,
             rsvp_approval_mode = COALESCE(:approval_mode, rsvp_approval_mode)
         WHERE id = :id
         RETURNING id::text, slug'
    );
    $statement->execute([
        'id' => (int) $body['meetingId'],
        'title' => trim((string) $body['title']),
        'meeting_date' => $body['date'],
        'meeting_time' => $body['time'], 'meeting_end_time' => $endTime,
        'address' => trim((string) $body['address']),
        'status' => $body['status'] ?? 'upcoming',
        'group_id' => $groupIds[0] ?? null,
        'partners' => nullable($body, 'partners'),
        'program' => nullable($body, 'program'),
        'location' => nullable($body, 'location'),
        'files' => nullable($body, 'files'),
        'guests' => nullable($body, 'guests'),
        'invite' => nullable($body, 'invite'),
        'approval_mode' => array_key_exists('approvalMode', $body)
            ? ($body['approvalMode'] === 'manual' ? 'manual' : 'automatic')
            : null,
    ]);
    $meeting = $statement->fetch();
    if (!$meeting) {
        $pdo->rollBack();
        respond(['error' => 'Mødet findes ikke.'], 404);
    }
    syncMeetingGroups($pdo, (int) $meeting['id'], $groupIds);
    $pdo->commit();
    respond(['meeting' => $meeting]);
}

if ($method === 'POST' && $action === 'admin-delete-meeting') {
    requireAdmin();
    $body = requestBody();
    required($body, ['meetingId']);
    $attachmentNames = [];
    $picture = $pdo->prepare('SELECT cover_image_stored_name FROM meetings WHERE id = :id');
    $picture->execute(['id' => (int) $body['meetingId']]);
    $pictureName = $picture->fetchColumn();
    try {
        $attachments = $pdo->prepare('SELECT stored_name FROM meeting_attachments WHERE meeting_id = :id');
        $attachments->execute(['id' => (int) $body['meetingId']]);
        $attachmentNames = $attachments->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $exception) {
        // The attachment table may not exist until migration 008 has been applied.
    }
    $statement = $pdo->prepare('DELETE FROM meetings WHERE id = :id');
    $statement->execute(['id' => (int) $body['meetingId']]);
    $attachmentDirectory = (string) ($config['meeting_attachment_dir']
        ?? (dirname(__DIR__, 2) . '/portal-private/meeting-attachments'));
    foreach ($attachmentNames as $storedName) {
        $path = $attachmentDirectory . DIRECTORY_SEPARATOR . basename((string) $storedName);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    if ($pictureName) {
        $picturePath = meetingPictureDirectory($config) . DIRECTORY_SEPARATOR . basename((string) $pictureName);
        if (is_file($picturePath)) @unlink($picturePath);
    }
    respond(['ok' => true]);
}

require __DIR__ . '/features.php';

respond(['error' => 'Unknown endpoint.'], 404);
