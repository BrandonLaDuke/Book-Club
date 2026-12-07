<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/dbh.inc.php';
require_once __DIR__ . '/../includes/club-context.inc.php';
require_once __DIR__ . '/../includes/discord.inc.php';
require_once __DIR__ . '/../includes/automod.inc.php';

function jsonResponse(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload);
    exit();
}

function getJsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function isLocalhostRequest(): bool {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return in_array($host, ['localhost', '127.0.0.1'], true)
        || str_starts_with($host, 'localhost:')
        || str_starts_with($host, '127.0.0.1:');
}

function formatDisplayName(array $u): string {
    $pref = $u['displayPreference'] ?? 'username';
    $full = trim(($u['firstName'] ?? '') . ' ' . ($u['lastName'] ?? ''));
    if ($pref === 'name' && $full !== '') {
        return $full;
    }
    return $u['uidUsers'] ?? 'Member';
}

function normalizeAvatar(?string $url): string {
    if (!$url || trim($url) === '') {
        return 'img/pic.png';
    }
    return $url;
}

function normalizeBookCover(?string $url): string {
    $v = trim((string) ($url ?? ''));
    if ($v === '' || $v === 'img/books.jpg') {
        return 'img/book-placeholder.svg';
    }
    return $v;
}

function sanitizeClubIconValue(?string $val): string {
    $v = trim((string) $val);
    if ($v === '') {
        return '';
    }
    if (preg_match('/^icon:[a-z0-9_]{2,40}$/', $v)) {
        return $v;
    }
    return '';
}

function normalizeHttpUrl(string $raw): string {
    $v = trim($raw);
    if ($v === '') {
        return '';
    }
    if (!preg_match('#^[a-zA-Z][a-zA-Z0-9+\-.]*://#', $v)) {
        $v = 'https://' . $v;
    }
    if (!filter_var($v, FILTER_VALIDATE_URL)) {
        return '';
    }
    $scheme = strtolower((string) parse_url($v, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true) ? $v : '';
}

function parseProfileLinks(array $profile): array {
    $decoded = !empty($profile['profileLinks']) ? json_decode((string) $profile['profileLinks'], true) : [];
    if (!is_array($decoded)) {
        $decoded = [];
    }

    $reading = [
        'goodreads'  => (string) ($decoded['reading']['goodreads'] ?? ($profile['goodreads'] ?? '')),
        'ao3'        => (string) ($decoded['reading']['ao3'] ?? ''),
        'wattpad'    => (string) ($decoded['reading']['wattpad'] ?? ''),
        'webtoon'    => (string) ($decoded['reading']['webtoon'] ?? ''),
        'storygraph' => (string) ($decoded['reading']['storygraph'] ?? ''),
        'royalroad'  => (string) ($decoded['reading']['royalroad'] ?? ''),
    ];

    $social = [
        'instagram' => (string) ($decoded['social']['instagram'] ?? ''),
        'tiktok'    => (string) ($decoded['social']['tiktok'] ?? ''),
        'twitter'   => (string) ($decoded['social']['twitter'] ?? ''),
        'bluesky'   => (string) ($decoded['social']['bluesky'] ?? ''),
        'youtube'   => (string) ($decoded['social']['youtube'] ?? ''),
        'discord'   => (string) ($decoded['social']['discord'] ?? ''),
    ];

    $websites = [];
    if (!empty($decoded['websites']) && is_array($decoded['websites'])) {
        foreach ($decoded['websites'] as $w) {
            if (is_array($w) && !empty($w['url'])) {
                $websites[] = [
                    'label' => trim((string) ($w['label'] ?? 'Website')) ?: 'Website',
                    'url'   => (string) $w['url'],
                ];
            }
        }
    } elseif (!empty($profile['website'])) {
        $websites[] = [
            'label' => 'Website',
            'url'   => (string) $profile['website'],
        ];
    }

    return [
        'reading'  => $reading,
        'social'   => $social,
        'websites' => $websites,
    ];
}

function parseProfileTags(array $profile): array {
    $decoded = !empty($profile['profileTags']) ? json_decode((string) $profile['profileTags'], true) : [];
    if (!is_array($decoded)) {
        $decoded = [];
    }
    $cleanList = function ($arr, int $maxItems, int $maxLen = 36): array {
        if (!is_array($arr)) return [];
        $out = [];
        foreach ($arr as $v) {
            if (!is_string($v)) continue;
            $s = substr(trim($v), 0, $maxLen);
            if ($s !== '' && !in_array($s, $out, true)) {
                $out[] = $s;
                if (count($out) >= $maxItems) break;
            }
        }
        return $out;
    };

    return [
        'genres'       => $cleanList($decoded['genres'] ?? [], 10, 32),
        'formats'      => $cleanList($decoded['formats'] ?? [], 8, 32),
        'vibes'        => $cleanList($decoded['vibes'] ?? [], 6, 32),
        'customTags'   => $cleanList($decoded['customTags'] ?? [], 5, 32),
        'personalRead' => substr(trim((string) ($decoded['personalRead'] ?? '')), 0, 100),
    ];
}

function fetchExternalJson(string $url): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['User-Agent: SpinelessBoundBookClub/1.0']);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw !== false && $code >= 200 && $code < 300) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout' => 6,
            'header' => "User-Agent: SpinelessBoundBookClub/1.0\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function isPublicExternalUrl(string $url): bool {
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower($parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }
    $host = strtolower($parts['host']);
    if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
        return false;
    }
    $ip = gethostbyname($host);
    if ($ip === $host && !filter_var($host, FILTER_VALIDATE_IP)) {
        return false;
    }
    return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

function detectOnlineWorkPlatform(string $url): array {
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host);

    if (str_contains($host, 'archiveofourown.org') || str_contains($host, 'ao3.org')) {
        return ['platform' => 'ao3', 'label' => 'AO3', 'workType' => 'fanfic'];
    }
    if (str_contains($host, 'fanfiction.net')) {
        return ['platform' => 'ffn', 'label' => 'FanFiction.net', 'workType' => 'fanfic'];
    }
    if (str_contains($host, 'webtoons.com')) {
        return ['platform' => 'webtoon', 'label' => 'Webtoon', 'workType' => 'webtoon'];
    }
    if (str_contains($host, 'tapas.io')) {
        return ['platform' => 'tapas', 'label' => 'Tapas', 'workType' => 'webtoon'];
    }
    if (str_contains($host, 'wattpad.com')) {
        return ['platform' => 'wattpad', 'label' => 'Wattpad', 'workType' => 'webnovel'];
    }
    if (str_contains($host, 'royalroad.com')) {
        return ['platform' => 'royalroad', 'label' => 'Royal Road', 'workType' => 'webnovel'];
    }
    if (str_contains($host, 'scribblehub.com')) {
        return ['platform' => 'scribblehub', 'label' => 'Scribble Hub', 'workType' => 'webnovel'];
    }
    if (str_contains($host, 'spacebattles.com') || str_contains($host, 'sufficientvelocity.com')) {
        return ['platform' => 'forum', 'label' => 'Web Fiction', 'workType' => 'fanfic'];
    }
    return ['platform' => 'online', 'label' => 'Online Work', 'workType' => 'online'];
}

function fetchExternalHtml(string $url): ?string {
    if (!isPublicExternalUrl($url)) {
        return null;
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 4);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_ENCODING, '');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: en-US,en;q=0.9',
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw !== false && $code >= 200 && $code < 300) {
            return strlen($raw) > 1500000 ? substr($raw, 0, 1500000) : $raw;
        }
        return null;
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout' => 8,
            'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\nAccept: text/html\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx, 0, 1500000);
    return $raw !== false ? $raw : null;
}

function resolveRelativeUrl(string $candidate, string $baseUrl): string {
    $c = trim($candidate);
    if ($c === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $c)) {
        return $c;
    }
    $parts = parse_url($baseUrl);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }
    if (str_starts_with($c, '//')) {
        return $parts['scheme'] . ':' . $c;
    }
    if (str_starts_with($c, '/')) {
        return $parts['scheme'] . '://' . $parts['host'] . $c;
    }
    return '';
}

function cleanTextWhitespace(string $s): string {
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function extractOnlineWorkMetadata(string $html, string $url, array $platformInfo): array {
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $xp = new DOMXPath($dom);

    $getMeta = function (string $key) use ($xp): string {
        $nodes = $xp->query("//meta[@property='$key']/@content | //meta[@name='$key']/@content");
        if ($nodes && $nodes->length > 0) {
            return cleanTextWhitespace((string) $nodes->item(0)->nodeValue);
        }
        return '';
    };

    $title = $getMeta('og:title') ?: $getMeta('twitter:title');
    $author = $getMeta('author') ?: $getMeta('book:author') ?: $getMeta('books:author') ?: $getMeta('com-linewebtoon:webtoon:author');
    $description = $getMeta('og:description') ?: $getMeta('twitter:description') ?: $getMeta('description');
    $coverUrl = $getMeta('og:image') ?: $getMeta('twitter:image');

    // Parse JSON-LD structured data if present
    $ldNodes = $xp->query('//script[@type="application/ld+json"]');
    if ($ldNodes) {
        foreach ($ldNodes as $node) {
            $decoded = json_decode((string) $node->textContent, true);
            if (!is_array($decoded)) continue;
            $items = isset($decoded['@graph']) && is_array($decoded['@graph']) ? $decoded['@graph'] : [$decoded];
            foreach ($items as $item) {
                if (!is_array($item)) continue;
                if ($title === '' && !empty($item['name']) && is_string($item['name'])) {
                    $title = cleanTextWhitespace($item['name']);
                }
                if ($author === '' && !empty($item['author'])) {
                    if (is_string($item['author'])) {
                        $author = cleanTextWhitespace($item['author']);
                    } elseif (is_array($item['author'])) {
                        if (!empty($item['author']['name'])) {
                            $author = cleanTextWhitespace((string) $item['author']['name']);
                        } elseif (!empty($item['author'][0]['name'])) {
                            $author = cleanTextWhitespace((string) $item['author'][0]['name']);
                        }
                    }
                }
                if ($description === '' && !empty($item['description']) && is_string($item['description'])) {
                    $description = cleanTextWhitespace($item['description']);
                }
                if ($coverUrl === '' && !empty($item['image'])) {
                    if (is_string($item['image'])) {
                        $coverUrl = trim($item['image']);
                    } elseif (is_array($item['image']) && !empty($item['image']['url'])) {
                        $coverUrl = trim((string) $item['image']['url']);
                    }
                }
            }
        }
    }

    $pageTitleNodes = $xp->query('//title');
    $pageTitle = ($pageTitleNodes && $pageTitleNodes->length > 0)
        ? cleanTextWhitespace((string) $pageTitleNodes->item(0)->textContent)
        : '';

    $platform = $platformInfo['platform'];

    // Platform-specific DOM extraction
    if ($platform === 'ao3') {
        $h2 = $xp->query('//h2[contains(concat(" ", normalize-space(@class), " "), " title ")]');
        if ($h2 && $h2->length > 0) {
            $t = cleanTextWhitespace((string) $h2->item(0)->textContent);
            if ($t !== '') $title = $t;
        }
        $authNodes = $xp->query('//a[@rel="author"]');
        if ($authNodes && $authNodes->length > 0) {
            $names = [];
            foreach ($authNodes as $an) {
                $n = cleanTextWhitespace((string) $an->textContent);
                if ($n !== '' && !in_array($n, $names, true)) {
                    $names[] = $n;
                }
            }
            if (!empty($names)) {
                $author = implode(', ', $names);
            }
        } elseif ($author === '') {
            $byline = $xp->query('//h3[contains(concat(" ", normalize-space(@class), " "), " byline ")]');
            if ($byline && $byline->length > 0) {
                $author = cleanTextWhitespace((string) $byline->item(0)->textContent);
            }
        }
        $sumNodes = $xp->query('//div[contains(@class, "summary")]//blockquote[contains(@class, "userstuff")]');
        if ($sumNodes && $sumNodes->length > 0) {
            $s = cleanTextWhitespace((string) $sumNodes->item(0)->textContent);
            if ($s !== '') $description = $s;
        }
        // Fallback parse from AO3 <title>: "Work Title - Author - Fandom [Archive of Our Own]"
        if (($title === '' || $author === '') && preg_match('/^(.+?)\s+-\s+(.+?)\s+-\s+.+?\[Archive of Our Own\]/i', $pageTitle, $m)) {
            if ($title === '') $title = cleanTextWhitespace($m[1]);
            if ($author === '') $author = cleanTextWhitespace($m[2]);
        }
    } elseif ($platform === 'webtoon') {
        $subj = $xp->query('//h1[contains(@class, "subj")]');
        if ($subj && $subj->length > 0) {
            $t = cleanTextWhitespace((string) $subj->item(0)->textContent);
            if ($t !== '') $title = $t;
        }
        if ($author === '') {
            $authEl = $xp->query('//*[contains(@class, "author_area")] | //span[contains(@class, "author")]');
            if ($authEl && $authEl->length > 0) {
                $a = cleanTextWhitespace((string) $authEl->item(0)->textContent);
                $a = trim((string) preg_replace('/\bauthor info\b/i', '', $a));
                if ($a !== '') $author = $a;
            }
        }
        $sumEl = $xp->query('//p[contains(@class, "summary")]');
        if ($sumEl && $sumEl->length > 0) {
            $s = cleanTextWhitespace((string) $sumEl->item(0)->textContent);
            if ($s !== '') $description = $s;
        }
    } elseif ($platform === 'royalroad') {
        $h1 = $xp->query('//h1');
        if ($h1 && $h1->length > 0) {
            $t = cleanTextWhitespace((string) $h1->item(0)->textContent);
            if ($t !== '') $title = $t;
        }
        if ($author === '') {
            $authEl = $xp->query('//h4//a');
            if ($authEl && $authEl->length > 0) {
                $author = cleanTextWhitespace((string) $authEl->item(0)->textContent);
            }
        }
        $sumEl = $xp->query('//div[contains(@class, "description")]');
        if ($sumEl && $sumEl->length > 0) {
            $s = cleanTextWhitespace((string) $sumEl->item(0)->textContent);
            if ($s !== '') $description = $s;
        }
    } elseif ($platform === 'wattpad') {
        if ($author === '' && preg_match('/^(.+?)\s+-\s+(.+?)\s+-\s+Wattpad$/i', $pageTitle, $m)) {
            if ($title === '') $title = cleanTextWhitespace($m[1]);
            $author = cleanTextWhitespace($m[2]);
        }
    }

    if ($title === '' && $pageTitle !== '') {
        $title = $pageTitle;
    }

    // Clean common trailing site branding from titles
    $title = trim((string) preg_replace('/\s*(\||-|—|–)\s*(WEBTOON|Archive of Our Own|Wattpad|Royal Road|Tapas|FanFiction|Scribble Hub).*$/i', '', $title));
    $title = trim((string) preg_replace('/\s*\[Archive of Our Own\]$/i', '', $title));

    if (strlen($description) > 600) {
        $description = substr($description, 0, 597) . '...';
    }

    $resolvedCover = resolveRelativeUrl($coverUrl, $url);

    return [
        'title'       => $title,
        'author'      => $author,
        'description' => $description,
        'coverUrl'    => $resolvedCover,
    ];
}

function handleImageUpload(string $fieldName): ?string {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'error' => 'File upload failed.'], 400);
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        jsonResponse(['ok' => false, 'error' => 'Image must be smaller than 2 MB.'], 400);
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid image format. Use JPG, PNG, GIF, or WebP.'], 400);
    }
    $uploadDir = __DIR__ . '/../uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $fileName = uniqid('img_', true) . '.' . $ext;
    $dest = $uploadDir . '/' . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        jsonResponse(['ok' => false, 'error' => 'Could not save uploaded image.'], 500);
    }
    return 'uploads/' . $fileName;
}

