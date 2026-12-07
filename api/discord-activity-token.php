<?php
declare(strict_types=1);

/**
 * SB Bookworm — Discord Activity (Embedded App SDK) Token Exchange Endpoint
 *
 * - GET  api/discord-activity-token.php  -> Returns public Discord client_id for initializing DiscordSDK
 * - POST api/discord-activity-token.php  -> Exchanges Activity OAuth2 code for access_token, signs user
 *                                           into Spineless Bound session, and selects matching club by guildId
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/dbh.inc.php';
require_once __DIR__ . '/../includes/club-context.inc.php';
require_once __DIR__ . '/../includes/discord.inc.php';

$cfg = getDiscordGlobalConfig();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok'         => true,
        'configured' => isDiscordOAuthConfigured(),
        'clientId'   => trim((string) $cfg['client_id']),
    ]);
    exit();
}

$raw = file_get_contents('php://input');
$body = json_decode($raw ?: '{}', true);
$code = trim((string) ($body['code'] ?? ''));
$guildId = preg_replace('/[^0-9]/', '', (string) ($body['guildId'] ?? ''));

if ($code === '' || !isDiscordOAuthConfigured()) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing OAuth code or Discord OAuth2 is not configured.']);
    exit();
}

$ch = curl_init('https://discord.com/api/v10/oauth2/token');
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'client_id'     => $cfg['client_id'],
    'client_secret' => $cfg['client_secret'],
    'grant_type'    => 'authorization_code',
    'code'          => $code,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$tokenRaw = curl_exec($ch);
$tokenCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$tokenData = is_string($tokenRaw) ? json_decode($tokenRaw, true) : null;
if ($tokenCode < 200 || $tokenCode >= 300 || empty($tokenData['access_token'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Could not exchange Discord Activity authorization code.']);
    exit();
}

$accessToken = (string) $tokenData['access_token'];

// Fetch Discord user profile to auto-authenticate into Spineless Bound if linked
$uCh = curl_init('https://discord.com/api/v10/users/@me');
curl_setopt($uCh, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);
curl_setopt($uCh, CURLOPT_RETURNTRANSFER, true);
curl_setopt($uCh, CURLOPT_TIMEOUT, 8);
$uRaw = curl_exec($uCh);
$uCode = (int) curl_getinfo($uCh, CURLINFO_HTTP_CODE);
curl_close($uCh);

$dUser = ($uCode >= 200 && $uCode < 300 && is_string($uRaw)) ? json_decode($uRaw, true) : null;
$authenticated = false;
$matchedClubId = 0;

if (is_array($dUser) && !empty($dUser['id'])) {
    $discordId = (string) $dUser['id'];
    $stmt = $conn->prepare("SELECT * FROM users WHERE discordUserId = ? LIMIT 1");
    $stmt->execute([$discordId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $_SESSION['userId'] = (int) $row['idUsers'];
        $_SESSION['userUid'] = $row['uidUsers'];
        $_SESSION['firstName'] = $row['firstName'];
        $_SESSION['lastName'] = $row['lastName'];
        $_SESSION['profilepic'] = $row['profilepic'] ?: 'img/pic.png';
        $_SESSION['admin'] = (int) $row['admin'];
        $authenticated = true;

        if ($guildId !== '') {
            $cStmt = $conn->prepare("
                SELECT c.clubId
                FROM clubs c
                INNER JOIN clubMembers cm ON cm.clubId = c.clubId AND cm.userId = ?
                WHERE c.discordServerId = ?
                LIMIT 1
            ");
            $cStmt->execute([(int) $row['idUsers'], $guildId]);
            $cid = (int) $cStmt->fetchColumn();
            if ($cid > 0) {
                $_SESSION['activeClubId'] = $cid;
                $matchedClubId = $cid;
            }
        }
    }
}

echo json_encode([
    'ok'            => true,
    'access_token'  => $accessToken,
    'authenticated' => $authenticated,
    'clubId'        => $matchedClubId,
]);
