<?php
declare(strict_types=1);

/**
 * Discord OAuth2 Sign-In & Account Linking for Spineless Bound ("SB Bookworm")
 *
 * Usage:
 *   - GET api/discord-oauth.php?mode=login        -> Sign in or register via Discord
 *   - GET api/discord-oauth.php?mode=link         -> Link Discord account to currently signed-in user
 *   - GET api/discord-oauth.php?mode=linked_role  -> Verify & sync Discord Linked Roles metadata
 *   - GET api/discord-oauth.php?code=...          -> OAuth2 callback from Discord
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/dbh.inc.php';
require_once __DIR__ . '/../includes/club-context.inc.php';
require_once __DIR__ . '/../includes/discord.inc.php';

function redirectApp(string $hash): void {
    header('Location: ../index.php#/' . ltrim($hash, '#/'));
    exit();
}

$cfg = getDiscordGlobalConfig();
if (!isDiscordOAuthConfigured()) {
    redirectApp('auth?discord_error=' . urlencode('Discord OAuth2 is not configured yet. Copy includes/discord.config.example.php to includes/discord.config.php.'));
}

$redirectUri = getDiscordOAuthRedirectUri();

// Step 1: Initiate OAuth2 redirect to Discord
if (!isset($_GET['code']) && !isset($_GET['error'])) {
    $rawMode = (string) ($_GET['mode'] ?? 'login');
    $mode = in_array($rawMode, ['login', 'link', 'linked_role'], true) ? $rawMode : 'login';
    if ($mode === 'link' && empty($_SESSION['userId'])) {
        redirectApp('auth');
    }

    $state = bin2hex(random_bytes(16));
    $_SESSION['discord_oauth_state'] = $state;
    $_SESSION['discord_oauth_mode'] = $mode;

    $params = http_build_query([
        'client_id'     => $cfg['client_id'],
        'redirect_uri'  => $redirectUri,
        'response_type' => 'code',
        'scope'         => 'identify email guilds role_connections.write',
        'state'         => $state,
        'prompt'        => 'consent',
    ]);
    header('Location: https://discord.com/oauth2/authorize?' . $params);
    exit();
}

// Handle cancellation / error from Discord
if (!empty($_GET['error'])) {
    $prevMode = (string) ($_SESSION['discord_oauth_mode'] ?? 'login');
    $dest = ($prevMode === 'link' || ($prevMode === 'linked_role' && !empty($_SESSION['userId']))) ? 'profile' : 'auth';
    redirectApp($dest . '?discord_error=' . urlencode('Discord authorization was cancelled.'));
}

// Step 2: Verify state & exchange authorization code for access token
$incomingState = (string) ($_GET['state'] ?? '');
$expectedState = (string) ($_SESSION['discord_oauth_state'] ?? '');
$mode = (string) ($_SESSION['discord_oauth_mode'] ?? 'login');
unset($_SESSION['discord_oauth_state'], $_SESSION['discord_oauth_mode']);

$errDest = ($mode === 'link' || ($mode === 'linked_role' && !empty($_SESSION['userId']))) ? 'profile' : 'auth';

if ($expectedState === '' || !hash_equals($expectedState, $incomingState)) {
    redirectApp($errDest . '?discord_error=' . urlencode('Invalid OAuth state. Please try again.'));
}

$code = trim((string) ($_GET['code'] ?? ''));
if ($code === '') {
    redirectApp($errDest . '?discord_error=' . urlencode('Missing authorization code from Discord.'));
}

$ch = curl_init('https://discord.com/api/v10/oauth2/token');
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'client_id'     => $cfg['client_id'],
    'client_secret' => $cfg['client_secret'],
    'grant_type'    => 'authorization_code',
    'code'          => $code,
    'redirect_uri'  => $redirectUri,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$tokenRaw = curl_exec($ch);
$tokenCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$tokenData = is_string($tokenRaw) ? json_decode($tokenRaw, true) : null;
if ($tokenCode < 200 || $tokenCode >= 300 || empty($tokenData['access_token'])) {
    redirectApp(($mode === 'link' ? 'profile' : 'auth') . '?discord_error=' . urlencode('Could not exchange Discord login token. Check your OAuth2 Redirect URI.'));
}

$accessToken = (string) $tokenData['access_token'];

$discordGet = function (string $endpoint) use ($accessToken): ?array {
    $c = curl_init('https://discord.com/api/v10/' . ltrim($endpoint, '/'));
    curl_setopt($c, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);
    curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($c, CURLOPT_TIMEOUT, 8);
    $raw = curl_exec($c);
    $http = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    if ($raw === false || $http < 200 || $http >= 300) {
        return null;
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : null;
};

$dUser = $discordGet('users/@me');
if (!$dUser || empty($dUser['id'])) {
    redirectApp(($mode === 'link' ? 'profile' : 'auth') . '?discord_error=' . urlencode('Could not load your Discord profile.'));
}

$discordId = (string) $dUser['id'];
$discordUsername = (string) ($dUser['username'] ?? '');
$discordGlobalName = trim((string) ($dUser['global_name'] ?? ''));
$discordEmail = trim((string) ($dUser['email'] ?? ''));
$discordAvatarHash = trim((string) ($dUser['avatar'] ?? ''));
$discordAvatarUrl = $discordAvatarHash !== ''
    ? "https://cdn.discordapp.com/avatars/{$discordId}/{$discordAvatarHash}.png?size=256"
    : '';

// Fetch guilds for Discord-server-gated private clubs
$guilds = $discordGet('users/@me/guilds') ?: [];
$_SESSION['discord_guild_ids'] = array_values(array_filter(array_map(
    fn($g) => is_array($g) && !empty($g['id']) ? (string) $g['id'] : '',
    $guilds
)));

// Mode A: Link Discord account (or verify Linked Role) for currently logged-in user
if (($mode === 'link' || $mode === 'linked_role') && !empty($_SESSION['userId'])) {
    $userId = (int) $_SESSION['userId'];

    // Ensure this Discord ID isn't linked to a different Spineless Bound account
    $dup = $conn->prepare("SELECT idUsers FROM users WHERE discordUserId = ? AND idUsers <> ?");
    $dup->execute([$discordId, $userId]);
    if ($dup->fetchColumn()) {
        redirectApp('profile?discord_error=' . urlencode('That Discord account is already linked to another Spineless Bound account.'));
    }

    // Optionally sync avatar if user still has default avatar
    $curStmt = $conn->prepare("SELECT profilepic FROM users WHERE idUsers = ?");
    $curStmt->execute([$userId]);
    $curPic = (string) ($curStmt->fetchColumn() ?: 'img/pic.png');
    $newPic = ($curPic === '' || $curPic === 'img/pic.png') && $discordAvatarUrl !== '' ? $discordAvatarUrl : $curPic;

    $conn->prepare("
        UPDATE users
        SET discordUserId = ?, discordUsername = ?, discordAvatar = ?, profilepic = ?
        WHERE idUsers = ?
    ")->execute([$discordId, $discordUsername, $discordAvatarHash, $newPic, $userId]);

    saveUserDiscordOAuthTokens($conn, $userId, $tokenData);
    $lrRes = pushDiscordLinkedRoleMetadata($conn, $userId, $accessToken);

    $_SESSION['profilepic'] = $newPic;
    if ($mode === 'linked_role') {
        if (!$lrRes['ok']) {
            redirectApp('profile?discord_error=' . urlencode('Discord linked, but Linked Role sync returned: ' . ($lrRes['error'] ?: 'Unknown error')));
        }
        redirectApp('profile?discord_ok=linked_role');
    }
    redirectApp('profile?discord_ok=linked');
}

// Mode B: Linked Role verification when user is not yet signed in
if ($mode === 'linked_role') {
    $findStmt = $conn->prepare("SELECT * FROM users WHERE discordUserId = ? LIMIT 1");
    $findStmt->execute([$discordId]);
    $row = $findStmt->fetch(PDO::FETCH_ASSOC);

    if (!$row && $discordEmail !== '') {
        $emailStmt = $conn->prepare("SELECT * FROM users WHERE emailUsers = ? LIMIT 1");
        $emailStmt->execute([$discordEmail]);
        $row = $emailStmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $conn->prepare("UPDATE users SET discordUserId = ?, discordUsername = ?, discordAvatar = ?, active = 1 WHERE idUsers = ?")
                ->execute([$discordId, $discordUsername, $discordAvatarHash, (int) $row['idUsers']]);
        }
    }

    if (!$row) {
        redirectApp('auth?discord_error=' . urlencode('Sign in or create your Spineless Bound account first (13+), then link Discord from your Profile to claim Linked Roles.'));
    }

    $uidNum = (int) $row['idUsers'];
    $conn->prepare("UPDATE users SET discordUsername = ?, discordAvatar = ?, lastLogin = NOW() WHERE idUsers = ?")
        ->execute([$discordUsername, $discordAvatarHash, $uidNum]);

    saveUserDiscordOAuthTokens($conn, $uidNum, $tokenData);
    $lrRes = pushDiscordLinkedRoleMetadata($conn, $uidNum, $accessToken);

    $_SESSION['userId'] = $uidNum;
    $_SESSION['userUid'] = $row['uidUsers'];
    $_SESSION['firstName'] = $row['firstName'];
    $_SESSION['lastName'] = $row['lastName'];
    $_SESSION['profilepic'] = $row['profilepic'] ?: 'img/pic.png';
    $_SESSION['admin'] = (int) $row['admin'];

    if (!$lrRes['ok']) {
        redirectApp('profile?discord_error=' . urlencode('Could not sync Discord Linked Role: ' . ($lrRes['error'] ?: 'Make sure Linked Roles are registered in Club Settings.')));
    }
    redirectApp('profile?discord_ok=linked_role');
}

// Mode C: Sign in (or register) with Discord
$findStmt = $conn->prepare("SELECT * FROM users WHERE discordUserId = ? LIMIT 1");
$findStmt->execute([$discordId]);
$row = $findStmt->fetch(PDO::FETCH_ASSOC);

if (!$row && $discordEmail !== '') {
    $emailStmt = $conn->prepare("SELECT * FROM users WHERE emailUsers = ? LIMIT 1");
    $emailStmt->execute([$discordEmail]);
    $row = $emailStmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $conn->prepare("UPDATE users SET discordUserId = ?, discordUsername = ?, discordAvatar = ?, active = 1 WHERE idUsers = ?")
            ->execute([$discordId, $discordUsername, $discordAvatarHash, (int) $row['idUsers']]);
    }
}

if (!$row) {
    // Auto-create a new verified account from Discord profile
    $baseUid = preg_replace('/[^a-zA-Z0-9_]/', '', $discordUsername) ?: ('reader_' . substr($discordId, -6));
    $uid = substr($baseUid, 0, 28);
    $chk = $conn->prepare("SELECT idUsers FROM users WHERE uidUsers = ?");
    $n = 1;
    while (true) {
        $chk->execute([$uid]);
        if (!$chk->fetch()) break;
        $uid = substr($baseUid, 0, 24) . '_' . $n++;
    }
    $emailToSave = $discordEmail !== '' ? $discordEmail : ($discordId . '@discord.local');
    $randomPwd = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $hash = bin2hex(random_bytes(16));
    $pic = $discordAvatarUrl !== '' ? $discordAvatarUrl : 'img/pic.png';

    $conn->prepare("
        INSERT INTO users (uidUsers, firstName, lastName, pronouns, displayPreference, onboardingComplete, emailUsers, altEmail, pwdUsers, profilepic, about, program, website, goodreads, discordUserId, discordUsername, discordAvatar, hash, active, admin, bkgColor, textColor, coverPhotoURL, coverPhotoPosition, endpoint, notiEmail)
        VALUES (?, ?, '', '', 'username', 0, ?, '', ?, ?, '', '', '', '', ?, ?, ?, ?, 1, 0, 'inherit', 'inherit', 'img/colors.jpg', 'center', '', 1)
    ")->execute([$uid, $discordGlobalName, $emailToSave, $randomPwd, $pic, $discordId, $discordUsername, $discordAvatarHash, $hash]);

    $newId = (int) $conn->lastInsertId();
    $row = $conn->query("SELECT * FROM users WHERE idUsers = $newId")->fetch(PDO::FETCH_ASSOC);
} else {
    $conn->prepare("UPDATE users SET discordUsername = ?, discordAvatar = ?, lastLogin = NOW() WHERE idUsers = ?")
        ->execute([$discordUsername, $discordAvatarHash, (int) $row['idUsers']]);
}

saveUserDiscordOAuthTokens($conn, (int) $row['idUsers'], $tokenData);
pushDiscordLinkedRoleMetadata($conn, (int) $row['idUsers'], $accessToken);

$_SESSION['userId'] = (int) $row['idUsers'];
$_SESSION['userUid'] = $row['uidUsers'];
$_SESSION['firstName'] = $row['firstName'];
$_SESSION['lastName'] = $row['lastName'];
$_SESSION['profilepic'] = $row['profilepic'] ?: 'img/pic.png';
$_SESSION['admin'] = (int) $row['admin'];

if ((int) ($row['onboardingComplete'] ?? 0) !== 1) {
    redirectApp('onboarding');
}
redirectApp('stream');