function fetchCurrentUser(PDO $conn): ?array {
    if (empty($_SESSION['userId'])) {
        return null;
    }
    $stmt = $conn->prepare("
        SELECT idUsers, uidUsers, firstName, lastName, pronouns, displayPreference, onboardingComplete,
               emailUsers, altEmail, profilepic, about, program, website, goodreads,
               discordUserId, discordUsername, discordAvatar, ageConfirmedAt, termsAcceptedAt, adultConfirmedAt, admin, active, notiEmail
        FROM users
        WHERE idUsers = ?
    ");
    $stmt->execute([(int) $_SESSION['userId']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        return null;
    }
    $user['idUsers'] = (int) $user['idUsers'];
    $user['admin'] = (int) $user['admin'];
    $user['onboardingComplete'] = (int) $user['onboardingComplete'];
    $user['profilepic'] = normalizeAvatar($user['profilepic']);
    $user['displayName'] = formatDisplayName($user);
    return $user;
}

function requireAuth(PDO $conn): array {
    $user = fetchCurrentUser($conn);
    if (!$user) {
        jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
    }
    return $user;
}

function requireActiveClub(PDO $conn, array $user): array {
    $club = getActiveClub($conn, $user['idUsers']);
    if (!$club) {
        jsonResponse(['ok' => false, 'error' => 'Please join or create a book club first.'], 400);
    }
    return $club;
}

function requireAdultClubAccess(PDO $conn, array $user, array $club, array $body = []): void {
    if (!isClubAdult($club)) {
        return;
    }
    if (!empty($user['adultConfirmedAt'])) {
        return;
    }
    if (!empty($body['confirmAge18'])) {
        $conn->prepare("UPDATE users SET adultConfirmedAt = COALESCE(adultConfirmedAt, NOW()) WHERE idUsers = ?")
            ->execute([$user['idUsers']]);
        return;
    }
    jsonResponse([
        'ok' => false,
        'requiresAdultConfirm' => true,
        'clubName' => $club['clubName'] ?? 'this club',
        'error' => 'This is an 18+ mature club. Please confirm that you are at least 18 years old to join.',
    ], 400);
}

function requireAutoModText(array $club, string $text, string $label = 'message'): void {
    $res = checkClubAutoModText($club, $text, $label);
    if (!$res['allowed']) {
        jsonResponse(['ok' => false, 'autoModBlocked' => true, 'error' => $res['reason']], 400);
    }
}

function requireAutoModBook(array $club, array $book): void {
    $res = checkClubAutoModBook($club, $book);
    if (!$res['allowed']) {
        jsonResponse(['ok' => false, 'autoModBlocked' => true, 'error' => $res['reason']], 400);
    }
}

function formatRemainingDuration(int $seconds): string {
    $s = max(1, $seconds);
    $days = intdiv($s, 86400);
    $hrs = intdiv($s % 86400, 3600);
    $mins = intdiv($s % 3600, 60);
    if ($days > 0) {
        return $hrs > 0 ? "{$days}d {$hrs}h" : "{$days}d";
    }
    if ($hrs > 0) {
        return $mins > 0 ? "{$hrs}h {$mins}m" : "{$hrs}h";
    }
    return max(1, $mins) . 'm';
}

function getClubRole(PDO $conn, int $userId, int $clubId): ?string {
    if (!empty($_SESSION['admin'])) {
        return 'admin';
    }
    $stmt = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
    $stmt->execute([$clubId, $userId]);
    $role = $stmt->fetchColumn();
    return $role !== false ? (string) $role : null;
}

function canModerateTarget(string $actorRole, string $targetRole): bool {
    if ($actorRole === 'admin') {
        return in_array($targetRole, ['member', 'moderator'], true);
    }
    if ($actorRole === 'moderator') {
        return $targetRole === 'member';
    }
    return false;
}

function isUserBannedFromClub(PDO $conn, int $clubId, int $userId): bool {
    $stmt = $conn->prepare("SELECT 1 FROM clubBans WHERE clubId = ? AND userId = ? LIMIT 1");
    $stmt->execute([$clubId, $userId]);
    return (bool) $stmt->fetchColumn();
}

function getActiveTimeout(PDO $conn, int $clubId, int $userId): ?array {
    $stmt = $conn->prepare("
        SELECT timedOutUntil, timeoutReason, TIMESTAMPDIFF(SECOND, NOW(), timedOutUntil) AS remainingSeconds
        FROM clubMembers
        WHERE clubId = ? AND userId = ? AND timedOutUntil IS NOT NULL AND timedOutUntil > NOW()
        LIMIT 1
    ");
    $stmt->execute([$clubId, $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || (int) $row['remainingSeconds'] <= 0) {
        return null;
    }
    $rem = (int) $row['remainingSeconds'];
    return [
        'timedOutUntil'    => $row['timedOutUntil'],
        'reason'           => trim((string) ($row['timeoutReason'] ?? '')),
        'remainingSeconds' => $rem,
        'remainingLabel'   => formatRemainingDuration($rem),
    ];
}

function requireNotTimedOut(PDO $conn, int $clubId, int $userId): void {
    $to = getActiveTimeout($conn, $clubId, $userId);
    if ($to) {
        $reasonPart = $to['reason'] !== '' ? " Reason: {$to['reason']}." : '';
        jsonResponse([
            'ok' => false,
            'error' => "You are currently in a time out in this club ({$to['remainingLabel']} remaining).{$reasonPart} Posting, commenting, voting, and creating events are restricted until your time out ends.",
        ], 403);
    }
}

function buildBootstrap(PDO $conn): array {
    $user = fetchCurrentUser($conn);
    if (!$user) {
        return [
            'ok' => true,
            'authenticated' => false,
            'user' => null,
            'activeClub' => null,
            'activeTimeout' => null,
            'userClubs' => [],
            'unreadNotifications' => 0,
            'isLocalhost' => isLocalhostRequest(),
            'discordOAuthConfigured' => isDiscordOAuthConfigured(),
            'discordBotConfigured' => isDiscordBotConfigured(),
        ];
    }

    $userClubs = getUserClubs($conn, $user['idUsers']);
    $activeClub = getActiveClub($conn, $user['idUsers']);
    $activeTimeout = $activeClub ? getActiveTimeout($conn, (int) $activeClub['clubId'], $user['idUsers']) : null;

    $notiStmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE notiRecever = ? AND notiStatus = 1");
    $notiStmt->execute([$user['uidUsers']]);
    $unread = (int) $notiStmt->fetchColumn();

    return [
        'ok' => true,
        'authenticated' => true,
        'user' => $user,
        'activeClub' => $activeClub,
        'activeTimeout' => $activeTimeout,
        'userClubs' => $userClubs,
        'unreadNotifications' => $unread,
        'isLocalhost' => isLocalhostRequest(),
        'discordOAuthConfigured' => isDiscordOAuthConfigured(),
        'discordBotConfigured' => isDiscordBotConfigured(),
    ];
}

function parseDiscordSettings(array $club): array {
    $defaults = [
        'onNewBook'       => true,
        'onGoalUpdate'    => true,
        'onBookSuggested' => true,
        'onVoteStarted'   => true,
        'onVoteEnded'     => true,
        'onNewDiscussion' => true,
        'onNewEvent'      => true,
        'onBookComment'   => false,
        'onBookReview'    => true,
        'onSprint'        => true,
        'onNewStreamPost' => false,
        'onMemberJoined'  => true,
        'onModActions'    => true,
    ];
    if (empty($club['discordSettings'])) {
        return $defaults;
    }
    $decoded = json_decode((string) $club['discordSettings'], true);
    if (!is_array($decoded)) {
        return $defaults;
    }
    foreach ($defaults as $k => $v) {
        if (array_key_exists($k, $decoded)) {
            $defaults[$k] = (bool) $decoded[$k];
        }
    }
    return $defaults;
}

function isValidDiscordWebhook(string $url): bool {
    return (bool) preg_match('#^https://(canary\.|ptb\.)?(discord\.com|discordapp\.com)/api/webhooks/\d+/[A-Za-z0-9_\-]+#', $url);
}

function sendClubDiscordEmbed(
    array $club,
    string $eventKey,
    array $embed,
    string $content = '',
    ?string $overrideUrl = null,
    string $channelType = ''
): array {
    if ($channelType === '') {
        $channelType = match ($eventKey) {
            'onBookSuggested', 'onVoteStarted', 'onVoteEnded' => 'voting',
            'onNewDiscussion', 'onBookComment' => 'discussions',
            'onModActions' => 'modlog',
            default => 'general',
        };
    }

    $url = trim($overrideUrl !== null ? $overrideUrl : resolveClubWebhookUrl($club, $channelType));
    if ($url === '') {
        return ['sent' => false, 'httpCode' => 0, 'error' => 'No Discord webhook URL configured for this channel.'];
    }
    if (!isValidDiscordWebhook($url)) {
        return ['sent' => false, 'httpCode' => 0, 'error' => 'Invalid Discord webhook URL. It should start with https://discord.com/api/webhooks/'];
    }
    if ($eventKey !== 'force' && $eventKey !== 'reminder') {
        $settings = parseDiscordSettings($club);
        if (empty($settings[$eventKey])) {
            return ['sent' => false, 'httpCode' => 0, 'error' => 'Event disabled'];
        }
    }
    if (!function_exists('curl_init')) {
        return ['sent' => false, 'httpCode' => 0, 'error' => 'PHP cURL extension is not available.'];
    }

    // Auto-apply configured role pings when content wasn't explicitly set
    if ($content === '' && $eventKey !== 'force') {
        $cfg = parseClubDiscordConfig($club);
        $roleId = match ($eventKey) {
            'onVoteStarted', 'onVoteEnded' => $cfg['rolePings']['voteRoleId'],
            'onNewEvent'                   => $cfg['rolePings']['meetingRoleId'],
            'onNewBook', 'onGoalUpdate'    => $cfg['rolePings']['bookRoleId'],
            default                        => '',
        };
        $content = formatDiscordRolePing($roleId);
    }

    if (!isset($embed['color'])) {
        $embed['color'] = 0x1eadf0;
    }
    if (!isset($embed['timestamp'])) {
        $embed['timestamp'] = gmdate('c');
    }
    if (!isset($embed['footer'])) {
        $embed['footer'] = ['text' => ($club['clubName'] ?? 'Book Club') . ' • ' . SB_DISCORD_BOT_NAME];
    }
    if (isset($embed['thumbnail']['url']) && !preg_match('#^https?://#i', (string) $embed['thumbnail']['url'])) {
        unset($embed['thumbnail']);
    }
    if (isset($embed['url']) && !preg_match('#^https?://#i', (string) $embed['url'])) {
        unset($embed['url']);
    }

    $body = [
        'username' => SB_DISCORD_BOT_NAME,
        'embeds'   => [$embed],
    ];
    $baseUrl = detectAppBaseUrl($club);
    if ($baseUrl !== '' && !str_contains($baseUrl, 'localhost') && !str_contains($baseUrl, '127.0.0.1')) {
        $body['avatar_url'] = $baseUrl . '/icons/sb-256.png';
    }
    if ($content !== '') {
        $body['content'] = $content;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $resp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        return ['sent' => false, 'httpCode' => 0, 'error' => 'Connection error: ' . $curlErr];
    }
    if ($code >= 200 && $code < 300) {
        return ['sent' => true, 'httpCode' => $code, 'error' => ''];
    }
    return ['sent' => false, 'httpCode' => $code, 'error' => "Discord rejected webhook (HTTP $code). Check that the webhook URL is still active."];
}

function createAutomatedPost(
    PDO $conn,
    int $clubId,
    string $uidUsers,
    string $postType,
    string $postText,
    string $postImg = '',
    array $meta = []
): int {
    $ins = $conn->prepare("
        INSERT INTO posts (clubId, uidUsers, postType, postMeta, postText, postImg, yTVideo, likeNumPost)
        VALUES (?, ?, ?, ?, ?, ?, '', 0)
    ");
    $ins->execute([
        $clubId,
        $uidUsers,
        $postType,
        json_encode($meta, JSON_UNESCAPED_SLASHES),
        $postText,
        $postImg,
    ]);
    return (int) $conn->lastInsertId();
}

function enrichStreamPosts(PDO $conn, array $posts, array $user): array {
    if (empty($posts)) {
        return [];
    }

    $likeCountStmt = $conn->prepare("SELECT COUNT(*) FROM postsLikes WHERE postId = ?");
    $likedMeStmt = $conn->prepare("SELECT 1 FROM postsLikes WHERE postId = ? AND userId = ?");
    $cmtStmt = $conn->prepare("
        SELECT c.*, u.firstName, u.lastName, u.displayPreference, u.profilepic,
               (SELECT COUNT(*) FROM postCommentLikes l WHERE l.commentId = c.commentId) AS likeCount,
               (SELECT 1 FROM postCommentLikes l2 WHERE l2.commentId = c.commentId AND l2.userId = ? LIMIT 1) AS likedByMe
        FROM postComments c
        LEFT JOIN users u ON c.uidUsers = u.uidUsers
        WHERE c.postId = ?
        ORDER BY c.commentId ASC
    ");
    $pollStmt = $conn->prepare("
        SELECT p.*, TIMESTAMPDIFF(SECOND, NOW(), p.endsAt) AS remainingSeconds
        FROM bookPolls p
        WHERE p.pollId = ?
    ");
    $pollOptStmt = $conn->prepare("
        SELECT o.bookId, b.bookTitle, b.bookAuthor, b.coverArtURL,
               (SELECT COUNT(*) FROM bookPollVotes v WHERE v.pollId = o.pollId AND v.bookId = o.bookId) AS voteCount
        FROM bookPollOptions o
        INNER JOIN books b ON o.bookId = b.bookId
        WHERE o.pollId = ?
        ORDER BY voteCount DESC, o.optionId ASC
    ");
    $pollMyVoteStmt = $conn->prepare("SELECT bookId FROM bookPollVotes WHERE pollId = ? AND userId = ?");
    $evtStmt = $conn->prepare("
        SELECT e.*,
               (SELECT COUNT(*) FROM clubEventRsvps r WHERE r.eventId = e.eventId AND r.status = 'going') AS goingCount,
               (SELECT COUNT(*) FROM clubEventRsvps r WHERE r.eventId = e.eventId AND r.status = 'maybe') AS maybeCount,
               (SELECT r.status FROM clubEventRsvps r WHERE r.eventId = e.eventId AND r.userId = ? LIMIT 1) AS myRsvp
        FROM clubEvents e
        WHERE e.eventId = ?
    ");
    $memberAvatarStmt = $conn->prepare("SELECT profilepic, firstName, lastName, displayPreference, uidUsers FROM users WHERE uidUsers = ? LIMIT 1");

    foreach ($posts as &$p) {
        $pid = (int) $p['postId'];
        $cid = (int) $p['clubId'];

        $postType = trim((string) ($p['postType'] ?? 'user')) ?: 'user';
        $meta = [];
        if (!empty($p['postMeta'])) {
            $decoded = json_decode((string) $p['postMeta'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $p['postId'] = $pid;
        $p['clubId'] = $cid;
        $p['clubName'] = $p['clubName'] ?? '';
        $p['clubIcon'] = $p['clubIcon'] ?? '';
        $p['postType'] = $postType;
        $p['postMeta'] = $meta;
        $p['authorName'] = $p['uidUsers'] !== '' ? formatDisplayName($p) : ($p['clubName'] ?: 'Book Club');
        $p['authorAvatar'] = normalizeAvatar($p['profilepic'] ?? '');
        $p['isOwner'] = ($postType === 'user' && $p['uidUsers'] === $user['uidUsers']);
        $p['canDelete'] = $p['isOwner'];

        $likeCountStmt->execute([$pid]);
        $p['likeCount'] = (int) $likeCountStmt->fetchColumn();

        $likedMeStmt->execute([$pid, $user['idUsers']]);
        $p['likedByMe'] = (bool) $likedMeStmt->fetchColumn();

        $cmtStmt->execute([$user['idUsers'], $pid]);
        $p['comments'] = array_map(function ($c) {
            return [
                'commentId' => (int) $c['commentId'],
                'uidUsers' => $c['uidUsers'],
                'authorName' => formatDisplayName($c),
                'authorAvatar' => normalizeAvatar($c['profilepic']),
                'commentText' => $c['commentText'],
                'likeCount' => (int) ($c['likeCount'] ?? 0),
                'likedByMe' => !empty($c['likedByMe']),
            ];
        }, $cmtStmt->fetchAll(PDO::FETCH_ASSOC));

        // Dynamic live hydration for automated posts
        if ($postType === 'vote_started' && !empty($meta['pollId'])) {
            $pollId = (int) $meta['pollId'];
            $pollStmt->execute([$pollId]);
            if ($pollRow = $pollStmt->fetch(PDO::FETCH_ASSOC)) {
                $pollOptStmt->execute([$pollId]);
                $options = array_map(function ($o) {
                    return [
                        'bookId' => (int) $o['bookId'],
                        'bookTitle' => $o['bookTitle'],
                        'bookAuthor' => $o['bookAuthor'],
                        'coverArtURL' => normalizeBookCover($o['coverArtURL'] ?? ''),
                        'voteCount' => (int) $o['voteCount'],
                    ];
                }, $pollOptStmt->fetchAll(PDO::FETCH_ASSOC));

                $pollMyVoteStmt->execute([$pollId, $user['idUsers']]);
                $myVoteBookId = $pollMyVoteStmt->fetchColumn();

                $p['livePoll'] = [
                    'pollId' => $pollId,
                    'title' => $pollRow['title'],
                    'status' => $pollRow['status'],
                    'endsAt' => $pollRow['endsAt'],
                    'remainingSeconds' => max(0, (int) $pollRow['remainingSeconds']),
                    'totalVotes' => array_sum(array_column($options, 'voteCount')),
                    'myVoteBookId' => $myVoteBookId ? (int) $myVoteBookId : null,
                    'winnerBookId' => $pollRow['winnerBookId'] ? (int) $pollRow['winnerBookId'] : null,
                    'options' => $options,
                ];
            } else {
                $p['livePoll'] = null;
            }
        } elseif ($postType === 'event_created' && !empty($meta['eventId'])) {
            $evtStmt->execute([$user['idUsers'], (int) $meta['eventId']]);
            if ($e = $evtStmt->fetch(PDO::FETCH_ASSOC)) {
                $p['liveEvent'] = [
                    'eventId'     => (int) $e['eventId'],
                    'title'       => $e['title'],
                    'eventType'   => $e['eventType'],
                    'meetingMode' => $e['meetingMode'],
                    'meetingUrl'  => $e['meetingUrl'],
                    'location'    => $e['location'],
                    'description' => $e['description'] ?? '',
                    'startsAt'    => $e['startsAt'],
                    'endsAt'      => $e['endsAt'],
                    'goingCount'  => (int) $e['goingCount'],
                    'maybeCount'  => (int) $e['maybeCount'],
                    'myRsvp'      => $e['myRsvp'] ?: null,
                ];
            } else {
                $p['liveEvent'] = null;
            }
        } elseif ($postType === 'member_joined' && !empty($meta['joinedUid'])) {
            $memberAvatarStmt->execute([(string) $meta['joinedUid']]);
            if ($mu = $memberAvatarStmt->fetch(PDO::FETCH_ASSOC)) {
                $p['postMeta']['joinedAvatar'] = normalizeAvatar($mu['profilepic']);
                $p['postMeta']['joinedName'] = formatDisplayName($mu);
            } else {
                $p['postMeta']['joinedAvatar'] = normalizeAvatar($meta['joinedAvatar'] ?? '');
            }
        }
    }
    unset($p);

    return $posts;
}

function closePollAndSelectWinner(PDO $conn, array $club, int $pollId): ?array {
    $clubId = (int) $club['clubId'];
    $winnerStmt = $conn->prepare("
        SELECT o.bookId, b.bookTitle, b.bookAuthor, b.coverArtURL, COUNT(v.voteId) AS voteCount
        FROM bookPollOptions o
        INNER JOIN books b ON o.bookId = b.bookId
        LEFT JOIN bookPollVotes v ON v.pollId = o.pollId AND v.bookId = o.bookId
        WHERE o.pollId = ? AND b.clubId = ?
        GROUP BY o.optionId, o.bookId, b.bookTitle, b.bookAuthor, b.coverArtURL
        ORDER BY voteCount DESC, o.optionId ASC
        LIMIT 1
    ");
    $winnerStmt->execute([$pollId, $clubId]);
    $winner = $winnerStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($winner) {
        $winnerBookId = (int) $winner['bookId'];
        // Move winning book into the Reading Queue (readingStatus = 2)
        $conn->prepare("UPDATE books SET readingStatus = 2 WHERE bookId = ? AND clubId = ?")
            ->execute([$winnerBookId, $clubId]);
        $conn->prepare("UPDATE bookPolls SET status = 'closed', winnerBookId = ? WHERE pollId = ?")
            ->execute([$winnerBookId, $pollId]);

        $coverUrl = normalizeBookCover($winner['coverArtURL'] ?? '');
        createAutomatedPost(
            $conn,
            $clubId,
            '',
            'vote_ended',
            "{$winner['bookTitle']} won the book vote and was added to the Reading Queue!",
            $coverUrl,
            [
                'pollId'     => $pollId,
                'bookId'     => $winnerBookId,
                'bookTitle'  => $winner['bookTitle'],
                'bookAuthor' => $winner['bookAuthor'] ?: 'Unknown Author',
                'coverUrl'   => $coverUrl,
                'voteCount'  => (int) $winner['voteCount'],
            ]
        );

        sendClubDiscordEmbed($club, 'onVoteEnded', [
            'title'       => '🏆 Book Vote Winner Selected!',
            'description' => "**{$winner['bookTitle']}** has won the vote and been added to the Reading Queue!",
            'color'       => 0x0afb60,
            'url'         => buildAppDeepLink('library', $club),
            'thumbnail'   => ['url' => $winner['coverArtURL'] ?? ''],
            'fields'      => [
                ['name' => 'Author', 'value' => $winner['bookAuthor'] ?: 'Unknown', 'inline' => true],
                ['name' => 'Votes', 'value' => (string) $winner['voteCount'], 'inline' => true],
            ],
        ]);
    } else {
        $conn->prepare("UPDATE bookPolls SET status = 'closed' WHERE pollId = ?")
            ->execute([$pollId]);
    }

    return $winner;
}

function finalizeExpiredPolls(PDO $conn, array $club): void {
    $clubId = (int) $club['clubId'];
    $stmt = $conn->prepare("
        SELECT pollId
        FROM bookPolls
        WHERE clubId = ? AND status = 'open' AND endsAt <= NOW()
    ");
    $stmt->execute([$clubId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        closePollAndSelectWinner($conn, $club, (int) $row['pollId']);
    }
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        // ==================== AUTH & ONBOARDING ====================
        case 'bootstrap':
            jsonResponse(buildBootstrap($conn));

        case 'login': {
            $body = getJsonBody();
            $mailuid = trim($body['mailuid'] ?? '');
            $password = $body['pwd'] ?? '';
            if ($mailuid === '' || $password === '') {
                jsonResponse(['ok' => false, 'error' => 'Please enter your username/email and password.'], 400);
            }
            $stmt = $conn->prepare("SELECT * FROM users WHERE uidUsers = ? OR emailUsers = ?");
            $stmt->execute([$mailuid, $mailuid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(['ok' => false, 'error' => 'No account found with that username or email.'], 401);
            }
            if (!password_verify($password, $row['pwdUsers'])) {
                jsonResponse(['ok' => false, 'error' => 'Incorrect password.'], 401);
            }
            if ((int) $row['active'] !== 1) {
                $resp = ['ok' => false, 'error' => 'Your account is not verified yet. Please click the verification link sent to your email.'];
                if (isLocalhostRequest() && !empty($row['hash'])) {
                    $resp['devVerifyLink'] = 'verify.php?email=' . urlencode($row['emailUsers']) . '&hash=' . urlencode($row['hash']);
                }
                jsonResponse($resp, 403);
            }

            $_SESSION['userId'] = (int) $row['idUsers'];
            $_SESSION['userUid'] = $row['uidUsers'];
            $_SESSION['firstName'] = $row['firstName'];
            $_SESSION['lastName'] = $row['lastName'];
            $_SESSION['profilepic'] = normalizeAvatar($row['profilepic']);
            $_SESSION['admin'] = (int) $row['admin'];

            $conn->prepare("UPDATE users SET lastLogin = NOW() WHERE idUsers = ?")->execute([(int) $row['idUsers']]);
            jsonResponse(buildBootstrap($conn));
        }

        case 'signup': {
            $body = getJsonBody();
            $username = trim($body['uid'] ?? '');
            $email = trim($body['mail'] ?? '');
            $password = $body['pwd'] ?? '';
            $passwordRepeat = $body['pwdRepeat'] ?? '';
            $confirmAge13 = !empty($body['confirmAge13']);
            $acceptTerms = !empty($body['acceptTerms']);

            if ($username === '' || $email === '' || $password === '' || $passwordRepeat === '') {
                jsonResponse(['ok' => false, 'error' => 'Please fill in all fields.'], 400);
            }
            if (!$confirmAge13) {
                jsonResponse(['ok' => false, 'error' => 'You must confirm that you are at least 13 years old to create an account.'], 400);
            }
            if (!$acceptTerms) {
                jsonResponse(['ok' => false, 'error' => 'Please agree to the Terms of Use and Privacy Policy to continue.'], 400);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                jsonResponse(['ok' => false, 'error' => 'Please enter a valid email address.'], 400);
            }
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
                jsonResponse(['ok' => false, 'error' => 'Username can only contain letters, numbers, and underscores.'], 400);
            }
            if (strlen($password) < 6) {
                jsonResponse(['ok' => false, 'error' => 'Password must be at least 6 characters.'], 400);
            }
            if ($password !== $passwordRepeat) {
                jsonResponse(['ok' => false, 'error' => 'Passwords do not match.'], 400);
            }

            $chkUid = $conn->prepare("SELECT idUsers FROM users WHERE uidUsers = ?");
            $chkUid->execute([$username]);
            if ($chkUid->fetch()) {
                jsonResponse(['ok' => false, 'error' => 'That username is already taken.'], 409);
            }

            $chkEmail = $conn->prepare("SELECT idUsers FROM users WHERE emailUsers = ?");
            $chkEmail->execute([$email]);
            if ($chkEmail->fetch()) {
                jsonResponse(['ok' => false, 'error' => 'An account with that email already exists.'], 409);
            }

            $hash = bin2hex(random_bytes(16));
            $hashedPwd = password_hash($password, PASSWORD_DEFAULT);

            $ins = $conn->prepare("
                INSERT INTO users (uidUsers, firstName, lastName, displayPreference, onboardingComplete, emailUsers, altEmail, pwdUsers, profilepic, about, program, website, goodreads, ageConfirmedAt, termsAcceptedAt, hash, active, admin, bkgColor, textColor, coverPhotoURL, coverPhotoPosition, endpoint, notiEmail)
                VALUES (?, '', '', 'username', 0, ?, '', ?, 'img/pic.png', '', '', '', '', NOW(), NOW(), ?, 0, 0, 'inherit', 'inherit', 'img/colors.jpg', 'center', '', 1)
            ");
            $ins->execute([$username, $email, $hashedPwd, $hash]);

            $verifyLink = 'verify.php?email=' . urlencode($email) . '&hash=' . urlencode($hash);

            if (isLocalhostRequest()) {
                jsonResponse([
                    'ok' => true,
                    'message' => 'Account created! Verify your account using the localhost link below.',
                    'devVerifyLink' => $verifyLink,
                ]);
            } else {
                $subject = 'Signup Verification | Spineless Bound Book Clubs';
                $message = "Thanks for signing up!\n\nClick this link to verify your account:\nhttps://" . ($_SERVER['HTTP_HOST'] ?? 'spinelessbound.com') . '/' . $verifyLink;
                @mail($email, $subject, $message, "From: noreply@spinelessbound.com\r\n");
                jsonResponse([
                    'ok' => true,
                    'message' => 'Account created! Please check your email and click the verification link.',
                ]);
            }
        }

        case 'logout': {
            $_SESSION = [];
            session_destroy();
            jsonResponse(['ok' => true]);
        }

        case 'complete_onboarding': {
            $user = requireAuth($conn);
            $displayPref = ($_POST['displayPreference'] ?? 'username') === 'name' ? 'name' : 'username';
            $firstName = trim($_POST['firstName'] ?? '');
            $lastName = trim($_POST['lastName'] ?? '');
            $pronouns = substr(trim((string) ($_POST['pronouns'] ?? '')), 0, 60);
            $about = trim($_POST['about'] ?? '');

            if ($displayPref === 'name' && $firstName === '') {
                jsonResponse(['ok' => false, 'error' => 'Please enter your first name if you choose to display your real name.'], 400);
            }
            if (empty($user['ageConfirmedAt']) && empty($_POST['confirmAge13'])) {
                jsonResponse(['ok' => false, 'error' => 'You must confirm that you are at least 13 years old and agree to the Terms of Use & Privacy Policy.'], 400);
            }

            $uploadedPic = handleImageUpload('profilepic');
            $profilePic = $uploadedPic ?? $user['profilepic'];

            $upd = $conn->prepare("
                UPDATE users
                SET displayPreference = ?, firstName = ?, lastName = ?, pronouns = ?, about = ?, profilepic = ?,
                    ageConfirmedAt = COALESCE(ageConfirmedAt, NOW()),
                    termsAcceptedAt = COALESCE(termsAcceptedAt, NOW()),
                    onboardingComplete = 1
                WHERE idUsers = ?
            ");
            $upd->execute([$displayPref, $firstName, $lastName, $pronouns, $about, $profilePic, $user['idUsers']]);

            $_SESSION['firstName'] = $firstName;
            $_SESSION['lastName'] = $lastName;
            $_SESSION['profilepic'] = $profilePic;

            jsonResponse(buildBootstrap($conn));
        }

        // ==================== CLUBS ====================
        case 'clubs_list': {
            $user = requireAuth($conn);
            $myClubs = getUserClubs($conn, $user['idUsers']);
            $myIds = array_map(fn($c) => (int) $c['clubId'], $myClubs);

            $reqStmt = $conn->prepare("SELECT clubId, status FROM clubJoinRequests WHERE userId = ?");
            $reqStmt->execute([$user['idUsers']]);
            $myRequests = [];
            foreach ($reqStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $myRequests[(int) $r['clubId']] = $r['status'];
            }

            $banStmt = $conn->prepare("SELECT clubId FROM clubBans WHERE userId = ?");
            $banStmt->execute([$user['idUsers']]);
            $myBans = array_map('intval', $banStmt->fetchAll(PDO::FETCH_COLUMN));

            $all = $conn->query("
                SELECT c.clubId, c.clubName, c.clubSlug, c.clubDescription, c.isPrivate, c.isAdult, c.discordInviteUrl, c.discordServerId, c.discordConfig, c.clubIcon,
                       (SELECT COUNT(*) FROM clubMembers cm WHERE cm.clubId = c.clubId) AS memberCount
                FROM clubs c
                ORDER BY c.clubName ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $discover = [];
            foreach ($all as $c) {
                $cid = (int) $c['clubId'];
                if (!in_array($cid, $myIds, true)) {
                    $clubDiscordCfg = parseClubDiscordConfig($c);
                    $canDiscordGate = (int) $c['isPrivate'] === 1
                        && !empty($clubDiscordCfg['oauthServerGate'])
                        && !empty($c['discordServerId'])
                        && !empty($user['discordUserId'])
                        && !in_array($cid, $myBans, true)
                        && discordCheckUserInGuild((string) $c['discordServerId'], (string) $user['discordUserId']);
                    $c['clubId'] = $cid;
                    $c['isPrivate'] = (int) $c['isPrivate'];
                    $c['isAdult'] = (int) ($c['isAdult'] ?? 0);
                    $c['memberCount'] = (int) $c['memberCount'];
                    $c['requestStatus'] = $myRequests[$cid] ?? null;
                    $c['isBanned'] = in_array($cid, $myBans, true);
                    $c['canJoinViaDiscord'] = $canDiscordGate;
                    $c['hasDiscordGate'] = (int) $c['isPrivate'] === 1 && !empty($clubDiscordCfg['oauthServerGate']) && !empty($c['discordServerId']);
                    unset($c['discordConfig']);
                    $discover[] = $c;
                }
            }

            jsonResponse([
                'ok' => true,
                'myClubs' => $myClubs,
                'discoverClubs' => $discover,
            ]);
        }

        case 'club_create': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubName = trim($body['clubName'] ?? '');
            $clubDescription = trim($body['clubDescription'] ?? '');
            $isPrivate = !empty($body['isPrivate']) ? 1 : 0;
            $isAdult = !empty($body['isAdult']) ? 1 : 0;
            $discordInviteUrl = trim($body['discordInviteUrl'] ?? '');
            $discordServerId = trim($body['discordServerId'] ?? '');
            $uploadedIcon = handleImageUpload('clubIconFile');
            $clubIcon = $uploadedIcon ?? sanitizeClubIconValue($body['clubIcon'] ?? '');

            if ($clubName === '' || strlen($clubName) > 100) {
                jsonResponse(['ok' => false, 'error' => 'Club name is required (max 100 characters).'], 400);
            }
            if ($isAdult === 1) {
                $isPrivate = 1; // 18+ clubs must always be private
                requireAdultClubAccess($conn, $user, ['isAdult' => 1, 'clubName' => $clubName], $body);
            } else {
                requireAutoModText(['isAdult' => 0], $clubName . ' ' . $clubDescription, 'club name or description');
            }

            $chk = $conn->prepare("SELECT clubId FROM clubs WHERE LOWER(clubName) = LOWER(?)");
            $chk->execute([$clubName]);
            if ($chk->fetch()) {
                jsonResponse(['ok' => false, 'error' => 'A book club with that name already exists.'], 409);
            }

            $baseSlug = slugifyClubName($clubName);
            $slug = $baseSlug;
            $i = 1;
            $slugChk = $conn->prepare("SELECT clubId FROM clubs WHERE clubSlug = ?");
            while (true) {
                $slugChk->execute([$slug]);
                if (!$slugChk->fetch()) break;
                $slug = $baseSlug . '-' . $i++;
            }

            $inviteCode = generateInviteCode();
            $codeChk = $conn->prepare("SELECT clubId FROM clubs WHERE inviteCode = ?");
            while (true) {
                $codeChk->execute([$inviteCode]);
                if (!$codeChk->fetch()) break;
                $inviteCode = generateInviteCode();
            }

            $ins = $conn->prepare("
                INSERT INTO clubs (clubName, clubSlug, clubDescription, isPrivate, isAdult, inviteCode, discordInviteUrl, discordServerId, clubIcon, createdBy)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$clubName, $slug, $clubDescription, $isPrivate, $isAdult, $inviteCode, $discordInviteUrl, $discordServerId, $clubIcon, $user['idUsers']]);
            $newId = (int) $conn->lastInsertId();

            $conn->prepare("INSERT INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'admin')")
                ->execute([$newId, $user['idUsers']]);

            $_SESSION['activeClubId'] = $newId;
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_switch': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubId = (int) ($body['clubId'] ?? 0);

            $stmt = $conn->prepare("SELECT clubId FROM clubMembers WHERE clubId = ? AND userId = ?");
            $stmt->execute([$clubId, $user['idUsers']]);
            if (!$stmt->fetch()) {
                jsonResponse(['ok' => false, 'error' => 'You are not a member of that club.'], 403);
            }
            $_SESSION['activeClubId'] = $clubId;
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_join_public': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubId = (int) ($body['clubId'] ?? 0);

            $stmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ?");
            $stmt->execute([$clubId]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                jsonResponse(['ok' => false, 'error' => 'Club not found.'], 404);
            }
            if (isUserBannedFromClub($conn, $clubId, $user['idUsers'])) {
                jsonResponse(['ok' => false, 'error' => 'You are banned from this club.'], 403);
            }
            if ((int) $club['isPrivate'] === 1 || isClubAdult($club)) {
                jsonResponse(['ok' => false, 'error' => 'This club is private (18+ clubs cannot be public). Use an invite code or request to join.'], 403);
            }
            requireAdultClubAccess($conn, $user, $club, $body);
            $insMem = $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')");
            $insMem->execute([$clubId, $user['idUsers']]);
            $_SESSION['activeClubId'] = $clubId;
            if ($insMem->rowCount() > 0) {
                createAutomatedPost(
                    $conn,
                    $clubId,
                    $user['uidUsers'],
                    'member_joined',
                    "Welcome {$user['displayName']} to {$club['clubName']}!",
                    $user['profilepic'],
                    [
                        'joinedUid'    => $user['uidUsers'],
                        'joinedName'   => $user['displayName'],
                        'joinedAvatar' => $user['profilepic'],
                    ]
                );
                sendClubDiscordEmbed($club, 'onMemberJoined', [
                    'title'       => '👋 New Club Member!',
                    'description' => "**{$user['displayName']}** just joined **{$club['clubName']}**!",
                    'color'       => 0x0afb60,
                ]);
            }
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_join_code': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $code = strtoupper(trim($body['inviteCode'] ?? ''));
            if ($code === '') {
                jsonResponse(['ok' => false, 'error' => 'Please enter an invite code.'], 400);
            }
            $stmt = $conn->prepare("SELECT * FROM clubs WHERE UPPER(inviteCode) = ?");
            $stmt->execute([$code]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                jsonResponse(['ok' => false, 'error' => 'Invalid invite code.'], 404);
            }
            $clubId = (int) $club['clubId'];
            if (isUserBannedFromClub($conn, $clubId, $user['idUsers'])) {
                jsonResponse(['ok' => false, 'error' => 'You are banned from this club.'], 403);
            }
            requireAdultClubAccess($conn, $user, $club, $body);
            $insMem = $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')");
            $insMem->execute([$clubId, $user['idUsers']]);
            $conn->prepare("DELETE FROM clubJoinRequests WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $user['idUsers']]);
            $_SESSION['activeClubId'] = $clubId;
            if ($insMem->rowCount() > 0) {
                createAutomatedPost(
                    $conn,
                    $clubId,
                    $user['uidUsers'],
                    'member_joined',
                    "Welcome {$user['displayName']} to {$club['clubName']}!",
                    $user['profilepic'],
                    [
                        'joinedUid'    => $user['uidUsers'],
                        'joinedName'   => $user['displayName'],
                        'joinedAvatar' => $user['profilepic'],
                    ]
                );
                sendClubDiscordEmbed($club, 'onMemberJoined', [
                    'title'       => '👋 New Club Member!',
                    'description' => "**{$user['displayName']}** joined **{$club['clubName']}** via invite code!",
                    'color'       => 0x0afb60,
                ]);
            }
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_join_discord_gate': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubId = (int) ($body['clubId'] ?? 0);

            if (empty($user['discordUserId'])) {
                jsonResponse(['ok' => false, 'error' => 'Link your Discord account on your Profile page first.'], 400);
            }
            $stmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ?");
            $stmt->execute([$clubId]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                jsonResponse(['ok' => false, 'error' => 'Club not found.'], 404);
            }
            if (isUserBannedFromClub($conn, $clubId, $user['idUsers'])) {
                jsonResponse(['ok' => false, 'error' => 'You are banned from this club.'], 403);
            }
            $cfg = parseClubDiscordConfig($club);
            $guildId = trim((string) ($club['discordServerId'] ?? ''));
            if (empty($cfg['oauthServerGate']) || $guildId === '') {
                jsonResponse(['ok' => false, 'error' => 'Discord Server auto-join is not enabled for this club.'], 403);
            }
            if (!discordCheckUserInGuild($guildId, (string) $user['discordUserId'])) {
                jsonResponse(['ok' => false, 'error' => 'Could not verify your membership in this club\'s Discord server. Re-link Discord if you just joined the server.'], 403);
            }
            requireAdultClubAccess($conn, $user, $club, $body);

            $insMem = $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')");
            $insMem->execute([$clubId, $user['idUsers']]);
            $conn->prepare("DELETE FROM clubJoinRequests WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $user['idUsers']]);
            $_SESSION['activeClubId'] = $clubId;
            if ($insMem->rowCount() > 0) {
                createAutomatedPost(
                    $conn,
                    $clubId,
                    $user['uidUsers'],
                    'member_joined',
                    "Welcome {$user['displayName']} to {$club['clubName']}!",
                    $user['profilepic'],
                    [
                        'joinedUid'    => $user['uidUsers'],
                        'joinedName'   => $user['displayName'],
                        'joinedAvatar' => $user['profilepic'],
                    ]
                );
                sendClubDiscordEmbed($club, 'onMemberJoined', [
                    'title'       => '👋 New Club Member (via Discord)!',
                    'description' => "**{$user['displayName']}** joined **{$club['clubName']}** using verified Discord server access!",
                    'color'       => 0x0afb60,
                    'url'         => buildAppDeepLink('club', $club),
                ]);
            }
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_request_join': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubId = (int) ($body['clubId'] ?? 0);

            $stmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ?");
            $stmt->execute([$clubId]);
            $reqClub = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$reqClub) {
                jsonResponse(['ok' => false, 'error' => 'Club not found.'], 404);
            }
            if (isUserBannedFromClub($conn, $clubId, $user['idUsers'])) {
                jsonResponse(['ok' => false, 'error' => 'You are banned from this club.'], 403);
            }
            requireAdultClubAccess($conn, $user, $reqClub, $body);
            $conn->prepare("
                INSERT INTO clubJoinRequests (clubId, userId, status)
                VALUES (?, ?, 'pending')
                ON DUPLICATE KEY UPDATE status = 'pending', createdAt = CURRENT_TIMESTAMP
            ")->execute([$clubId, $user['idUsers']]);
            jsonResponse(['ok' => true, 'message' => 'Join request sent to the club admin.']);
        }

        case 'club_handle_request': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $requestId = (int) ($body['requestId'] ?? 0);
            $decision = ($body['decision'] ?? '') === 'approve' ? 'approve' : 'reject';

            $stmt = $conn->prepare("SELECT * FROM clubJoinRequests WHERE requestId = ?");
            $stmt->execute([$requestId]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) {
                jsonResponse(['ok' => false, 'error' => 'Request not found.'], 404);
            }
            $clubId = (int) $req['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized.'], 403);
            }
            if ($decision === 'approve') {
                if (isUserBannedFromClub($conn, $clubId, (int) $req['userId'])) {
                    jsonResponse(['ok' => false, 'error' => 'This user is banned from the club. Unban them first before approving.'], 400);
                }
                $insMem = $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')");
                $insMem->execute([$clubId, (int) $req['userId']]);
                $conn->prepare("UPDATE clubJoinRequests SET status = 'approved' WHERE requestId = ?")
                    ->execute([$requestId]);
                if ($insMem->rowCount() > 0) {
                    $uStmt = $conn->prepare("SELECT uidUsers, firstName, lastName, displayPreference, profilepic FROM users WHERE idUsers = ?");
                    $uStmt->execute([(int) $req['userId']]);
                    $joinedUser = $uStmt->fetch(PDO::FETCH_ASSOC);
                    $cStmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ?");
                    $cStmt->execute([$clubId]);
                    $targetClub = $cStmt->fetch(PDO::FETCH_ASSOC);
                    if ($joinedUser && $targetClub) {
                        $jName = formatDisplayName($joinedUser);
                        $jAvatar = normalizeAvatar($joinedUser['profilepic']);
                        createAutomatedPost(
                            $conn,
                            $clubId,
                            $joinedUser['uidUsers'],
                            'member_joined',
                            "Welcome {$jName} to {$targetClub['clubName']}!",
                            $jAvatar,
                            [
                                'joinedUid'    => $joinedUser['uidUsers'],
                                'joinedName'   => $jName,
                                'joinedAvatar' => $jAvatar,
                            ]
                        );
                        sendClubDiscordEmbed($targetClub, 'onMemberJoined', [
                            'title'       => '👋 New Club Member!',
                            'description' => "**{$jName}** was approved and joined **{$targetClub['clubName']}**!",
                            'color'       => 0x0afb60,
                        ]);
                    }
                }
            } else {
                $conn->prepare("UPDATE clubJoinRequests SET status = 'rejected' WHERE requestId = ?")
                    ->execute([$requestId]);
            }
            jsonResponse(['ok' => true]);
        }

        case 'club_leave': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubId = (int) ($body['clubId'] ?? 0);

            $roleStmt = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
            $roleStmt->execute([$clubId, $user['idUsers']]);
            $mem = $roleStmt->fetch(PDO::FETCH_ASSOC);
            if ($mem && $mem['role'] === 'admin') {
                $adminCountStmt = $conn->prepare("SELECT COUNT(*) FROM clubMembers WHERE clubId = ? AND role = 'admin'");
                $adminCountStmt->execute([$clubId]);
                $admins = (int) $adminCountStmt->fetchColumn();
                if ($admins <= 1) {
                    jsonResponse([
                        'ok' => false,
                        'error' => 'You are the only admin. Assign another admin before leaving, or delete the club in Admin Settings.',
                    ], 400);
                }
            }
            $conn->prepare("DELETE FROM clubMembers WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $user['idUsers']]);
            if (isset($_SESSION['activeClubId']) && (int) $_SESSION['activeClubId'] === $clubId) {
                unset($_SESSION['activeClubId']);
            }
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_delete': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];

            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can delete a club.'], 403);
            }

            $body = getJsonBody();
            $confirmName = trim((string) ($body['confirmName'] ?? ''));
            if (strcasecmp($confirmName, $club['clubName']) !== 0) {
                jsonResponse(['ok' => false, 'error' => 'Club name confirmation did not match.'], 400);
            }

            try {
                $conn->beginTransaction();

                // Events & RSVPs
                $conn->prepare("DELETE FROM clubEventRsvps WHERE eventId IN (SELECT eventId FROM clubEvents WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM clubEvents WHERE clubId = ?")->execute([$clubId]);

                // Book Polls
                $conn->prepare("DELETE FROM bookPollVotes WHERE pollId IN (SELECT pollId FROM bookPolls WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM bookPollOptions WHERE pollId IN (SELECT pollId FROM bookPolls WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM bookPolls WHERE clubId = ?")->execute([$clubId]);

                // Books, Comments & Ratings
                $conn->prepare("DELETE FROM booksComments WHERE bookId IN (SELECT bookId FROM books WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM bookRatings WHERE bookId IN (SELECT bookId FROM books WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM books WHERE clubId = ?")->execute([$clubId]);

                // Stream Posts, Comments, Likes & Following
                $conn->prepare("DELETE FROM postCommentLikes WHERE commentId IN (SELECT commentId FROM postComments WHERE postId IN (SELECT postId FROM posts WHERE clubId = ?))")->execute([$clubId]);
                $conn->prepare("DELETE FROM postComments WHERE postId IN (SELECT postId FROM posts WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM postsLikes WHERE postId IN (SELECT postId FROM posts WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM postFollowing WHERE postId IN (SELECT postId FROM posts WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM posts WHERE clubId = ?")->execute([$clubId]);

                // Discussion Board Threads, Replies & Votes
                $conn->prepare("DELETE FROM discussionVotes WHERE targetType = 'reply' AND targetId IN (SELECT r.replyId FROM discussionReplies r INNER JOIN discussionThreads t ON r.threadId = t.threadId WHERE t.clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM discussionVotes WHERE targetType = 'thread' AND targetId IN (SELECT threadId FROM discussionThreads WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM discussionReplies WHERE threadId IN (SELECT threadId FROM discussionThreads WHERE clubId = ?)")->execute([$clubId]);
                $conn->prepare("DELETE FROM discussionThreads WHERE clubId = ?")->execute([$clubId]);

                // Club Requests, Bans, Members, and Club record
                $conn->prepare("DELETE FROM clubJoinRequests WHERE clubId = ?")->execute([$clubId]);
                $conn->prepare("DELETE FROM clubBans WHERE clubId = ?")->execute([$clubId]);
                $conn->prepare("DELETE FROM clubMembers WHERE clubId = ?")->execute([$clubId]);
                $conn->prepare("DELETE FROM clubs WHERE clubId = ?")->execute([$clubId]);

                $conn->commit();
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                throw $e;
            }

            unset($_SESSION['activeClubId'], $_SESSION['activeClubName'], $_SESSION['activeClubRole']);
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_profile': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isAdmin = isClubAdmin($conn, $user['idUsers'], $clubId);
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);
            $actorRole = getClubRole($conn, $user['idUsers'], $clubId) ?: 'member';

            $memStmt = $conn->prepare("
                SELECT u.idUsers, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.profilepic, u.lastLogin,
                       cm.role, cm.joinedAt, cm.timedOutUntil, cm.timeoutReason,
                       TIMESTAMPDIFF(SECOND, NOW(), cm.timedOutUntil) AS timeoutRemainingSeconds
                FROM users u
                INNER JOIN clubMembers cm ON u.idUsers = cm.userId
                WHERE cm.clubId = ? AND u.active = 1
                ORDER BY CASE cm.role WHEN 'admin' THEN 1 WHEN 'moderator' THEN 2 ELSE 3 END, u.uidUsers ASC
            ");
            $memStmt->execute([$clubId]);
            $members = array_map(function ($m) use ($user, $actorRole) {
                $uid = (int) $m['idUsers'];
                $rem = $m['timedOutUntil'] !== null ? (int) ($m['timeoutRemainingSeconds'] ?? 0) : 0;
                $isTimedOut = ($rem > 0);
                $m['idUsers'] = $uid;
                $m['displayName'] = formatDisplayName($m);
                $m['profilepic'] = normalizeAvatar($m['profilepic']);
                $m['isTimedOut'] = $isTimedOut;
                $m['timeoutRemainingSeconds'] = $isTimedOut ? $rem : 0;
                $m['timeoutRemainingLabel'] = $isTimedOut ? formatRemainingDuration($rem) : '';
                $m['timeoutReason'] = $isTimedOut ? trim((string) ($m['timeoutReason'] ?? '')) : '';
                $m['canModerate'] = ($uid !== $user['idUsers']) && canModerateTarget($actorRole, (string) $m['role']);
                return $m;
            }, $memStmt->fetchAll(PDO::FETCH_ASSOC));

            $pendingRequests = [];
            $bannedMembers = [];
            if ($isStaff) {
                $reqStmt = $conn->prepare("
                    SELECT r.requestId, r.createdAt, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.profilepic
                    FROM clubJoinRequests r
                    INNER JOIN users u ON r.userId = u.idUsers
                    WHERE r.clubId = ? AND r.status = 'pending'
                    ORDER BY r.createdAt ASC
                ");
                $reqStmt->execute([$clubId]);
                $pendingRequests = array_map(function ($r) {
                    $r['displayName'] = formatDisplayName($r);
                    $r['profilepic'] = normalizeAvatar($r['profilepic']);
                    return $r;
                }, $reqStmt->fetchAll(PDO::FETCH_ASSOC));

                $banStmt = $conn->prepare("
                    SELECT b.banId, b.userId, b.reason, b.createdAt,
                           u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.profilepic,
                           bu.uidUsers AS bannedByUid, bu.firstName AS bannedByFirst, bu.lastName AS bannedByLast, bu.displayPreference AS bannedByPref
                    FROM clubBans b
                    INNER JOIN users u ON b.userId = u.idUsers
                    LEFT JOIN users bu ON b.bannedBy = bu.idUsers
                    WHERE b.clubId = ?
                    ORDER BY b.createdAt DESC
                ");
                $banStmt->execute([$clubId]);
                $bannedMembers = array_map(function ($b) {
                    return [
                        'banId'        => (int) $b['banId'],
                        'userId'       => (int) $b['userId'],
                        'uidUsers'     => $b['uidUsers'],
                        'displayName'  => formatDisplayName($b),
                        'profilepic'   => normalizeAvatar($b['profilepic']),
                        'reason'       => trim((string) ($b['reason'] ?? '')),
                        'createdAt'    => $b['createdAt'],
                        'bannedByName' => $b['bannedByUid'] ? formatDisplayName([
                            'uidUsers'          => $b['bannedByUid'],
                            'firstName'         => $b['bannedByFirst'] ?? '',
                            'lastName'          => $b['bannedByLast'] ?? '',
                            'displayPreference' => $b['bannedByPref'] ?? 'username',
                        ]) : 'Staff',
                    ];
                }, $banStmt->fetchAll(PDO::FETCH_ASSOC));
            }

            $bookCount = (int) $conn->query("SELECT COUNT(*) FROM books WHERE clubId = $clubId")->fetchColumn();
            $postCount = (int) $conn->query("SELECT COUNT(*) FROM posts WHERE clubId = $clubId")->fetchColumn();
            $threadCount = (int) $conn->query("SELECT COUNT(*) FROM discussionThreads WHERE clubId = $clubId")->fetchColumn();

            $clubData = $club;
            $hasWebhook = trim((string) ($club['discordWebhookUrl'] ?? '')) !== '';
            $discordSettings = parseDiscordSettings($club);
            $discordConfig = parseClubDiscordConfig($club);
            unset($clubData['discordSettings'], $clubData['discordConfig']);
            if (!$isAdmin) {
                unset($clubData['inviteCode'], $clubData['discordWebhookUrl'], $clubData['autoModWords']);
                $discordConfig = null;
            }

            $baseUrl = detectAppBaseUrl($club);

            jsonResponse([
                'ok' => true,
                'club' => $clubData,
                'isAdmin' => $isAdmin,
                'isStaff' => $isStaff,
                'hasWebhook' => $hasWebhook,
                'discordSettings' => $discordSettings,
                'discordConfig' => $discordConfig,
                'discordBotConfigured' => isDiscordBotConfigured(),
                'discordBotInviteUrl' => $isAdmin ? getDiscordBotInviteUrl((string) ($club['discordServerId'] ?? '')) : '',
                'discordInteractionsUrl' => ($isAdmin && $baseUrl !== '') ? ($baseUrl . '/api/discord-interactions.php') : '',
                'discordLinkedRoleUrl' => ($isAdmin && $baseUrl !== '') ? ($baseUrl . '/api/discord-linked-role.php') : '',
                'discordActivityUrl' => ($isAdmin && $baseUrl !== '') ? ($baseUrl . '/discord-activity.html') : '',
                'discordCronUrl' => ($isAdmin && $baseUrl !== '') ? ($baseUrl . '/api/discord-reminders.php') : '',
                'quickChannels' => $discordConfig['quickChannels'] ?? [],
                'hasReadingRole' => !empty($discordConfig['bot']['readingRoleId']),
                'currentUserId' => $user['idUsers'],
                'activeTimeout' => getActiveTimeout($conn, $clubId, $user['idUsers']),
                'members' => $members,
                'pendingRequests' => $pendingRequests,
                'bannedMembers' => $bannedMembers,
                'stats' => [
                    'members' => count($members),
                    'books' => $bookCount,
                    'posts' => $postCount,
                    'discussions' => $threadCount,
                ],
            ]);
        }

        case 'club_update_member_role': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can change member roles.'], 403);
            }
            $body = getJsonBody();
            $targetUserId = (int) ($body['userId'] ?? 0);
            $newRole = trim((string) ($body['role'] ?? ''));

            if (!in_array($newRole, ['member', 'moderator', 'admin'], true)) {
                jsonResponse(['ok' => false, 'error' => 'Invalid role selected.'], 400);
            }

            $memStmt = $conn->prepare("
                SELECT cm.role, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.discordUserId
                FROM clubMembers cm
                INNER JOIN users u ON cm.userId = u.idUsers
                WHERE cm.clubId = ? AND cm.userId = ?
            ");
            $memStmt->execute([$clubId, $targetUserId]);
            $targetRow = $memStmt->fetch(PDO::FETCH_ASSOC);
            if (!$targetRow) {
                jsonResponse(['ok' => false, 'error' => 'Member not found in this club.'], 404);
            }
            $currentRole = (string) $targetRow['role'];

            if ($currentRole === 'admin' && $newRole !== 'admin') {
                $adminCountStmt = $conn->prepare("SELECT COUNT(*) FROM clubMembers WHERE clubId = ? AND role = 'admin'");
                $adminCountStmt->execute([$clubId]);
                if ((int) $adminCountStmt->fetchColumn() <= 1) {
                    jsonResponse(['ok' => false, 'error' => 'A club must have at least one admin. Promote another admin first.'], 400);
                }
            }

            $conn->prepare("UPDATE clubMembers SET role = ? WHERE clubId = ? AND userId = ?")
                ->execute([$newRole, $clubId, $targetUserId]);

            if (!empty($targetRow['discordUserId'])) {
                discordSyncClubMemberRole($club, (string) $targetRow['discordUserId'], $newRole);
            }
            sendClubDiscordEmbed($club, 'onModActions', [
                'title'       => '🛡️ Member Role Updated',
                'description' => '**' . formatDisplayName($targetRow) . "** (`@{$targetRow['uidUsers']}`) changed from **{$currentRole}** to **{$newRole}**.",
                'color'       => 0x1eadf0,
                'fields'      => [
                    ['name' => 'Updated By', 'value' => $user['displayName'], 'inline' => true],
                ],
            ], '', null, 'modlog');

            jsonResponse(['ok' => true, 'role' => $newRole]);
        }

        case 'club_member_remove': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can remove members.'], 403);
            }
            $actorRole = getClubRole($conn, $user['idUsers'], $clubId) ?: 'member';
            $body = getJsonBody();
            $targetUserId = (int) ($body['userId'] ?? 0);
            if ($targetUserId === $user['idUsers']) {
                jsonResponse(['ok' => false, 'error' => 'You cannot remove yourself.'], 400);
            }

            $tStmt = $conn->prepare("
                SELECT cm.role, u.uidUsers, u.firstName, u.lastName, u.displayPreference
                FROM clubMembers cm
                INNER JOIN users u ON cm.userId = u.idUsers
                WHERE cm.clubId = ? AND cm.userId = ?
            ");
            $tStmt->execute([$clubId, $targetUserId]);
            $target = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                jsonResponse(['ok' => false, 'error' => 'Member not found in this club.'], 404);
            }
            if (!canModerateTarget($actorRole, (string) $target['role'])) {
                jsonResponse(['ok' => false, 'error' => 'You do not have permission to remove this member.'], 403);
            }

            $conn->prepare("DELETE FROM clubMembers WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $targetUserId]);

            $hash = bin2hex(random_bytes(8));
            $conn->prepare("
                INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                VALUES (?, ?, ?, '#/clubs', 1, ?)
            ")->execute([$user['uidUsers'], $target['uidUsers'], " removed you from {$club['clubName']}.", $hash]);

            sendClubDiscordEmbed($club, 'onModActions', [
                'title'       => '🚪 Member Removed from Club',
                'description' => '**' . formatDisplayName($target) . "** (`@{$target['uidUsers']}`) was removed from **{$club['clubName']}**.",
                'color'       => 0xffb648,
                'fields'      => [
                    ['name' => 'Removed By', 'value' => $user['displayName'], 'inline' => true],
                ],
            ], '', null, 'modlog');

            jsonResponse(['ok' => true, 'message' => formatDisplayName($target) . ' was removed from the club.']);
        }

        case 'club_member_ban': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can ban members.'], 403);
            }
            $actorRole = getClubRole($conn, $user['idUsers'], $clubId) ?: 'member';
            $body = getJsonBody();
            $targetUserId = (int) ($body['userId'] ?? 0);
            $reason = substr(trim((string) ($body['reason'] ?? '')), 0, 255);
            if ($targetUserId === $user['idUsers']) {
                jsonResponse(['ok' => false, 'error' => 'You cannot ban yourself.'], 400);
            }

            $tStmt = $conn->prepare("
                SELECT u.idUsers, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.discordUserId, cm.role
                FROM users u
                LEFT JOIN clubMembers cm ON cm.userId = u.idUsers AND cm.clubId = ?
                WHERE u.idUsers = ?
            ");
            $tStmt->execute([$clubId, $targetUserId]);
            $target = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                jsonResponse(['ok' => false, 'error' => 'User not found.'], 404);
            }
            $targetRole = $target['role'] ? (string) $target['role'] : 'member';
            if (!canModerateTarget($actorRole, $targetRole)) {
                jsonResponse(['ok' => false, 'error' => 'You do not have permission to ban this member.'], 403);
            }

            $conn->prepare("
                INSERT INTO clubBans (clubId, userId, bannedBy, reason)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE bannedBy = VALUES(bannedBy), reason = VALUES(reason), createdAt = CURRENT_TIMESTAMP
            ")->execute([$clubId, $targetUserId, $user['idUsers'], $reason]);

            $conn->prepare("DELETE FROM clubMembers WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $targetUserId]);
            $conn->prepare("DELETE FROM clubJoinRequests WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $targetUserId]);

            if (!empty($target['discordUserId'])) {
                discordSyncMemberBan($club, (string) $target['discordUserId'], true, $reason);
            }
            sendClubDiscordEmbed($club, 'onModActions', [
                'title'       => '🔨 Member Banned from Club',
                'description' => '**' . formatDisplayName($target) . "** (`@{$target['uidUsers']}`) was banned from **{$club['clubName']}**.",
                'color'       => 0xff4d5e,
                'fields'      => array_values(array_filter([
                    ['name' => 'Banned By', 'value' => $user['displayName'], 'inline' => true],
                    $reason !== '' ? ['name' => 'Reason', 'value' => $reason, 'inline' => false] : null,
                ])),
            ], '', null, 'modlog');

            $hash = bin2hex(random_bytes(8));
            $msg = " banned you from {$club['clubName']}" . ($reason !== '' ? " (Reason: {$reason})." : '.');
            $conn->prepare("
                INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                VALUES (?, ?, ?, '#/clubs', 1, ?)
            ")->execute([$user['uidUsers'], $target['uidUsers'], $msg, $hash]);

            jsonResponse(['ok' => true, 'message' => formatDisplayName($target) . ' has been banned from the club.']);
        }

        case 'club_member_unban': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can unban users.'], 403);
            }
            $body = getJsonBody();
            $targetUserId = (int) ($body['userId'] ?? 0);

            $uStmt = $conn->prepare("SELECT uidUsers, firstName, lastName, displayPreference, discordUserId FROM users WHERE idUsers = ?");
            $uStmt->execute([$targetUserId]);
            $target = $uStmt->fetch(PDO::FETCH_ASSOC);

            $del = $conn->prepare("DELETE FROM clubBans WHERE clubId = ? AND userId = ?");
            $del->execute([$clubId, $targetUserId]);

            if ($target && $del->rowCount() > 0) {
                if (!empty($target['discordUserId'])) {
                    discordSyncMemberBan($club, (string) $target['discordUserId'], false, 'Unbanned in Spineless Bound');
                }
                sendClubDiscordEmbed($club, 'onModActions', [
                    'title'       => '✅ Member Unbanned',
                    'description' => '**' . formatDisplayName($target) . "** (`@{$target['uidUsers']}`) was unbanned from **{$club['clubName']}**.",
                    'color'       => 0x0afb60,
                    'fields'      => [
                        ['name' => 'Unbanned By', 'value' => $user['displayName'], 'inline' => true],
                    ],
                ], '', null, 'modlog');

                $hash = bin2hex(random_bytes(8));
                $conn->prepare("
                    INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                    VALUES (?, ?, ?, '#/clubs', 1, ?)
                ")->execute([$user['uidUsers'], $target['uidUsers'], " lifted your ban from {$club['clubName']}.", $hash]);
            }

            jsonResponse(['ok' => true, 'message' => ($target ? formatDisplayName($target) : 'User') . ' has been unbanned.']);
        }

        case 'club_member_timeout': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can time out members.'], 403);
            }
            $actorRole = getClubRole($conn, $user['idUsers'], $clubId) ?: 'member';
            $body = getJsonBody();
            $targetUserId = (int) ($body['userId'] ?? 0);
            $durationValue = (int) ($body['durationValue'] ?? 0);
            $durationUnit = trim((string) ($body['durationUnit'] ?? 'minutes'));
            $reason = substr(trim((string) ($body['reason'] ?? '')), 0, 255);

            if ($targetUserId === $user['idUsers']) {
                jsonResponse(['ok' => false, 'error' => 'You cannot time out yourself.'], 400);
            }

            $multiplier = match ($durationUnit) {
                'minutes' => 60,
                'hours'   => 3600,
                'days'    => 86400,
                default   => 0,
            };
            $durationSeconds = $durationValue * $multiplier;
            if ($multiplier === 0 || $durationSeconds < 60 || $durationSeconds > 365 * 86400) {
                jsonResponse(['ok' => false, 'error' => 'Time out duration must be between 1 minute and 365 days.'], 400);
            }

            $tStmt = $conn->prepare("
                SELECT cm.role, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.discordUserId
                FROM clubMembers cm
                INNER JOIN users u ON cm.userId = u.idUsers
                WHERE cm.clubId = ? AND cm.userId = ?
            ");
            $tStmt->execute([$clubId, $targetUserId]);
            $target = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                jsonResponse(['ok' => false, 'error' => 'Member not found in this club.'], 404);
            }
            if (!canModerateTarget($actorRole, (string) $target['role'])) {
                jsonResponse(['ok' => false, 'error' => 'You do not have permission to time out this member.'], 403);
            }

            $conn->prepare("
                UPDATE clubMembers
                SET timedOutUntil = DATE_ADD(NOW(), INTERVAL ? SECOND),
                    timeoutReason = ?,
                    timedOutBy = ?
                WHERE clubId = ? AND userId = ?
            ")->execute([$durationSeconds, $reason, $user['idUsers'], $clubId, $targetUserId]);

            $unitSingular = $durationValue === 1 ? rtrim($durationUnit, 's') : $durationUnit;
            if (!empty($target['discordUserId'])) {
                discordSyncMemberTimeout($club, (string) $target['discordUserId'], $durationSeconds, $reason);
            }
            sendClubDiscordEmbed($club, 'onModActions', [
                'title'       => '⏳ Member Timed Out',
                'description' => '**' . formatDisplayName($target) . "** (`@{$target['uidUsers']}`) was placed in a time out for **{$durationValue} {$unitSingular}**.",
                'color'       => 0xffb648,
                'fields'      => array_values(array_filter([
                    ['name' => 'Issued By', 'value' => $user['displayName'], 'inline' => true],
                    ['name' => 'Duration', 'value' => "{$durationValue} {$unitSingular}", 'inline' => true],
                    $reason !== '' ? ['name' => 'Reason', 'value' => $reason, 'inline' => false] : null,
                ])),
            ], '', null, 'modlog');

            $hash = bin2hex(random_bytes(8));
            $msg = " placed you in a time out in {$club['clubName']} for {$durationValue} {$unitSingular}" . ($reason !== '' ? " (Reason: {$reason})." : '.');
            $conn->prepare("
                INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                VALUES (?, ?, ?, '#/stream', 1, ?)
            ")->execute([$user['uidUsers'], $target['uidUsers'], $msg, $hash]);

            jsonResponse([
                'ok' => true,
                'message' => formatDisplayName($target) . " timed out for {$durationValue} {$unitSingular}.",
            ]);
        }

        case 'club_member_clear_timeout': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can lift a time out.'], 403);
            }
            $actorRole = getClubRole($conn, $user['idUsers'], $clubId) ?: 'member';
            $body = getJsonBody();
            $targetUserId = (int) ($body['userId'] ?? 0);

            $tStmt = $conn->prepare("
                SELECT cm.role, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.discordUserId
                FROM clubMembers cm
                INNER JOIN users u ON cm.userId = u.idUsers
                WHERE cm.clubId = ? AND cm.userId = ?
            ");
            $tStmt->execute([$clubId, $targetUserId]);
            $target = $tStmt->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                jsonResponse(['ok' => false, 'error' => 'Member not found in this club.'], 404);
            }
            if ($targetUserId !== $user['idUsers'] && !canModerateTarget($actorRole, (string) $target['role'])) {
                jsonResponse(['ok' => false, 'error' => 'You do not have permission to lift this member\'s time out.'], 403);
            }

            $conn->prepare("
                UPDATE clubMembers
                SET timedOutUntil = NULL, timeoutReason = '', timedOutBy = NULL
                WHERE clubId = ? AND userId = ?
            ")->execute([$clubId, $targetUserId]);

            if (!empty($target['discordUserId'])) {
                discordSyncMemberTimeout($club, (string) $target['discordUserId'], null, 'Time out lifted in Spineless Bound');
            }
            sendClubDiscordEmbed($club, 'onModActions', [
                'title'       => '✅ Member Time Out Lifted',
                'description' => '**' . formatDisplayName($target) . "** (`@{$target['uidUsers']}`) had their time out lifted.",
                'color'       => 0x0afb60,
                'fields'      => [
                    ['name' => 'Lifted By', 'value' => $user['displayName'], 'inline' => true],
                ],
            ], '', null, 'modlog');

            $hash = bin2hex(random_bytes(8));
            $conn->prepare("
                INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                VALUES (?, ?, ?, '#/stream', 1, ?)
            ")->execute([$user['uidUsers'], $target['uidUsers'], " lifted your time out in {$club['clubName']}.", $hash]);

            jsonResponse(['ok' => true, 'message' => 'Time out lifted for ' . formatDisplayName($target) . '.']);
        }

        case 'club_update': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can update club settings.'], 403);
            }
            $body = getJsonBody();

            if (!empty($body['regenerateInvite'])) {
                $inviteCode = generateInviteCode();
                $codeChk = $conn->prepare("SELECT clubId FROM clubs WHERE inviteCode = ?");
                while (true) {
                    $codeChk->execute([$inviteCode]);
                    if (!$codeChk->fetch()) break;
                    $inviteCode = generateInviteCode();
                }
                $conn->prepare("UPDATE clubs SET inviteCode = ? WHERE clubId = ?")->execute([$inviteCode, $clubId]);
                jsonResponse(['ok' => true, 'inviteCode' => $inviteCode]);
            }

            $desc = trim($body['clubDescription'] ?? $club['clubDescription']);
            $isPrivate = isset($body['isPrivate']) ? ((int) $body['isPrivate'] ? 1 : 0) : (int) $club['isPrivate'];
            $isAdult = isset($body['isAdult']) ? ((int) $body['isAdult'] ? 1 : 0) : (int) ($club['isAdult'] ?? 0);
            $autoModWords = isset($body['autoModWords']) ? substr(trim((string) $body['autoModWords']), 0, 1000) : (string) ($club['autoModWords'] ?? '');
            if ($isAdult === 1) {
                if (isset($body['isPrivate']) && $isPrivate === 0) {
                    jsonResponse(['ok' => false, 'error' => '18+ clubs cannot be public — they must be set to Private.'], 400);
                }
                $isPrivate = 1;
                if (empty($club['isAdult'])) {
                    requireAdultClubAccess($conn, $user, ['isAdult' => 1, 'clubName' => $club['clubName']], $body);
                }
            }
            $discordInvite = normalizeHttpUrl((string) ($body['discordInviteUrl'] ?? ''));
            $discordServerId = preg_replace('/[^0-9]/', '', trim((string) ($body['discordServerId'] ?? '')));
            $discordWebhook = trim((string) ($body['discordWebhookUrl'] ?? ''));
            if ($discordWebhook !== '' && !isValidDiscordWebhook($discordWebhook)) {
                jsonResponse(['ok' => false, 'error' => 'Invalid Discord webhook URL. It must start with https://discord.com/api/webhooks/'], 400);
            }

            $discordSettings = parseDiscordSettings($club);
            if (isset($body['discordSettingsJson'])) {
                $parsed = json_decode((string) $body['discordSettingsJson'], true);
                if (is_array($parsed)) {
                    foreach ($discordSettings as $k => $v) {
                        if (array_key_exists($k, $parsed)) {
                            $discordSettings[$k] = (bool) $parsed[$k];
                        }
                    }
                }
            }

            $discordConfig = parseClubDiscordConfig($club);
            if (isset($body['discordConfigJson'])) {
                $parsedCfg = parseClubDiscordConfig(['discordConfig' => (string) $body['discordConfigJson']]);
                foreach (['votingWebhook', 'discussionsWebhook', 'modLogWebhook'] as $wk) {
                    $wUrl = $parsedCfg['channels'][$wk];
                    if ($wUrl !== '' && !isValidDiscordWebhook($wUrl)) {
                        jsonResponse(['ok' => false, 'error' => "Invalid {$wk} URL. It must start with https://discord.com/api/webhooks/"], 400);
                    }
                }
                if ($parsedCfg['siteBaseUrl'] !== '') {
                    $normBase = normalizeHttpUrl($parsedCfg['siteBaseUrl']);
                    $parsedCfg['siteBaseUrl'] = rtrim($normBase, '/');
                }
                // Preserve existing pinned dashboard message ID if the dashboard channel didn't change
                if ($parsedCfg['bot']['dashboardChannelId'] !== '' && $parsedCfg['bot']['dashboardChannelId'] === ($discordConfig['bot']['dashboardChannelId'] ?? '')) {
                    $parsedCfg['bot']['dashboardMessageId'] = (string) ($discordConfig['bot']['dashboardMessageId'] ?? '');
                }
                $discordConfig = $parsedCfg;
            }

            $clubIcon = $club['clubIcon'] ?? '';
            $uploadedIcon = handleImageUpload('clubIconFile');
            if ($uploadedIcon !== null) {
                $clubIcon = $uploadedIcon;
            } elseif (!empty($body['clearClubIcon'])) {
                $clubIcon = '';
            } elseif (isset($body['clubIcon']) && trim((string) $body['clubIcon']) !== '') {
                $preset = sanitizeClubIconValue($body['clubIcon']);
                if ($preset !== '') {
                    $clubIcon = $preset;
                }
            }

            $conn->prepare("
                UPDATE clubs
                SET clubDescription = ?, isPrivate = ?, isAdult = ?, autoModWords = ?, discordInviteUrl = ?, discordServerId = ?, discordWebhookUrl = ?, discordSettings = ?, discordConfig = ?, clubIcon = ?
                WHERE clubId = ?
            ")->execute([$desc, $isPrivate, $isAdult, $autoModWords, $discordInvite, $discordServerId, $discordWebhook, json_encode($discordSettings), json_encode($discordConfig), $clubIcon, $clubId]);

            jsonResponse(buildBootstrap($conn));
        }

        case 'club_discord_status': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $serverId = preg_replace('/[^0-9]/', '', (string) ($club['discordServerId'] ?? ''));
            $inviteUrl = trim((string) ($club['discordInviteUrl'] ?? ''));

            if ($serverId === '' && $inviteUrl === '') {
                jsonResponse(['ok' => true, 'configured' => false]);
            }

            $result = [
                'ok'            => true,
                'configured'    => true,
                'inviteUrl'     => $inviteUrl,
                'serverId'      => $serverId,
                'widgetEnabled' => false,
                'serverName'    => $club['clubName'] . ' Discord',
                'presenceCount' => 0,
                'onlineMembers' => [],
                'channels'      => [],
            ];

            if ($serverId !== '') {
                $widget = fetchExternalJson("https://discord.com/api/guilds/{$serverId}/widget.json");
                if ($widget && isset($widget['name'])) {
                    $result['widgetEnabled'] = true;
                    $result['serverName'] = (string) $widget['name'];
                    $result['presenceCount'] = (int) ($widget['presence_count'] ?? 0);
                    if (!empty($widget['instant_invite']) && $result['inviteUrl'] === '') {
                        $result['inviteUrl'] = (string) $widget['instant_invite'];
                    }
                    $members = [];
                    foreach (array_slice($widget['members'] ?? [], 0, 14) as $m) {
                        $members[] = [
                            'username'  => (string) ($m['username'] ?? 'Member'),
                            'status'    => (string) ($m['status'] ?? 'online'),
                            'avatarUrl' => (string) ($m['avatar_url'] ?? ''),
                        ];
                    }
                    $result['onlineMembers'] = $members;
                    $channels = [];
                    foreach (array_slice($widget['channels'] ?? [], 0, 6) as $ch) {
                        $channels[] = ['name' => (string) ($ch['name'] ?? '')];
                    }
                    $result['channels'] = $channels;
                }
            }

            jsonResponse($result);
        }

        case 'club_discord_test': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can test the Discord webhook.'], 403);
            }
            $body = getJsonBody();
            $overrideUrl = isset($body['webhookUrl']) && trim((string) $body['webhookUrl']) !== ''
                ? trim((string) $body['webhookUrl'])
                : null;
            $channelType = trim((string) ($body['channelType'] ?? 'general'));

            $res = sendClubDiscordEmbed($club, 'force', [
                'title'       => '✅ ' . SB_DISCORD_BOT_NAME . ' Connected!',
                'description' => "Your book club **{$club['clubName']}** is connected to this Discord channel (`{$channelType}`).",
                'color'       => 0x0afb60,
                'url'         => buildAppDeepLink('stream', $club),
                'fields'      => [
                    ['name' => 'Tested By', 'value' => $user['displayName'], 'inline' => true],
                    ['name' => 'Status', 'value' => 'Webhook working!', 'inline' => true],
                ],
            ], '', $overrideUrl, $channelType);

            if (!$res['sent']) {
                jsonResponse(['ok' => false, 'error' => $res['error']], 400);
            }
            jsonResponse(['ok' => true, 'message' => 'Test embed sent to Discord!']);
        }

        case 'club_discord_announce': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can send Discord announcements.'], 403);
            }
            $body = getJsonBody();
            $title = trim((string) ($body['title'] ?? 'Club Announcement'));
            $message = trim((string) ($body['message'] ?? ''));
            $mention = (string) ($body['mention'] ?? '');
            if ($message === '') {
                jsonResponse(['ok' => false, 'error' => 'Announcement message cannot be empty.'], 400);
            }
            $cfg = parseClubDiscordConfig($club);
            $prefix = '';
            if (in_array($mention, ['@everyone', '@here'], true)) {
                $prefix = $mention;
            } elseif ($mention === 'announcement_role') {
                $prefix = formatDiscordRolePing($cfg['rolePings']['announcementRoleId']);
            }

            $res = sendClubDiscordEmbed($club, 'force', [
                'title'       => '📣 ' . ($title !== '' ? $title : 'Club Announcement'),
                'description' => $message,
                'color'       => 0x1eadf0,
                'url'         => buildAppDeepLink('stream', $club),
                'fields'      => [
                    ['name' => 'Posted By', 'value' => $user['displayName'], 'inline' => true],
                ],
            ], $prefix);

            if (!$res['sent']) {
                jsonResponse(['ok' => false, 'error' => $res['error']], 400);
            }
            jsonResponse(['ok' => true, 'message' => 'Announcement sent to Discord!']);
        }

        case 'club_discord_register_commands': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can register SB Bookworm slash commands.'], 403);
            }
            $guildId = trim((string) ($club['discordServerId'] ?? ''));
            $res = registerSbBookwormSlashCommands($guildId !== '' ? $guildId : null);
            if (!$res['ok']) {
                jsonResponse(['ok' => false, 'error' => $res['error'] ?: 'Failed to register slash commands.'], 400);
            }
            jsonResponse([
                'ok' => true,
                'message' => 'Registered SB Bookworm slash commands (/currentbook, /vote, /suggest, /nextmeeting, /rsvp, /club, /sprint, /progress, /voice)' . ($guildId ? ' for this Discord server!' : ' globally!'),
            ]);
        }

        case 'club_discord_register_linked_roles': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can register SB Bookworm Linked Roles.'], 403);
            }
            $res = registerSbBookwormLinkedRoleMetadata();
            if (!$res['ok']) {
                jsonResponse(['ok' => false, 'error' => $res['error'] ?: 'Failed to register Linked Roles metadata.'], 400);
            }
            jsonResponse([
                'ok' => true,
                'message' => 'Registered SB Bookworm Linked Roles metadata (Verified Reader, Clubs Joined, Books Finished, Club Staff) with Discord!',
            ]);
        }

        case 'club_discord_voice_lounges': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $serverId = preg_replace('/[^0-9]/', '', (string) ($club['discordServerId'] ?? ''));
            $cfg = parseClubDiscordConfig($club);
            $presence = $serverId !== '' ? discordFetchVoicePresence($serverId) : [
                'voiceChannels' => [],
                'onlineCount'   => 0,
                'widgetEnabled' => false,
                'instantInvite' => '',
            ];
            $quickChannels = array_map(function ($qc) use ($serverId) {
                $qc['webUrl'] = $serverId !== '' ? "https://discord.com/channels/{$serverId}/{$qc['id']}" : '';
                $qc['appUrl'] = $serverId !== '' ? "discord://discord.com/channels/{$serverId}/{$qc['id']}" : '';
                return $qc;
            }, $cfg['quickChannels'] ?? []);

            jsonResponse([
                'ok'            => true,
                'serverId'      => $serverId,
                'inviteUrl'     => trim((string) ($club['discordInviteUrl'] ?? '')) ?: ($presence['instantInvite'] ?? ''),
                'botConfigured' => isDiscordBotConfigured(),
                'widgetEnabled' => !empty($presence['widgetEnabled']),
                'onlineCount'   => (int) ($presence['onlineCount'] ?? 0),
                'voiceChannels' => $presence['voiceChannels'] ?? [],
                'quickChannels' => $quickChannels,
            ]);
        }

        case 'club_discord_channel_invite': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $body = getJsonBody();
            $channelId = preg_replace('/[^0-9]/', '', (string) ($body['channelId'] ?? ''));
            $serverId = preg_replace('/[^0-9]/', '', (string) ($club['discordServerId'] ?? ''));
            if (!preg_match('/^\d{15,22}$/', $channelId)) {
                jsonResponse(['ok' => false, 'error' => 'Invalid Discord channel ID.'], 400);
            }
            $directUrl = $serverId !== '' ? "https://discord.com/channels/{$serverId}/{$channelId}" : '';
            if (isDiscordBotConfigured()) {
                $inv = discordCreateChannelInvite($channelId, 86400);
                if ($inv['ok'] && $inv['url'] !== '') {
                    jsonResponse(['ok' => true, 'url' => $inv['url'], 'directUrl' => $directUrl, 'isInvite' => true]);
                }
            }
            if ($directUrl !== '') {
                jsonResponse(['ok' => true, 'url' => $directUrl, 'directUrl' => $directUrl, 'isInvite' => false]);
            }
            jsonResponse(['ok' => false, 'error' => 'Set your Discord Server ID in Club Settings first.'], 400);
        }

        case 'club_discord_guild_channels': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can load server channels.'], 403);
            }
            $serverId = preg_replace('/[^0-9]/', '', (string) ($club['discordServerId'] ?? ''));
            if ($serverId === '') {
                jsonResponse(['ok' => false, 'error' => 'Save your Discord Server ID in Club Settings first.'], 400);
            }
            $res = discordFetchGuildChannels($serverId);
            if (!$res['ok']) {
                jsonResponse(['ok' => false, 'error' => $res['error'] ?: 'Could not load channels from Discord.'], 400);
            }
            jsonResponse(['ok' => true, 'channels' => $res['channels']]);
        }

        case 'club_discord_sync_dashboard': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubAdmin($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins can sync the live Discord dashboard.'], 403);
            }
            $body = getJsonBody();
            $forceNew = !empty($body['forceNew']);
            $res = syncClubPinnedDashboard($conn, $club, $forceNew);
            if (!$res['ok']) {
                jsonResponse(['ok' => false, 'error' => $res['error'] ?: 'Could not sync Discord dashboard.'], 400);
            }
            jsonResponse([
                'ok'      => true,
                'message' => !empty($res['updated'])
                    ? 'Updated the pinned Currently Reading dashboard in Discord!'
                    : 'Posted & pinned the Live Currently Reading dashboard in Discord!',
            ]);
        }

        case 'sprint_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);

            // Auto-close expired active sprints
            $conn->prepare("UPDATE readingSprints SET status = 'ended' WHERE clubId = ? AND status = 'active' AND endsAt <= NOW()")
                ->execute([$clubId]);

            $stmt = $conn->prepare("
                SELECT s.*, u.uidUsers, u.firstName, u.lastName, u.displayPreference,
                       TIMESTAMPDIFF(SECOND, NOW(), s.endsAt) AS remainingSeconds
                FROM readingSprints s
                LEFT JOIN users u ON u.idUsers = s.createdBy
                WHERE s.clubId = ?
                ORDER BY (s.status = 'active') DESC, s.sprintId DESC
                LIMIT 6
            ");
            $stmt->execute([$clubId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $pStmt = $conn->prepare("
                SELECT p.userId, p.pagesRead, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM readingSprintParticipants p
                JOIN users u ON u.idUsers = p.userId
                WHERE p.sprintId = ?
                ORDER BY p.pagesRead DESC, p.joinedAt ASC
            ");

            $sprints = [];
            foreach ($rows as $r) {
                $spId = (int) $r['sprintId'];
                $pStmt->execute([$spId]);
                $participants = [];
                $joined = false;
                $myPages = 0;
                $totalPages = 0;
                foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                    $pg = (int) $pr['pagesRead'];
                    $totalPages += $pg;
                    if ((int) $pr['userId'] === $user['idUsers']) {
                        $joined = true;
                        $myPages = $pg;
                    }
                    $participants[] = [
                        'userId'      => (int) $pr['userId'],
                        'uidUsers'    => $pr['uidUsers'],
                        'displayName' => formatDisplayName($pr),
                        'profilepic'  => normalizeAvatar($pr['profilepic']),
                        'pagesRead'   => $pg,
                    ];
                }
                $sprints[] = [
                    'sprintId'         => $spId,
                    'title'            => $r['title'],
                    'durationMinutes'  => (int) $r['durationMinutes'],
                    'startsAt'         => $r['startsAt'],
                    'endsAt'           => $r['endsAt'],
                    'status'           => $r['status'],
                    'remainingSeconds' => max(0, (int) $r['remainingSeconds']),
                    'creatorName'      => formatDisplayName($r),
                    'canEnd'           => ((int) $r['createdBy'] === $user['idUsers'] || $isStaff),
                    'joined'           => $joined,
                    'myPages'          => $myPages,
                    'totalPages'       => $totalPages,
                    'participants'     => $participants,
                ];
            }

            $activeSprint = null;
            $recentSprints = [];
            foreach ($sprints as $sp) {
                if ($sp['status'] === 'active' && $sp['remainingSeconds'] > 0 && $activeSprint === null) {
                    $activeSprint = $sp;
                } else {
                    $recentSprints[] = $sp;
                }
            }

            jsonResponse([
                'ok'            => true,
                'activeSprint'  => $activeSprint,
                'recentSprints' => array_slice($recentSprints, 0, 3),
            ]);
        }

        case 'sprint_start': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();

            $conn->prepare("UPDATE readingSprints SET status = 'ended' WHERE clubId = ? AND status = 'active' AND endsAt <= NOW()")
                ->execute([$clubId]);
            $activeChk = $conn->prepare("SELECT sprintId FROM readingSprints WHERE clubId = ? AND status = 'active' LIMIT 1");
            $activeChk->execute([$clubId]);
            if ($activeChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'A reading sprint is already active in this club! Join it or end it first.'], 409);
            }

            $mins = max(5, min(120, (int) ($body['durationMinutes'] ?? 25)));
            $title = trim((string) ($body['title'] ?? ''));
            if ($title === '') $title = "{$mins}-Minute Reading Sprint";
            requireAutoModText($club, $title, 'reading sprint title');

            $curBookId = $conn->query("SELECT bookId FROM books WHERE clubId = $clubId AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1")->fetchColumn();
            $endsAt = date('Y-m-d H:i:s', time() + ($mins * 60));

            $conn->prepare("
                INSERT INTO readingSprints (clubId, bookId, createdBy, title, durationMinutes, startsAt, endsAt, status)
                VALUES (?, ?, ?, ?, ?, NOW(), ?, 'active')
            ")->execute([$clubId, $curBookId ? (int) $curBookId : null, $user['idUsers'], substr($title, 0, 180), $mins, $endsAt]);
            $sprintId = (int) $conn->lastInsertId();

            $conn->prepare("INSERT IGNORE INTO readingSprintParticipants (sprintId, userId, pagesRead) VALUES (?, ?, 0)")
                ->execute([$sprintId, $user['idUsers']]);

            $sprint = $conn->query("SELECT * FROM readingSprints WHERE sprintId = $sprintId")->fetch(PDO::FETCH_ASSOC);
            $dSettings = parseDiscordSettings($club);
            if (!empty($dSettings['onSprint'])) {
                syncSprintDiscordMessage($conn, $club, $sprint);
            }
            if (!empty(parseClubDiscordConfig($club)['bot']['dashboardChannelId'])) {
                syncClubPinnedDashboard($conn, $club);
            }

            jsonResponse(['ok' => true, 'sprintId' => $sprintId, 'message' => "Started {$title}!"]);
        }

        case 'sprint_join': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();
            $sprintId = (int) ($body['sprintId'] ?? 0);

            $sStmt = $conn->prepare("SELECT * FROM readingSprints WHERE sprintId = ? AND clubId = ?");
            $sStmt->execute([$sprintId, $clubId]);
            $sprint = $sStmt->fetch(PDO::FETCH_ASSOC);
            if (!$sprint || $sprint['status'] !== 'active' || strtotime((string) $sprint['endsAt']) <= time()) {
                jsonResponse(['ok' => false, 'error' => 'This reading sprint has already ended.'], 400);
            }

            $chk = $conn->prepare("SELECT id FROM readingSprintParticipants WHERE sprintId = ? AND userId = ?");
            $chk->execute([$sprintId, $user['idUsers']]);
            if ($chk->fetchColumn()) {
                $conn->prepare("DELETE FROM readingSprintParticipants WHERE sprintId = ? AND userId = ?")->execute([$sprintId, $user['idUsers']]);
                $joined = false;
            } else {
                $conn->prepare("INSERT INTO readingSprintParticipants (sprintId, userId, pagesRead) VALUES (?, ?, 0)")->execute([$sprintId, $user['idUsers']]);
                $joined = true;
            }

            if (!empty($sprint['discordMessageId'])) {
                syncSprintDiscordMessage($conn, $club, $sprint);
            }
            jsonResponse(['ok' => true, 'joined' => $joined, 'message' => $joined ? 'Joined the reading sprint!' : 'Left the reading sprint.']);
        }

        case 'sprint_log_pages': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();
            $sprintId = (int) ($body['sprintId'] ?? 0);
            $pages = max(0, min(5000, (int) ($body['pagesRead'] ?? 0)));

            $sStmt = $conn->prepare("SELECT * FROM readingSprints WHERE sprintId = ? AND clubId = ?");
            $sStmt->execute([$sprintId, $clubId]);
            $sprint = $sStmt->fetch(PDO::FETCH_ASSOC);
            if (!$sprint) {
                jsonResponse(['ok' => false, 'error' => 'Sprint not found.'], 404);
            }

            $conn->prepare("
                INSERT INTO readingSprintParticipants (sprintId, userId, pagesRead)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE pagesRead = VALUES(pagesRead)
            ")->execute([$sprintId, $user['idUsers'], $pages]);

            if (!empty($sprint['discordMessageId'])) {
                syncSprintDiscordMessage($conn, $club, $sprint);
            }
            jsonResponse(['ok' => true, 'message' => "Logged {$pages} pages read!"]);
        }

        case 'sprint_end': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);
            $body = getJsonBody();
            $sprintId = (int) ($body['sprintId'] ?? 0);

            $sStmt = $conn->prepare("SELECT * FROM readingSprints WHERE sprintId = ? AND clubId = ?");
            $sStmt->execute([$sprintId, $clubId]);
            $sprint = $sStmt->fetch(PDO::FETCH_ASSOC);
            if (!$sprint) {
                jsonResponse(['ok' => false, 'error' => 'Sprint not found.'], 404);
            }
            if ((int) $sprint['createdBy'] !== $user['idUsers'] && !$isStaff) {
                jsonResponse(['ok' => false, 'error' => 'Only the sprint host or club staff can end this sprint.'], 403);
            }

            $conn->prepare("UPDATE readingSprints SET status = 'ended', endsAt = NOW(), reminderSent = 1 WHERE sprintId = ?")
                ->execute([$sprintId]);
            $sprint['status'] = 'ended';
            $sprint['endsAt'] = date('Y-m-d H:i:s');
            if (!empty($sprint['discordMessageId'])) {
                syncSprintDiscordMessage($conn, $club, $sprint);
            }
            jsonResponse(['ok' => true, 'message' => 'Reading sprint ended!']);
        }

        case 'club_discord_run_reminders': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club staff can trigger Discord reminders.'], 403);
            }
            $counts = runClubDiscordReminders($conn, $club);
            $total = $counts['events'] + $counts['votes'] + $counts['goals'];
            jsonResponse([
                'ok' => true,
                'counts' => $counts,
                'message' => $total > 0
                    ? "Sent {$total} reminder(s) to Discord ({$counts['events']} event, {$counts['votes']} vote, {$counts['goals']} goal)."
                    : 'No upcoming reminders due right now (check that Automated Reminders is enabled and items are within the reminder window).',
            ]);
        }

        // ==================== STREAM ====================
        case 'club_sidebar': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];

            $curStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 1 LIMIT 1");
            $curStmt->execute([$clubId]);
            $currentlyReading = $curStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($currentlyReading) {
                $currentlyReading['coverArtURL'] = normalizeBookCover($currentlyReading['coverArtURL'] ?? '');
            }

            $nextStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 2 ORDER BY bookId ASC LIMIT 1");
            $nextStmt->execute([$clubId]);
            $readingNext = $nextStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($readingNext) {
                $readingNext['coverArtURL'] = normalizeBookCover($readingNext['coverArtURL'] ?? '');
            }

            $nextEvtStmt = $conn->prepare("
                SELECT * FROM clubEvents
                WHERE clubId = ? AND startsAt >= NOW()
                ORDER BY startsAt ASC
                LIMIT 1
            ");
            $nextEvtStmt->execute([$clubId]);
            $nextEvent = $nextEvtStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            jsonResponse([
                'ok' => true,
                'currentlyReading' => $currentlyReading,
                'readingNext' => $readingNext,
                'nextEvent' => $nextEvent,
                'club' => [
                    'clubId' => $clubId,
                    'clubName' => $club['clubName'],
                    'clubIcon' => $club['clubIcon'] ?? '',
                    'discordInviteUrl' => $club['discordInviteUrl'] ?? '',
                    'discordServerId' => $club['discordServerId'] ?? '',
                ],
            ]);
        }

        case 'stream_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];

            $postsStmt = $conn->prepare("
                SELECT p.*, c.clubName, c.clubIcon, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM posts p
                INNER JOIN clubs c ON p.clubId = c.clubId
                LEFT JOIN users u ON p.uidUsers = u.uidUsers
                WHERE p.clubId = ?
                ORDER BY p.postId DESC
                LIMIT 50
            ");
            $postsStmt->execute([$clubId]);
            $posts = enrichStreamPosts($conn, $postsStmt->fetchAll(PDO::FETCH_ASSOC), $user);

            // Currently reading & reading next for sidebar
            $curStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 1 LIMIT 1");
            $curStmt->execute([$clubId]);
            $currentlyReading = $curStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($currentlyReading) {
                $currentlyReading['coverArtURL'] = normalizeBookCover($currentlyReading['coverArtURL'] ?? '');
            }

            $nextStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 2 ORDER BY bookId ASC LIMIT 1");
            $nextStmt->execute([$clubId]);
            $readingNext = $nextStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($readingNext) {
                $readingNext['coverArtURL'] = normalizeBookCover($readingNext['coverArtURL'] ?? '');
            }

            $nextEvtStmt = $conn->prepare("
                SELECT * FROM clubEvents
                WHERE clubId = ? AND startsAt >= NOW()
                ORDER BY startsAt ASC
                LIMIT 1
            ");
            $nextEvtStmt->execute([$clubId]);
            $nextEvent = $nextEvtStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            jsonResponse([
                'ok' => true,
                'posts' => $posts,
                'activeTimeout' => getActiveTimeout($conn, $clubId, $user['idUsers']),
                'currentlyReading' => $currentlyReading,
                'readingNext' => $readingNext,
                'nextEvent' => $nextEvent,
                'club' => [
                    'clubId' => $clubId,
                    'clubName' => $club['clubName'],
                    'clubIcon' => $club['clubIcon'] ?? '',
                    'discordInviteUrl' => $club['discordInviteUrl'] ?? '',
                    'discordServerId' => $club['discordServerId'] ?? '',
                ],
            ]);
        }

        case 'feed_all': {
            $user = requireAuth($conn);
            $userClubs = getUserClubs($conn, $user['idUsers']);
            if (empty($userClubs)) {
                jsonResponse(['ok' => true, 'posts' => [], 'clubs' => []]);
            }

            foreach ($userClubs as $uc) {
                finalizeExpiredPolls($conn, $uc);
            }

            $allowedIds = array_map(fn($c) => (int) $c['clubId'], $userClubs);
            $filterClubId = isset($_GET['clubId']) ? (int) $_GET['clubId'] : 0;
            if ($filterClubId > 0 && in_array($filterClubId, $allowedIds, true)) {
                $targetIds = [$filterClubId];
            } else {
                $targetIds = $allowedIds;
            }

            $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
            $postsStmt = $conn->prepare("
                SELECT p.*, c.clubName, c.clubIcon, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM posts p
                INNER JOIN clubs c ON p.clubId = c.clubId
                LEFT JOIN users u ON p.uidUsers = u.uidUsers
                WHERE p.clubId IN ($placeholders)
                ORDER BY p.postId DESC
                LIMIT 60
            ");
            $postsStmt->execute($targetIds);
            $posts = enrichStreamPosts($conn, $postsStmt->fetchAll(PDO::FETCH_ASSOC), $user);

            jsonResponse([
                'ok' => true,
                'posts' => $posts,
                'clubs' => $userClubs,
                'filterClubId' => $filterClubId > 0 && in_array($filterClubId, $allowedIds, true) ? $filterClubId : 0,
            ]);
        }

        case 'post_detail': {
            $user = requireAuth($conn);
            $postId = (int) ($_GET['postId'] ?? 0);
            if ($postId <= 0) {
                jsonResponse(['ok' => false, 'error' => 'Invalid post ID.'], 400);
            }

            $stmt = $conn->prepare("
                SELECT p.*, c.clubName, c.clubIcon, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM posts p
                INNER JOIN clubs c ON p.clubId = c.clubId
                LEFT JOIN users u ON p.uidUsers = u.uidUsers
                WHERE p.postId = ?
                LIMIT 1
            ");
            $stmt->execute([$postId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                jsonResponse(['ok' => false, 'error' => 'Post not found.'], 404);
            }

            $clubId = (int) $row['clubId'];
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([$clubId, $user['idUsers']]);
            if (!$memChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'You must be a member of this club to view this post.'], 403);
            }

            $clubStmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ?");
            $clubStmt->execute([$clubId]);
            if ($postClub = $clubStmt->fetch(PDO::FETCH_ASSOC)) {
                finalizeExpiredPolls($conn, $postClub);
            }

            $enriched = enrichStreamPosts($conn, [$row], $user);
            jsonResponse([
                'ok' => true,
                'post' => $enriched[0],
                'activeTimeout' => getActiveTimeout($conn, $clubId, $user['idUsers']),
            ]);
        }

        case 'post_create': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            requireNotTimedOut($conn, (int) $club['clubId'], $user['idUsers']);
            $body = getJsonBody();
            $text = trim($body['postText'] ?? '');

            if ($text === '') {
                jsonResponse(['ok' => false, 'error' => 'Please write a message to post.'], 400);
            }
            requireAutoModText($club, $text, 'stream post');

            $ins = $conn->prepare("
                INSERT INTO posts (clubId, uidUsers, postType, postMeta, postText, postImg, yTVideo, likeNumPost)
                VALUES (?, ?, 'user', NULL, ?, '', '', 0)
            ");
            $ins->execute([(int) $club['clubId'], $user['uidUsers'], $text]);
            $newPostId = (int) $conn->lastInsertId();

            sendClubDiscordEmbed($club, 'onNewStreamPost', [
                'title'       => '💬 New Stream Update',
                'description' => strlen($text) > 350 ? substr($text, 0, 347) . '...' : $text,
                'color'       => 0x1eadf0,
                'fields'      => [
                    ['name' => 'Author', 'value' => $user['displayName'], 'inline' => true],
                ],
            ]);

            jsonResponse(['ok' => true, 'postId' => $newPostId]);
        }

        case 'post_edit': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);
            $text = trim($body['postText'] ?? '');
            if ($text === '') {
                jsonResponse(['ok' => false, 'error' => 'Post text cannot be empty.'], 400);
            }
            $epStmt = $conn->prepare("SELECT c.* FROM posts p INNER JOIN clubs c ON c.clubId = p.clubId WHERE p.postId = ? LIMIT 1");
            $epStmt->execute([$postId]);
            if ($epClub = $epStmt->fetch(PDO::FETCH_ASSOC)) {
                requireAutoModText($epClub, $text, 'stream post');
            }
            $upd = $conn->prepare("UPDATE posts SET postText = ? WHERE postId = ? AND uidUsers = ? AND postType = 'user'");
            $upd->execute([$text, $postId, $user['uidUsers']]);
            jsonResponse(['ok' => true]);
        }

        case 'post_delete': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);
            $pStmt = $conn->prepare("SELECT uidUsers, postType FROM posts WHERE postId = ?");
            $pStmt->execute([$postId]);
            $postRow = $pStmt->fetch(PDO::FETCH_ASSOC);
            if (!$postRow) {
                jsonResponse(['ok' => false, 'error' => 'Post not found.'], 404);
            }
            if ($postRow['postType'] !== 'user') {
                jsonResponse(['ok' => false, 'error' => 'System posts cannot be deleted.'], 403);
            }
            if ($postRow['uidUsers'] !== $user['uidUsers']) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized to delete this post.'], 403);
            }
            $conn->prepare("DELETE FROM postCommentLikes WHERE commentId IN (SELECT commentId FROM postComments WHERE postId = ?)")->execute([$postId]);
            $conn->prepare("DELETE FROM posts WHERE postId = ?")->execute([$postId]);
            $conn->prepare("DELETE FROM postComments WHERE postId = ?")->execute([$postId]);
            $conn->prepare("DELETE FROM postsLikes WHERE postId = ?")->execute([$postId]);
            jsonResponse(['ok' => true]);
        }

        case 'post_toggle_like': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);
            $pcStmt = $conn->prepare("SELECT clubId FROM posts WHERE postId = ?");
            $pcStmt->execute([$postId]);
            $pClubId = (int) $pcStmt->fetchColumn();
            if ($pClubId > 0) {
                requireNotTimedOut($conn, $pClubId, $user['idUsers']);
                $pcClubStmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ? LIMIT 1");
                $pcClubStmt->execute([$pClubId]);
                if ($pcClub = $pcClubStmt->fetch(PDO::FETCH_ASSOC)) {
                    requireAutoModText($pcClub, $commentText, 'comment');
                }
            }

            $chk = $conn->prepare("SELECT likeId FROM postsLikes WHERE postId = ? AND userId = ?");
            $chk->execute([$postId, $user['idUsers']]);
            if ($chk->fetch()) {
                $conn->prepare("DELETE FROM postsLikes WHERE postId = ? AND userId = ?")
                    ->execute([$postId, $user['idUsers']]);
                $liked = false;
            } else {
                $conn->prepare("INSERT INTO postsLikes (postId, userId) VALUES (?, ?)")
                    ->execute([$postId, $user['idUsers']]);
                $liked = true;

                // Notify post owner if different user
                $pStmt = $conn->prepare("SELECT uidUsers FROM posts WHERE postId = ?");
                $pStmt->execute([$postId]);
                $owner = $pStmt->fetchColumn();
                if ($owner && $owner !== $user['uidUsers']) {
                    $hash = bin2hex(random_bytes(8));
                    $conn->prepare("
                        INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                        VALUES (?, ?, ' liked your post.', ?, 1, ?)
                    ")->execute([$user['uidUsers'], $owner, '#/post/' . $postId, $hash]);
                }
            }

            $cntStmt = $conn->prepare("SELECT COUNT(*) FROM postsLikes WHERE postId = ?");
            $cntStmt->execute([$postId]);
            jsonResponse(['ok' => true, 'liked' => $liked, 'likeCount' => (int) $cntStmt->fetchColumn()]);
        }

        case 'post_comment': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);
            $commentText = trim($body['commentText'] ?? '');
            if ($commentText === '') {
                jsonResponse(['ok' => false, 'error' => 'Comment cannot be empty.'], 400);
            }
            $pcStmt = $conn->prepare("SELECT clubId FROM posts WHERE postId = ?");
            $pcStmt->execute([$postId]);
            $pClubId = (int) $pcStmt->fetchColumn();
            if ($pClubId > 0) {
                requireNotTimedOut($conn, $pClubId, $user['idUsers']);
                $pcClubStmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ? LIMIT 1");
                $pcClubStmt->execute([$pClubId]);
                if ($pcClub = $pcClubStmt->fetch(PDO::FETCH_ASSOC)) {
                    requireAutoModText($pcClub, $commentText, 'comment');
                }
            }
            $conn->prepare("INSERT INTO postComments (postId, uidUsers, commentText) VALUES (?, ?, ?)")
                ->execute([$postId, $user['uidUsers'], $commentText]);

            $pStmt = $conn->prepare("SELECT uidUsers FROM posts WHERE postId = ?");
            $pStmt->execute([$postId]);
            $owner = $pStmt->fetchColumn();
            if ($owner && $owner !== $user['uidUsers']) {
                $hash = bin2hex(random_bytes(8));
                $snippet = substr($commentText, 0, 80);
                $conn->prepare("
                    INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                    VALUES (?, ?, ?, ?, 1, ?)
                ")->execute([$user['uidUsers'], $owner, ' commented on your post: "' . $snippet . '"', '#/post/' . $postId, $hash]);
            }
            jsonResponse(['ok' => true]);
        }

        case 'post_comment_toggle_like': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $commentId = (int) ($body['commentId'] ?? 0);
            if ($commentId <= 0) {
                jsonResponse(['ok' => false, 'error' => 'Invalid comment.'], 400);
            }

            $cStmt = $conn->prepare("
                SELECT c.commentId, c.postId, c.uidUsers, p.clubId
                FROM postComments c
                INNER JOIN posts p ON c.postId = p.postId
                WHERE c.commentId = ?
                LIMIT 1
            ");
            $cStmt->execute([$commentId]);
            $cmt = $cStmt->fetch(PDO::FETCH_ASSOC);
            if (!$cmt) {
                jsonResponse(['ok' => false, 'error' => 'Comment not found.'], 404);
            }

            $clubId = (int) $cmt['clubId'];
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([$clubId, $user['idUsers']]);
            if (!$memChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'You must be a member of this club to like comments.'], 403);
            }
            requireNotTimedOut($conn, $clubId, $user['idUsers']);

            $chk = $conn->prepare("SELECT likeId FROM postCommentLikes WHERE commentId = ? AND userId = ?");
            $chk->execute([$commentId, $user['idUsers']]);
            if ($chk->fetchColumn()) {
                $conn->prepare("DELETE FROM postCommentLikes WHERE commentId = ? AND userId = ?")
                    ->execute([$commentId, $user['idUsers']]);
                $liked = false;
            } else {
                $conn->prepare("INSERT INTO postCommentLikes (commentId, userId) VALUES (?, ?)")
                    ->execute([$commentId, $user['idUsers']]);
                $liked = true;

                if (!empty($cmt['uidUsers']) && $cmt['uidUsers'] !== $user['uidUsers']) {
                    $hash = bin2hex(random_bytes(8));
                    $conn->prepare("
                        INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                        VALUES (?, ?, ' liked your comment.', ?, 1, ?)
                    ")->execute([$user['uidUsers'], $cmt['uidUsers'], '#/post/' . (int) $cmt['postId'], $hash]);
                }
            }

            $cntStmt = $conn->prepare("SELECT COUNT(*) FROM postCommentLikes WHERE commentId = ?");
            $cntStmt->execute([$commentId]);
            jsonResponse(['ok' => true, 'liked' => $liked, 'likeCount' => (int) $cntStmt->fetchColumn()]);
        }

        // ==================== LIBRARY ====================
        case 'library_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];
            $isAdmin = isClubStaff($conn, $user['idUsers'], $clubId);

            $stmt = $conn->prepare("
                SELECT b.*,
                       u.firstName, u.lastName, u.displayPreference,
                       (SELECT ROUND(AVG(r.rating), 2) FROM bookRatings r WHERE r.bookId = b.bookId) AS avgRating
                FROM books b
                LEFT JOIN users u ON b.chosenBy = u.uidUsers
                WHERE b.clubId = ?
                ORDER BY b.bookId DESC
            ");
            $stmt->execute([$clubId]);
            $all = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $currentlyReading = null;
            $queue = [];
            $suggestions = [];
            $finished = [];
            foreach ($all as $b) {
                $b['bookId'] = (int) $b['bookId'];
                $b['readingStatus'] = (int) $b['readingStatus'];
                $b['coverArtURL'] = normalizeBookCover($b['coverArtURL'] ?? '');
                $b['avgRating'] = $b['avgRating'] !== null ? (float) $b['avgRating'] : 0;
                $b['isSuggester'] = ($b['chosenBy'] === $user['uidUsers']);
                $b['suggestedByName'] = formatDisplayName([
                    'uidUsers' => $b['chosenBy'],
                    'firstName' => $b['firstName'] ?? '',
                    'lastName' => $b['lastName'] ?? '',
                    'displayPreference' => $b['displayPreference'] ?? 'username',
                ]);
                if ($b['readingStatus'] === 1) {
                    $currentlyReading = $b;
                } elseif ($b['readingStatus'] === 2) {
                    $queue[] = $b;
                } elseif ($b['readingStatus'] === 3) {
                    $suggestions[] = $b;
                } else {
                    $finished[] = $b;
                }
            }

            // Active open poll (if any)
            $activePoll = null;
            $pollStmt = $conn->prepare("
                SELECT p.*, TIMESTAMPDIFF(SECOND, NOW(), p.endsAt) AS remainingSeconds
                FROM bookPolls p
                WHERE p.clubId = ? AND p.status = 'open'
                ORDER BY p.pollId DESC
                LIMIT 1
            ");
            $pollStmt->execute([$clubId]);
            if ($pollRow = $pollStmt->fetch(PDO::FETCH_ASSOC)) {
                $pollId = (int) $pollRow['pollId'];
                $optStmt = $conn->prepare("
                    SELECT o.bookId, b.bookTitle, b.bookAuthor, b.coverArtURL, b.chosenBy,
                           u.firstName, u.lastName, u.displayPreference,
                           (SELECT COUNT(*) FROM bookPollVotes v WHERE v.pollId = o.pollId AND v.bookId = o.bookId) AS voteCount
                    FROM bookPollOptions o
                    INNER JOIN books b ON o.bookId = b.bookId
                    LEFT JOIN users u ON b.chosenBy = u.uidUsers
                    WHERE o.pollId = ?
                    ORDER BY voteCount DESC, o.optionId ASC
                ");
                $optStmt->execute([$pollId]);
                $options = array_map(function ($o) {
                    return [
                        'bookId' => (int) $o['bookId'],
                        'bookTitle' => $o['bookTitle'],
                        'bookAuthor' => $o['bookAuthor'],
                        'coverArtURL' => normalizeBookCover($o['coverArtURL'] ?? ''),
                        'suggestedByName' => formatDisplayName([
                            'uidUsers' => $o['chosenBy'],
                            'firstName' => $o['firstName'] ?? '',
                            'lastName' => $o['lastName'] ?? '',
                            'displayPreference' => $o['displayPreference'] ?? 'username',
                        ]),
                        'voteCount' => (int) $o['voteCount'],
                    ];
                }, $optStmt->fetchAll(PDO::FETCH_ASSOC));

                $totalVotes = array_sum(array_column($options, 'voteCount'));
                $myVoteStmt = $conn->prepare("SELECT bookId FROM bookPollVotes WHERE pollId = ? AND userId = ?");
                $myVoteStmt->execute([$pollId, $user['idUsers']]);
                $myVoteBookId = $myVoteStmt->fetchColumn();

                $activePoll = [
                    'pollId' => $pollId,
                    'title' => $pollRow['title'],
                    'endsAt' => $pollRow['endsAt'],
                    'remainingSeconds' => max(0, (int) $pollRow['remainingSeconds']),
                    'totalVotes' => $totalVotes,
                    'myVoteBookId' => $myVoteBookId ? (int) $myVoteBookId : null,
                    'canClose' => ((int) $pollRow['createdBy'] === $user['idUsers'] || $isAdmin),
                    'options' => $options,
                ];
            }

            // Most recently completed poll (for winner banner)
            $lastClosedPoll = null;
            $lastStmt = $conn->prepare("
                SELECT p.pollId, p.title, p.endsAt, p.winnerBookId, b.bookTitle, b.bookAuthor, b.coverArtURL
                FROM bookPolls p
                LEFT JOIN books b ON p.winnerBookId = b.bookId
                WHERE p.clubId = ? AND p.status = 'closed' AND p.winnerBookId IS NOT NULL
                ORDER BY p.pollId DESC
                LIMIT 1
            ");
            $lastStmt->execute([$clubId]);
            if ($lastRow = $lastStmt->fetch(PDO::FETCH_ASSOC)) {
                $lastRow['coverArtURL'] = normalizeBookCover($lastRow['coverArtURL'] ?? '');
                $lastClosedPoll = $lastRow;
            }

            $myProgress = null;
            $activeReadersCount = 0;
            $clubDiscordCfg = parseClubDiscordConfig($club);
            if (!empty($currentlyReading[0])) {
                $curId = (int) $currentlyReading[0]['bookId'];
                $mpStmt = $conn->prepare("SELECT currentChapter, currentPage, status, optedInRole FROM userBookProgress WHERE bookId = ? AND userId = ? LIMIT 1");
                $mpStmt->execute([$curId, $user['idUsers']]);
                $mp = $mpStmt->fetch(PDO::FETCH_ASSOC);
                if ($mp) {
                    $myProgress = [
                        'currentChapter' => $mp['currentChapter'],
                        'currentPage'    => (int) $mp['currentPage'],
                        'status'         => $mp['status'],
                        'optedInRole'    => (int) $mp['optedInRole'] === 1,
                    ];
                }
                $rcStmt = $conn->prepare("SELECT COUNT(*) FROM userBookProgress WHERE bookId = ? AND (optedInRole = 1 OR status = 'reading')");
                $rcStmt->execute([$curId]);
                $activeReadersCount = (int) $rcStmt->fetchColumn();
            }

            jsonResponse([
                'ok' => true,
                'isAdmin' => $isAdmin,
                'activeTimeout' => getActiveTimeout($conn, $clubId, $user['idUsers']),
                'currentlyReading' => $currentlyReading,
                'myProgress' => $myProgress,
                'activeReadersCount' => $activeReadersCount,
                'hasReadingRole' => !empty($clubDiscordCfg['bot']['readingRoleId']),
                'queue' => $queue,
                'suggestions' => $suggestions,
                'finished' => $finished,
                'activePoll' => $activePoll,
                'lastClosedPoll' => $lastClosedPoll,
            ]);
        }

        case 'book_search': {
            $user = requireAuth($conn);
            $activeClub = getActiveClub($conn, $user['idUsers']);
            $filterMature = $activeClub ? !isClubAdult($activeClub) : true;
            $q = trim($_GET['q'] ?? '');
            if (strlen($q) < 2) {
                jsonResponse(['ok' => true, 'results' => [], 'maturityFiltered' => $filterMature]);
            }

            $results = [];

            // Primary: Open Library Search API (free, reliable, high-res cover art)
            $olUrl = 'https://openlibrary.org/search.json?q=' . urlencode($q) . '&limit=12&fields=title,author_name,first_publish_year,cover_i,key,first_sentence,subject';
            $olData = fetchExternalJson($olUrl);
            if ($olData && !empty($olData['docs']) && is_array($olData['docs'])) {
                foreach ($olData['docs'] as $doc) {
                    $title = trim((string) ($doc['title'] ?? ''));
                    if ($title === '') {
                        continue;
                    }
                    $authors = isset($doc['author_name']) && is_array($doc['author_name'])
                        ? implode(', ', array_slice($doc['author_name'], 0, 2))
                        : 'Unknown Author';
                    $cover = !empty($doc['cover_i'])
                        ? 'https://covers.openlibrary.org/b/id/' . urlencode((string) $doc['cover_i']) . '-L.jpg'
                        : '';
                    $workKey = (string) ($doc['key'] ?? '');
                    $infoLink = $workKey !== '' ? 'https://openlibrary.org' . $workKey : '';
                    $desc = '';
                    if (!empty($doc['first_sentence'])) {
                        $desc = is_array($doc['first_sentence']) ? (string) ($doc['first_sentence'][0] ?? '') : (string) $doc['first_sentence'];
                    }
                    $subjects = isset($doc['subject']) && is_array($doc['subject']) ? array_slice($doc['subject'], 0, 20) : [];
                    $cand = [
                        'title' => $title,
                        'author' => $authors,
                        'year' => (string) ($doc['first_publish_year'] ?? ''),
                        'coverUrl' => $cover,
                        'description' => $desc,
                        'infoLink' => $infoLink,
                        'workKey' => $workKey,
                        'subjects' => $subjects,
                    ];
                    if ($filterMature && isBookSearchResultMature($cand)) {
                        continue;
                    }
                    unset($cand['subjects']);
                    $results[] = $cand;
                    if (count($results) >= 8) break;
                }
            }

            // Fallback: Google Books API
            if (empty($results)) {
                $gbUrl = 'https://www.googleapis.com/books/v1/volumes?q=' . urlencode($q) . '&maxResults=12&printType=books';
                $gbData = fetchExternalJson($gbUrl);
                if ($gbData && !empty($gbData['items']) && is_array($gbData['items'])) {
                    foreach ($gbData['items'] as $item) {
                        $info = $item['volumeInfo'] ?? [];
                        $title = trim((string) ($info['title'] ?? ''));
                        if ($title === '') {
                            continue;
                        }
                        $authors = isset($info['authors']) && is_array($info['authors']) ? implode(', ', $info['authors']) : 'Unknown Author';
                        $cover = $info['imageLinks']['thumbnail'] ?? ($info['imageLinks']['smallThumbnail'] ?? '');
                        if ($cover !== '') {
                            $cover = preg_replace('/^http:/i', 'https:', $cover);
                            $cover = str_replace('&edge=curl', '', $cover);
                        }
                        $year = '';
                        if (!empty($info['publishedDate']) && preg_match('/^\d{4}/', (string) $info['publishedDate'], $m)) {
                            $year = $m[0];
                        }
                        $desc = trim((string) ($info['description'] ?? ''));
                        if (strlen($desc) > 600) {
                            $desc = substr($desc, 0, 597) . '...';
                        }
                        $cand = [
                            'title' => $title,
                            'author' => $authors,
                            'year' => $year,
                            'coverUrl' => $cover,
                            'description' => $desc,
                            'infoLink' => $info['infoLink'] ?? ($info['canonicalVolumeLink'] ?? ''),
                            'workKey' => '',
                            'isMature' => strtoupper((string) ($info['maturityRating'] ?? '')) === 'MATURE',
                            'subjects' => isset($info['categories']) && is_array($info['categories']) ? $info['categories'] : [],
                        ];
                        if ($filterMature && isBookSearchResultMature($cand)) {
                            continue;
                        }
                        unset($cand['isMature'], $cand['subjects']);
                        $results[] = $cand;
                        if (count($results) >= 8) break;
                    }
                }
            }

            jsonResponse(['ok' => true, 'results' => $results, 'maturityFiltered' => $filterMature]);
        }

        case 'book_work_summary': {
            requireAuth($conn);
            $workKey = trim($_GET['key'] ?? '');
            if (!preg_match('#^/works/OL[0-9A-Za-z]+$#', $workKey)) {
                jsonResponse(['ok' => true, 'description' => '']);
            }
            $data = fetchExternalJson('https://openlibrary.org' . $workKey . '.json');
            $desc = '';
            if ($data && isset($data['description'])) {
                $desc = is_array($data['description']) ? (string) ($data['description']['value'] ?? '') : (string) $data['description'];
            }
            $desc = trim($desc);
            if (strlen($desc) > 600) {
                $desc = substr($desc, 0, 597) . '...';
            }
            jsonResponse(['ok' => true, 'description' => $desc]);
        }

        case 'book_fetch_link': {
            $user = requireAuth($conn);
            $activeClub = getActiveClub($conn, $user['idUsers']);
            $body = getJsonBody();
            $rawUrl = trim((string) ($body['url'] ?? ''));
            $normalizedUrl = normalizeHttpUrl($rawUrl);
            if ($normalizedUrl === '') {
                jsonResponse(['ok' => false, 'error' => 'Please enter a valid web link (starting with https://).'], 400);
            }
            if ($activeClub && !isClubAdult($activeClub) && isBlockedAdultDomain($normalizedUrl)) {
                jsonResponse(['ok' => false, 'autoModBlocked' => true, 'error' => 'Auto-Moderation blocked this link: adult-only websites are not allowed in a non-18+ club.'], 400);
            }

            $platformInfo = detectOnlineWorkPlatform($normalizedUrl);

            // For AO3 works, request with view_adult=true so adult-gated fics still return metadata
            $fetchUrl = $normalizedUrl;
            if ($platformInfo['platform'] === 'ao3' && str_contains($fetchUrl, '/works/') && !str_contains($fetchUrl, 'view_adult=')) {
                $fetchUrl .= (str_contains($fetchUrl, '?') ? '&' : '?') . 'view_adult=true';
            }

            $html = fetchExternalHtml($fetchUrl);
            if ($html === null) {
                jsonResponse([
                    'ok' => true,
                    'fetched' => false,
                    'readUrl' => $normalizedUrl,
                    'platform' => $platformInfo['platform'],
                    'platformLabel' => $platformInfo['label'],
                    'workType' => $platformInfo['workType'],
                    'title' => '',
                    'author' => '',
                    'description' => '',
                    'coverUrl' => '',
                    'warning' => "Couldn't auto-pull details from {$platformInfo['label']} (the site may block automated requests). Your link is saved — fill in the title and author below!",
                ]);
            }

            $meta = extractOnlineWorkMetadata($html, $normalizedUrl, $platformInfo);
            $maturity = detectOnlineWorkMaturity($html, $normalizedUrl, $platformInfo['platform']);
            if ($activeClub && !isClubAdult($activeClub)) {
                requireAutoModBook($activeClub, [
                    'title'          => $meta['title'],
                    'author'         => $meta['author'],
                    'description'    => $meta['description'],
                    'url'            => $normalizedUrl,
                    'isMature'       => $maturity['isMature'],
                    'maturityReason' => $maturity['reason'],
                ]);
            }
            $gotAny = ($meta['title'] !== '' || $meta['author'] !== '' || $meta['description'] !== '' || $meta['coverUrl'] !== '');

            jsonResponse([
                'ok' => true,
                'fetched' => $gotAny,
                'readUrl' => $normalizedUrl,
                'platform' => $platformInfo['platform'],
                'platformLabel' => $platformInfo['label'],
                'workType' => $platformInfo['workType'],
                'title' => $meta['title'],
                'author' => $meta['author'],
                'description' => $meta['description'],
                'coverUrl' => $meta['coverUrl'],
                'warning' => $gotAny ? '' : "Page loaded, but details couldn't be detected automatically. Fill in the title and author below!",
            ]);
        }

        case 'book_add': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            requireNotTimedOut($conn, (int) $club['clubId'], $user['idUsers']);
            $title = trim($_POST['bookTitle'] ?? '');
            $author = trim($_POST['bookAuthor'] ?? '');
            $description = trim($_POST['bookDescription'] ?? '');
            $whereToBuy = normalizeHttpUrl((string) ($_POST['whereToBuy'] ?? ''));
            $remoteCover = trim($_POST['coverArtUrl'] ?? '');
            $workType = trim((string) ($_POST['workType'] ?? 'book'));
            if (!in_array($workType, ['book', 'fanfic', 'webtoon', 'webnovel', 'online'], true)) {
                $workType = 'book';
            }

            if ($title === '' || $author === '') {
                jsonResponse(['ok' => false, 'error' => 'Title and author/creator are required.'], 400);
            }
            requireAutoModBook($club, [
                'bookTitle'       => $title,
                'bookAuthor'      => $author,
                'bookDescription' => $description,
                'whereToBuy'      => $whereToBuy,
            ]);

            $validRemoteCover = null;
            if ($remoteCover !== '' && filter_var($remoteCover, FILTER_VALIDATE_URL)) {
                $scheme = strtolower((string) parse_url($remoteCover, PHP_URL_SCHEME));
                if (in_array($scheme, ['http', 'https'], true)) {
                    $validRemoteCover = $remoteCover;
                }
            }

            $coverUrl = handleImageUpload('coverArt') ?? $validRemoteCover ?? 'img/book-placeholder.svg';

            // New book suggestions enter the Voting / Suggestions section (readingStatus = 3)
            $ins = $conn->prepare("
                INSERT INTO books (clubId, bookTitle, bookAuthor, chosenBy, coverArtURL, chapter, pageNumber, customGoal, readingStatus, groupPicture, whereToBuy, workType, bookDescription)
                VALUES (?, ?, ?, ?, ?, '', 0, 'Set Goal', 3, '', ?, ?, ?)
            ");
            $ins->execute([(int) $club['clubId'], $title, $author, $user['uidUsers'], $coverUrl, $whereToBuy, $workType, $description]);
            $newBookId = (int) $conn->lastInsertId();

            $typeLabels = [
                'book'     => 'Book',
                'fanfic'   => 'Fan Fiction',
                'webtoon'  => 'Webtoon / Comic',
                'webnovel' => 'Web Novel',
                'online'   => 'Online Work',
            ];
            $typeLabel = $typeLabels[$workType] ?? 'Book';

            sendClubDiscordEmbed($club, 'onBookSuggested', [
                'title'       => "📚 New {$typeLabel} Nominated for Voting!",
                'description' => "**{$title}** has been suggested for the next club vote." . ($whereToBuy !== '' ? "\n[Read / Info]({$whereToBuy})" : ''),
                'color'       => 0x1eadf0,
                'url'         => buildAppDeepLink('library', $club),
                'thumbnail'   => ['url' => $coverUrl],
                'fields'      => [
                    ['name' => 'Author', 'value' => $author, 'inline' => true],
                    ['name' => 'Suggested By', 'value' => $user['displayName'], 'inline' => true],
                ],
            ]);

            jsonResponse(['ok' => true, 'bookId' => $newBookId]);
        }

        case 'book_remove_suggestion': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);

            $stmt = $conn->prepare("SELECT chosenBy, readingStatus FROM books WHERE bookId = ? AND clubId = ?");
            $stmt->execute([$bookId, $clubId]);
            $bk = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$bk || (int) $bk['readingStatus'] !== 3) {
                jsonResponse(['ok' => false, 'error' => 'Suggestion not found.'], 404);
            }
            if ($bk['chosenBy'] !== $user['uidUsers'] && !$isStaff) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized to remove this suggestion.'], 403);
            }

            $openPollsStmt = $conn->prepare("
                SELECT p.pollId
                FROM bookPollOptions o
                INNER JOIN bookPolls p ON o.pollId = p.pollId
                WHERE o.bookId = ? AND p.status = 'open'
            ");
            $openPollsStmt->execute([$bookId]);
            $openPollIds = array_map('intval', $openPollsStmt->fetchAll(PDO::FETCH_COLUMN));

            if (!empty($openPollIds)) {
                if (!$isStaff) {
                    jsonResponse(['ok' => false, 'error' => 'Cannot remove a book that is currently in an active vote.'], 400);
                }
                // Moderators and admins can remove books from the voting queue at any time
                $conn->prepare("DELETE FROM bookPollVotes WHERE bookId = ?")->execute([$bookId]);
                $conn->prepare("DELETE FROM bookPollOptions WHERE bookId = ?")->execute([$bookId]);
                $remOptStmt = $conn->prepare("SELECT COUNT(*) FROM bookPollOptions WHERE pollId = ?");
                $closeEmptyStmt = $conn->prepare("UPDATE bookPolls SET status = 'closed' WHERE pollId = ?");
                foreach ($openPollIds as $pid) {
                    $remOptStmt->execute([$pid]);
                    if ((int) $remOptStmt->fetchColumn() === 0) {
                        $closeEmptyStmt->execute([$pid]);
                    }
                }
            }

            $conn->prepare("DELETE FROM booksComments WHERE bookId = ?")->execute([$bookId]);
            $conn->prepare("DELETE FROM bookRatings WHERE bookId = ?")->execute([$bookId]);
            $conn->prepare("DELETE FROM books WHERE bookId = ? AND clubId = ?")->execute([$bookId, $clubId]);
            jsonResponse(['ok' => true]);
        }

        case 'book_poll_start': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can initiate a voting period.'], 403);
            }
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();

            // Check if an open poll already exists
            $openChk = $conn->prepare("SELECT pollId FROM bookPolls WHERE clubId = ? AND status = 'open' LIMIT 1");
            $openChk->execute([$clubId]);
            if ($openChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'A vote is already open for this club.'], 409);
            }

            $title = trim($body['title'] ?? 'Vote for Next Book');
            if ($title === '') {
                $title = 'Vote for Next Book';
            }

            $durationValue = (int) ($body['durationValue'] ?? 24);
            $durationUnit = $body['durationUnit'] ?? 'hours';
            $multiplier = match ($durationUnit) {
                'minutes' => 60,
                'days' => 86400,
                default => 3600,
            };
            $durationSeconds = $durationValue * $multiplier;
            if ($durationSeconds < 60 || $durationSeconds > 30 * 86400) {
                jsonResponse(['ok' => false, 'error' => 'Vote duration must be between 1 minute and 30 days.'], 400);
            }

            $bookIds = isset($body['bookIds']) && is_array($body['bookIds'])
                ? array_values(array_unique(array_map('intval', $body['bookIds'])))
                : [];
            if (empty($bookIds)) {
                jsonResponse(['ok' => false, 'error' => 'Select at least one suggested book to include in the vote.'], 400);
            }

            // Verify all selected books belong to this club and are in suggested status (3)
            $placeholders = implode(',', array_fill(0, count($bookIds), '?'));
            $validStmt = $conn->prepare("
                SELECT bookId FROM books
                WHERE clubId = ? AND readingStatus = 3 AND bookId IN ($placeholders)
            ");
            $validStmt->execute(array_merge([$clubId], $bookIds));
            $validBookIds = array_map('intval', $validStmt->fetchAll(PDO::FETCH_COLUMN));
            if (empty($validBookIds)) {
                jsonResponse(['ok' => false, 'error' => 'No valid suggested books were selected.'], 400);
            }

            $insPoll = $conn->prepare("
                INSERT INTO bookPolls (clubId, createdBy, title, status, endsAt)
                VALUES (?, ?, ?, 'open', DATE_ADD(NOW(), INTERVAL ? SECOND))
            ");
            $insPoll->execute([$clubId, $user['idUsers'], $title, $durationSeconds]);
            $pollId = (int) $conn->lastInsertId();

            $insOpt = $conn->prepare("INSERT INTO bookPollOptions (pollId, bookId) VALUES (?, ?)");
            foreach ($validBookIds as $bid) {
                $insOpt->execute([$pollId, $bid]);
            }

            $optTitlesStmt = $conn->prepare("
                SELECT b.bookTitle, b.bookAuthor, b.coverArtURL
                FROM bookPollOptions o
                INNER JOIN books b ON o.bookId = b.bookId
                WHERE o.pollId = ?
            ");
            $optTitlesStmt->execute([$pollId]);
            $optRows = $optTitlesStmt->fetchAll(PDO::FETCH_ASSOC);
            $nomineeLines = array_map(
                fn($r) => "• **{$r['bookTitle']}** by {$r['bookAuthor']}",
                $optRows
            );
            $firstCover = !empty($optRows[0]) ? normalizeBookCover($optRows[0]['coverArtURL'] ?? '') : 'img/book-placeholder.svg';

            createAutomatedPost(
                $conn,
                $clubId,
                $user['uidUsers'],
                'vote_started',
                "{$user['displayName']} started a book vote: {$title}. Cast your vote below!",
                $firstCover,
                [
                    'pollId'        => $pollId,
                    'title'         => $title,
                    'durationLabel' => "{$durationValue} {$durationUnit}",
                    'startedBy'     => $user['displayName'],
                ]
            );

            sendClubDiscordEmbed($club, 'onVoteStarted', [
                'title'       => '🗳️ ' . $title,
                'description' => "Voting is now open for **{$durationValue} {$durationUnit}**!\n\n" . implode("\n", $nomineeLines),
                'color'       => 0x1eadf0,
                'url'         => buildAppDeepLink('library', $club),
                'fields'      => [
                    ['name' => 'Started By', 'value' => $user['displayName'], 'inline' => true],
                    ['name' => 'Duration', 'value' => "{$durationValue} {$durationUnit}", 'inline' => true],
                ],
            ]);

            jsonResponse(['ok' => true, 'pollId' => $pollId]);
        }

        case 'book_poll_vote': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $pollId = (int) ($body['pollId'] ?? 0);
            $bookId = (int) ($body['bookId'] ?? 0);

            // Look up the poll's club so members can vote from either the club stream or All-Clubs Feed
            $pollClubStmt = $conn->prepare("SELECT c.* FROM bookPolls p INNER JOIN clubs c ON p.clubId = c.clubId WHERE p.pollId = ?");
            $pollClubStmt->execute([$pollId]);
            $pollClub = $pollClubStmt->fetch(PDO::FETCH_ASSOC);
            if (!$pollClub) {
                jsonResponse(['ok' => false, 'error' => 'Vote not found.'], 404);
            }
            $clubId = (int) $pollClub['clubId'];
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([$clubId, $user['idUsers']]);
            if (!$memChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'You must be a member of this club to vote.'], 403);
            }
            requireNotTimedOut($conn, $clubId, $user['idUsers']);

            finalizeExpiredPolls($conn, $pollClub);

            $pollStmt = $conn->prepare("SELECT pollId FROM bookPolls WHERE pollId = ? AND clubId = ? AND status = 'open' AND endsAt > NOW()");
            $pollStmt->execute([$pollId, $clubId]);
            if (!$pollStmt->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'This vote has already ended.'], 400);
            }

            $optStmt = $conn->prepare("SELECT optionId FROM bookPollOptions WHERE pollId = ? AND bookId = ?");
            $optStmt->execute([$pollId, $bookId]);
            if (!$optStmt->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'Invalid book option for this vote.'], 400);
            }

            $voteStmt = $conn->prepare("
                INSERT INTO bookPollVotes (pollId, bookId, userId)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE bookId = VALUES(bookId), createdAt = CURRENT_TIMESTAMP
            ");
            $voteStmt->execute([$pollId, $bookId, $user['idUsers']]);
            jsonResponse(['ok' => true]);
        }

        case 'book_poll_close': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $body = getJsonBody();
            $pollId = (int) ($body['pollId'] ?? 0);

            $pollStmt = $conn->prepare("SELECT createdBy FROM bookPolls WHERE pollId = ? AND clubId = ? AND status = 'open'");
            $pollStmt->execute([$pollId, $clubId]);
            $creatorId = $pollStmt->fetchColumn();
            if ($creatorId === false) {
                jsonResponse(['ok' => false, 'error' => 'Open vote not found.'], 404);
            }
            if ((int) $creatorId !== $user['idUsers'] && !isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only the vote creator, a moderator, or a club admin can end the vote early.'], 403);
            }

            $winner = closePollAndSelectWinner($conn, $club, $pollId);
            jsonResponse(['ok' => true, 'winner' => $winner]);
        }

        case 'book_start_reading': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only club admins or moderators can start a new book.'], 403);
            }
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);

            $conn->prepare("UPDATE books SET readingStatus = 0 WHERE clubId = ? AND readingStatus = 1")
                ->execute([$clubId]);
            $conn->prepare("UPDATE books SET readingStatus = 1 WHERE bookId = ? AND clubId = ?")
                ->execute([$bookId, $clubId]);

            $bStmt = $conn->prepare("SELECT bookTitle, bookAuthor, coverArtURL FROM books WHERE bookId = ?");
            $bStmt->execute([$bookId]);
            if ($bk = $bStmt->fetch(PDO::FETCH_ASSOC)) {
                $coverUrl = normalizeBookCover($bk['coverArtURL'] ?? '');
                createAutomatedPost(
                    $conn,
                    $clubId,
                    $user['uidUsers'],
                    'book_started',
                    "Our new club read is {$bk['bookTitle']} by " . ($bk['bookAuthor'] ?: 'Unknown Author') . "!",
                    $coverUrl,
                    [
                        'bookId'     => $bookId,
                        'bookTitle'  => $bk['bookTitle'],
                        'bookAuthor' => $bk['bookAuthor'] ?: 'Unknown Author',
                        'coverUrl'   => $coverUrl,
                        'startedBy'  => $user['displayName'],
                    ]
                );
                sendClubDiscordEmbed($club, 'onNewBook', [
                    'title'       => '📖 Now Reading a New Book!',
                    'description' => "Our club has started reading **{$bk['bookTitle']}**!",
                    'color'       => 0x0afb60,
                    'url'         => buildAppDeepLink('library', $club),
                    'thumbnail'   => ['url' => $bk['coverArtURL'] ?? ''],
                    'fields'      => [
                        ['name' => 'Author', 'value' => $bk['bookAuthor'] ?: 'Unknown', 'inline' => true],
                        ['name' => 'Started By', 'value' => $user['displayName'], 'inline' => true],
                    ],
                ]);
                discordCreateAutoThread(
                    $club,
                    "📖 Reading Discussion: {$bk['bookTitle']}",
                    "Our club just started reading **{$bk['bookTitle']}** by **" . ($bk['bookAuthor'] ?: 'Unknown') . "**! Share your chapter reactions and theories here.",
                    buildAppDeepLink('library', $club)
                );
                if (!empty(parseClubDiscordConfig($club)['bot']['dashboardChannelId'])) {
                    syncClubPinnedDashboard($conn, $club);
                }
            }
            jsonResponse(['ok' => true]);
        }

        case 'book_update_goal': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);
            $goalType = $body['goalType'] ?? 'custom';
            $goalValue = trim($body['goalValue'] ?? '');
            $rawDueDate = trim((string) ($body['goalDueDate'] ?? ''));
            $goalDueDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDueDate) ? $rawDueDate : null;

            $pageNum = 0;
            $chapter = '';
            $custom = '';
            if ($goalType === 'page') {
                $pageNum = (int) $goalValue;
                $goalLabel = "Read to page {$pageNum}";
            } elseif ($goalType === 'chapter') {
                $chapter = $goalValue;
                $goalLabel = "Read to chapter {$chapter}";
            } else {
                $custom = $goalValue !== '' ? $goalValue : 'Set Goal';
                $goalLabel = $custom;
            }

            $conn->prepare("UPDATE books SET pageNumber = ?, chapter = ?, customGoal = ?, goalDueDate = ?, goalReminderSent = 0 WHERE bookId = ? AND clubId = ?")
                ->execute([$pageNum, $chapter, $custom, $goalDueDate, $bookId, $clubId]);

            $bStmt = $conn->prepare("SELECT bookTitle, bookAuthor, coverArtURL FROM books WHERE bookId = ?");
            $bStmt->execute([$bookId]);
            $bk = $bStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $coverUrl = !empty($bk['coverArtURL']) ? (string) $bk['coverArtURL'] : 'img/book-placeholder.svg';

            createAutomatedPost(
                $conn,
                $clubId,
                $user['uidUsers'],
                'goal_updated',
                "New reading goal for " . ($bk['bookTitle'] ?? 'our current book') . ": {$goalLabel}" . ($goalDueDate ? " (by {$goalDueDate})" : ''),
                $coverUrl,
                [
                    'bookId'      => $bookId,
                    'bookTitle'   => $bk['bookTitle'] ?? 'Current Book',
                    'bookAuthor'  => $bk['bookAuthor'] ?? '',
                    'coverUrl'    => $coverUrl,
                    'goalLabel'   => $goalLabel,
                    'goalDueDate' => $goalDueDate,
                    'updatedBy'   => $user['displayName'],
                ]
            );

            $fields = [
                ['name' => 'Book', 'value' => $bk['bookTitle'] ?? 'Current Book', 'inline' => true],
                ['name' => 'Updated By', 'value' => $user['displayName'], 'inline' => true],
            ];
            if ($goalDueDate) {
                $fields[] = ['name' => 'Target Date', 'value' => $goalDueDate, 'inline' => true];
            }

            sendClubDiscordEmbed($club, 'onGoalUpdate', [
                'title'       => '🎯 Reading Goal Updated!',
                'description' => "**{$goalLabel}**",
                'color'       => 0x1eadf0,
                'thumbnail'   => ['url' => $bk['coverArtURL'] ?? ''],
                'fields'      => $fields,
            ]);
            if (!empty(parseClubDiscordConfig($club)['bot']['dashboardChannelId'])) {
                syncClubPinnedDashboard($conn, $club);
            }
            jsonResponse(['ok' => true]);
        }

        case 'book_detail': {
            $user = requireAuth($conn);
            $bookId = (int) ($_GET['bookId'] ?? 0);
            $stmt = $conn->prepare("SELECT * FROM books WHERE bookId = ?");
            $stmt->execute([$bookId]);
            $book = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$book) {
                jsonResponse(['ok' => false, 'error' => 'Book not found.'], 404);
            }
            $book['coverArtURL'] = normalizeBookCover($book['coverArtURL'] ?? '');

            $avgStmt = $conn->prepare("SELECT ROUND(AVG(rating), 2) FROM bookRatings WHERE bookId = ?");
            $avgStmt->execute([$bookId]);
            $book['avgRating'] = (float) ($avgStmt->fetchColumn() ?: 0);

            $myStmt = $conn->prepare("SELECT rating FROM bookRatings WHERE bookId = ? AND uidUsers = ?");
            $myStmt->execute([$bookId, $user['uidUsers']]);
            $book['myRating'] = (int) ($myStmt->fetchColumn() ?: 0);

            $cmtStmt = $conn->prepare("
                SELECT bc.*, u.firstName, u.lastName, u.displayPreference, u.profilepic AS userAvatar
                FROM booksComments bc
                LEFT JOIN users u ON bc.uidUsers = u.uidUsers
                WHERE bc.bookId = ?
                ORDER BY bc.commentId DESC
            ");
            $cmtStmt->execute([$bookId]);
            $comments = array_map(function ($c) {
                return [
                    'commentId' => (int) $c['commentId'],
                    'uidUsers' => $c['uidUsers'],
                    'authorName' => formatDisplayName($c),
                    'authorAvatar' => normalizeAvatar($c['userAvatar'] ?: $c['profilepic']),
                    'commentText' => $c['commentText'],
                    'spoiler' => (int) $c['spoiler'] === 1,
                ];
            }, $cmtStmt->fetchAll(PDO::FETCH_ASSOC));

            jsonResponse(['ok' => true, 'book' => $book, 'comments' => $comments]);
        }

        case 'book_rate': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);
            $bcStmt = $conn->prepare("SELECT clubId FROM books WHERE bookId = ?");
            $bcStmt->execute([$bookId]);
            $bClubId = (int) $bcStmt->fetchColumn();
            if ($bClubId > 0) {
                requireNotTimedOut($conn, $bClubId, $user['idUsers']);
            }
            $rating = max(1, min(5, (int) ($body['rating'] ?? 0)));
            $reviewText = trim((string) ($body['reviewText'] ?? ''));
            if ($reviewText !== '' && $bClubId > 0) {
                $rcStmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ? LIMIT 1");
                $rcStmt->execute([$bClubId]);
                if ($rcClub = $rcStmt->fetch(PDO::FETCH_ASSOC)) {
                    requireAutoModText($rcClub, $reviewText, 'book review');
                }
            }
            $isSpoiler = !empty($body['isSpoiler']);
            $shareToDiscord = !array_key_exists('shareToDiscord', $body) || !empty($body['shareToDiscord']);

            $chk = $conn->prepare("SELECT ratingId FROM bookRatings WHERE bookId = ? AND uidUsers = ?");
            $chk->execute([$bookId, $user['uidUsers']]);
            if ($chk->fetch()) {
                $conn->prepare("UPDATE bookRatings SET rating = ? WHERE bookId = ? AND uidUsers = ?")
                    ->execute([$rating, $bookId, $user['uidUsers']]);
            } else {
                $conn->prepare("INSERT INTO bookRatings (uidUsers, bookId, rating) VALUES (?, ?, ?)")
                    ->execute([$user['uidUsers'], $bookId, $rating]);
            }

            if ($reviewText !== '') {
                $conn->prepare("INSERT INTO booksComments (bookId, uidUsers, profilepic, commentText, spoiler) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$bookId, $user['uidUsers'], $user['profilepic'], $reviewText, $isSpoiler ? 1 : 0]);
            }

            if ($bClubId > 0 && $shareToDiscord) {
                $bInfoStmt = $conn->prepare("SELECT b.*, c.clubId AS c_id, c.clubName, c.discordWebhookUrl, c.discordSettings, c.discordConfig, c.discordServerId FROM books b INNER JOIN clubs c ON c.clubId = b.clubId WHERE b.bookId = ?");
                $bInfoStmt->execute([$bookId]);
                if ($rowInfo = $bInfoStmt->fetch(PDO::FETCH_ASSOC)) {
                    $dSet = parseDiscordSettings($rowInfo);
                    if (!empty($dSet['onBookReview'])) {
                        sendBookReviewDiscordCard($rowInfo, $rowInfo, $user['displayName'], $rating, $reviewText, $isSpoiler);
                    }
                }
            }
            jsonResponse(['ok' => true, 'message' => $reviewText !== '' ? 'Rating & review saved!' : 'Rating saved!']);
        }

        case 'book_toggle_reading_role': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);
            if ($bookId <= 0) {
                $bookId = (int) $conn->query("SELECT bookId FROM books WHERE clubId = $clubId AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1")->fetchColumn();
            }
            if ($bookId <= 0) {
                jsonResponse(['ok' => false, 'error' => 'No active book found.'], 404);
            }

            $curStmt = $conn->prepare("SELECT optedInRole FROM userBookProgress WHERE bookId = ? AND userId = ?");
            $curStmt->execute([$bookId, $user['idUsers']]);
            $nextOpt = ((int) $curStmt->fetchColumn() !== 1);

            $conn->prepare("
                INSERT INTO userBookProgress (clubId, bookId, userId, status, optedInRole)
                VALUES (?, ?, ?, 'reading', ?)
                ON DUPLICATE KEY UPDATE optedInRole = VALUES(optedInRole)
            ")->execute([$clubId, $bookId, $user['idUsers'], $nextOpt ? 1 : 0]);

            $discordSynced = false;
            $discordNote = '';
            $cfg = parseClubDiscordConfig($club);
            if (!empty($cfg['bot']['readingRoleId']) && !empty($user['discordUserId'])) {
                $rRes = discordToggleReadingRole($club, (string) $user['discordUserId'], $nextOpt);
                $discordSynced = !empty($rRes['synced']);
                if (!$discordSynced && !empty($rRes['error'])) {
                    $discordNote = ' (Discord role sync note: ' . $rRes['error'] . ')';
                }
            } elseif (!empty($cfg['bot']['readingRoleId']) && empty($user['discordUserId'])) {
                $discordNote = ' Link your Discord on Profile to also get the Discord role!';
            }

            if (!empty($cfg['bot']['dashboardChannelId'])) {
                syncClubPinnedDashboard($conn, $club);
            }

            jsonResponse([
                'ok'            => true,
                'optedInRole'   => $nextOpt,
                'discordSynced' => $discordSynced,
                'message'       => ($nextOpt
                    ? ($discordSynced ? 'Opted in & added your Discord Currently Reading role!' : 'Marked as Currently Reading!')
                    : ($discordSynced ? 'Opted out & removed your Discord Currently Reading role.' : 'Removed from Currently Reading.')) . $discordNote,
            ]);
        }

        case 'book_progress_update': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);
            if ($bookId <= 0) {
                $bookId = (int) $conn->query("SELECT bookId FROM books WHERE clubId = $clubId AND readingStatus = 1 ORDER BY bookId DESC LIMIT 1")->fetchColumn();
            }
            if ($bookId <= 0) {
                jsonResponse(['ok' => false, 'error' => 'Book not found.'], 404);
            }

            $chapter = trim((string) ($body['currentChapter'] ?? ''));
            $page = max(0, (int) ($body['currentPage'] ?? 0));
            $status = (string) ($body['status'] ?? 'reading');
            if (!in_array($status, ['reading', 'finished', 'paused'], true)) {
                $status = 'reading';
            }

            $conn->prepare("
                INSERT INTO userBookProgress (clubId, bookId, userId, currentChapter, currentPage, status)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    currentChapter = VALUES(currentChapter),
                    currentPage = VALUES(currentPage),
                    status = VALUES(status)
            ")->execute([$clubId, $bookId, $user['idUsers'], substr($chapter, 0, 80), $page, $status]);

            jsonResponse(['ok' => true, 'message' => $status === 'finished' ? 'Marked book as finished!' : 'Reading progress updated!']);
        }

        case 'book_comment': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);
            $bcStmt = $conn->prepare("SELECT clubId FROM books WHERE bookId = ?");
            $bcStmt->execute([$bookId]);
            $bClubId = (int) $bcStmt->fetchColumn();
            if ($bClubId > 0) {
                requireNotTimedOut($conn, $bClubId, $user['idUsers']);
            }
            $text = trim($body['commentText'] ?? '');
            $spoiler = !empty($body['spoiler']) ? 1 : 0;
            if ($text === '') {
                jsonResponse(['ok' => false, 'error' => 'Comment cannot be empty.'], 400);
            }
            if ($bClubId > 0) {
                $bcClubStmt = $conn->prepare("SELECT * FROM clubs WHERE clubId = ? LIMIT 1");
                $bcClubStmt->execute([$bClubId]);
                if ($bcClub = $bcClubStmt->fetch(PDO::FETCH_ASSOC)) {
                    requireAutoModText($bcClub, $text, 'book comment');
                }
            }
            $conn->prepare("INSERT INTO booksComments (bookId, uidUsers, profilepic, commentText, spoiler) VALUES (?, ?, ?, ?, ?)")
                ->execute([$bookId, $user['uidUsers'], $user['profilepic'], $text, $spoiler]);

            if ($bClubId > 0) {
                $bcInfoStmt = $conn->prepare("SELECT b.bookTitle, b.coverArtURL, c.* FROM books b INNER JOIN clubs c ON b.clubId = c.clubId WHERE b.bookId = ?");
                $bcInfoStmt->execute([$bookId]);
                if ($bcInfo = $bcInfoStmt->fetch(PDO::FETCH_ASSOC)) {
                    $snippet = strlen($text) > 320 ? substr($text, 0, 317) . '...' : $text;
                    $formattedBody = formatDiscordSpoiler($snippet, $spoiler === 1);
                    sendClubDiscordEmbed($bcInfo, 'onBookComment', [
                        'title'       => ($spoiler === 1 ? '🙈 Spoiler Comment on ' : '💬 New Comment on ') . $bcInfo['bookTitle'],
                        'description' => $formattedBody,
                        'color'       => $spoiler === 1 ? 0xffb648 : 0x1eadf0,
                        'url'         => buildAppDeepLink('library', $bcInfo),
                        'thumbnail'   => ['url' => $bcInfo['coverArtURL'] ?? ''],
                        'fields'      => [
                            ['name' => 'Reader', 'value' => $user['displayName'], 'inline' => true],
                        ],
                    ]);
                }
            }
            jsonResponse(['ok' => true]);
        }

        // ==================== CALENDAR & MEETINGS ====================
        case 'calendar_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);

            $evtStmt = $conn->prepare("
                SELECT e.*, u.uidUsers, u.firstName, u.lastName, u.displayPreference,
                       (SELECT COUNT(*) FROM clubEventRsvps r WHERE r.eventId = e.eventId AND r.status = 'going') AS goingCount,
                       (SELECT COUNT(*) FROM clubEventRsvps r WHERE r.eventId = e.eventId AND r.status = 'maybe') AS maybeCount,
                       (SELECT r.status FROM clubEventRsvps r WHERE r.eventId = e.eventId AND r.userId = ? LIMIT 1) AS myRsvp
                FROM clubEvents e
                LEFT JOIN users u ON e.createdBy = u.idUsers
                WHERE e.clubId = ?
                ORDER BY e.startsAt ASC
            ");
            $evtStmt->execute([$user['idUsers'], $clubId]);
            $serverId = preg_replace('/[^0-9]/', '', (string) ($club['discordServerId'] ?? ''));
            $events = array_map(function ($e) use ($user, $isStaff, $serverId) {
                $dCid = (string) ($e['discordChannelId'] ?? '');
                return [
                    'eventId'            => (int) $e['eventId'],
                    'title'              => $e['title'],
                    'eventType'          => $e['eventType'],
                    'meetingMode'        => $e['meetingMode'],
                    'meetingUrl'         => $e['meetingUrl'],
                    'discordChannelId'   => $dCid,
                    'discordChannelType' => (string) ($e['discordChannelType'] ?? ''),
                    'discordVoiceUrl'    => ($dCid !== '' && $serverId !== '') ? "https://discord.com/channels/{$serverId}/{$dCid}" : '',
                    'jitsiRoom'          => (string) ($e['jitsiRoom'] ?? ''),
                    'location'           => $e['location'],
                    'description'        => $e['description'] ?? '',
                    'startsAt'           => $e['startsAt'],
                    'endsAt'             => $e['endsAt'],
                    'creatorName'        => formatDisplayName($e),
                    'goingCount'         => (int) $e['goingCount'],
                    'maybeCount'         => (int) $e['maybeCount'],
                    'myRsvp'             => $e['myRsvp'] ?: null,
                    'canDelete'          => ((int) $e['createdBy'] === $user['idUsers'] || $isStaff),
                ];
            }, $evtStmt->fetchAll(PDO::FETCH_ASSOC));

            // Also surface Currently Reading book's goal due date
            $goalStmt = $conn->prepare("
                SELECT bookId, bookTitle, bookAuthor, pageNumber, chapter, customGoal, goalDueDate
                FROM books
                WHERE clubId = ? AND readingStatus = 1 AND goalDueDate IS NOT NULL
            ");
            $goalStmt->execute([$clubId]);
            $readingGoals = array_map(function ($b) {
                $goalText = ((int) $b['pageNumber'] > 0)
                    ? "Read to page {$b['pageNumber']}"
                    : ($b['chapter'] !== '' ? "Read to chapter {$b['chapter']}" : ($b['customGoal'] ?: 'Reading Goal'));
                return [
                    'bookId'      => (int) $b['bookId'],
                    'bookTitle'   => $b['bookTitle'],
                    'bookAuthor'  => $b['bookAuthor'],
                    'goalText'    => $goalText,
                    'goalDueDate' => $b['goalDueDate'],
                ];
            }, $goalStmt->fetchAll(PDO::FETCH_ASSOC));

            // Also surface open book vote deadlines
            $pollStmt = $conn->prepare("
                SELECT pollId, title, endsAt
                FROM bookPolls
                WHERE clubId = ? AND status = 'open'
                ORDER BY endsAt ASC
            ");
            $pollStmt->execute([$clubId]);
            $pollDeadlines = array_map(function ($p) {
                return [
                    'pollId' => (int) $p['pollId'],
                    'title'  => $p['title'],
                    'endsAt' => $p['endsAt'],
                ];
            }, $pollStmt->fetchAll(PDO::FETCH_ASSOC));

            jsonResponse([
                'ok'            => true,
                'isStaff'       => $isStaff,
                'activeTimeout' => getActiveTimeout($conn, $clubId, $user['idUsers']),
                'events'        => $events,
                'readingGoals'  => $readingGoals,
                'pollDeadlines' => $pollDeadlines,
                'club'          => [
                    'clubId'               => $clubId,
                    'clubName'             => $club['clubName'],
                    'discordInviteUrl'     => $club['discordInviteUrl'] ?? '',
                    'discordServerId'      => $serverId,
                    'discordBotConfigured' => isDiscordBotConfigured(),
                ],
            ]);
        }

        case 'event_create': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            requireNotTimedOut($conn, $clubId, $user['idUsers']);
            $body = getJsonBody();

            $title = trim((string) ($body['title'] ?? ''));
            $eventType = trim((string) ($body['eventType'] ?? 'meeting'));
            if (!in_array($eventType, ['meeting', 'reading_goal', 'event'], true)) {
                $eventType = 'meeting';
            }
            $meetingMode = trim((string) ($body['meetingMode'] ?? 'zoom'));
            $allowedModes = ['zoom', 'google_meet', 'teams', 'discord', 'other_online', 'in_person', 'hybrid', 'none'];
            if (!in_array($meetingMode, $allowedModes, true)) {
                $meetingMode = 'none';
            }
            if ($eventType === 'reading_goal') {
                $meetingMode = 'none';
            }

            $meetingUrl = normalizeHttpUrl((string) ($body['meetingUrl'] ?? ''));
            $discordChannelId = preg_replace('/[^0-9]/', '', (string) ($body['discordChannelId'] ?? ''));
            $discordChannelType = strtolower(trim((string) ($body['discordChannelType'] ?? '')));
            if (!in_array($discordChannelType, ['voice', 'stage'], true)) {
                $discordChannelType = $discordChannelId !== '' ? 'voice' : '';
            }
            $enableJitsi = !empty($body['enableJitsi']);
            $jitsiRoom = '';
            if ($enableJitsi) {
                $slugClean = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($club['clubSlug'] ?? 'club'));
                $jitsiRoom = 'SpinelessBound-' . substr($slugClean ?: 'Club', 0, 24) . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
            }
            $serverId = preg_replace('/[^0-9]/', '', (string) ($club['discordServerId'] ?? ''));
            if ($discordChannelId !== '' && $meetingUrl === '' && $serverId !== '') {
                $meetingUrl = "https://discord.com/channels/{$serverId}/{$discordChannelId}";
            }
            $location = trim((string) ($body['location'] ?? ''));
            $description = trim((string) ($body['description'] ?? ''));
            $startsAtRaw = trim((string) ($body['startsAt'] ?? ''));
            $endsAtRaw = trim((string) ($body['endsAt'] ?? ''));

            if ($title === '') {
                jsonResponse(['ok' => false, 'error' => 'Event title is required.'], 400);
            }
            requireAutoModText($club, $title . ' ' . $location . ' ' . $description, 'calendar event');
            $startTs = strtotime($startsAtRaw);
            if ($startTs === false) {
                jsonResponse(['ok' => false, 'error' => 'Please choose a valid start date and time.'], 400);
            }
            $startsAt = date('Y-m-d H:i:s', $startTs);
            $endsAt = null;
            if ($endsAtRaw !== '') {
                $endTs = strtotime($endsAtRaw);
                if ($endTs !== false && $endTs > $startTs) {
                    $endsAt = date('Y-m-d H:i:s', $endTs);
                }
            }

            $ins = $conn->prepare("
                INSERT INTO clubEvents (clubId, createdBy, title, eventType, meetingMode, meetingUrl, discordChannelId, discordChannelType, jitsiRoom, location, description, startsAt, endsAt)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$clubId, $user['idUsers'], substr($title, 0, 255), $eventType, $meetingMode, $meetingUrl, $discordChannelId, $discordChannelType, $jitsiRoom, substr($location, 0, 255), $description, $startsAt, $endsAt]);
            $eventId = (int) $conn->lastInsertId();

            // Auto-RSVP creator as going
            if ($eventType !== 'reading_goal') {
                $conn->prepare("INSERT IGNORE INTO clubEventRsvps (eventId, userId, status) VALUES (?, ?, 'going')")
                    ->execute([$eventId, $user['idUsers']]);
            }

            $modeLabels = [
                'zoom'         => 'Zoom',
                'google_meet'  => 'Google Meet',
                'teams'        => 'Microsoft Teams',
                'discord'      => 'Discord',
                'other_online' => 'Online Meeting',
                'in_person'    => 'In-Person',
                'hybrid'       => 'Hybrid (In-Person + Online)',
                'none'         => 'Club Milestone',
            ];
            $fields = [
                ['name' => 'When', 'value' => date('M j, Y \a\t g:i A', $startTs), 'inline' => true],
                ['name' => 'Format', 'value' => $modeLabels[$meetingMode] ?? $meetingMode, 'inline' => true],
            ];
            if ($location !== '') {
                $fields[] = ['name' => 'Location', 'value' => $location, 'inline' => false];
            }
            if ($meetingUrl !== '') {
                $fields[] = ['name' => 'Meeting Link', 'value' => $meetingUrl, 'inline' => false];
            }

            createAutomatedPost(
                $conn,
                $clubId,
                $user['uidUsers'],
                'event_created',
                "{$user['displayName']} scheduled {$title} for " . date('M j, Y \a\t g:i A', $startTs) . ".",
                '',
                [
                    'eventId'     => $eventId,
                    'title'       => $title,
                    'eventType'   => $eventType,
                    'meetingMode' => $meetingMode,
                    'startsAt'    => $startsAt,
                    'endsAt'      => $endsAt,
                    'location'    => $location,
                    'meetingUrl'  => $meetingUrl,
                    'description' => $description,
                    'createdBy'   => $user['displayName'],
                ]
            );

            $discordEventId = discordCreateScheduledEvent($club, [
                'title'              => $title,
                'startsAt'           => $startsAt,
                'endsAt'             => $endsAt,
                'location'           => $location,
                'meetingUrl'         => $meetingUrl,
                'discordChannelId'   => $discordChannelId,
                'discordChannelType' => $discordChannelType,
                'description'        => $description,
            ]);
            if ($discordEventId) {
                $conn->prepare("UPDATE clubEvents SET discordEventId = ? WHERE eventId = ?")
                    ->execute([$discordEventId, $eventId]);
            }
            if (!empty(parseClubDiscordConfig($club)['bot']['dashboardChannelId'])) {
                syncClubPinnedDashboard($conn, $club);
            }

            sendClubDiscordEmbed($club, 'onNewEvent', [
                'title'       => '📅 Scheduled: ' . $title,
                'description' => $description !== '' ? $description : "Scheduled by **{$user['displayName']}**.",
                'color'       => $eventType === 'reading_goal' ? 0x0afb60 : 0x1eadf0,
                'url'         => buildAppDeepLink('calendar', $club),
                'fields'      => $fields,
            ]);

            jsonResponse(['ok' => true, 'eventId' => $eventId, 'discordEventId' => $discordEventId]);
        }

        case 'event_rsvp': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $eventId = (int) ($body['eventId'] ?? 0);
            $status = (string) ($body['status'] ?? 'going');
            if (!in_array($status, ['going', 'maybe', 'not_going'], true)) {
                jsonResponse(['ok' => false, 'error' => 'Invalid RSVP status.'], 400);
            }

            // Look up the event's club so members can RSVP from either Calendar, Stream, or All-Clubs Feed
            $chk = $conn->prepare("SELECT clubId FROM clubEvents WHERE eventId = ?");
            $chk->execute([$eventId]);
            $eventClubId = $chk->fetchColumn();
            if ($eventClubId === false) {
                jsonResponse(['ok' => false, 'error' => 'Event not found.'], 404);
            }
            $memChk = $conn->prepare("SELECT 1 FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memChk->execute([(int) $eventClubId, $user['idUsers']]);
            if (!$memChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'You must be a member of this club to RSVP.'], 403);
            }
            requireNotTimedOut($conn, (int) $eventClubId, $user['idUsers']);

            $conn->prepare("
                INSERT INTO clubEventRsvps (eventId, userId, status)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status), updatedAt = CURRENT_TIMESTAMP
            ")->execute([$eventId, $user['idUsers'], $status]);

            jsonResponse(['ok' => true, 'status' => $status]);
        }

        case 'event_delete': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $body = getJsonBody();
            $eventId = (int) ($body['eventId'] ?? 0);

            $stmt = $conn->prepare("SELECT createdBy, discordEventId FROM clubEvents WHERE eventId = ? AND clubId = ?");
            $stmt->execute([$eventId, $clubId]);
            $evtRow = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$evtRow) {
                jsonResponse(['ok' => false, 'error' => 'Event not found.'], 404);
            }
            if ((int) $evtRow['createdBy'] !== $user['idUsers'] && !isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized to delete this event.'], 403);
            }
            if (!empty($evtRow['discordEventId'])) {
                discordDeleteScheduledEvent($club, (string) $evtRow['discordEventId']);
            }

            $conn->prepare("DELETE FROM clubEventRsvps WHERE eventId = ?")->execute([$eventId]);
            $conn->prepare("DELETE FROM clubEvents WHERE eventId = ?")->execute([$eventId]);
            jsonResponse(['ok' => true]);
        }

        // ==================== DISCUSSION BOARD ====================
        case 'discussions_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);
            $sort = $_GET['sort'] ?? 'hot';

            $orderBy = match ($sort) {
                'new' => 't.isPinned DESC, t.createdAt DESC',
                'top' => 't.isPinned DESC, score DESC, t.createdAt DESC',
                default => 't.isPinned DESC, (score * 2 + replyCount) DESC, t.updatedAt DESC',
            };

            $stmt = $conn->prepare("
                SELECT t.*, u.firstName, u.lastName, u.displayPreference, u.profilepic,
                       (SELECT COUNT(*) FROM discussionReplies r WHERE r.threadId = t.threadId) AS replyCount,
                       (SELECT COALESCE(SUM(v.vote), 0) FROM discussionVotes v WHERE v.targetType = 'thread' AND v.targetId = t.threadId) AS score,
                       (SELECT COALESCE(v2.vote, 0) FROM discussionVotes v2 WHERE v2.targetType = 'thread' AND v2.targetId = t.threadId AND v2.userId = ? LIMIT 1) AS myVote
                FROM discussionThreads t
                LEFT JOIN users u ON t.userId = u.idUsers
                WHERE t.clubId = ?
                ORDER BY $orderBy
            ");
            $stmt->execute([$user['idUsers'], $clubId]);
            $threads = array_map(function ($t) use ($user) {
                $t['threadId'] = (int) $t['threadId'];
                $t['replyCount'] = (int) $t['replyCount'];
                $t['score'] = (int) $t['score'];
                $t['myVote'] = (int) ($t['myVote'] ?? 0);
                $t['isPinned'] = (int) $t['isPinned'];
                $t['flair'] = (string) ($t['flair'] ?? '');
                $t['authorName'] = formatDisplayName($t);
                $t['authorAvatar'] = normalizeAvatar($t['profilepic']);
                $t['isOwner'] = ((int) $t['userId'] === $user['idUsers']);
                $rawBody = trim((string) ($t['body'] ?? ''));
                $t['bodyPreview'] = strlen($rawBody) > 180 ? substr($rawBody, 0, 177) . '...' : $rawBody;
                return $t;
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));

            jsonResponse(['ok' => true, 'threads' => $threads, 'isStaff' => $isStaff, 'activeTimeout' => getActiveTimeout($conn, $clubId, $user['idUsers'])]);
        }

        case 'discussion_create': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            requireNotTimedOut($conn, (int) $club['clubId'], $user['idUsers']);
            $body = getJsonBody();
            $title = trim($body['title'] ?? '');
            $content = trim($body['body'] ?? '');
            $flair = substr(trim((string) ($body['flair'] ?? '')), 0, 60);
            if ($title === '' || $content === '') {
                jsonResponse(['ok' => false, 'error' => 'Title and discussion body are required.'], 400);
            }
            requireAutoModText($club, $title . ' ' . $flair . ' ' . $content, 'discussion post');
            $ins = $conn->prepare("
                INSERT INTO discussionThreads (clubId, userId, uidUsers, title, flair, body)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([(int) $club['clubId'], $user['idUsers'], $user['uidUsers'], $title, $flair, $content]);
            $threadId = (int) $conn->lastInsertId();

            // Auto-upvote own thread like Reddit
            $conn->prepare("INSERT IGNORE INTO discussionVotes (targetType, targetId, userId, vote) VALUES ('thread', ?, ?, 1)")
                ->execute([$threadId, $user['idUsers']]);

            $discLink = buildAppDeepLink('discussions/' . $threadId, $club);
            $discordThreadId = discordCreateAutoThread($club, $title, "**Started by {$user['displayName']}**" . ($flair !== '' ? " [{$flair}]" : '') . "\n\n{$content}", $discLink);
            if ($discordThreadId) {
                $conn->prepare("UPDATE discussionThreads SET discordThreadId = ? WHERE threadId = ?")
                    ->execute([$discordThreadId, $threadId]);
            }

            sendClubDiscordEmbed($club, 'onNewDiscussion', [
                'title'       => '💭 New Discussion: ' . $title,
                'description' => strlen($content) > 300 ? substr($content, 0, 297) . '...' : $content,
                'color'       => 0x1eadf0,
                'url'         => $discLink,
                'fields'      => array_values(array_filter([
                    ['name' => 'Started By', 'value' => $user['displayName'], 'inline' => true],
                    $flair !== '' ? ['name' => 'Flair', 'value' => $flair, 'inline' => true] : null,
                ])),
            ]);
            jsonResponse(['ok' => true, 'threadId' => $threadId]);
        }

        case 'discussion_detail': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);
            $threadId = (int) ($_GET['threadId'] ?? 0);

            $stmt = $conn->prepare("
                SELECT t.*, u.firstName, u.lastName, u.displayPreference, u.profilepic,
                       (SELECT COALESCE(SUM(v.vote), 0) FROM discussionVotes v WHERE v.targetType = 'thread' AND v.targetId = t.threadId) AS score,
                       (SELECT COALESCE(v2.vote, 0) FROM discussionVotes v2 WHERE v2.targetType = 'thread' AND v2.targetId = t.threadId AND v2.userId = ? LIMIT 1) AS myVote
                FROM discussionThreads t
                LEFT JOIN users u ON t.userId = u.idUsers
                WHERE t.threadId = ? AND t.clubId = ?
            ");
            $stmt->execute([$user['idUsers'], $threadId, $clubId]);
            $thread = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$thread) {
                jsonResponse(['ok' => false, 'error' => 'Discussion thread not found.'], 404);
            }
            $thread['threadId'] = (int) $thread['threadId'];
            $thread['score'] = (int) $thread['score'];
            $thread['myVote'] = (int) ($thread['myVote'] ?? 0);
            $thread['isPinned'] = (int) $thread['isPinned'];
            $thread['flair'] = (string) ($thread['flair'] ?? '');
            $thread['authorName'] = formatDisplayName($thread);
            $thread['authorAvatar'] = normalizeAvatar($thread['profilepic']);
            $thread['canDelete'] = ((int) $thread['userId'] === $user['idUsers'] || $isStaff);
            $thread['canPin'] = $isStaff;

            $repStmt = $conn->prepare("
                SELECT r.*, u.firstName, u.lastName, u.displayPreference, u.profilepic,
                       (SELECT COALESCE(SUM(v.vote), 0) FROM discussionVotes v WHERE v.targetType = 'reply' AND v.targetId = r.replyId) AS score,
                       (SELECT COALESCE(v2.vote, 0) FROM discussionVotes v2 WHERE v2.targetType = 'reply' AND v2.targetId = r.replyId AND v2.userId = ? LIMIT 1) AS myVote
                FROM discussionReplies r
                LEFT JOIN users u ON r.userId = u.idUsers
                WHERE r.threadId = ?
                ORDER BY r.replyId ASC
            ");
            $repStmt->execute([$user['idUsers'], $threadId]);
            $replies = array_map(function ($r) use ($user, $isStaff) {
                $r['replyId'] = (int) $r['replyId'];
                $r['parentReplyId'] = $r['parentReplyId'] !== null ? (int) $r['parentReplyId'] : null;
                $r['score'] = (int) $r['score'];
                $r['myVote'] = (int) ($r['myVote'] ?? 0);
                $r['isDeleted'] = ($r['body'] === '[deleted]');
                $r['authorName'] = $r['isDeleted'] ? '[deleted]' : formatDisplayName($r);
                $r['authorAvatar'] = $r['isDeleted'] ? 'img/pic.png' : normalizeAvatar($r['profilepic']);
                $r['canDelete'] = !$r['isDeleted'] && ((int) $r['userId'] === $user['idUsers'] || $isStaff);
                return $r;
            }, $repStmt->fetchAll(PDO::FETCH_ASSOC));

            jsonResponse(['ok' => true, 'thread' => $thread, 'replies' => $replies]);
        }

        case 'discussion_reply': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            requireNotTimedOut($conn, (int) $club['clubId'], $user['idUsers']);
            $body = getJsonBody();
            $threadId = (int) ($body['threadId'] ?? 0);
            $parentReplyId = isset($body['parentReplyId']) && $body['parentReplyId'] !== null && $body['parentReplyId'] !== ''
                ? (int) $body['parentReplyId']
                : null;
            $content = trim($body['body'] ?? '');
            if ($content === '') {
                jsonResponse(['ok' => false, 'error' => 'Reply cannot be empty.'], 400);
            }
            requireAutoModText($club, $content, 'discussion reply');

            $chk = $conn->prepare("SELECT threadId, uidUsers, title FROM discussionThreads WHERE threadId = ? AND clubId = ?");
            $chk->execute([$threadId, (int) $club['clubId']]);
            $thread = $chk->fetch(PDO::FETCH_ASSOC);
            if (!$thread) {
                jsonResponse(['ok' => false, 'error' => 'Discussion thread not found.'], 404);
            }

            $notifyRecipient = $thread['uidUsers'];
            $notifyMessage = ' replied to your discussion "' . $thread['title'] . '"';

            if ($parentReplyId !== null) {
                $pChk = $conn->prepare("SELECT replyId, uidUsers FROM discussionReplies WHERE replyId = ? AND threadId = ?");
                $pChk->execute([$parentReplyId, $threadId]);
                $parentRow = $pChk->fetch(PDO::FETCH_ASSOC);
                if (!$parentRow) {
                    jsonResponse(['ok' => false, 'error' => 'Parent comment not found.'], 404);
                }
                $notifyRecipient = $parentRow['uidUsers'];
                $notifyMessage = ' replied to your comment in "' . $thread['title'] . '"';
            }

            $conn->prepare("INSERT INTO discussionReplies (threadId, parentReplyId, userId, uidUsers, body) VALUES (?, ?, ?, ?, ?)")
                ->execute([$threadId, $parentReplyId, $user['idUsers'], $user['uidUsers'], $content]);
            $newReplyId = (int) $conn->lastInsertId();

            // Auto-upvote own reply like Reddit
            $conn->prepare("INSERT IGNORE INTO discussionVotes (targetType, targetId, userId, vote) VALUES ('reply', ?, ?, 1)")
                ->execute([$newReplyId, $user['idUsers']]);

            $conn->prepare("UPDATE discussionThreads SET updatedAt = NOW() WHERE threadId = ?")->execute([$threadId]);

            if ($notifyRecipient && $notifyRecipient !== $user['uidUsers']) {
                $hash = bin2hex(random_bytes(8));
                $conn->prepare("
                    INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                    VALUES (?, ?, ?, ?, 1, ?)
                ")->execute([$user['uidUsers'], $notifyRecipient, $notifyMessage, '#/discussions/' . $threadId, $hash]);
            }

            jsonResponse(['ok' => true, 'replyId' => $newReplyId]);
        }

        case 'discussion_vote': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            requireNotTimedOut($conn, (int) $club['clubId'], $user['idUsers']);
            $body = getJsonBody();
            $targetType = ($body['targetType'] ?? '') === 'reply' ? 'reply' : 'thread';
            $targetId = (int) ($body['targetId'] ?? 0);
            $vote = (int) ($body['vote'] ?? 0);
            if (!in_array($vote, [1, -1], true) || $targetId <= 0) {
                jsonResponse(['ok' => false, 'error' => 'Invalid vote.'], 400);
            }

            // Verify target belongs to active club
            if ($targetType === 'thread') {
                $vChk = $conn->prepare("SELECT threadId FROM discussionThreads WHERE threadId = ? AND clubId = ?");
                $vChk->execute([$targetId, (int) $club['clubId']]);
            } else {
                $vChk = $conn->prepare("
                    SELECT r.replyId FROM discussionReplies r
                    INNER JOIN discussionThreads t ON r.threadId = t.threadId
                    WHERE r.replyId = ? AND t.clubId = ?
                ");
                $vChk->execute([$targetId, (int) $club['clubId']]);
            }
            if (!$vChk->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'Target not found in this club.'], 404);
            }

            $curStmt = $conn->prepare("SELECT voteId, vote FROM discussionVotes WHERE targetType = ? AND targetId = ? AND userId = ?");
            $curStmt->execute([$targetType, $targetId, $user['idUsers']]);
            $existing = $curStmt->fetch(PDO::FETCH_ASSOC);

            $myVote = $vote;
            if ($existing && (int) $existing['vote'] === $vote) {
                // Toggle vote off
                $conn->prepare("DELETE FROM discussionVotes WHERE voteId = ?")->execute([(int) $existing['voteId']]);
                $myVote = 0;
            } elseif ($existing) {
                $conn->prepare("UPDATE discussionVotes SET vote = ? WHERE voteId = ?")->execute([$vote, (int) $existing['voteId']]);
            } else {
                $conn->prepare("INSERT INTO discussionVotes (targetType, targetId, userId, vote) VALUES (?, ?, ?, ?)")
                    ->execute([$targetType, $targetId, $user['idUsers'], $vote]);
            }

            $scoreStmt = $conn->prepare("SELECT COALESCE(SUM(vote), 0) FROM discussionVotes WHERE targetType = ? AND targetId = ?");
            $scoreStmt->execute([$targetType, $targetId]);
            jsonResponse(['ok' => true, 'score' => (int) $scoreStmt->fetchColumn(), 'myVote' => $myVote]);
        }

        case 'discussion_pin': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            if (!isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Only admins and moderators can pin topics.'], 403);
            }
            $body = getJsonBody();
            $threadId = (int) ($body['threadId'] ?? 0);
            $conn->prepare("UPDATE discussionThreads SET isPinned = IF(isPinned = 1, 0, 1) WHERE threadId = ? AND clubId = ?")
                ->execute([$threadId, $clubId]);
            jsonResponse(['ok' => true]);
        }

        case 'discussion_delete_reply': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $body = getJsonBody();
            $replyId = (int) ($body['replyId'] ?? 0);

            $stmt = $conn->prepare("
                SELECT r.replyId, r.userId, r.threadId
                FROM discussionReplies r
                INNER JOIN discussionThreads t ON r.threadId = t.threadId
                WHERE r.replyId = ? AND t.clubId = ?
            ");
            $stmt->execute([$replyId, $clubId]);
            $rep = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$rep) {
                jsonResponse(['ok' => false, 'error' => 'Comment not found.'], 404);
            }
            if ((int) $rep['userId'] !== $user['idUsers'] && !isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized.'], 403);
            }

            // If this comment has child replies, preserve tree structure by marking as [deleted]
            $childChk = $conn->prepare("SELECT COUNT(*) FROM discussionReplies WHERE parentReplyId = ?");
            $childChk->execute([$replyId]);
            if ((int) $childChk->fetchColumn() > 0) {
                $conn->prepare("UPDATE discussionReplies SET body = '[deleted]' WHERE replyId = ?")->execute([$replyId]);
            } else {
                $conn->prepare("DELETE FROM discussionVotes WHERE targetType = 'reply' AND targetId = ?")->execute([$replyId]);
                $conn->prepare("DELETE FROM discussionReplies WHERE replyId = ?")->execute([$replyId]);
            }
            jsonResponse(['ok' => true]);
        }

        case 'discussion_delete': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $body = getJsonBody();
            $threadId = (int) ($body['threadId'] ?? 0);

            $stmt = $conn->prepare("SELECT userId FROM discussionThreads WHERE threadId = ? AND clubId = ?");
            $stmt->execute([$threadId, (int) $club['clubId']]);
            $ownerId = $stmt->fetchColumn();
            if (!$ownerId) {
                jsonResponse(['ok' => false, 'error' => 'Thread not found.'], 404);
            }
            if ((int) $ownerId !== $user['idUsers'] && !isClubStaff($conn, $user['idUsers'], (int) $club['clubId'])) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized.'], 403);
            }
            $conn->prepare("DELETE FROM discussionVotes WHERE targetType = 'reply' AND targetId IN (SELECT replyId FROM discussionReplies WHERE threadId = ?)")->execute([$threadId]);
            $conn->prepare("DELETE FROM discussionVotes WHERE targetType = 'thread' AND targetId = ?")->execute([$threadId]);
            $conn->prepare("DELETE FROM discussionReplies WHERE threadId = ?")->execute([$threadId]);
            $conn->prepare("DELETE FROM discussionThreads WHERE threadId = ?")->execute([$threadId]);
            jsonResponse(['ok' => true]);
        }

        // ==================== PROFILE & NOTIFICATIONS ====================
        case 'profile_get': {
            $user = requireAuth($conn);
            $targetUid = trim($_GET['user'] ?? $user['uidUsers']);
            $stmt = $conn->prepare("
                SELECT idUsers, uidUsers, firstName, lastName, pronouns, displayPreference, emailUsers, altEmail,
                       profilepic, about, program, website, goodreads, profileLinks, profileTags, favoriteBooks, favoriteAuthors,
                       discordUserId, discordUsername, discordAvatar, coverPhotoURL, lastLogin
                FROM users
                WHERE uidUsers = ?
            ");
            $stmt->execute([$targetUid]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$profile) {
                jsonResponse(['ok' => false, 'error' => 'User not found.'], 404);
            }
            $profile['profilepic'] = normalizeAvatar($profile['profilepic']);
            $profile['displayName'] = formatDisplayName($profile);
            $profile['pronouns'] = trim((string) ($profile['pronouns'] ?? ''));
            $profile['links'] = parseProfileLinks($profile);
            $profile['tags'] = parseProfileTags($profile);
            $favBooks = !empty($profile['favoriteBooks']) ? json_decode((string) $profile['favoriteBooks'], true) : [];
            $favAuthors = !empty($profile['favoriteAuthors']) ? json_decode((string) $profile['favoriteAuthors'], true) : [];
            $profile['favoriteBooks'] = is_array($favBooks) ? $favBooks : [];
            $profile['favoriteAuthors'] = is_array($favAuthors) ? $favAuthors : [];
            unset($profile['profileLinks'], $profile['profileTags']);
            $isOwn = ((int) $profile['idUsers'] === $user['idUsers']);
            if (!$isOwn) {
                unset($profile['emailUsers'], $profile['altEmail']);
            }

            $clubs = getUserClubs($conn, (int) $profile['idUsers']);
            $booksStmt = $conn->prepare("SELECT bookId, bookTitle, bookAuthor, coverArtURL FROM books WHERE chosenBy = ? ORDER BY bookId DESC LIMIT 12");
            $booksStmt->execute([$profile['uidUsers']]);
            $suggestedBooks = $booksStmt->fetchAll(PDO::FETCH_ASSOC);

            jsonResponse([
                'ok' => true,
                'profile' => $profile,
                'isOwn' => $isOwn,
                'clubs' => $clubs,
                'suggestedBooks' => $suggestedBooks,
                'discordOAuthConfigured' => isDiscordOAuthConfigured(),
            ]);
        }

        case 'profile_add_fav_book': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $title = trim((string) ($body['title'] ?? ''));
            $author = trim((string) ($body['author'] ?? ''));
            $infoLink = normalizeHttpUrl((string) ($body['infoLink'] ?? ''));
            $remoteCover = normalizeHttpUrl((string) ($body['coverUrl'] ?? ''));
            $coverUrl = handleImageUpload('coverFile') ?? ($remoteCover !== '' ? $remoteCover : 'img/book-placeholder.svg');

            if ($title === '' || $author === '') {
                jsonResponse(['ok' => false, 'error' => 'Book title and author are required.'], 400);
            }

            $stmt = $conn->prepare("SELECT favoriteBooks FROM users WHERE idUsers = ?");
            $stmt->execute([$user['idUsers']]);
            $existing = json_decode((string) ($stmt->fetchColumn() ?: '[]'), true);
            if (!is_array($existing)) {
                $existing = [];
            }
            if (count($existing) >= 12) {
                jsonResponse(['ok' => false, 'error' => 'You can feature up to 12 favorite books.'], 400);
            }

            $existing[] = [
                'id'       => bin2hex(random_bytes(6)),
                'title'    => substr($title, 0, 140),
                'author'   => substr($author, 0, 120),
                'coverUrl' => $coverUrl,
                'infoLink' => $infoLink,
            ];

            $conn->prepare("UPDATE users SET favoriteBooks = ? WHERE idUsers = ?")
                ->execute([json_encode(array_values($existing)), $user['idUsers']]);

            jsonResponse(['ok' => true, 'favoriteBooks' => array_values($existing)]);
        }

        case 'profile_remove_fav_book': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $id = trim((string) ($body['id'] ?? ''));

            $stmt = $conn->prepare("SELECT favoriteBooks FROM users WHERE idUsers = ?");
            $stmt->execute([$user['idUsers']]);
            $existing = json_decode((string) ($stmt->fetchColumn() ?: '[]'), true);
            if (!is_array($existing)) {
                $existing = [];
            }
            $filtered = array_values(array_filter($existing, fn($b) => is_array($b) && ($b['id'] ?? '') !== $id));

            $conn->prepare("UPDATE users SET favoriteBooks = ? WHERE idUsers = ?")
                ->execute([json_encode($filtered), $user['idUsers']]);

            jsonResponse(['ok' => true, 'favoriteBooks' => $filtered]);
        }

        case 'profile_add_fav_author': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $name = trim((string) ($body['name'] ?? ''));
            $note = trim((string) ($body['note'] ?? ''));

            if ($name === '') {
                jsonResponse(['ok' => false, 'error' => 'Author name is required.'], 400);
            }

            $stmt = $conn->prepare("SELECT favoriteAuthors FROM users WHERE idUsers = ?");
            $stmt->execute([$user['idUsers']]);
            $existing = json_decode((string) ($stmt->fetchColumn() ?: '[]'), true);
            if (!is_array($existing)) {
                $existing = [];
            }
            if (count($existing) >= 15) {
                jsonResponse(['ok' => false, 'error' => 'You can feature up to 15 favorite authors.'], 400);
            }
            foreach ($existing as $a) {
                if (is_array($a) && strcasecmp((string) ($a['name'] ?? ''), $name) === 0) {
                    jsonResponse(['ok' => false, 'error' => 'That author is already in your favorites.'], 409);
                }
            }

            $existing[] = [
                'id'   => bin2hex(random_bytes(6)),
                'name' => substr($name, 0, 100),
                'note' => substr($note, 0, 60),
            ];

            $conn->prepare("UPDATE users SET favoriteAuthors = ? WHERE idUsers = ?")
                ->execute([json_encode(array_values($existing)), $user['idUsers']]);

            jsonResponse(['ok' => true, 'favoriteAuthors' => array_values($existing)]);
        }

        case 'profile_remove_fav_author': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $id = trim((string) ($body['id'] ?? ''));

            $stmt = $conn->prepare("SELECT favoriteAuthors FROM users WHERE idUsers = ?");
            $stmt->execute([$user['idUsers']]);
            $existing = json_decode((string) ($stmt->fetchColumn() ?: '[]'), true);
            if (!is_array($existing)) {
                $existing = [];
            }
            $filtered = array_values(array_filter($existing, fn($a) => is_array($a) && ($a['id'] ?? '') !== $id));

            $conn->prepare("UPDATE users SET favoriteAuthors = ? WHERE idUsers = ?")
                ->execute([json_encode($filtered), $user['idUsers']]);

            jsonResponse(['ok' => true, 'favoriteAuthors' => $filtered]);
        }

        case 'profile_update': {
            $user = requireAuth($conn);
            $displayPref = ($_POST['displayPreference'] ?? $user['displayPreference']) === 'name' ? 'name' : 'username';
            $firstName = trim($_POST['firstName'] ?? $user['firstName']);
            $lastName = trim($_POST['lastName'] ?? $user['lastName']);
            $pronouns = substr(trim((string) ($_POST['pronouns'] ?? ($user['pronouns'] ?? ''))), 0, 60);
            $about = trim($_POST['about'] ?? '');
            $altEmail = trim($_POST['altEmail'] ?? '');

            $tagsJson = null;
            if (isset($_POST['profileTagsJson'])) {
                $parsedTags = parseProfileTags(['profileTags' => (string) $_POST['profileTagsJson']]);
                $tagsJson = json_encode($parsedTags);
            }

            $readingLinks = [
                'goodreads'  => normalizeHttpUrl((string) ($_POST['link_goodreads'] ?? ($_POST['goodreads'] ?? ''))),
                'ao3'        => normalizeHttpUrl((string) ($_POST['link_ao3'] ?? '')),
                'wattpad'    => normalizeHttpUrl((string) ($_POST['link_wattpad'] ?? '')),
                'webtoon'    => normalizeHttpUrl((string) ($_POST['link_webtoon'] ?? '')),
                'storygraph' => normalizeHttpUrl((string) ($_POST['link_storygraph'] ?? '')),
                'royalroad'  => normalizeHttpUrl((string) ($_POST['link_royalroad'] ?? '')),
            ];

            $rawDiscord = trim((string) ($_POST['link_discord'] ?? ''));
            $discordVal = preg_match('#^(https?://|discord\.)#i', $rawDiscord)
                ? normalizeHttpUrl($rawDiscord)
                : substr($rawDiscord, 0, 80);

            $socialLinks = [
                'instagram' => normalizeHttpUrl((string) ($_POST['link_instagram'] ?? '')),
                'tiktok'    => normalizeHttpUrl((string) ($_POST['link_tiktok'] ?? '')),
                'twitter'   => normalizeHttpUrl((string) ($_POST['link_twitter'] ?? '')),
                'bluesky'   => normalizeHttpUrl((string) ($_POST['link_bluesky'] ?? '')),
                'youtube'   => normalizeHttpUrl((string) ($_POST['link_youtube'] ?? '')),
                'discord'   => $discordVal,
            ];

            $websites = [];
            if (isset($_POST['websitesJson'])) {
                $decodedSites = json_decode((string) $_POST['websitesJson'], true);
                if (is_array($decodedSites)) {
                    foreach (array_slice($decodedSites, 0, 5) as $item) {
                        if (!is_array($item)) continue;
                        $u = normalizeHttpUrl((string) ($item['url'] ?? ''));
                        if ($u === '') continue;
                        $lbl = trim((string) ($item['label'] ?? ''));
                        $websites[] = [
                            'label' => $lbl !== '' ? substr($lbl, 0, 40) : 'Website',
                            'url'   => $u,
                        ];
                    }
                }
            } elseif (!empty($_POST['website'])) {
                $u = normalizeHttpUrl((string) $_POST['website']);
                if ($u !== '') {
                    $websites[] = ['label' => 'Website', 'url' => $u];
                }
            }

            $website = $websites[0]['url'] ?? '';
            $goodreads = $readingLinks['goodreads'];
            $linksJson = json_encode([
                'reading'  => $readingLinks,
                'social'   => $socialLinks,
                'websites' => $websites,
            ]);

            $uploadedPic = handleImageUpload('profilepic');
            $profilePic = $uploadedPic ?? $user['profilepic'];

            if ($tagsJson !== null) {
                $conn->prepare("
                    UPDATE users
                    SET displayPreference = ?, firstName = ?, lastName = ?, pronouns = ?, about = ?, website = ?, goodreads = ?, profileLinks = ?, profileTags = ?, altEmail = ?, profilepic = ?, onboardingComplete = 1
                    WHERE idUsers = ?
                ")->execute([$displayPref, $firstName, $lastName, $pronouns, $about, $website, $goodreads, $linksJson, $tagsJson, $altEmail, $profilePic, $user['idUsers']]);
            } else {
                $conn->prepare("
                    UPDATE users
                    SET displayPreference = ?, firstName = ?, lastName = ?, pronouns = ?, about = ?, website = ?, goodreads = ?, profileLinks = ?, altEmail = ?, profilepic = ?, onboardingComplete = 1
                    WHERE idUsers = ?
                ")->execute([$displayPref, $firstName, $lastName, $pronouns, $about, $website, $goodreads, $linksJson, $altEmail, $profilePic, $user['idUsers']]);
            }

            $_SESSION['firstName'] = $firstName;
            $_SESSION['lastName'] = $lastName;
            $_SESSION['profilepic'] = $profilePic;

            jsonResponse(buildBootstrap($conn));
        }

        case 'profile_unlink_discord': {
            $user = requireAuth($conn);
            $conn->prepare("UPDATE users SET discordUserId = '', discordUsername = '', discordAvatar = '', discordAccessToken = '', discordRefreshToken = '', discordTokenExpiresAt = NULL WHERE idUsers = ?")
                ->execute([$user['idUsers']]);
            unset($_SESSION['discord_guild_ids']);
            jsonResponse(buildBootstrap($conn));
        }

        case 'profile_sync_discord_linked_role': {
            $user = requireAuth($conn);
            if (empty($user['discordUserId'])) {
                jsonResponse(['ok' => false, 'error' => 'Link your Discord account first before syncing Linked Roles.'], 400);
            }
            $res = pushDiscordLinkedRoleMetadata($conn, (int) $user['idUsers']);
            if (!$res['ok']) {
                jsonResponse([
                    'ok' => false,
                    'needsReauth' => !empty($res['needsReauth']),
                    'authUrl' => 'api/discord-linked-role.php',
                    'error' => $res['error'] ?: 'Could not sync Linked Role metadata with Discord.',
                ], 400);
            }
            jsonResponse([
                'ok' => true,
                'message' => 'Synced your Spineless Bound Linked Role stats with Discord!',
                'metadata' => $res['metadata'] ?? [],
            ]);
        }

        case 'notifications_list': {
            $user = requireAuth($conn);
            $stmt = $conn->prepare("
                SELECT n.*, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM notifications n
                LEFT JOIN users u ON n.notiUser = u.uidUsers
                WHERE n.notiRecever = ?
                ORDER BY n.notificationID DESC
                LIMIT 40
            ");
            $stmt->execute([$user['uidUsers']]);
            $items = array_map(function ($n) {
                return [
                    'notificationID' => (int) $n['notificationID'],
                    'fromName' => formatDisplayName(['uidUsers' => $n['notiUser'], 'firstName' => $n['firstName'] ?? '', 'lastName' => $n['lastName'] ?? '', 'displayPreference' => $n['displayPreference'] ?? 'username']),
                    'fromAvatar' => normalizeAvatar($n['profilepic']),
                    'message' => $n['notiMessage'],
                    'action' => $n['notiAction'],
                    'unread' => (int) $n['notiStatus'] !== 0,
                ];
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
            jsonResponse(['ok' => true, 'notifications' => $items]);
        }

        case 'notifications_mark_read': {
            $user = requireAuth($conn);
            $conn->prepare("UPDATE notifications SET notiStatus = 0 WHERE notiRecever = ?")
                ->execute([$user['uidUsers']]);
            jsonResponse(['ok' => true]);
        }

        default:
            jsonResponse(['ok' => false, 'error' => 'Unknown API action.'], 404);
    }
} catch (PDOException $e) {
    jsonResponse(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()], 500);
}
