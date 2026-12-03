<?php
declare(strict_types=1);

function portalMailSettings(array $config): array
{
    $configured = $config['mail'] ?? [];
    if (!is_array($configured)) {
        $configured = [];
    }

    return array_merge([
        'provider' => 'php_mail',
        'api_key' => '',
        'tenant_id' => '',
        'client_id' => '',
        'client_secret' => '',
        'sender_address' => (string) ($config['mail_from'] ?? 'noreply@e-nv.dk'),
        'sender_name' => 'Ejendomsnetværket',
        'reply_to' => (string) ($config['mail_from'] ?? 'noreply@e-nv.dk'),
    ], $configured);
}

function portalMailResult(bool $sent, ?string $error = null): array
{
    return ['sent' => $sent, 'error' => $error];
}

function portalMailFailure(string $publicMessage, string $logMessage): array
{
    error_log('[portal mail] ' . $logMessage);
    return portalMailResult(false, $publicMessage);
}

function portalMailPreferencesFooter(array $config): string
{
    $baseUrl = rtrim(trim((string) ($config['portal_base_url'] ?? 'https://portal.e-nv.dk')), '/');
    return "\n\n---\n" .
        "Vil du ændre, hvordan du modtager e-mails fra Partnerportalen?\n" .
        "Du kan opdatere dine præferencer eller afmelde e-mails om nye opslag under Min profil:\n" .
        $baseUrl . '/min-profil.html' .
        "\n\nLæs, hvordan vi behandler dine oplysninger:\n" .
        $baseUrl . '/privatlivspolitik.html';
}

function portalMailPrivacyFooter(array $config): string
{
    $baseUrl = rtrim(trim((string) ($config['portal_base_url'] ?? 'https://portal.e-nv.dk')), '/');
    return "\n\n---\n" .
        "Læs, hvordan vi behandler dine oplysninger:\n" .
        $baseUrl . '/privatlivspolitik.html';
}

