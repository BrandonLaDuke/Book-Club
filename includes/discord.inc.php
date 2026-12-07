<?php
declare(strict_types=1);

/**
 * Shared Discord Integration Helpers for Spineless Bound ("SB Bookworm")
 * Covers:
 *  - Multi-channel Webhooks (general, voting, discussions, private mod-logs)
 *  - Role Pings (<@&ROLE_ID>), Deep Links, Spoiler formatting
 *  - OAuth2 configuration & server membership verification
 *  - SB Bookworm Bot REST API (Scheduled Events, Auto-Threads, Role Sync, Timeout/Ban Sync, Slash Command registration)
 *  - Ed25519 Interactions signature verification
 */

if (!defined('SB_DISCORD_BOT_NAME')) {
    define('SB_DISCORD_BOT_NAME', 'SB Bookworm');
}

function getDiscordGlobalConfig(): array {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $defaults = [
        'bot_name'      => SB_DISCORD_BOT_NAME,
        'client_id'     => getenv('DISCORD_CLIENT_ID') ?: '',
        'client_secret' => getenv('DISCORD_CLIENT_SECRET') ?: '',
        'public_key'    => getenv('DISCORD_PUBLIC_KEY') ?: '',
        'bot_token'     => getenv('DISCORD_BOT_TOKEN') ?: '',
        'redirect_uri'  => getenv('DISCORD_REDIRECT_URI') ?: '',
        'app_base_url'  => getenv('APP_BASE_URL') ?: '',
        'cron_secret'   => getenv('DISCORD_CRON_SECRET') ?: '',
    ];

    $localFile = __DIR__ . '/discord.config.php';
    if (is_file($localFile)) {
        $loaded = require $localFile;
        if (is_array($loaded)) {
            $defaults = array_merge($defaults, $loaded);
        }
    }

    $cfg = $defaults;
    return $cfg;
}

function isDiscordOAuthConfigured(): bool {
    $cfg = getDiscordGlobalConfig();
    return trim((string) $cfg['client_id']) !== '' && trim((string) $cfg['client_secret']) !== '';
}

function isDiscordBotConfigured(): bool {
    $cfg = getDiscordGlobalConfig();
    return trim((string) $cfg['bot_token']) !== '' && trim((string) $cfg['client_id']) !== '';
}

function detectAppBaseUrl(?array $club = null): string {
    if ($club) {
        $clubCfg = parseClubDiscordConfig($club);
        if (!empty($clubCfg['siteBaseUrl'])) {
            return rtrim((string) $clubCfg['siteBaseUrl'], '/');
        }
    }
    $global = getDiscordGlobalConfig();
    if (!empty($global['app_base_url'])) {
        return rtrim((string) $global['app_base_url'], '/');
    }
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return '';
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $basePath = preg_replace('#/(api/)?[^/]+$#', '', $script);
    return rtrim($scheme . '://' . $host . $basePath, '/');
}

function buildAppDeepLink(string $hashRoute, ?array $club = null): string {
    $base = detectAppBaseUrl($club);
    if ($base === '') {
        return '';
    }
    $cleanHash = ltrim($hashRoute, '#/');
    return $base . '/index.php#/' . $cleanHash;
}

function getDiscordOAuthRedirectUri(): string {
    $global = getDiscordGlobalConfig();
    if (!empty($global['redirect_uri'])) {
        return trim((string) $global['redirect_uri']);
    }
    $base = detectAppBaseUrl();
    return $base !== '' ? $base . '/api/discord-oauth.php' : '';
}

function getDiscordLinkedRoleUrl(?array $club = null): string {
    $base = detectAppBaseUrl($club);
    return $base !== '' ? $base . '/api/discord-linked-role.php' : '';
}

function getDiscordActivityUrl(?array $club = null): string {
    $base = detectAppBaseUrl($club);
    return $base !== '' ? $base . '/discord-activity.html' : '';
}

function getDiscordBotInviteUrl(?string $guildId = null): string {
    $global = getDiscordGlobalConfig();
    $cid = trim((string) $global['client_id']);
    if ($cid === '') {
        return '';
    }
    // Permissions: Manage Roles (268435456) + Manage Events (8589934592) + Create Public Threads (34359738368) + Send Messages in Threads (274877906944) + Moderate Members (1099511627776) + Ban Members (4) + Send Messages (2048) + Embed Links (16384)
    $perms = '1417607661572';
    $url = 'https://discord.com/oauth2/authorize?client_id=' . urlencode($cid)
        . '&permissions=' . $perms
        . '&scope=' . urlencode('bot applications.commands');
    if ($guildId && preg_match('/^\d{15,22}$/', $guildId)) {
        $url .= '&guild_id=' . urlencode($guildId);
    }
    return $url;
}

