<?php
declare(strict_types=1);

/**
 * SB Bookworm — Discord Interactions Endpoint
 *
 * Set this URL as your "Interactions Endpoint URL" in the Discord Developer Portal:
 *   https://yourdomain.com/api/discord-interactions.php
 *
 * Supports:
 *  - Ed25519 cryptographic signature verification (PHP libsodium)
 *  - Slash commands: /currentbook, /vote, /suggest, /nextmeeting, /rsvp, /club, /sprint, /progress, /voice
 *  - Interactive buttons: live book voting, meeting RSVPs, reading sprint join/leave, opt-in reading role
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/dbh.inc.php';
require_once __DIR__ . '/../includes/discord.inc.php';
require_once __DIR__ . '/../includes/automod.inc.php';

function interactionJson(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload);
    exit();
}

function ephemeralMessage(string $content): void {
    interactionJson([
        'type' => 4, // CHANNEL_MESSAGE_WITH_SOURCE
        'data' => [
            'content' => $content,
            'flags'   => 64, // EPHEMERAL (visible only to clicking user)
        ],
    ]);
}

function getDiscordInteractionUserId(array $payload): string {
    return (string) ($payload['member']['user']['id'] ?? ($payload['user']['id'] ?? ''));
}

function findLinkedUserByDiscordId(PDO $conn, string $discordUserId): ?array {
    if ($discordUserId === '') return null;
    $stmt = $conn->prepare("SELECT idUsers, uidUsers, firstName, lastName, displayPreference FROM users WHERE discordUserId = ? LIMIT 1");
    $stmt->execute([$discordUserId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function formatBotUserName(array $u): string {
    $full = trim(($u['firstName'] ?? '') . ' ' . ($u['lastName'] ?? ''));
    if (($u['displayPreference'] ?? 'username') === 'name' && $full !== '') {
        return $full;
    }
    return $u['uidUsers'] ?? 'Reader';
}

function checkDiscordMemberTimedOut(PDO $conn, int $clubId, int $userId): ?string {
    $stmt = $conn->prepare("
        SELECT timeoutReason, TIMESTAMPDIFF(MINUTE, NOW(), timedOutUntil) AS minsLeft
        FROM clubMembers
        WHERE clubId = ? AND userId = ? AND timedOutUntil IS NOT NULL AND timedOutUntil > NOW()
        LIMIT 1
    ");
    $stmt->execute([$clubId, $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || (int) $row['minsLeft'] <= 0) {
        return null;
    }
    $mins = (int) $row['minsLeft'];
    $rem = $mins >= 60 ? round($mins / 60, 1) . 'h' : "{$mins}m";
    return "You are currently in a time out in this club ({$rem} remaining)." . (!empty($row['timeoutReason']) ? " Reason: {$row['timeoutReason']}" : '');
}

function buildVoteMessagePayload(PDO $conn, array $club, int $pollId): array {
    $pollStmt = $conn->prepare("SELECT *, TIMESTAMPDIFF(MINUTE, NOW(), endsAt) AS minsLeft FROM bookPolls WHERE pollId = ? AND clubId = ?");
    $pollStmt->execute([$pollId, (int) $club['clubId']]);
    $poll = $pollStmt->fetch(PDO::FETCH_ASSOC);
    if (!$poll) {
        return ['content' => 'Book vote not found.'];
    }

    $optStmt = $conn->prepare("
        SELECT o.bookId, b.bookTitle, b.bookAuthor,
               (SELECT COUNT(*) FROM bookPollVotes v WHERE v.pollId = o.pollId AND v.bookId = o.bookId) AS voteCount
        FROM bookPollOptions o
        INNER JOIN books b ON o.bookId = b.bookId
        WHERE o.pollId = ?
        ORDER BY voteCount DESC, o.optionId ASC
    ");
    $optStmt->execute([$pollId]);
    $options = $optStmt->fetchAll(PDO::FETCH_ASSOC);
    $total = array_sum(array_map(fn($o) => (int) $o['voteCount'], $options));

    $lines = [];
    $buttons = [];
    foreach ($options as $idx => $o) {
        $cnt = (int) $o['voteCount'];
        $pct = $total > 0 ? (int) round(($cnt / $total) * 100) : 0;
        $filled = (int) round($pct / 10);
        $bar = str_repeat('█', $filled) . str_repeat('░', max(0, 10 - $filled));
        $num = $idx + 1;
        $lines[] = "**{$num}. {$o['bookTitle']}** by {$o['bookAuthor']}\n`{$bar}` **{$cnt}** votes ({$pct}%)";
        if ($poll['status'] === 'open' && count($buttons) < 25) {
            $buttons[] = [
                'type'      => 2, // BUTTON
                'style'     => 1, // PRIMARY
                'label'     => substr("{$num}. {$o['bookTitle']}", 0, 75),
                'custom_id' => "sb_vote:{$pollId}:{$o['bookId']}",
            ];
        }
    }

    $components = [];
    foreach (array_chunk($buttons, 5) as $row) {
        $components[] = ['type' => 1, 'components' => $row];
    }

    $mins = max(0, (int) $poll['minsLeft']);
    $timeLabel = $poll['status'] === 'open'
        ? ($mins >= 60 ? round($mins / 60, 1) . ' hour(s) remaining' : "{$mins} minute(s) remaining")
        : 'Voting Closed';

    $embed = [
        'title'       => '🗳️ ' . $poll['title'],
        'description' => implode("\n\n", $lines) ?: 'No options in this vote.',
        'color'       => 0x0afb60,
        'url'         => buildAppDeepLink('library', $club),
        'footer'      => ['text' => "{$club['clubName']} • {$total} total vote(s) • {$timeLabel} • " . SB_DISCORD_BOT_NAME],
    ];
    if (empty($embed['url'])) unset($embed['url']);

    return [
        'embeds'     => [$embed],
        'components' => $components,
    ];
}

function buildMeetingMessagePayload(PDO $conn, array $club, array $ev): array {
    $eventId = (int) $ev['eventId'];
    $gStmt = $conn->prepare("SELECT COUNT(*) FROM clubEventRsvps WHERE eventId = ? AND status = 'going'");
    $gStmt->execute([$eventId]);
    $going = (int) $gStmt->fetchColumn();

    $mStmt = $conn->prepare("SELECT COUNT(*) FROM clubEventRsvps WHERE eventId = ? AND status = 'maybe'");
    $mStmt->execute([$eventId]);
    $maybe = (int) $mStmt->fetchColumn();

    $fields = [
        ['name' => 'When', 'value' => date('D, M j, Y \a\t g:i A', strtotime((string) $ev['startsAt'])), 'inline' => true],
        ['name' => 'RSVPs', 'value' => "✅ {$going} Going · ❔ {$maybe} Maybe", 'inline' => true],
    ];
    if (!empty($ev['location'])) {
        $fields[] = ['name' => 'Location', 'value' => (string) $ev['location'], 'inline' => false];
    }
    if (!empty($ev['meetingUrl'])) {
        $fields[] = ['name' => 'Meeting Link', 'value' => (string) $ev['meetingUrl'], 'inline' => false];
    }

    $embed = [
        'title'       => '📅 ' . $ev['title'],
        'description' => !empty($ev['description']) ? (string) $ev['description'] : 'Click below to RSVP!',
        'color'       => 0x1eadf0,
        'url'         => buildAppDeepLink('calendar', $club),
        'fields'      => $fields,
        'footer'      => ['text' => $club['clubName'] . ' • ' . SB_DISCORD_BOT_NAME],
    ];
    if (empty($embed['url'])) unset($embed['url']);

    $components = [];
    if ($ev['eventType'] !== 'reading_goal') {
        $components[] = [
            'type' => 1,
            'components' => [
                [
                    'type'      => 2,
                    'style'     => 3, // SUCCESS (green)
                    'label'     => "Going ({$going})",
                    'custom_id' => "sb_rsvp:{$eventId}:going",
                ],
                [
                    'type'      => 2,
                    'style'     => 2, // SECONDARY
                    'label'     => "Maybe ({$maybe})",
                    'custom_id' => "sb_rsvp:{$eventId}:maybe",
                ],
            ],
        ];
    }

    return ['embeds' => [$embed], 'components' => $components];
}

// Verify Discord Ed25519 Signature
$rawBody = file_get_contents('php://input') ?: '';
$sigHeader = $_SERVER['HTTP_X_SIGNATURE_ED25519'] ?? '';
$tsHeader = $_SERVER['HTTP_X_SIGNATURE_TIMESTAMP'] ?? '';
$cfg = getDiscordGlobalConfig();

if (!verifyDiscordInteractionSignature((string) $cfg['public_key'], $sigHeader, $tsHeader, $rawBody)) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid request signature']);
    exit();
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    interactionJson(['error' => 'Invalid JSON payload'], 400);
}

$type = (int) ($payload['type'] ?? 0);

// Type 1: Discord PING verification
if ($type === 1) {
    interactionJson(['type' => 1]);
}

// Resolve club mapped to this Discord server (guild_id)
$guildId = (string) ($payload['guild_id'] ?? '');
$club = null;
if ($guildId !== '') {
    $cStmt = $conn->prepare("SELECT * FROM clubs WHERE discordServerId = ? LIMIT 1");
    $cStmt->execute([$guildId]);
    $club = $cStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

if (!$club) {
    ephemeralMessage("This Discord server isn't linked to a Spineless Bound club yet. A club admin can add Server ID `{$guildId}` in **Club Profile → Admin Settings → Discord Integration**.");
}

$clubId = (int) $club['clubId'];

// Type 2: Slash Commands
if ($type === 2) {
    $cmdName = (string) ($payload['data']['name'] ?? '');
    $opts = [];
    foreach (($payload['data']['options'] ?? []) as $opt) {
        if (isset($opt['name'])) {
            $opts[$opt['name']] = $opt['value'] ?? '';
        }
    }

    switch ($cmdName) {
        case 'currentbook': {
            $bStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 1 LIMIT 1");
            $bStmt->execute([$clubId]);
            $bk = $bStmt->fetch(PDO::FETCH_ASSOC);
            if (!$bk) {
                ephemeralMessage("📚 **{$club['clubName']}** doesn't have a Currently Reading book selected yet!");
            }
            $goalText = ((int) $bk['pageNumber'] > 0)
                ? "Read to page {$bk['pageNumber']}"
                : ($bk['chapter'] !== '' ? "Read to chapter {$bk['chapter']}" : ($bk['customGoal'] ?: 'No goal set yet'));

            $fields = [
                ['name' => 'Author', 'value' => $bk['bookAuthor'] ?: 'Unknown', 'inline' => true],
                ['name' => 'Reading Goal', 'value' => $goalText, 'inline' => true],
            ];
            if (!empty($bk['goalDueDate'])) {
                $fields[] = ['name' => 'Target Date', 'value' => (string) $bk['goalDueDate'], 'inline' => true];
            }
            if (!empty($bk['whereToBuy'])) {
                $fields[] = ['name' => 'Read / Info', 'value' => (string) $bk['whereToBuy'], 'inline' => false];
            }
            $embed = [
                'title'       => '📖 Currently Reading: ' . $bk['bookTitle'],
                'description' => !empty($bk['bookDescription']) ? substr((string) $bk['bookDescription'], 0, 350) : "Current club read for **{$club['clubName']}**.",
                'color'       => 0x0afb60,
                'url'         => buildAppDeepLink('library', $club),
                'fields'      => $fields,
                'footer'      => ['text' => $club['clubName'] . ' • ' . SB_DISCORD_BOT_NAME],
            ];
            if (!empty($bk['coverArtURL']) && preg_match('#^https?://#i', (string) $bk['coverArtURL'])) {
                $embed['thumbnail'] = ['url' => (string) $bk['coverArtURL']];
            }
            if (empty($embed['url'])) unset($embed['url']);

            interactionJson(['type' => 4, 'data' => ['embeds' => [$embed]]]);
        }

        case 'vote': {
            $pStmt = $conn->prepare("SELECT pollId FROM bookPolls WHERE clubId = ? AND status = 'open' AND endsAt > NOW() ORDER BY pollId DESC LIMIT 1");
            $pStmt->execute([$clubId]);
            $pollId = (int) $pStmt->fetchColumn();
            if ($pollId <= 0) {
                ephemeralMessage("🗳️ There is no open book vote in **{$club['clubName']}** right now. Suggest books with `/suggest`!");
            }
            interactionJson(['type' => 4, 'data' => buildVoteMessagePayload($conn, $club, $pollId)]);
        }

        case 'suggest': {
            $discordUid = getDiscordInteractionUserId($payload);
            $sbUser = findLinkedUserByDiscordId($conn, $discordUid);
            if (!$sbUser) {
                $profileUrl = buildAppDeepLink('profile', $club);
                ephemeralMessage("🔗 Link your Discord account on your Spineless Bound Profile first so **SB Bookworm** knows who is nominating the book!" . ($profileUrl ? "\n{$profileUrl}" : ''));
            }
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([$clubId, (int) $sbUser['idUsers']]);
            if (!$memChk->fetchColumn()) {
                ephemeralMessage("You need to be a member of **{$club['clubName']}** on Spineless Bound to suggest books.");
            }
            if ($toErr = checkDiscordMemberTimedOut($conn, $clubId, (int) $sbUser['idUsers'])) {
                ephemeralMessage("⏳ {$toErr}");
            }

            $title = trim((string) ($opts['title'] ?? ''));
            $author = trim((string) ($opts['author'] ?? ''));
            $link = trim((string) ($opts['link'] ?? ''));
            $summary = trim((string) ($opts['summary'] ?? ''));
            if ($title === '' || $author === '') {
                ephemeralMessage('Please provide both a `title` and an `author`.');
            }
            $bookMod = checkClubAutoModBook($club, [
                'bookTitle'       => $title,
                'bookAuthor'      => $author,
                'bookDescription' => $summary,
                'whereToBuy'      => $link,
            ]);
            if (!$bookMod['allowed']) {
                ephemeralMessage('🛡️ ' . $bookMod['reason']);
            }

            $workType = 'book';
            $cleanLink = '';
            if ($link !== '' && filter_var($link, FILTER_VALIDATE_URL)) {
                $cleanLink = $link;
                $lower = strtolower($link);
                if (str_contains($lower, 'archiveofourown.org') || str_contains($lower, 'fanfiction.net')) $workType = 'fanfic';
                elseif (str_contains($lower, 'webtoons.com') || str_contains($lower, 'tapas.io')) $workType = 'webtoon';
                elseif (str_contains($lower, 'wattpad.com') || str_contains($lower, 'royalroad.com')) $workType = 'webnovel';
            }

            $conn->prepare("
                INSERT INTO books (clubId, bookTitle, bookAuthor, chosenBy, coverArtURL, chapter, pageNumber, customGoal, readingStatus, groupPicture, whereToBuy, workType, bookDescription)
                VALUES (?, ?, ?, ?, 'img/book-placeholder.svg', '', 0, 'Set Goal', 3, '', ?, ?, ?)
            ")->execute([$clubId, substr($title, 0, 255), substr($author, 0, 255), $sbUser['uidUsers'], $cleanLink, $workType, $summary]);

            $displayName = formatBotUserName($sbUser);
            $embed = [
                'title'       => '📚 Nominated for Voting!',
                'description' => "**{$title}** by **{$author}** has been added to **{$club['clubName']}**'s voting queue!" . ($cleanLink !== '' ? "\n[Read / Info]({$cleanLink})" : ''),
                'color'       => 0x1eadf0,
                'url'         => buildAppDeepLink('library', $club),
                'footer'      => ['text' => "Suggested by {$displayName} • " . SB_DISCORD_BOT_NAME],
            ];
            if (empty($embed['url'])) unset($embed['url']);

            interactionJson(['type' => 4, 'data' => ['embeds' => [$embed]]]);
        }

        case 'nextmeeting':
        case 'rsvp': {
            $eStmt = $conn->prepare("SELECT * FROM clubEvents WHERE clubId = ? AND startsAt >= NOW() ORDER BY startsAt ASC LIMIT 1");
            $eStmt->execute([$clubId]);
            $ev = $eStmt->fetch(PDO::FETCH_ASSOC);
            if (!$ev) {
                ephemeralMessage("📅 No upcoming meetings or events are scheduled in **{$club['clubName']}** yet.");
            }
            interactionJson(['type' => 4, 'data' => buildMeetingMessagePayload($conn, $club, $ev)]);
        }

        case 'club': {
            $mCount = (int) $conn->query("SELECT COUNT(*) FROM clubMembers WHERE clubId = $clubId")->fetchColumn();
            $bCount = (int) $conn->query("SELECT COUNT(*) FROM books WHERE clubId = $clubId")->fetchColumn();
            $embed = [
                'title'       => '📚 ' . $club['clubName'],
                'description' => $club['clubDescription'] ?: 'A Spineless Bound book club.',
                'color'       => 0x1eadf0,
                'url'         => buildAppDeepLink('stream', $club),
                'fields'      => [
                    ['name' => 'Members', 'value' => (string) $mCount, 'inline' => true],
                    ['name' => 'Library Books', 'value' => (string) $bCount, 'inline' => true],
                    ['name' => 'Privacy', 'value' => ((int) $club['isPrivate'] ? 'Private' : 'Public'), 'inline' => true],
                ],
                'footer'      => ['text' => SB_DISCORD_BOT_NAME . ' • Spineless Bound'],
            ];
            if (empty($embed['url'])) unset($embed['url']);

            interactionJson(['type' => 4, 'data' => ['embeds' => [$embed]]]);
        }

        case 'sprint': {
            $discordUid = getDiscordInteractionUserId($payload);
            $sbUser = findLinkedUserByDiscordId($conn, $discordUid);
            if (!$sbUser) {
                $profileUrl = buildAppDeepLink('profile', $club);
                ephemeralMessage("🔗 Link your Discord account on your Spineless Bound Profile first to start a Reading Sprint!" . ($profileUrl ? "\n{$profileUrl}" : ''));
            }
            $userId = (int) $sbUser['idUsers'];
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([$clubId, $userId]);
            if (!$memChk->fetchColumn()) {
                ephemeralMessage("You need to be a member of **{$club['clubName']}** on Spineless Bound to start a sprint.");
            }
            if ($toErr = checkDiscordMemberTimedOut($conn, $clubId, $userId)) {
                ephemeralMessage("⏳ {$toErr}");
            }

            $mins = max(5, min(120, (int) ($opts['minutes'] ?? 25)));
            $title = trim((string) ($opts['title'] ?? ''));
            if ($title === '') $title = "{$mins}-Minute Reading Sprint";
            $spMod = checkClubAutoModText($club, $title, 'sprint title');
            if (!$spMod['allowed']) {
                ephemeralMessage('🛡️ ' . $spMod['reason']);
            }

            $curBookId = $conn->query("SELECT bookId FROM books WHERE clubId = $clubId AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1")->fetchColumn();
            $endsAt = date('Y-m-d H:i:s', time() + ($mins * 60));

            $conn->prepare("
                INSERT INTO readingSprints (clubId, bookId, createdBy, title, durationMinutes, startsAt, endsAt, status)
                VALUES (?, ?, ?, ?, ?, NOW(), ?, 'active')
            ")->execute([$clubId, $curBookId ? (int) $curBookId : null, $userId, substr($title, 0, 180), $mins, $endsAt]);
            $sprintId = (int) $conn->lastInsertId();

            $conn->prepare("INSERT IGNORE INTO readingSprintParticipants (sprintId, userId, pagesRead) VALUES (?, ?, 0)")
                ->execute([$sprintId, $userId]);

            $sprint = $conn->query("SELECT * FROM readingSprints WHERE sprintId = $sprintId")->fetch(PDO::FETCH_ASSOC);
            interactionJson(['type' => 4, 'data' => buildSprintDiscordPayload($conn, $club, $sprint)]);
        }

        case 'progress': {
            $discordUid = getDiscordInteractionUserId($payload);
            $sbUser = findLinkedUserByDiscordId($conn, $discordUid);
            if (!$sbUser) {
                $profileUrl = buildAppDeepLink('profile', $club);
                ephemeralMessage("🔗 Link your Discord account on your Spineless Bound Profile first to log progress or reviews!" . ($profileUrl ? "\n{$profileUrl}" : ''));
            }
            $userId = (int) $sbUser['idUsers'];
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([$clubId, $userId]);
            if (!$memChk->fetchColumn()) {
                ephemeralMessage("You need to be a member of **{$club['clubName']}** on Spineless Bound first.");
            }
            if ($toErr = checkDiscordMemberTimedOut($conn, $clubId, $userId)) {
                ephemeralMessage("⏳ {$toErr}");
            }

            $curBook = $conn->query("SELECT * FROM books WHERE clubId = $clubId AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!$curBook) {
                ephemeralMessage("There is no currently active book in **{$club['clubName']}** right now.");
            }
            $bookId = (int) $curBook['bookId'];
            $chapter = trim((string) ($opts['chapter'] ?? ''));
            $page = max(0, (int) ($opts['page'] ?? 0));
            $finished = !empty($opts['finished']);
            $rating = isset($opts['rating']) ? max(1, min(5, (int) $opts['rating'])) : 0;
            $review = trim((string) ($opts['review'] ?? ''));
            $isSpoiler = !empty($opts['spoiler']);
            $status = $finished ? 'finished' : 'reading';

            if ($review !== '') {
                $revMod = checkClubAutoModText($club, $review, 'book review');
                if (!$revMod['allowed']) {
                    ephemeralMessage('🛡️ ' . $revMod['reason']);
                }
            }

            $conn->prepare("
                INSERT INTO userBookProgress (clubId, bookId, userId, currentChapter, currentPage, status)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    currentChapter = IF(VALUES(currentChapter) <> '', VALUES(currentChapter), currentChapter),
                    currentPage = IF(VALUES(currentPage) > 0, VALUES(currentPage), currentPage),
                    status = VALUES(status)
            ")->execute([$clubId, $bookId, $userId, substr($chapter, 0, 80), $page, $status]);

            if ($rating >= 1 && $rating <= 5) {
                $rChk = $conn->prepare("SELECT ratingId FROM bookRatings WHERE bookId = ? AND uidUsers = ?");
                $rChk->execute([$bookId, $sbUser['uidUsers']]);
                if ($rChk->fetchColumn()) {
                    $conn->prepare("UPDATE bookRatings SET rating = ? WHERE bookId = ? AND uidUsers = ?")->execute([$rating, $bookId, $sbUser['uidUsers']]);
                } else {
                    $conn->prepare("INSERT INTO bookRatings (uidUsers, bookId, rating) VALUES (?, ?, ?)")->execute([$sbUser['uidUsers'], $bookId, $rating]);
                }
            }

            if ($review !== '') {
                $conn->prepare("INSERT INTO booksComments (bookId, uidUsers, profilepic, commentText, spoiler) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$bookId, $sbUser['uidUsers'], (string) ($sbUser['profilepic'] ?: 'img/pic.png'), $review, $isSpoiler ? 1 : 0]);
            }

            $displayName = formatBotUserName($sbUser);
            $parts = [];
            if ($finished) $parts[] = '✅ Marked **Finished**';
            if ($chapter !== '') $parts[] = "📑 Chapter **{$chapter}**";
            if ($page > 0) $parts[] = "📄 Page **{$page}**";
            if ($rating > 0) $parts[] = str_repeat('⭐', $rating) . " (**{$rating}/5**)";

            $desc = "**{$displayName}** updated progress on **{$curBook['bookTitle']}**"
                . (!empty($parts) ? "\n" . implode(' • ', $parts) : '');
            if ($review !== '') {
                $desc .= "\n\n" . ($isSpoiler ? "⚠️ *Spoiler Review:*\n" : '') . formatDiscordSpoiler(substr($review, 0, 500), $isSpoiler);
            }

            $embed = [
                'title'       => $finished ? '🎉 Book Finished & Progress Update!' : '📖 Reading Progress Update',
                'description' => $desc,
                'color'       => $finished ? 0x0afb60 : 0x1eadf0,
                'url'         => buildAppDeepLink('library', $club),
                'footer'      => ['text' => SB_DISCORD_BOT_NAME . ' • ' . $club['clubName']],
            ];
            if (!empty($curBook['coverArtURL']) && preg_match('#^https?://#i', (string) $curBook['coverArtURL'])) {
                $embed['thumbnail'] = ['url' => (string) $curBook['coverArtURL']];
            }
            if (empty($embed['url'])) unset($embed['url']);

            interactionJson(['type' => 4, 'data' => ['embeds' => [$embed]]]);
        }

        case 'voice': {
            $presence = discordFetchVoicePresence((string) ($club['discordServerId'] ?? ''));
            $vcs = $presence['voiceChannels'] ?? [];
            if (empty($vcs)) {
                ephemeralMessage("🔊 No Discord Voice or Stage channels were found yet. Make sure your Discord Server ID & Server Widget (or Bot Token) are configured in **{$club['clubName']}**.");
            }
            $lines = [];
            foreach (array_slice($vcs, 0, 10) as $vc) {
                $icon = ($vc['type'] ?? 'voice') === 'stage' ? '🎙️' : '🔊';
                $mCount = count($vc['members'] ?? []);
                $who = $mCount > 0
                    ? ' — *' . implode(', ', array_map(fn($m) => $m['username'], array_slice($vc['members'], 0, 5))) . ($mCount > 5 ? ' +' . ($mCount - 5) : '') . '*'
                    : ' — *Empty*';
                $lines[] = "{$icon} <#{$vc['id']}>{$who}";
            }
            $embed = [
                'title'       => '🔊 ' . $club['clubName'] . ' — Voice Lounges',
                'description' => "Click any channel below to jump straight into voice:\n\n" . implode("\n", $lines),
                'color'       => 0x5865f2,
                'footer'      => ['text' => SB_DISCORD_BOT_NAME . ' • Live Voice Presence'],
            ];
            interactionJson(['type' => 4, 'data' => ['embeds' => [$embed]]]);
        }

        default:
            ephemeralMessage('Unknown SB Bookworm command.');
    }
}

// Type 3: Interactive Message Component Button Clicks
if ($type === 3) {
    $customId = (string) ($payload['data']['custom_id'] ?? '');
    $discordUid = getDiscordInteractionUserId($payload);
    $sbUser = findLinkedUserByDiscordId($conn, $discordUid);
    if (!$sbUser) {
        $profileUrl = buildAppDeepLink('profile', $club);
        ephemeralMessage("🔗 Please link your Discord account on your Spineless Bound Profile to vote or RSVP from Discord!" . ($profileUrl ? "\n{$profileUrl}" : ''));
    }

    $userId = (int) $sbUser['idUsers'];
    $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
    $memChk->execute([$clubId, $userId]);
    if (!$memChk->fetchColumn()) {
        ephemeralMessage("You need to join **{$club['clubName']}** on Spineless Bound first to participate.");
    }
    if ($toErr = checkDiscordMemberTimedOut($conn, $clubId, $userId)) {
        ephemeralMessage("⏳ {$toErr}");
    }

    if (preg_match('/^sb_vote:(\d+):(\d+)$/', $customId, $m)) {
        $pollId = (int) $m[1];
        $bookId = (int) $m[2];
        $pChk = $conn->prepare("SELECT pollId FROM bookPolls WHERE pollId = ? AND clubId = ? AND status = 'open' AND endsAt > NOW()");
        $pChk->execute([$pollId, $clubId]);
        if (!$pChk->fetchColumn()) {
            ephemeralMessage('This book vote has already closed.');
        }
        $oChk = $conn->prepare("SELECT 1 FROM bookPollOptions WHERE pollId = ? AND bookId = ?");
        $oChk->execute([$pollId, $bookId]);
        if (!$oChk->fetchColumn()) {
            ephemeralMessage('That book is no longer in this vote.');
        }

        $conn->prepare("
            INSERT INTO bookPollVotes (pollId, bookId, userId)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE bookId = VALUES(bookId), createdAt = CURRENT_TIMESTAMP
        ")->execute([$pollId, $bookId, $userId]);

        // Update the Discord ballot message live with new counts!
        interactionJson([
            'type' => 7, // UPDATE_MESSAGE
            'data' => buildVoteMessagePayload($conn, $club, $pollId),
        ]);
    }

    if (preg_match('/^sb_rsvp:(\d+):(going|maybe)$/', $customId, $m)) {
        $eventId = (int) $m[1];
        $status = $m[2];
        $eStmt = $conn->prepare("SELECT * FROM clubEvents WHERE eventId = ? AND clubId = ?");
        $eStmt->execute([$eventId, $clubId]);
        $ev = $eStmt->fetch(PDO::FETCH_ASSOC);
        if (!$ev) {
            ephemeralMessage('This meeting could not be found.');
        }

        $conn->prepare("
            INSERT INTO clubEventRsvps (eventId, userId, status)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE status = VALUES(status), updatedAt = CURRENT_TIMESTAMP
        ")->execute([$eventId, $userId, $status]);

        interactionJson([
            'type' => 7, // UPDATE_MESSAGE
            'data' => buildMeetingMessagePayload($conn, $club, $ev),
        ]);
    }

    if (preg_match('/^sb_sprint_join:(\d+)$/', $customId, $m)) {
        $sprintId = (int) $m[1];
        $sStmt = $conn->prepare("SELECT * FROM readingSprints WHERE sprintId = ? AND clubId = ?");
        $sStmt->execute([$sprintId, $clubId]);
        $sprint = $sStmt->fetch(PDO::FETCH_ASSOC);
        if (!$sprint || $sprint['status'] !== 'active' || strtotime((string) $sprint['endsAt']) <= time()) {
            ephemeralMessage('This reading sprint has already ended.');
        }

        $exists = $conn->prepare("SELECT id FROM readingSprintParticipants WHERE sprintId = ? AND userId = ?");
        $exists->execute([$sprintId, $userId]);
        if ($exists->fetchColumn()) {
            $conn->prepare("DELETE FROM readingSprintParticipants WHERE sprintId = ? AND userId = ?")->execute([$sprintId, $userId]);
        } else {
            $conn->prepare("INSERT INTO readingSprintParticipants (sprintId, userId, pagesRead) VALUES (?, ?, 0)")->execute([$sprintId, $userId]);
        }

        interactionJson([
            'type' => 7, // UPDATE_MESSAGE
            'data' => buildSprintDiscordPayload($conn, $club, $sprint),
        ]);
    }

    if (preg_match('/^sb_reading_role:(\d+)$/', $customId, $m)) {
        $curBook = $conn->query("SELECT * FROM books WHERE clubId = $clubId AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $currentlyOpted = false;
        if ($curBook) {
            $chk = $conn->prepare("SELECT optedInRole FROM userBookProgress WHERE bookId = ? AND userId = ?");
            $chk->execute([(int) $curBook['bookId'], $userId]);
            $currentlyOpted = ((int) $chk->fetchColumn() === 1);
        }
        $nextOpt = !$currentlyOpted;
        $roleRes = discordToggleReadingRole($club, $discordUid, $nextOpt);
        if (!$roleRes['ok']) {
            ephemeralMessage('⚠️ Could not update your Currently Reading role: ' . ($roleRes['error'] ?: 'Check Bot Manage Roles permission & Reading Role ID.'));
        }
        if ($curBook) {
            $conn->prepare("
                INSERT INTO userBookProgress (clubId, bookId, userId, status, optedInRole)
                VALUES (?, ?, ?, 'reading', ?)
                ON DUPLICATE KEY UPDATE optedInRole = VALUES(optedInRole)
            ")->execute([$clubId, (int) $curBook['bookId'], $userId, $nextOpt ? 1 : 0]);
        }
        ephemeralMessage($nextOpt
            ? "📖 Added the **Currently Reading** role! You'll be pinged for chapter discussions."
            : "👋 Removed the **Currently Reading** role. You can opt back in anytime!");
    }

    ephemeralMessage('Unsupported button interaction.');
}

interactionJson(['error' => 'Unsupported interaction type'], 400);