function portalMailHtmlFooter(array $config, bool $includePreferencesFooter): string
{
    $baseUrl = rtrim(trim((string) ($config['portal_base_url'] ?? 'https://portal.e-nv.dk')), '/');
    $profileUrl = htmlspecialchars($baseUrl . '/min-profil.html', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $privacyUrl = htmlspecialchars($baseUrl . '/privatlivspolitik.html', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $preferences = $includePreferencesFooter
        ? '<p style="margin:0 0 8px;font-size:13px;line-height:1.55;color:#5d6b80;"><strong style="color:#15243a;">Vil du ændre, hvordan du modtager e-mails?</strong><br>' .
          'Du kan <a href="' . $profileUrl . '" style="color:#163674;text-decoration:underline;">opdatere dine præferencer under Min profil</a>.</p>'
        : '';
    return '<div style="margin-top:28px;padding-top:18px;border-top:1px solid #d6dde3;">' .
        $preferences .
        '<p style="margin:0;font-size:13px;line-height:1.55;color:#5d6b80;">' .
        '<a href="' . $privacyUrl . '" style="color:#163674;text-decoration:underline;">Læs, hvordan vi behandler dine oplysninger</a>.' .
        '</p></div>';
}

function portalMailHtmlDocument(string $content): string
{
    return '<!doctype html><html lang="da"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>' .
        '<body style="margin:0;padding:0;background:#f5f7f9;color:#15243a;font-family:Arial,Helvetica,sans-serif;">' .
        '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;background:#f5f7f9;">' .
        '<tr><td align="center" style="padding:28px 14px;">' .
        '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:620px;background:#ffffff;border:1px solid #d6dde3;border-radius:10px;">' .
        '<tr><td style="padding:32px;">' . $content . '</td></tr></table>' .
        '</td></tr></table></body></html>';
}

function portalMeetingConfirmationHtml(
    string $title,
    string $date,
    string $time,
    string $address,
    string $calendarUrl
): string
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeDateTime = htmlspecialchars($date . ' kl. ' . $time, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeAddress = htmlspecialchars($address, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeCalendarUrl = htmlspecialchars($calendarUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return '<p style="margin:0 0 8px;color:#5d6b80;font-size:12px;font-weight:bold;letter-spacing:.08em;text-transform:uppercase;">Tilmeldingsbekræftelse</p>' .
        '<h1 style="margin:0 0 24px;color:#15243a;font-size:24px;line-height:1.25;">' . $safeTitle . '</h1>' .
        '<p style="margin:0 0 20px;font-size:16px;line-height:1.6;color:#15243a;">Kære deltager,</p>' .
        '<p style="margin:0 0 20px;font-size:16px;line-height:1.6;color:#15243a;">Vi glæder os til at se dig til mødet!</p>' .
        '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 24px;border-collapse:collapse;">' .
        '<tr><td style="width:110px;padding:8px 12px 8px 0;border-bottom:1px solid #e3e8ed;color:#5d6b80;font-size:14px;">Dato og tid</td>' .
        '<td style="padding:8px 0;border-bottom:1px solid #e3e8ed;color:#15243a;font-size:15px;font-weight:bold;">' . $safeDateTime . '</td></tr>' .
        '<tr><td style="width:110px;padding:8px 12px 8px 0;color:#5d6b80;font-size:14px;">Adresse</td>' .
        '<td style="padding:8px 0;color:#15243a;font-size:15px;font-weight:bold;">' . $safeAddress . '</td></tr></table>' .
        '<p style="margin:0 0 24px;"><a href="' . $safeCalendarUrl . '" style="display:inline-block;padding:12px 18px;border-radius:6px;background:#163674;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none;">Tilføj mødet til din kalender</a></p>' .
        '<p style="margin:0;font-size:16px;line-height:1.6;color:#15243a;">Venlig hilsen<br>Ejendomsnetværket</p>';
}

function portalPrepareMailAttachments(array $attachments): array
{
    $prepared = [];
    foreach ($attachments as $attachment) {
        if (!is_array($attachment)) {
            return ['attachments' => [], 'error' => 'Attachment configuration must be an array.'];
        }

        $path = trim((string) ($attachment['path'] ?? ''));
        $name = trim((string) ($attachment['name'] ?? basename($path)));
        $contentType = trim((string) ($attachment['content_type'] ?? 'application/octet-stream'));
        if ($path === '' || $name === '' || strpos($name, "\r") !== false || strpos($name, "\n") !== false) {
            return ['attachments' => [], 'error' => 'Attachment path or name is invalid.'];
        }
        if (!is_file($path) || !is_readable($path)) {
            return ['attachments' => [], 'error' => "Attachment is missing or unreadable: $path"];
        }

        $size = filesize($path);
        if ($size === false || $size >= 3 * 1024 * 1024) {
            return ['attachments' => [], 'error' => "Attachment exceeds the Microsoft Graph 3 MB limit: $path"];
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            return ['attachments' => [], 'error' => "Unable to read attachment: $path"];
        }

        $prepared[] = [
            'name' => $name,
            'content_type' => $contentType,
            'content_base64' => base64_encode($contents),
        ];
    }

    return ['attachments' => $prepared, 'error' => null];
}

function portalGraphAccessToken(array $settings): array
{
    static $cachedTokens = [];

    foreach (['tenant_id', 'client_id', 'client_secret'] as $field) {
        if (trim((string) ($settings[$field] ?? '')) === '') {
            return portalMailFailure('E-mailtjenesten er ikke konfigureret.', "Missing Microsoft Graph setting: $field");
        }
    }
    if (!function_exists('curl_init')) {
        return portalMailFailure('E-mailtjenesten er ikke tilgængelig.', 'PHP cURL extension is unavailable.');
    }

    $cacheKey = hash('sha256', implode('|', [
        (string) $settings['tenant_id'],
        (string) $settings['client_id'],
        (string) $settings['client_secret'],
    ]));
    $cached = $cachedTokens[$cacheKey] ?? null;
    if (is_array($cached) && ($cached['expires_at'] ?? 0) > time() + 60) {
        return ['sent' => true, 'token' => $cached['token'], 'error' => null];
    }

    $url = 'https://login.microsoftonline.com/' . rawurlencode((string) $settings['tenant_id']) . '/oauth2/v2.0/token';
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'client_id' => (string) $settings['client_id'],
            'client_secret' => (string) $settings['client_secret'],
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ], '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $response = curl_exec($handle);
    $curlError = curl_error($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($response === false || $curlError !== '') {
        return portalMailFailure('Microsoft 365 kunne ikke kontaktes.', 'Token request failed: ' . $curlError);
    }
    $payload = json_decode((string) $response, true);
    if ($status < 200 || $status >= 300 || !is_array($payload) || empty($payload['access_token'])) {
        return portalMailFailure('Microsoft 365 afviste forbindelsen.', "Token request returned HTTP $status.");
    }

    $expiresIn = max(300, (int) ($payload['expires_in'] ?? 3600));
    $cachedTokens[$cacheKey] = [
        'token' => (string) $payload['access_token'],
        'expires_at' => time() + $expiresIn,
    ];
    return ['sent' => true, 'token' => (string) $payload['access_token'], 'error' => null];
}

function sendPortalResendMail(
    array $settings,
    string $to,
    string $subject,
    string $body,
    array $attachments = [],
    ?string $htmlBody = null
): array
{
    $apiKey = trim((string) ($settings['api_key'] ?? ''));
    $sender = trim((string) ($settings['sender_address'] ?? ''));
    $replyTo = trim((string) ($settings['reply_to'] ?? ''));
    if ($apiKey === '') {
        return portalMailFailure('E-mailtjenesten er ikke konfigureret.', 'Missing Resend API key.');
    }
    if (!filter_var($sender, FILTER_VALIDATE_EMAIL) || !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        return portalMailFailure('E-mailtjenesten er ikke konfigureret.', 'Sender or reply-to address is invalid.');
    }
    if (!function_exists('curl_init')) {
        return portalMailFailure('E-mailtjenesten er ikke tilgængelig.', 'PHP cURL extension is unavailable.');
    }

    $senderName = trim((string) ($settings['sender_name'] ?? 'Ejendomsnetværket'));
    $message = [
        'from' => $senderName . ' <' . $sender . '>',
        'to' => [$to],
        'reply_to' => $replyTo,
        'subject' => $subject,
        'text' => $body,
    ];
    if ($htmlBody !== null) {
        $message['html'] = $htmlBody;
    }
    if ($attachments !== []) {
        $message['attachments'] = array_map(
            static fn(array $attachment): array => [
                'filename' => $attachment['name'],
                'content' => $attachment['content_base64'],
                'content_type' => $attachment['content_type'],
            ],
            $attachments
        );
    }
    $payload = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return portalMailFailure('E-mailen kunne ikke oprettes.', 'Unable to encode Resend message as JSON.');
    }

    $handle = curl_init('https://api.resend.com/emails');
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($handle);
    $curlError = curl_error($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($response === false || $curlError !== '') {
        return portalMailFailure('Resend kunne ikke kontaktes.', 'Resend request failed: ' . $curlError);
    }
    if ($status < 200 || $status >= 300) {
        return portalMailFailure('Resend afviste e-mailen.', "Resend request returned HTTP $status.");
    }
    return portalMailResult(true);
}

function sendPortalGraphMail(
    array $settings,
    string $to,
    string $subject,
    string $body,
    array $attachments = [],
    ?string $htmlBody = null
): array
{
    $sender = trim((string) ($settings['sender_address'] ?? ''));
    $replyTo = trim((string) ($settings['reply_to'] ?? ''));
    if (!filter_var($sender, FILTER_VALIDATE_EMAIL) || !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        return portalMailFailure('E-mailtjenesten er ikke konfigureret.', 'Sender or reply-to address is invalid.');
    }

    $tokenResult = portalGraphAccessToken($settings);
    if (!$tokenResult['sent']) {
        return $tokenResult;
    }

    $senderName = trim((string) ($settings['sender_name'] ?? 'Ejendomsnetværket'));
    $message = [
        'subject' => $subject,
        'body' => [
            'contentType' => $htmlBody !== null ? 'HTML' : 'Text',
            'content' => $htmlBody ?? $body,
        ],
        'from' => ['emailAddress' => ['address' => $sender, 'name' => $senderName]],
        'toRecipients' => [[
            'emailAddress' => ['address' => $to],
        ]],
        'replyTo' => [[
            'emailAddress' => ['address' => $replyTo],
        ]],
    ];
    if ($attachments !== []) {
        $message['attachments'] = array_map(
            static fn(array $attachment): array => [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $attachment['name'],
                'contentType' => $attachment['content_type'],
                'contentBytes' => $attachment['content_base64'],
            ],
            $attachments
        );
    }
    $payload = json_encode([
        'message' => $message,
        'saveToSentItems' => true,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        return portalMailFailure('E-mailen kunne ikke oprettes.', 'Unable to encode Graph message as JSON.');
    }

    $url = 'https://graph.microsoft.com/v1.0/users/' . rawurlencode($sender) . '/sendMail';
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $tokenResult['token'],
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($handle);
    $curlError = curl_error($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    if ($response === false || $curlError !== '') {
        return portalMailFailure('Microsoft 365 kunne ikke kontaktes.', 'Send request failed: ' . $curlError);
    }
    if ($status !== 202) {
        return portalMailFailure('Microsoft 365 afviste e-mailen.', "Send request returned HTTP $status.");
    }
    return portalMailResult(true);
}

function sendPortalMail(
    array $config,
    string $to,
    string $subject,
    string $body,
    array $attachments = [],
    bool $includePreferencesFooter = true,
    ?string $htmlBody = null
): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return portalMailFailure('Modtagerens e-mailadresse er ugyldig.', 'Invalid recipient address.');
    }

    $subject = trim((string) preg_replace('/[\r\n]+/', ' ', $subject));
    if ($subject === '') {
        return portalMailFailure('E-mailens emne mangler.', 'Mail subject is empty.');
    }
    $body = rtrim($body);
    $body .= $includePreferencesFooter
        ? portalMailPreferencesFooter($config)
        : portalMailPrivacyFooter($config);
    if ($htmlBody !== null && trim($htmlBody) !== '') {
        $htmlBody = portalMailHtmlDocument(
            rtrim($htmlBody) . portalMailHtmlFooter($config, $includePreferencesFooter)
        );
    } else {
        $htmlBody = null;
    }

    $settings = portalMailSettings($config);
    $attachmentResult = portalPrepareMailAttachments($attachments);
    if ($attachmentResult['error'] !== null) {
        return portalMailFailure(
            'E-mailens vedhæftning kunne ikke læses.',
            (string) $attachmentResult['error']
        );
    }
    $preparedAttachments = $attachmentResult['attachments'];
    $provider = strtolower(trim((string) ($settings['provider'] ?? 'php_mail')));
    if ($provider === 'resend') {
        return sendPortalResendMail($settings, $to, $subject, $body, $preparedAttachments, $htmlBody);
    }
    if ($provider === 'microsoft_graph') {
        return sendPortalGraphMail($settings, $to, $subject, $body, $preparedAttachments, $htmlBody);
    }
    if ($provider !== 'php_mail') {
        return portalMailFailure('E-mailtjenesten er ikke konfigureret.', "Unsupported mail provider: $provider");
    }

    $sender = trim((string) ($settings['sender_address'] ?? 'noreply@e-nv.dk'));
    $replyTo = trim((string) ($settings['reply_to'] ?? $sender));
    $senderName = trim((string) ($settings['sender_name'] ?? 'Ejendomsnetværket'));
    if ($preparedAttachments !== []) {
        return portalMailFailure(
            'E-mailtjenesten understøtter ikke vedhæftninger.',
            'The php_mail provider does not support attachments.'
        );
    }
    $headers = [
        'From: ' . $senderName . ' <' . $sender . '>',
        'Reply-To: ' . $replyTo,
        'MIME-Version: 1.0',
    ];
    $mailBody = $body;
    if ($htmlBody !== null) {
        $boundary = 'portal-' . bin2hex(random_bytes(16));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $mailBody = '--' . $boundary . "\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\n" .
            "Content-Transfer-Encoding: 8bit\r\n\r\n" .
            $body . "\r\n" .
            '--' . $boundary . "\r\n" .
            "Content-Type: text/html; charset=UTF-8\r\n" .
            "Content-Transfer-Encoding: 8bit\r\n\r\n" .
            $htmlBody . "\r\n" .
            '--' . $boundary . "--\r\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    }
    $sent = mail($to, $subject, $mailBody, implode("\r\n", $headers));
    return $sent
        ? portalMailResult(true)
        : portalMailFailure('E-mailen kunne ikke sendes af serveren.', 'PHP mail() returned false.');
}