function parseClubDiscordConfig(array $club): array {
    $defaults = [
        'siteBaseUrl' => '',
        'channels' => [
            'votingWebhook'      => '',
            'discussionsWebhook' => '',
            'modLogWebhook'      => '',
        ],
        'rolePings' => [
            'voteRoleId'         => '',
            'meetingRoleId'      => '',
            'bookRoleId'         => '',
            'announcementRoleId' => '',
        ],
        'autoReminders' => [
            'enabled'          => false,
            'beforeEventHours' => 24,
            'beforeVoteHours'  => 2,
            'beforeGoalHours'  => 24,
        ],
        'oauthServerGate' => false,
        'quickChannels' => [],
        'bot' => [
            'syncEvents'         => false,
            'autoThreads'        => false,
            'syncModActions'     => false,
            'syncRoles'          => false,
            'forumChannelId'     => '',
            'modRoleId'          => '',
            'adminRoleId'        => '',
            'dashboardChannelId' => '',
            'dashboardMessageId' => '',
            'readingRoleId'      => '',
            'sprintChannelId'    => '',
        ],
    ];

    if (empty($club['discordConfig'])) {
        return $defaults;
    }
    $decoded = json_decode((string) $club['discordConfig'], true);
    if (!is_array($decoded)) {
        return $defaults;
    }

    $out = $defaults;
    $out['siteBaseUrl'] = trim((string) ($decoded['siteBaseUrl'] ?? ''));
    $out['oauthServerGate'] = !empty($decoded['oauthServerGate']);

    if (!empty($decoded['quickChannels']) && is_array($decoded['quickChannels'])) {
        $cleanQuick = [];
        foreach ($decoded['quickChannels'] as $qc) {
            if (!is_array($qc)) continue;
            $cid = preg_replace('/[^0-9]/', '', (string) ($qc['id'] ?? ''));
            $cname = trim((string) ($qc['name'] ?? ''));
            $ctype = (string) ($qc['type'] ?? 'text');
            if (!in_array($ctype, ['text', 'voice', 'stage', 'forum'], true)) $ctype = 'text';
            if (preg_match('/^\d{15,22}$/', $cid)) {
                $cleanQuick[] = [
                    'id'   => $cid,
                    'name' => substr($cname !== '' ? $cname : ('channel-' . substr($cid, -4)), 0, 60),
                    'type' => $ctype,
                ];
            }
            if (count($cleanQuick) >= 8) break;
        }
        $out['quickChannels'] = $cleanQuick;
    }

    foreach (['votingWebhook', 'discussionsWebhook', 'modLogWebhook'] as $k) {
        $out['channels'][$k] = trim((string) ($decoded['channels'][$k] ?? ''));
    }
    foreach (['voteRoleId', 'meetingRoleId', 'bookRoleId', 'announcementRoleId'] as $k) {
        $out['rolePings'][$k] = preg_replace('/[^0-9]/', '', (string) ($decoded['rolePings'][$k] ?? ''));
    }
    $out['autoReminders']['enabled'] = !empty($decoded['autoReminders']['enabled']);
    $out['autoReminders']['beforeEventHours'] = max(1, min(168, (int) ($decoded['autoReminders']['beforeEventHours'] ?? 24)));
    $out['autoReminders']['beforeVoteHours'] = max(1, min(72, (int) ($decoded['autoReminders']['beforeVoteHours'] ?? 2)));
    $out['autoReminders']['beforeGoalHours'] = max(1, min(168, (int) ($decoded['autoReminders']['beforeGoalHours'] ?? 24)));

    $out['bot']['syncEvents'] = !empty($decoded['bot']['syncEvents']);
    $out['bot']['autoThreads'] = !empty($decoded['bot']['autoThreads']);
    $out['bot']['syncModActions'] = !empty($decoded['bot']['syncModActions']);
    $out['bot']['syncRoles'] = !empty($decoded['bot']['syncRoles']);
    $out['bot']['forumChannelId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['forumChannelId'] ?? ''));
    $out['bot']['modRoleId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['modRoleId'] ?? ''));
    $out['bot']['adminRoleId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['adminRoleId'] ?? ''));
    $out['bot']['dashboardChannelId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['dashboardChannelId'] ?? ''));
    $out['bot']['dashboardMessageId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['dashboardMessageId'] ?? ''));
    $out['bot']['readingRoleId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['readingRoleId'] ?? ''));
    $out['bot']['sprintChannelId'] = preg_replace('/[^0-9]/', '', (string) ($decoded['bot']['sprintChannelId'] ?? ''));

    return $out;
}

function formatDiscordRolePing(?string $roleId): string {
    $id = preg_replace('/[^0-9]/', '', (string) ($roleId ?? ''));
    return preg_match('/^\d{15,22}$/', $id) ? "<@&{$id}>" : '';
}

function formatDiscordSpoiler(string $text, bool $isSpoiler): string {
    if (!$isSpoiler) {
        return $text;
    }
    $safe = str_replace('||', '| |', trim($text));
    return '||' . $safe . '||';
}

function resolveClubWebhookUrl(array $club, string $channelType = 'general'): string {
    $cfg = parseClubDiscordConfig($club);
    $primary = trim((string) ($club['discordWebhookUrl'] ?? ''));

    return match ($channelType) {
        'voting'      => $cfg['channels']['votingWebhook'] !== '' ? $cfg['channels']['votingWebhook'] : $primary,
        'discussions' => $cfg['channels']['discussionsWebhook'] !== '' ? $cfg['channels']['discussionsWebhook'] : $primary,
        'modlog'      => $cfg['channels']['modLogWebhook'], // Never fall back to public channel for private mod logs
        default       => $primary,
    };
}

function discordBotApiRequest(string $method, string $endpoint, ?array $payload = null, array $extraHeaders = []): array {
    $global = getDiscordGlobalConfig();
    $token = trim((string) $global['bot_token']);
    if ($token === '' || !function_exists('curl_init')) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => 'Discord Bot Token is not configured.'];
    }

    $url = 'https://discord.com/api/v10/' . ltrim($endpoint, '/');
    $headers = array_merge([
        'Authorization: Bot ' . $token,
        'User-Agent: DiscordBot (https://spinelessbound.com, 1.0)',
        'Content-Type: application/json',
    ], $extraHeaders);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }

    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'status' => 0, 'data' => null, 'error' => $err ?: 'cURL request failed'];
    }
    $decoded = json_decode($raw, true);
    return [
        'ok'     => ($code >= 200 && $code < 300),
        'status' => $code,
        'data'   => is_array($decoded) ? $decoded : null,
        'error'  => ($code >= 200 && $code < 300) ? '' : (is_array($decoded) && isset($decoded['message']) ? (string) $decoded['message'] : "Discord API HTTP $code"),
    ];
}

function discordCreateScheduledEvent(array $club, array $event): ?string {
    $cfg = parseClubDiscordConfig($club);
    $guildId = trim((string) ($club['discordServerId'] ?? ''));
    if (empty($cfg['bot']['syncEvents']) || $guildId === '' || !isDiscordBotConfigured()) {
        return null;
    }

    $startTs = strtotime((string) $event['startsAt']);
    if ($startTs === false || $startTs <= time()) {
        return null;
    }
    $endTs = !empty($event['endsAt']) ? strtotime((string) $event['endsAt']) : ($startTs + 3600);
    if ($endTs === false || $endTs <= $startTs) {
        $endTs = $startTs + 3600;
    }

    $loc = trim((string) ($event['location'] ?? ''));
    if ($loc === '' && !empty($event['meetingUrl'])) {
        $loc = (string) $event['meetingUrl'];
    }
    if ($loc === '') {
        $loc = $club['clubName'] . ' Book Club';
    }

    $desc = trim((string) ($event['description'] ?? ''));
    $calLink = buildAppDeepLink('calendar', $club);
    if ($calLink !== '') {
        $desc = trim($desc . "\n\nRSVP on Spineless Bound: " . $calLink);
    }

    $discordChannelId = preg_replace('/[^0-9]/', '', (string) ($event['discordChannelId'] ?? ''));
    $discordChannelType = strtolower(trim((string) ($event['discordChannelType'] ?? '')));

    $payload = [
        'name'                 => substr((string) $event['title'], 0, 100),
        'privacy_level'        => 2, // GUILD_ONLY
        'scheduled_start_time' => gmdate('c', $startTs),
        'scheduled_end_time'   => gmdate('c', $endTs),
        'description'          => substr($desc, 0, 1000),
    ];

    if (preg_match('/^\d{15,22}$/', $discordChannelId)) {
        // Native Discord Stage (1) or Voice (2) Scheduled Event
        $payload['entity_type'] = ($discordChannelType === 'stage') ? 1 : 2;
        $payload['channel_id'] = $discordChannelId;
    } else {
        $payload['entity_type'] = 3; // EXTERNAL
        $payload['entity_metadata'] = ['location' => substr($loc, 0, 100)];
    }

    $res = discordBotApiRequest('POST', "guilds/{$guildId}/scheduled-events", $payload);

    return ($res['ok'] && !empty($res['data']['id'])) ? (string) $res['data']['id'] : null;
}

function discordDeleteScheduledEvent(array $club, string $discordEventId): void {
    $guildId = trim((string) ($club['discordServerId'] ?? ''));
    if ($discordEventId === '' || $guildId === '' || !isDiscordBotConfigured()) {
        return;
    }
    discordBotApiRequest('DELETE', "guilds/{$guildId}/scheduled-events/{$discordEventId}");
}

function discordCreateAutoThread(array $club, string $title, string $content, string $deepLink = ''): ?string {
    $cfg = parseClubDiscordConfig($club);
    $channelId = $cfg['bot']['forumChannelId'];
    if (empty($cfg['bot']['autoThreads']) || $channelId === '' || !isDiscordBotConfigured()) {
        return null;
    }

    $msg = trim($content);
    if (strlen($msg) > 1600) {
        $msg = substr($msg, 0, 1597) . '...';
    }
    if ($deepLink !== '') {
        $msg .= "\n\nRead & reply on Spineless Bound: " . $deepLink;
    }

    // Try Forum Channel thread payload first (with `message`), fallback to standard text channel thread
    $res = discordBotApiRequest('POST', "channels/{$channelId}/threads", [
        'name'                  => substr($title, 0, 100),
        'auto_archive_duration' => 10080, // 7 days
        'message'               => ['content' => $msg],
    ]);

    if ($res['ok'] && !empty($res['data']['id'])) {
        return (string) $res['data']['id'];
    }

    // Fallback for regular text channel (type 11 = PUBLIC_THREAD)
    $res2 = discordBotApiRequest('POST', "channels/{$channelId}/threads", [
        'name'                  => substr($title, 0, 100),
        'type'                  => 11,
        'auto_archive_duration' => 10080,
    ]);
    if ($res2['ok'] && !empty($res2['data']['id'])) {
        $threadId = (string) $res2['data']['id'];
        discordBotApiRequest('POST', "channels/{$threadId}/messages", ['content' => $msg]);
        return $threadId;
    }

    return null;
}

function discordSyncClubMemberRole(array $club, string $discordUserId, string $newRole): void {
    $cfg = parseClubDiscordConfig($club);
    $guildId = trim((string) ($club['discordServerId'] ?? ''));
    if (empty($cfg['bot']['syncRoles']) || $guildId === '' || $discordUserId === '' || !isDiscordBotConfigured()) {
        return;
    }

    $modRoleId = $cfg['bot']['modRoleId'];
    $adminRoleId = $cfg['bot']['adminRoleId'];

    if ($modRoleId !== '') {
        $method = $newRole === 'moderator' ? 'PUT' : 'DELETE';
        discordBotApiRequest($method, "guilds/{$guildId}/members/{$discordUserId}/roles/{$modRoleId}");
    }
    if ($adminRoleId !== '') {
        $method = $newRole === 'admin' ? 'PUT' : 'DELETE';
        discordBotApiRequest($method, "guilds/{$guildId}/members/{$discordUserId}/roles/{$adminRoleId}");
    }
}

function discordSyncMemberTimeout(array $club, string $discordUserId, ?int $durationSeconds, string $reason = ''): void {
    $cfg = parseClubDiscordConfig($club);
    $guildId = trim((string) ($club['discordServerId'] ?? ''));
    if (empty($cfg['bot']['syncModActions']) || $guildId === '' || $discordUserId === '' || !isDiscordBotConfigured()) {
        return;
    }
    // Discord native timeout max is 28 days
    $iso = null;
    if ($durationSeconds !== null && $durationSeconds > 0) {
        $clamped = min($durationSeconds, 28 * 86400 - 60);
        $iso = gmdate('c', time() + $clamped);
    }
    $headers = $reason !== '' ? ['X-Audit-Log-Reason: ' . rawurlencode(substr($reason, 0, 200))] : [];
    discordBotApiRequest('PATCH', "guilds/{$guildId}/members/{$discordUserId}", [
        'communication_disabled_until' => $iso,
    ], $headers);
}

function discordSyncMemberBan(array $club, string $discordUserId, bool $ban, string $reason = ''): void {
    $cfg = parseClubDiscordConfig($club);
    $guildId = trim((string) ($club['discordServerId'] ?? ''));
    if (empty($cfg['bot']['syncModActions']) || $guildId === '' || $discordUserId === '' || !isDiscordBotConfigured()) {
        return;
    }
    $headers = $reason !== '' ? ['X-Audit-Log-Reason: ' . rawurlencode(substr($reason, 0, 200))] : [];
    if ($ban) {
        discordBotApiRequest('PUT', "guilds/{$guildId}/bans/{$discordUserId}", ['delete_message_seconds' => 0], $headers);
    } else {
        discordBotApiRequest('DELETE', "guilds/{$guildId}/bans/{$discordUserId}", null, $headers);
    }
}

function discordCheckUserInGuild(string $guildId, string $discordUserId): bool {
    if ($guildId === '' || $discordUserId === '') {
        return false;
    }
    // 1. Check OAuth2 session guild list if available
    if (!empty($_SESSION['discord_guild_ids']) && is_array($_SESSION['discord_guild_ids'])) {
        if (in_array($guildId, $_SESSION['discord_guild_ids'], true)) {
            return true;
        }
    }
    // 2. Fallback to Bot API guild member lookup if Bot Token is configured
    if (isDiscordBotConfigured()) {
        $res = discordBotApiRequest('GET', "guilds/{$guildId}/members/{$discordUserId}");
        return $res['ok'];
    }
    return false;
}

function getSbBookwormCommandDefinitions(): array {
    return [
        [
            'name'        => 'currentbook',
            'description' => 'Show the book your club is currently reading and its reading goal',
            'type'        => 1,
        ],
        [
            'name'        => 'vote',
            'description' => 'View the active book vote and cast your vote directly in Discord',
            'type'        => 1,
        ],
        [
            'name'        => 'suggest',
            'description' => 'Suggest a book, fanfic, or webtoon (with optional AO3/Webtoon link) for voting',
            'type'        => 1,
            'options'     => [
                ['name' => 'title', 'description' => 'Title of the book or online work', 'type' => 3, 'required' => true],
                ['name' => 'author', 'description' => 'Author or creator name', 'type' => 3, 'required' => true],
                ['name' => 'link', 'description' => 'Optional AO3, Webtoon, Wattpad, or info link', 'type' => 3, 'required' => false],
                ['name' => 'summary', 'description' => 'Optional short summary', 'type' => 3, 'required' => false],
            ],
        ],
        [
            'name'        => 'nextmeeting',
            'description' => 'See the next scheduled club meeting and RSVP with buttons',
            'type'        => 1,
        ],
        [
            'name'        => 'rsvp',
            'description' => 'List upcoming club meetings and click to RSVP',
            'type'        => 1,
        ],
        [
            'name'        => 'club',
            'description' => 'Show Spineless Bound book club overview and links',
            'type'        => 1,
        ],
        [
            'name'        => 'sprint',
            'description' => 'Start a timed group reading sprint with live Join button',
            'type'        => 1,
            'options'     => [
                ['name' => 'minutes', 'description' => 'Sprint duration in minutes (5–120, default 25)', 'type' => 4, 'required' => false],
                ['name' => 'title', 'description' => 'Optional sprint title (e.g. Chapter 4 Catch-Up)', 'type' => 3, 'required' => false],
            ],
        ],
        [
            'name'        => 'progress',
            'description' => 'Update your reading progress, mark finished, or share a star rating & review',
            'type'        => 1,
            'options'     => [
                ['name' => 'chapter', 'description' => 'Current chapter (e.g. Ch. 12)', 'type' => 3, 'required' => false],
                ['name' => 'page', 'description' => 'Current page number', 'type' => 4, 'required' => false],
                ['name' => 'finished', 'description' => 'Mark yourself as finished with the current book', 'type' => 5, 'required' => false],
                ['name' => 'rating', 'description' => 'Star rating (1–5)', 'type' => 4, 'required' => false],
                ['name' => 'review', 'description' => 'Optional short review to share with the club', 'type' => 3, 'required' => false],
                ['name' => 'spoiler', 'description' => 'Wrap review text in ||spoiler|| tags', 'type' => 5, 'required' => false],
            ],
        ],
        [
            'name'        => 'voice',
            'description' => 'See active Discord Voice/Stage lounges and jump right in',
            'type'        => 1,
        ],
    ];
}

function registerSbBookwormSlashCommands(?string $guildId = null): array {
    $global = getDiscordGlobalConfig();
    $appId = trim((string) $global['client_id']);
    if ($appId === '' || !isDiscordBotConfigured()) {
        return ['ok' => false, 'error' => 'Configure client_id and bot_token in includes/discord.config.php first.'];
    }
    $endpoint = ($guildId && preg_match('/^\d{15,22}$/', $guildId))
        ? "applications/{$appId}/guilds/{$guildId}/commands"
        : "applications/{$appId}/commands";

    return discordBotApiRequest('PUT', $endpoint, getSbBookwormCommandDefinitions());
}

function getSbBookwormLinkedRoleMetadataDefinitions(): array {
    // Discord Application Role Connection Metadata types:
    // 2 = INTEGER_GREATER_THAN_OR_EQUAL, 7 = BOOLEAN_EQUAL (max 5 records)
    return [
        [
            'key'         => 'verified_reader',
            'name'        => 'Verified Reader',
            'description' => 'Has a verified Spineless Bound account',
            'type'        => 7,
        ],
        [
            'key'         => 'clubs_joined',
            'name'        => 'Clubs Joined',
            'description' => 'Minimum Spineless Bound book clubs joined',
            'type'        => 2,
        ],
        [
            'key'         => 'books_finished',
            'name'        => 'Books Finished',
            'description' => 'Minimum finished books across joined clubs',
            'type'        => 2,
        ],
        [
            'key'         => 'club_staff',
            'name'        => 'Club Staff',
            'description' => 'Moderator or Admin in a Spineless Bound club',
            'type'        => 7,
        ],
    ];
}

function registerSbBookwormLinkedRoleMetadata(): array {
    $global = getDiscordGlobalConfig();
    $appId = trim((string) $global['client_id']);
    if ($appId === '' || !isDiscordBotConfigured()) {
        return ['ok' => false, 'error' => 'Configure client_id and bot_token in includes/discord.config.php first.'];
    }
    return discordBotApiRequest(
        'PUT',
        "applications/{$appId}/role-connections/metadata",
        getSbBookwormLinkedRoleMetadataDefinitions()
    );
}

function saveUserDiscordOAuthTokens(PDO $conn, int $userId, array $tokenData): void {
    $access = trim((string) ($tokenData['access_token'] ?? ''));
    if ($access === '') {
        return;
    }
    $refresh = trim((string) ($tokenData['refresh_token'] ?? ''));
    $expiresIn = max(60, (int) ($tokenData['expires_in'] ?? 604800));
    $expiresAt = date('Y-m-d H:i:s', time() + $expiresIn - 60);

    if ($refresh !== '') {
        $conn->prepare("
            UPDATE users
            SET discordAccessToken = ?, discordRefreshToken = ?, discordTokenExpiresAt = ?
            WHERE idUsers = ?
        ")->execute([$access, $refresh, $expiresAt, $userId]);
    } else {
        $conn->prepare("
            UPDATE users
            SET discordAccessToken = ?, discordTokenExpiresAt = ?
            WHERE idUsers = ?
        ")->execute([$access, $expiresAt, $userId]);
    }
}

function refreshUserDiscordAccessToken(PDO $conn, int $userId, string $refreshToken): ?string {
    $cfg = getDiscordGlobalConfig();
    if ($refreshToken === '' || !isDiscordOAuthConfigured() || !function_exists('curl_init')) {
        return null;
    }

    $ch = curl_init('https://discord.com/api/v10/oauth2/token');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'client_id'     => $cfg['client_id'],
        'client_secret' => $cfg['client_secret'],
        'grant_type'    => 'refresh_token',
        'refresh_token' => $refreshToken,
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = is_string($raw) ? json_decode($raw, true) : null;
    if ($code < 200 || $code >= 300 || empty($data['access_token'])) {
        return null;
    }

    saveUserDiscordOAuthTokens($conn, $userId, $data);
    return (string) $data['access_token'];
}

function computeUserLinkedRoleMetadata(PDO $conn, int $userId): array {
    $uStmt = $conn->prepare("SELECT uidUsers, active, admin FROM users WHERE idUsers = ? LIMIT 1");
    $uStmt->execute([$userId]);
    $u = $uStmt->fetch(PDO::FETCH_ASSOC);
    if (!$u) {
        return [
            'platform_username' => 'Reader',
            'metadata' => [
                'verified_reader' => '0',
                'clubs_joined'    => '0',
                'books_finished'  => '0',
                'club_staff'      => '0',
            ],
        ];
    }

    $clubStmt = $conn->prepare("
        SELECT
            COUNT(*) AS clubsJoined,
            SUM(CASE WHEN role IN ('admin', 'moderator') THEN 1 ELSE 0 END) AS staffClubs
        FROM clubMembers
        WHERE userId = ?
    ");
    $clubStmt->execute([$userId]);
    $cStats = $clubStmt->fetch(PDO::FETCH_ASSOC) ?: ['clubsJoined' => 0, 'staffClubs' => 0];

    $bookStmt = $conn->prepare("
        SELECT COUNT(*)
        FROM books b
        INNER JOIN clubMembers cm ON cm.clubId = b.clubId
        WHERE cm.userId = ? AND b.readingStatus = 0
    ");
    $bookStmt->execute([$userId]);
    $booksFinished = (int) $bookStmt->fetchColumn();

    $isStaff = ((int) ($cStats['staffClubs'] ?? 0) > 0) || ((int) ($u['admin'] ?? 0) === 1);

    return [
        'platform_username' => substr('@' . (string) $u['uidUsers'], 0, 100),
        'metadata' => [
            'verified_reader' => ((int) ($u['active'] ?? 0) === 1) ? '1' : '0',
            'clubs_joined'    => (string) max(0, (int) ($cStats['clubsJoined'] ?? 0)),
            'books_finished'  => (string) max(0, $booksFinished),
            'club_staff'      => $isStaff ? '1' : '0',
        ],
    ];
}

function pushDiscordLinkedRoleMetadata(PDO $conn, int $userId, ?string $freshAccessToken = null): array {
    $cfg = getDiscordGlobalConfig();
    $appId = trim((string) $cfg['client_id']);
    if ($appId === '' || !function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Discord OAuth2 client_id is not configured.'];
    }

    $token = trim((string) ($freshAccessToken ?? ''));
    $refreshToken = '';
    if ($token === '') {
        $tStmt = $conn->prepare("SELECT discordAccessToken, discordRefreshToken, discordTokenExpiresAt FROM users WHERE idUsers = ? LIMIT 1");
        $tStmt->execute([$userId]);
        $tRow = $tStmt->fetch(PDO::FETCH_ASSOC);
        $token = trim((string) ($tRow['discordAccessToken'] ?? ''));
        $refreshToken = trim((string) ($tRow['discordRefreshToken'] ?? ''));
        $exp = !empty($tRow['discordTokenExpiresAt']) ? strtotime((string) $tRow['discordTokenExpiresAt']) : 0;
        if (($token === '' || ($exp > 0 && $exp <= time())) && $refreshToken !== '') {
            $refreshed = refreshUserDiscordAccessToken($conn, $userId, $refreshToken);
            if ($refreshed !== null) {
                $token = $refreshed;
            }
        }
    }

    if ($token === '') {
        return ['ok' => false, 'needsReauth' => true, 'error' => 'Reconnect Discord to grant Linked Roles permission.'];
    }

    $computed = computeUserLinkedRoleMetadata($conn, $userId);
    $payload = [
        'platform_name'     => 'Spineless Bound',
        'platform_username' => $computed['platform_username'],
        'metadata'          => $computed['metadata'],
    ];

    $send = function (string $bearer) use ($appId, $payload): array {
        $ch = curl_init("https://discord.com/api/v10/users/@me/applications/{$appId}/role-connections");
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $bearer,
            'Content-Type: application/json',
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return [
            'ok'     => ($code >= 200 && $code < 300),
            'status' => $code,
            'data'   => is_array($decoded) ? $decoded : null,
            'error'  => ($code >= 200 && $code < 300) ? '' : (is_array($decoded) && isset($decoded['message']) ? (string) $decoded['message'] : ($err ?: "Discord HTTP $code")),
        ];
    };

    $res = $send($token);
    if (!$res['ok'] && in_array($res['status'], [401, 403], true) && $refreshToken !== '') {
        $refreshed = refreshUserDiscordAccessToken($conn, $userId, $refreshToken);
        if ($refreshed !== null) {
            $res = $send($refreshed);
        }
    }

    if (!$res['ok'] && in_array($res['status'], [401, 403], true)) {
        $res['needsReauth'] = true;
    }
    $res['metadata'] = $computed['metadata'];
    return $res;
}

function verifyDiscordInteractionSignature(string $publicKeyHex, string $signatureHex, string $timestamp, string $rawBody): bool {
    if ($publicKeyHex === '' || $signatureHex === '' || $timestamp === '' || !function_exists('sodium_crypto_sign_verify_detached')) {
        return false;
    }
    $pubKey = @hex2bin($publicKeyHex);
    $sig = @hex2bin($signatureHex);
    if ($pubKey === false || $sig === false || strlen($pubKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
        return false;
    }
    try {
        return sodium_crypto_sign_verify_detached($sig, $timestamp . $rawBody, $pubKey);
    } catch (Throwable $e) {
        return false;
    }
}

function sendStandaloneClubWebhook(array $club, string $channelType, array $embed, string $content = ''): array {
    $url = resolveClubWebhookUrl($club, $channelType);
    if ($url === '' || !function_exists('curl_init')) {
        return ['sent' => false];
    }
    if (!isset($embed['color'])) $embed['color'] = 0x1eadf0;
    if (!isset($embed['timestamp'])) $embed['timestamp'] = gmdate('c');
    if (!isset($embed['footer'])) $embed['footer'] = ['text' => ($club['clubName'] ?? 'Book Club') . ' • ' . SB_DISCORD_BOT_NAME];
    if (isset($embed['url']) && !preg_match('#^https?://#i', (string) $embed['url'])) unset($embed['url']);

    $body = ['username' => SB_DISCORD_BOT_NAME, 'embeds' => [$embed]];
    $baseUrl = detectAppBaseUrl($club);
    if ($baseUrl !== '' && !str_contains($baseUrl, 'localhost') && !str_contains($baseUrl, '127.0.0.1')) {
        $body['avatar_url'] = $baseUrl . '/icons/sb-256.png';
    }
    if ($content !== '') $body['content'] = $content;

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['sent' => ($resp !== false && $code >= 200 && $code < 300), 'httpCode' => $code];
}

function runClubDiscordReminders(PDO $conn, array $club): array {
    $cfg = parseClubDiscordConfig($club);
    if (empty($cfg['autoReminders']['enabled'])) {
        return ['events' => 0, 'votes' => 0, 'goals' => 0];
    }
    $clubId = (int) $club['clubId'];
    $sent = ['events' => 0, 'votes' => 0, 'goals' => 0];

    // 1. Upcoming meeting/event reminders
    $evtHours = (int) $cfg['autoReminders']['beforeEventHours'];
    $evtStmt = $conn->prepare("
        SELECT * FROM clubEvents
        WHERE clubId = ? AND reminderSent = 0 AND startsAt > NOW() AND startsAt <= DATE_ADD(NOW(), INTERVAL ? HOUR)
    ");
    $evtStmt->execute([$clubId, $evtHours]);
    $meetingPing = formatDiscordRolePing($cfg['rolePings']['meetingRoleId']);
    foreach ($evtStmt->fetchAll(PDO::FETCH_ASSOC) as $ev) {
        $fields = [
            ['name' => 'Starts', 'value' => date('M j, Y \a\t g:i A', strtotime((string) $ev['startsAt'])), 'inline' => true],
        ];
        if (!empty($ev['location'])) $fields[] = ['name' => 'Location', 'value' => (string) $ev['location'], 'inline' => true];
        if (!empty($ev['meetingUrl'])) $fields[] = ['name' => 'Join Link', 'value' => (string) $ev['meetingUrl'], 'inline' => false];

        $res = sendStandaloneClubWebhook($club, 'general', [
            'title'       => '⏰ Upcoming Meeting Reminder: ' . $ev['title'],
            'description' => !empty($ev['description']) ? (string) $ev['description'] : 'Starting soon — make sure to RSVP!',
            'color'       => 0x1eadf0,
            'url'         => buildAppDeepLink('calendar', $club),
            'fields'      => $fields,
        ], $meetingPing);
        if (!empty($res['sent'])) {
            $conn->prepare("UPDATE clubEvents SET reminderSent = 1 WHERE eventId = ?")->execute([(int) $ev['eventId']]);
            $sent['events']++;
        }
    }

    // 2. Book vote closing soon reminders
    $voteHours = (int) $cfg['autoReminders']['beforeVoteHours'];
    $pollStmt = $conn->prepare("
        SELECT p.*, TIMESTAMPDIFF(MINUTE, NOW(), p.endsAt) AS minsLeft
        FROM bookPolls p
        WHERE p.clubId = ? AND p.status = 'open' AND p.reminderSent = 0 AND p.endsAt > NOW() AND p.endsAt <= DATE_ADD(NOW(), INTERVAL ? HOUR)
    ");
    $pollStmt->execute([$clubId, $voteHours]);
    $votePing = formatDiscordRolePing($cfg['rolePings']['voteRoleId']);
    foreach ($pollStmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $mins = max(1, (int) $p['minsLeft']);
        $timeStr = $mins >= 60 ? round($mins / 60, 1) . ' hour(s)' : "{$mins} minute(s)";
        $res = sendStandaloneClubWebhook($club, 'voting', [
            'title'       => '🗳️ Last Call to Vote: ' . $p['title'],
            'description' => "Voting closes in about **{$timeStr}**! Cast or update your vote on Spineless Bound (or run `/vote` with **SB Bookworm**).",
            'color'       => 0x0afb60,
            'url'         => buildAppDeepLink('library', $club),
        ], $votePing);
        if (!empty($res['sent'])) {
            $conn->prepare("UPDATE bookPolls SET reminderSent = 1 WHERE pollId = ?")->execute([(int) $p['pollId']]);
            $sent['votes']++;
        }
    }

    // 3. Reading goal due soon reminders
    $goalHours = (int) $cfg['autoReminders']['beforeGoalHours'];
    $goalStmt = $conn->prepare("
        SELECT * FROM books
        WHERE clubId = ? AND readingStatus = 1 AND goalDueDate IS NOT NULL AND goalReminderSent = 0
          AND CONCAT(goalDueDate, ' 23:59:59') > NOW()
          AND CONCAT(goalDueDate, ' 23:59:59') <= DATE_ADD(NOW(), INTERVAL ? HOUR)
    ");
    $goalStmt->execute([$clubId, $goalHours]);
    $bookPing = formatDiscordRolePing($cfg['rolePings']['bookRoleId']);
    foreach ($goalStmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $goalText = ((int) $b['pageNumber'] > 0)
            ? "Read to page {$b['pageNumber']}"
            : ($b['chapter'] !== '' ? "Read to chapter {$b['chapter']}" : ($b['customGoal'] ?: 'Reading Goal'));
        $res = sendStandaloneClubWebhook($club, 'general', [
            'title'       => '🎯 Reading Goal Due Soon!',
            'description' => "**{$b['bookTitle']}** — **{$goalText}** is due on **{$b['goalDueDate']}**.",
            'color'       => 0x0afb60,
            'url'         => buildAppDeepLink('library', $club),
        ], $bookPing);
        if (!empty($res['sent'])) {
            $conn->prepare("UPDATE books SET goalReminderSent = 1 WHERE bookId = ?")->execute([(int) $b['bookId']]);
            $sent['goals']++;
        }
    }

    // 4. Finished reading sprints notifications
    $sprintStmt = $conn->prepare("
        SELECT * FROM readingSprints
        WHERE clubId = ? AND status = 'active' AND endsAt <= NOW()
    ");
    $sprintStmt->execute([$clubId]);
    $sent['sprints'] = 0;
    foreach ($sprintStmt->fetchAll(PDO::FETCH_ASSOC) as $sp) {
        $spId = (int) $sp['sprintId'];
        $conn->prepare("UPDATE readingSprints SET status = 'ended', reminderSent = 1 WHERE sprintId = ?")->execute([$spId]);
        $pCount = (int) $conn->query("SELECT COUNT(*) FROM readingSprintParticipants WHERE sprintId = $spId")->fetchColumn();
        $totalPages = (int) $conn->query("SELECT COALESCE(SUM(pagesRead), 0) FROM readingSprintParticipants WHERE sprintId = $spId")->fetchColumn();

        $res = sendStandaloneClubWebhook($club, 'general', [
            'title'       => "⏱️ Time's Up! Reading Sprint Finished",
            'description' => "**{$sp['title']}** ({$sp['durationMinutes']} min) just wrapped up!\n"
                . ($pCount > 0 ? "**{$pCount}** reader(s) participated" . ($totalPages > 0 ? " & logged **{$totalPages} pages** so far." : '.') : '')
                . "\nDrop your pages read on Spineless Bound or run `/progress`!",
            'color'       => 0x0afb60,
            'url'         => buildAppDeepLink('stream', $club),
        ], $bookPing);
        if (!empty($res['sent'])) {
            $sent['sprints']++;
        }
    }

    return $sent;
}

// ==================== VOICE LOUNGES, PINNED DASHBOARD, READING ROLE, SPRINTS & REVIEWS ====================

function discordFetchGuildChannels(string $guildId): array {
    $gid = preg_replace('/[^0-9]/', '', $guildId);
    if (!preg_match('/^\d{15,22}$/', $gid) || !isDiscordBotConfigured()) {
        return ['ok' => false, 'channels' => [], 'error' => 'Discord Bot Token and Server ID required.'];
    }
    $res = discordBotApiRequest('GET', "guilds/{$gid}/channels");
    if (!$res['ok'] || !is_array($res['data'])) {
        return ['ok' => false, 'channels' => [], 'error' => $res['error'] ?: 'Could not load Discord channels.'];
    }
    $typeMap = [0 => 'text', 2 => 'voice', 5 => 'text', 13 => 'stage', 15 => 'forum'];
    $out = [];
    foreach ($res['data'] as $ch) {
        if (!is_array($ch) || !isset($ch['id'], $ch['type'])) continue;
        $t = (int) $ch['type'];
        if (!isset($typeMap[$t])) continue;
        $out[] = [
            'id'       => (string) $ch['id'],
            'name'     => (string) ($ch['name'] ?? ''),
            'type'     => $typeMap[$t],
            'position' => (int) ($ch['position'] ?? 0),
        ];
    }
    usort($out, fn($a, $b) => $a['position'] <=> $b['position']);
    return ['ok' => true, 'channels' => $out, 'error' => ''];
}

function discordFetchVoicePresence(string $guildId): array {
    $gid = preg_replace('/[^0-9]/', '', $guildId);
    if (!preg_match('/^\d{15,22}$/', $gid)) {
        return ['voiceChannels' => [], 'onlineCount' => 0, 'widgetEnabled' => false, 'instantInvite' => ''];
    }

    $voiceMap = [];
    $onlineCount = 0;
    $widgetEnabled = false;
    $instantInvite = '';

    // 1. Query Discord public Server Widget JSON (gives live who-is-in-voice presence!)
    $widgetUrl = "https://discord.com/api/guilds/{$gid}/widget.json";
    $raw = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($widgetUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_USERAGENT, 'SpinelessBound/1.0');
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) $raw = false;
    }
    if (is_string($raw) && $raw !== '') {
        $w = json_decode($raw, true);
        if (is_array($w)) {
            $widgetEnabled = true;
            $onlineCount = (int) ($w['presence_count'] ?? 0);
            $instantInvite = (string) ($w['instant_invite'] ?? '');
            foreach (($w['channels'] ?? []) as $wc) {
                if (!is_array($wc) || empty($wc['id'])) continue;
                $cid = (string) $wc['id'];
                $voiceMap[$cid] = [
                    'id'          => $cid,
                    'name'        => (string) ($wc['name'] ?? 'Voice Channel'),
                    'type'        => 'voice',
                    'position'    => (int) ($wc['position'] ?? 0),
                    'webUrl'      => "https://discord.com/channels/{$gid}/{$cid}",
                    'appUrl'      => "discord://discord.com/channels/{$gid}/{$cid}",
                    'members'     => [],
                ];
            }
            foreach (($w['members'] ?? []) as $wm) {
                if (!is_array($wm) || empty($wm['channel_id'])) continue;
                $cid = (string) $wm['channel_id'];
                if (!isset($voiceMap[$cid])) {
                    $voiceMap[$cid] = [
                        'id'       => $cid,
                        'name'     => 'Voice Room',
                        'type'     => 'voice',
                        'position' => 99,
                        'webUrl'   => "https://discord.com/channels/{$gid}/{$cid}",
                        'appUrl'   => "discord://discord.com/channels/{$gid}/{$cid}",
                        'members'  => [],
                    ];
                }
                $voiceMap[$cid]['members'][] = [
                    'username'   => (string) ($wm['username'] ?? 'Member'),
                    'avatarUrl'  => (string) ($wm['avatar_url'] ?? ''),
                    'status'     => (string) ($wm['status'] ?? 'online'),
                    'selfMute'   => !empty($wm['self_mute']) || !empty($wm['mute']),
                    'selfDeaf'   => !empty($wm['self_deaf']) || !empty($wm['deaf']),
                ];
            }
        }
    }

    // 2. Merge with Bot API Voice & Stage channels if Bot Token is configured
    if (isDiscordBotConfigured()) {
        $botCh = discordFetchGuildChannels($gid);
        if ($botCh['ok']) {
            foreach ($botCh['channels'] as $bc) {
                if (!in_array($bc['type'], ['voice', 'stage'], true)) continue;
                $cid = $bc['id'];
                if (!isset($voiceMap[$cid])) {
                    $voiceMap[$cid] = [
                        'id'       => $cid,
                        'name'     => $bc['name'],
                        'type'     => $bc['type'],
                        'position' => $bc['position'],
                        'webUrl'   => "https://discord.com/channels/{$gid}/{$cid}",
                        'appUrl'   => "discord://discord.com/channels/{$gid}/{$cid}",
                        'members'  => [],
                    ];
                } else {
                    $voiceMap[$cid]['type'] = $bc['type'];
                    $voiceMap[$cid]['name'] = $bc['name'];
                }
            }
        }
    }

    $channels = array_values($voiceMap);
    usort($channels, function ($a, $b) {
        $cDiff = count($b['members']) <=> count($a['members']);
        return $cDiff !== 0 ? $cDiff : ($a['position'] <=> $b['position']);
    });

    return [
        'voiceChannels' => $channels,
        'onlineCount'   => $onlineCount,
        'widgetEnabled' => $widgetEnabled,
        'instantInvite' => $instantInvite,
    ];
}

function discordCreateChannelInvite(string $channelId, int $maxAge = 86400): array {
    $cid = preg_replace('/[^0-9]/', '', $channelId);
    if (!preg_match('/^\d{15,22}$/', $cid) || !isDiscordBotConfigured()) {
        return ['ok' => false, 'url' => '', 'error' => 'Bot Token and valid channel ID required.'];
    }
    $res = discordBotApiRequest('POST', "channels/{$cid}/invites", [
        'max_age'  => max(300, min(604800, $maxAge)),
        'max_uses' => 0,
        'unique'   => false,
    ]);
    if ($res['ok'] && !empty($res['data']['code'])) {
        return ['ok' => true, 'url' => 'https://discord.gg/' . $res['data']['code'], 'error' => ''];
    }
    return ['ok' => false, 'url' => '', 'error' => $res['error'] ?: 'Could not create channel invite (check Create Instant Invite permission).'];
}

function discordToggleReadingRole(array $club, string $discordUserId, bool $optIn): array {
    $cfg = parseClubDiscordConfig($club);
    $guildId = trim((string) ($club['discordServerId'] ?? ''));
    $roleId = $cfg['bot']['readingRoleId'] ?? '';
    if ($guildId === '' || $roleId === '' || $discordUserId === '' || !isDiscordBotConfigured()) {
        return ['ok' => false, 'synced' => false, 'error' => 'Currently Reading Role is not configured for this club.'];
    }
    $method = $optIn ? 'PUT' : 'DELETE';
    $res = discordBotApiRequest(
        $method,
        "guilds/{$guildId}/members/{$discordUserId}/roles/{$roleId}",
        null,
        ['X-Audit-Log-Reason: Spineless%20Bound%20Currently%20Reading%20Role']
    );
    return ['ok' => $res['ok'], 'synced' => $res['ok'], 'error' => $res['error']];
}

function buildClubDashboardPayload(PDO $conn, array $club): array {
    $clubId = (int) $club['clubId'];
    $cfg = parseClubDiscordConfig($club);

    $curStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1");
    $curStmt->execute([$clubId]);
    $cur = $curStmt->fetch(PDO::FETCH_ASSOC);

    $fields = [];
    $thumbUrl = '';
    if ($cur) {
        $goalText = ((int) $cur['pageNumber'] > 0)
            ? "Page {$cur['pageNumber']}"
            : ($cur['chapter'] !== '' ? "Chapter {$cur['chapter']}" : ($cur['customGoal'] ?: 'No goal set'));
        if (!empty($cur['goalDueDate'])) $goalText .= " (due {$cur['goalDueDate']})";

        $rStmt = $conn->prepare("SELECT COUNT(*) FROM userBookProgress WHERE bookId = ? AND (optedInRole = 1 OR status = 'reading')");
        $rStmt->execute([(int) $cur['bookId']]);
        $activeReaders = (int) $rStmt->fetchColumn();

        $fields[] = [
            'name'   => '📖 Currently Reading',
            'value'  => "**{$cur['bookTitle']}** by *{$cur['bookAuthor']}*\n🎯 Goal: **{$goalText}**" . ($activeReaders > 0 ? "\n👥 {$activeReaders} active reader(s)" : ''),
            'inline' => false,
        ];
        if (!empty($cur['coverArtURL']) && preg_match('#^https?://#i', (string) $cur['coverArtURL'])) {
            $thumbUrl = (string) $cur['coverArtURL'];
        }
    } else {
        $fields[] = ['name' => '📖 Currently Reading', 'value' => 'No active book yet — suggest one with `/suggest`!', 'inline' => false];
    }

    // Active book poll leader
    $pStmt = $conn->prepare("SELECT * FROM bookPolls WHERE clubId = ? AND status = 'open' ORDER BY pollId DESC LIMIT 1");
    $pStmt->execute([$clubId]);
    $poll = $pStmt->fetch(PDO::FETCH_ASSOC);
    if ($poll) {
        $optStmt = $conn->prepare("
            SELECT b.bookTitle, COUNT(v.voteId) AS votes
            FROM bookPollOptions o
            JOIN books b ON b.bookId = o.bookId
            LEFT JOIN bookPollVotes v ON v.pollId = o.pollId AND v.bookId = o.bookId
            WHERE o.pollId = ?
            GROUP BY o.bookId
            ORDER BY votes DESC LIMIT 1
        ");
        $optStmt->execute([(int) $poll['pollId']]);
        $leader = $optStmt->fetch(PDO::FETCH_ASSOC);
        $endTs = strtotime((string) $poll['endsAt']);
        $leadTxt = $leader ? "Leading: **{$leader['bookTitle']}** ({$leader['votes']} votes)" : 'Cast the first vote with `/vote`!';
        $fields[] = [
            'name'   => '🗳️ Active Book Vote',
            'value'  => "**{$poll['title']}** — ends <t:{$endTs}:R>\n{$leadTxt}",
            'inline' => false,
        ];
    }

    // Next scheduled meeting
    $eStmt = $conn->prepare("SELECT * FROM clubEvents WHERE clubId = ? AND startsAt >= NOW() ORDER BY startsAt ASC LIMIT 1");
    $eStmt->execute([$clubId]);
    $ev = $eStmt->fetch(PDO::FETCH_ASSOC);
    if ($ev) {
        $startTs = strtotime((string) $ev['startsAt']);
        $vcTxt = !empty($ev['discordChannelId']) ? " in <#{$ev['discordChannelId']}>" : '';
        $fields[] = [
            'name'   => '📅 Next Meeting',
            'value'  => "**{$ev['title']}** — <t:{$startTs}:F> (<t:{$startTs}:R>){$vcTxt}",
            'inline' => false,
        ];
    }

    // Active reading sprint
    $sStmt = $conn->prepare("SELECT * FROM readingSprints WHERE clubId = ? AND status = 'active' AND endsAt > NOW() ORDER BY sprintId DESC LIMIT 1");
    $sStmt->execute([$clubId]);
    $sp = $sStmt->fetch(PDO::FETCH_ASSOC);
    if ($sp) {
        $spEnd = strtotime((string) $sp['endsAt']);
        $fields[] = [
            'name'   => '⏱️ Live Reading Sprint',
            'value'  => "**{$sp['title']}** — ends <t:{$spEnd}:R>!",
            'inline' => false,
        ];
    }

    $embed = [
        'title'       => '📚 ' . $club['clubName'] . ' — Live Club Dashboard',
        'description' => 'Auto-updated in place by **' . SB_DISCORD_BOT_NAME . '** whenever your club\'s book, goal, vote, or meeting changes.',
        'color'       => 0x1eadf0,
        'fields'      => $fields,
        'timestamp'   => gmdate('c'),
        'footer'      => ['text' => SB_DISCORD_BOT_NAME . ' • Spineless Bound'],
    ];
    if ($thumbUrl !== '') {
        $embed['thumbnail'] = ['url' => $thumbUrl];
    }
    $deep = buildAppDeepLink('library', $club);
    if ($deep !== '') {
        $embed['url'] = $deep;
    }

    $buttons = [];
    if (!empty($cfg['bot']['readingRoleId'])) {
        $buttons[] = [
            'type'      => 2,
            'style'     => 1,
            'label'     => "I'm Reading This (Toggle Role)",
            'emoji'     => ['name' => '📖'],
            'custom_id' => "sb_reading_role:{$clubId}",
        ];
    }
    if ($deep !== '') {
        $buttons[] = [
            'type'  => 2,
            'style' => 5,
            'label' => 'Open Spineless Bound',
            'url'   => $deep,
        ];
    }

    $payload = ['embeds' => [$embed]];
    if (!empty($buttons)) {
        $payload['components'] = [['type' => 1, 'components' => $buttons]];
    }
    return $payload;
}

function syncClubPinnedDashboard(PDO $conn, array $club, bool $forceNew = false): array {
    $cfg = parseClubDiscordConfig($club);
    $channelId = $cfg['bot']['dashboardChannelId'] ?? '';
    if ($channelId === '' || !isDiscordBotConfigured()) {
        return ['ok' => false, 'error' => 'Set a Live Dashboard Channel ID and Bot Token first.'];
    }

    $payload = buildClubDashboardPayload($conn, $club);
    $msgId = $forceNew ? '' : ($cfg['bot']['dashboardMessageId'] ?? '');

    if ($msgId !== '') {
        $patch = discordBotApiRequest('PATCH', "channels/{$channelId}/messages/{$msgId}", $payload);
        if ($patch['ok']) {
            return ['ok' => true, 'messageId' => $msgId, 'updated' => true, 'error' => ''];
        }
        // If message was deleted (404), fall through to create a fresh pinned message
    }

    $post = discordBotApiRequest('POST', "channels/{$channelId}/messages", $payload);
    if (!$post['ok'] || empty($post['data']['id'])) {
        return ['ok' => false, 'error' => $post['error'] ?: 'Could not post dashboard message to Discord channel.'];
    }

    $newMsgId = (string) $post['data']['id'];
    // Pin the dashboard message automatically (non-fatal if bot lacks Manage Messages)
    discordBotApiRequest('PUT', "channels/{$channelId}/pins/{$newMsgId}");

    // Save dashboardMessageId back to club discordConfig JSON
    $cfg['bot']['dashboardMessageId'] = $newMsgId;
    $conn->prepare("UPDATE clubs SET discordConfig = ? WHERE clubId = ?")
        ->execute([json_encode($cfg), (int) $club['clubId']]);

    return ['ok' => true, 'messageId' => $newMsgId, 'updated' => false, 'error' => ''];
}

function buildSprintDiscordPayload(PDO $conn, array $club, array $sprint): array {
    $spId = (int) $sprint['sprintId'];
    $endTs = strtotime((string) $sprint['endsAt']);
    $isEnded = ($sprint['status'] !== 'active') || ($endTs <= time());

    $pStmt = $conn->prepare("
        SELECT u.uidUsers, u.firstName, u.lastName, u.displayPreference, p.pagesRead
        FROM readingSprintParticipants p
        JOIN users u ON u.idUsers = p.userId
        WHERE p.sprintId = ?
        ORDER BY p.pagesRead DESC, p.joinedAt ASC
    ");
    $pStmt->execute([$spId]);
    $parts = $pStmt->fetchAll(PDO::FETCH_ASSOC);

    $names = [];
    $totalPages = 0;
    foreach ($parts as $p) {
        $n = ($p['displayPreference'] === 'name' && trim($p['firstName'] . ' ' . $p['lastName']) !== '')
            ? trim($p['firstName'] . ' ' . $p['lastName'])
            : '@' . $p['uidUsers'];
        $pg = (int) $p['pagesRead'];
        $totalPages += $pg;
        $names[] = $pg > 0 ? "{$n} ({$pg}p)" : $n;
    }

    $desc = $isEnded
        ? "This **{$sprint['durationMinutes']}-minute** reading sprint has ended!"
        : "Grab your book and read together for **{$sprint['durationMinutes']} minutes**!\nEnds <t:{$endTs}:R> (<t:{$endTs}:t>).";

    $fields = [
        ['name' => 'Readers (' . count($parts) . ')', 'value' => !empty($names) ? implode(', ', array_slice($names, 0, 15)) : 'Be the first to join!', 'inline' => false],
    ];
    if ($totalPages > 0) {
        $fields[] = ['name' => 'Total Pages Logged', 'value' => "**{$totalPages} pages**", 'inline' => true];
    }

    $embed = [
        'title'       => ($isEnded ? '🏁 ' : '⏱️ ') . $sprint['title'],
        'description' => $desc,
        'color'       => $isEnded ? 0x98a2b3 : 0x0afb60,
        'fields'      => $fields,
        'footer'      => ['text' => SB_DISCORD_BOT_NAME . ' • ' . $club['clubName']],
        'timestamp'   => gmdate('c'),
    ];
    $deep = buildAppDeepLink('stream', $club);
    if ($deep !== '') $embed['url'] = $deep;

    $payload = ['embeds' => [$embed]];
    if (!$isEnded) {
        $btns = [[
            'type'      => 2,
            'style'     => 3,
            'label'     => 'Join / Leave Sprint',
            'emoji'     => ['name' => '📖'],
            'custom_id' => "sb_sprint_join:{$spId}",
        ]];
        if ($deep !== '') {
            $btns[] = ['type' => 2, 'style' => 5, 'label' => 'Log Pages on Site', 'url' => $deep];
        }
        $payload['components'] = [['type' => 1, 'components' => $btns]];
    }
    return $payload;
}

function syncSprintDiscordMessage(PDO $conn, array $club, array $sprint): void {
    $cfg = parseClubDiscordConfig($club);
    $channelId = $sprint['discordChannelId'] ?: ($cfg['bot']['sprintChannelId'] ?: ($cfg['bot']['dashboardChannelId'] ?: ''));
    $payload = buildSprintDiscordPayload($conn, $club, $sprint);

    if ($channelId !== '' && isDiscordBotConfigured()) {
        $msgId = trim((string) ($sprint['discordMessageId'] ?? ''));
        if ($msgId !== '') {
            $patch = discordBotApiRequest('PATCH', "channels/{$channelId}/messages/{$msgId}", $payload);
            if ($patch['ok']) return;
        }
        $rolePing = formatDiscordRolePing($cfg['bot']['readingRoleId'] ?: $cfg['rolePings']['bookRoleId']);
        if ($rolePing !== '') $payload['content'] = $rolePing;
        $post = discordBotApiRequest('POST', "channels/{$channelId}/messages", $payload);
        if ($post['ok'] && !empty($post['data']['id'])) {
            $conn->prepare("UPDATE readingSprints SET discordMessageId = ?, discordChannelId = ? WHERE sprintId = ?")
                ->execute([(string) $post['data']['id'], $channelId, (int) $sprint['sprintId']]);
            return;
        }
    }

    // Fallback to webhook if Bot channel isn't configured
    if (!empty($payload['embeds'][0])) {
        $rolePing = formatDiscordRolePing($cfg['bot']['readingRoleId'] ?: $cfg['rolePings']['bookRoleId']);
        sendStandaloneClubWebhook($club, 'general', $payload['embeds'][0], $rolePing);
    }
}

function sendBookReviewDiscordCard(array $club, array $book, string $reviewerName, int $rating, string $reviewText = '', bool $isSpoiler = false): array {
    $stars = str_repeat('⭐', max(1, min(5, $rating)));
    $desc = "**{$reviewerName}** rated **{$book['bookTitle']}** by *{$book['bookAuthor']}* — {$stars} (**{$rating}/5**)";
    if (trim($reviewText) !== '') {
        $formatted = formatDiscordSpoiler(substr(trim($reviewText), 0, 500), $isSpoiler);
        $desc .= "\n\n" . ($isSpoiler ? "⚠️ *Spoiler Review:*\n" : '') . $formatted;
    }
    $embed = [
        'title'       => '⭐ Book Review & Rating',
        'description' => $desc,
        'color'       => 0xffb648,
        'url'         => buildAppDeepLink('library', $club),
    ];
    if (!empty($book['coverArtURL']) && preg_match('#^https?://#i', (string) $book['coverArtURL'])) {
        $embed['thumbnail'] = ['url' => (string) $book['coverArtURL']];
    }
    return sendStandaloneClubWebhook($club, 'discussions', $embed);
}
