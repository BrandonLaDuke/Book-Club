<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/dbh.inc.php';
require_once __DIR__ . '/../includes/club-context.inc.php';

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
        SELECT idUsers, uidUsers, firstName, lastName, displayPreference, onboardingComplete,
               emailUsers, altEmail, profilepic, about, program, website, goodreads, admin, active, notiEmail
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

function buildBootstrap(PDO $conn): array {
    $user = fetchCurrentUser($conn);
    if (!$user) {
        return [
            'ok' => true,
            'authenticated' => false,
            'user' => null,
            'activeClub' => null,
            'userClubs' => [],
            'unreadNotifications' => 0,
            'isLocalhost' => isLocalhostRequest(),
        ];
    }

    $userClubs = getUserClubs($conn, $user['idUsers']);
    $activeClub = getActiveClub($conn, $user['idUsers']);

    $notiStmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE notiRecever = ? AND notiStatus = 1");
    $notiStmt->execute([$user['uidUsers']]);
    $unread = (int) $notiStmt->fetchColumn();

    return [
        'ok' => true,
        'authenticated' => true,
        'user' => $user,
        'activeClub' => $activeClub,
        'userClubs' => $userClubs,
        'unreadNotifications' => $unread,
        'isLocalhost' => isLocalhostRequest(),
    ];
}

function sendClubDiscordWebhook(array $club, string $message): void {
    $url = trim($club['discordWebhookUrl'] ?? '');
    if ($url === '' || !function_exists('curl_init')) {
        return;
    }
    $payload = json_encode(['content' => $message, 'username' => $club['clubName'] . ' Bot']);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    @curl_exec($ch);
    curl_close($ch);
}

function closePollAndSelectWinner(PDO $conn, array $club, int $pollId): ?array {
    $clubId = (int) $club['clubId'];
    $winnerStmt = $conn->prepare("
        SELECT o.bookId, b.bookTitle, b.bookAuthor, COUNT(v.voteId) AS voteCount
        FROM bookPollOptions o
        INNER JOIN books b ON o.bookId = b.bookId
        LEFT JOIN bookPollVotes v ON v.pollId = o.pollId AND v.bookId = o.bookId
        WHERE o.pollId = ? AND b.clubId = ?
        GROUP BY o.optionId, o.bookId, b.bookTitle, b.bookAuthor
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

        sendClubDiscordWebhook(
            $club,
            "Book vote ended! **{$winner['bookTitle']}** by {$winner['bookAuthor']} won with {$winner['voteCount']} vote(s) and has been added to the Reading Queue!"
        );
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

            if ($username === '' || $email === '' || $password === '' || $passwordRepeat === '') {
                jsonResponse(['ok' => false, 'error' => 'Please fill in all fields.'], 400);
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
                INSERT INTO users (uidUsers, firstName, lastName, displayPreference, onboardingComplete, emailUsers, altEmail, pwdUsers, profilepic, about, program, website, goodreads, hash, active, admin, bkgColor, textColor, coverPhotoURL, coverPhotoPosition, endpoint, notiEmail)
                VALUES (?, '', '', 'username', 0, ?, '', ?, 'img/pic.png', '', '', '', '', ?, 0, 0, 'inherit', 'inherit', 'img/colors.jpg', 'center', '', 1)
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
            $about = trim($_POST['about'] ?? '');

            if ($displayPref === 'name' && $firstName === '') {
                jsonResponse(['ok' => false, 'error' => 'Please enter your first name if you choose to display your real name.'], 400);
            }

            $uploadedPic = handleImageUpload('profilepic');
            $profilePic = $uploadedPic ?? $user['profilepic'];

            $upd = $conn->prepare("
                UPDATE users
                SET displayPreference = ?, firstName = ?, lastName = ?, about = ?, profilepic = ?, onboardingComplete = 1
                WHERE idUsers = ?
            ");
            $upd->execute([$displayPref, $firstName, $lastName, $about, $profilePic, $user['idUsers']]);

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

            $all = $conn->query("
                SELECT c.clubId, c.clubName, c.clubSlug, c.clubDescription, c.isPrivate, c.discordInviteUrl, c.clubIcon,
                       (SELECT COUNT(*) FROM clubMembers cm WHERE cm.clubId = c.clubId) AS memberCount
                FROM clubs c
                ORDER BY c.clubName ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $discover = [];
            foreach ($all as $c) {
                $cid = (int) $c['clubId'];
                if (!in_array($cid, $myIds, true)) {
                    $c['clubId'] = $cid;
                    $c['isPrivate'] = (int) $c['isPrivate'];
                    $c['memberCount'] = (int) $c['memberCount'];
                    $c['requestStatus'] = $myRequests[$cid] ?? null;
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
            $discordInviteUrl = trim($body['discordInviteUrl'] ?? '');
            $discordServerId = trim($body['discordServerId'] ?? '');
            $uploadedIcon = handleImageUpload('clubIconFile');
            $clubIcon = $uploadedIcon ?? sanitizeClubIconValue($body['clubIcon'] ?? '');

            if ($clubName === '' || strlen($clubName) > 100) {
                jsonResponse(['ok' => false, 'error' => 'Club name is required (max 100 characters).'], 400);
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
                INSERT INTO clubs (clubName, clubSlug, clubDescription, isPrivate, inviteCode, discordInviteUrl, discordServerId, clubIcon, createdBy)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([$clubName, $slug, $clubDescription, $isPrivate, $inviteCode, $discordInviteUrl, $discordServerId, $clubIcon, $user['idUsers']]);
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

            $stmt = $conn->prepare("SELECT clubId, isPrivate FROM clubs WHERE clubId = ?");
            $stmt->execute([$clubId]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                jsonResponse(['ok' => false, 'error' => 'Club not found.'], 404);
            }
            if ((int) $club['isPrivate'] === 1) {
                jsonResponse(['ok' => false, 'error' => 'This club is private. Use an invite code or request to join.'], 403);
            }
            $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')")
                ->execute([$clubId, $user['idUsers']]);
            $_SESSION['activeClubId'] = $clubId;
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_join_code': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $code = strtoupper(trim($body['inviteCode'] ?? ''));
            if ($code === '') {
                jsonResponse(['ok' => false, 'error' => 'Please enter an invite code.'], 400);
            }
            $stmt = $conn->prepare("SELECT clubId FROM clubs WHERE UPPER(inviteCode) = ?");
            $stmt->execute([$code]);
            $club = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$club) {
                jsonResponse(['ok' => false, 'error' => 'Invalid invite code.'], 404);
            }
            $clubId = (int) $club['clubId'];
            $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')")
                ->execute([$clubId, $user['idUsers']]);
            $conn->prepare("DELETE FROM clubJoinRequests WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $user['idUsers']]);
            $_SESSION['activeClubId'] = $clubId;
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_request_join': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $clubId = (int) ($body['clubId'] ?? 0);

            $stmt = $conn->prepare("SELECT clubId FROM clubs WHERE clubId = ?");
            $stmt->execute([$clubId]);
            if (!$stmt->fetch()) {
                jsonResponse(['ok' => false, 'error' => 'Club not found.'], 404);
            }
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
                $conn->prepare("INSERT IGNORE INTO clubMembers (clubId, userId, role) VALUES (?, ?, 'member')")
                    ->execute([$clubId, (int) $req['userId']]);
                $conn->prepare("UPDATE clubJoinRequests SET status = 'approved' WHERE requestId = ?")
                    ->execute([$requestId]);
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
                $admins = (int) $conn->query("SELECT COUNT(*) FROM clubMembers WHERE clubId = $clubId AND role = 'admin'")->fetchColumn();
                $total = (int) $conn->query("SELECT COUNT(*) FROM clubMembers WHERE clubId = $clubId")->fetchColumn();
                if ($admins <= 1 && $total > 1) {
                    jsonResponse(['ok' => false, 'error' => 'You cannot leave while you are the only admin with other members in the club.'], 400);
                }
            }
            $conn->prepare("DELETE FROM clubMembers WHERE clubId = ? AND userId = ?")
                ->execute([$clubId, $user['idUsers']]);
            if (isset($_SESSION['activeClubId']) && (int) $_SESSION['activeClubId'] === $clubId) {
                unset($_SESSION['activeClubId']);
            }
            jsonResponse(buildBootstrap($conn));
        }

        case 'club_profile': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $isAdmin = isClubAdmin($conn, $user['idUsers'], $clubId);
            $isStaff = isClubStaff($conn, $user['idUsers'], $clubId);

            $memStmt = $conn->prepare("
                SELECT u.idUsers, u.uidUsers, u.firstName, u.lastName, u.displayPreference, u.profilepic, u.lastLogin, cm.role, cm.joinedAt
                FROM users u
                INNER JOIN clubMembers cm ON u.idUsers = cm.userId
                WHERE cm.clubId = ? AND u.active = 1
                ORDER BY CASE cm.role WHEN 'admin' THEN 1 WHEN 'moderator' THEN 2 ELSE 3 END, u.uidUsers ASC
            ");
            $memStmt->execute([$clubId]);
            $members = array_map(function ($m) {
                $m['idUsers'] = (int) $m['idUsers'];
                $m['displayName'] = formatDisplayName($m);
                $m['profilepic'] = normalizeAvatar($m['profilepic']);
                return $m;
            }, $memStmt->fetchAll(PDO::FETCH_ASSOC));

            $pendingRequests = [];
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
            }

            $bookCount = (int) $conn->query("SELECT COUNT(*) FROM books WHERE clubId = $clubId")->fetchColumn();
            $postCount = (int) $conn->query("SELECT COUNT(*) FROM posts WHERE clubId = $clubId")->fetchColumn();
            $threadCount = (int) $conn->query("SELECT COUNT(*) FROM discussionThreads WHERE clubId = $clubId")->fetchColumn();

            $clubData = $club;
            if (!$isAdmin) {
                unset($clubData['inviteCode'], $clubData['discordWebhookUrl']);
            }

            jsonResponse([
                'ok' => true,
                'club' => $clubData,
                'isAdmin' => $isAdmin,
                'isStaff' => $isStaff,
                'currentUserId' => $user['idUsers'],
                'members' => $members,
                'pendingRequests' => $pendingRequests,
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

            $memStmt = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
            $memStmt->execute([$clubId, $targetUserId]);
            $currentRole = $memStmt->fetchColumn();
            if ($currentRole === false) {
                jsonResponse(['ok' => false, 'error' => 'Member not found in this club.'], 404);
            }

            if ($currentRole === 'admin' && $newRole !== 'admin') {
                $adminCountStmt = $conn->prepare("SELECT COUNT(*) FROM clubMembers WHERE clubId = ? AND role = 'admin'");
                $adminCountStmt->execute([$clubId]);
                if ((int) $adminCountStmt->fetchColumn() <= 1) {
                    jsonResponse(['ok' => false, 'error' => 'A club must have at least one admin. Promote another admin first.'], 400);
                }
            }

            $conn->prepare("UPDATE clubMembers SET role = ? WHERE clubId = ? AND userId = ?")
                ->execute([$newRole, $clubId, $targetUserId]);

            jsonResponse(['ok' => true, 'role' => $newRole]);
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
            $discordInvite = trim($body['discordInviteUrl'] ?? '');
            $discordServerId = trim($body['discordServerId'] ?? '');
            $discordWebhook = trim($body['discordWebhookUrl'] ?? '');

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
                SET clubDescription = ?, isPrivate = ?, discordInviteUrl = ?, discordServerId = ?, discordWebhookUrl = ?, clubIcon = ?
                WHERE clubId = ?
            ")->execute([$desc, $isPrivate, $discordInvite, $discordServerId, $discordWebhook, $clubIcon, $clubId]);

            jsonResponse(buildBootstrap($conn));
        }

        // ==================== STREAM ====================
        case 'stream_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];

            $postsStmt = $conn->prepare("
                SELECT p.*, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM posts p
                LEFT JOIN users u ON p.uidUsers = u.uidUsers
                WHERE p.clubId = ?
                ORDER BY p.postId DESC
                LIMIT 50
            ");
            $postsStmt->execute([$clubId]);
            $posts = $postsStmt->fetchAll(PDO::FETCH_ASSOC);

            $likeCountStmt = $conn->prepare("SELECT COUNT(*) FROM postsLikes WHERE postId = ?");
            $likedMeStmt = $conn->prepare("SELECT 1 FROM postsLikes WHERE postId = ? AND userId = ?");
            $cmtStmt = $conn->prepare("
                SELECT c.*, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM postComments c
                LEFT JOIN users u ON c.uidUsers = u.uidUsers
                WHERE c.postId = ?
                ORDER BY c.commentId ASC
            ");

            foreach ($posts as &$p) {
                $pid = (int) $p['postId'];
                $p['postId'] = $pid;
                $p['authorName'] = formatDisplayName($p);
                $p['authorAvatar'] = normalizeAvatar($p['profilepic']);
                $p['isOwner'] = ($p['uidUsers'] === $user['uidUsers']);

                $likeCountStmt->execute([$pid]);
                $p['likeCount'] = (int) $likeCountStmt->fetchColumn();

                $likedMeStmt->execute([$pid, $user['idUsers']]);
                $p['likedByMe'] = (bool) $likedMeStmt->fetchColumn();

                $cmtStmt->execute([$pid]);
                $p['comments'] = array_map(function ($c) {
                    return [
                        'commentId' => (int) $c['commentId'],
                        'uidUsers' => $c['uidUsers'],
                        'authorName' => formatDisplayName($c),
                        'authorAvatar' => normalizeAvatar($c['profilepic']),
                        'commentText' => $c['commentText'],
                    ];
                }, $cmtStmt->fetchAll(PDO::FETCH_ASSOC));
            }
            unset($p);

            // Currently reading & reading next for sidebar
            $curStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 1 LIMIT 1");
            $curStmt->execute([$clubId]);
            $currentlyReading = $curStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $nextStmt = $conn->prepare("SELECT * FROM books WHERE clubId = ? AND readingStatus = 2 ORDER BY bookId ASC LIMIT 1");
            $nextStmt->execute([$clubId]);
            $readingNext = $nextStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            jsonResponse([
                'ok' => true,
                'posts' => $posts,
                'currentlyReading' => $currentlyReading,
                'readingNext' => $readingNext,
                'club' => [
                    'clubId' => $clubId,
                    'clubName' => $club['clubName'],
                    'clubIcon' => $club['clubIcon'] ?? '',
                    'discordInviteUrl' => $club['discordInviteUrl'] ?? '',
                    'discordServerId' => $club['discordServerId'] ?? '',
                ],
            ]);
        }

        case 'post_create': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $body = getJsonBody();
            $text = trim($body['postText'] ?? '');

            if ($text === '') {
                jsonResponse(['ok' => false, 'error' => 'Please write a message to post.'], 400);
            }

            $ins = $conn->prepare("
                INSERT INTO posts (clubId, uidUsers, postText, postImg, yTVideo, likeNumPost)
                VALUES (?, ?, ?, '', '', 0)
            ");
            $ins->execute([(int) $club['clubId'], $user['uidUsers'], $text]);
            jsonResponse(['ok' => true, 'postId' => (int) $conn->lastInsertId()]);
        }

        case 'post_edit': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);
            $text = trim($body['postText'] ?? '');
            if ($text === '') {
                jsonResponse(['ok' => false, 'error' => 'Post text cannot be empty.'], 400);
            }
            $upd = $conn->prepare("UPDATE posts SET postText = ? WHERE postId = ? AND uidUsers = ?");
            $upd->execute([$text, $postId, $user['uidUsers']]);
            jsonResponse(['ok' => true]);
        }

        case 'post_delete': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);
            $conn->prepare("DELETE FROM posts WHERE postId = ? AND uidUsers = ?")
                ->execute([$postId, $user['uidUsers']]);
            $conn->prepare("DELETE FROM postComments WHERE postId = ?")->execute([$postId]);
            $conn->prepare("DELETE FROM postsLikes WHERE postId = ?")->execute([$postId]);
            jsonResponse(['ok' => true]);
        }

        case 'post_toggle_like': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $postId = (int) ($body['postId'] ?? 0);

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
                        VALUES (?, ?, ' liked your post.', '#/stream', 1, ?)
                    ")->execute([$user['uidUsers'], $owner, $hash]);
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
                    VALUES (?, ?, ?, '#/stream', 1, ?)
                ")->execute([$user['uidUsers'], $owner, ' commented on your post: "' . $snippet . '"', $hash]);
            }
            jsonResponse(['ok' => true]);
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
                        'coverArtURL' => $o['coverArtURL'] ?: 'img/books.jpg',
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
                $lastClosedPoll = $lastRow;
            }

            jsonResponse([
                'ok' => true,
                'isAdmin' => $isAdmin,
                'currentlyReading' => $currentlyReading,
                'queue' => $queue,
                'suggestions' => $suggestions,
                'finished' => $finished,
                'activePoll' => $activePoll,
                'lastClosedPoll' => $lastClosedPoll,
            ]);
        }

        case 'book_search': {
            requireAuth($conn);
            $q = trim($_GET['q'] ?? '');
            if (strlen($q) < 2) {
                jsonResponse(['ok' => true, 'results' => []]);
            }

            $results = [];

            // Primary: Open Library Search API (free, reliable, high-res cover art)
            $olUrl = 'https://openlibrary.org/search.json?q=' . urlencode($q) . '&limit=8&fields=title,author_name,first_publish_year,cover_i,key,first_sentence';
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
                    $results[] = [
                        'title' => $title,
                        'author' => $authors,
                        'year' => (string) ($doc['first_publish_year'] ?? ''),
                        'coverUrl' => $cover,
                        'description' => $desc,
                        'infoLink' => $infoLink,
                        'workKey' => $workKey,
                    ];
                }
            }

            // Fallback: Google Books API
            if (empty($results)) {
                $gbUrl = 'https://www.googleapis.com/books/v1/volumes?q=' . urlencode($q) . '&maxResults=8&printType=books';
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
                        $results[] = [
                            'title' => $title,
                            'author' => $authors,
                            'year' => $year,
                            'coverUrl' => $cover,
                            'description' => $desc,
                            'infoLink' => $info['infoLink'] ?? ($info['canonicalVolumeLink'] ?? ''),
                            'workKey' => '',
                        ];
                    }
                }
            }

            jsonResponse(['ok' => true, 'results' => $results]);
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

        case 'book_add': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $title = trim($_POST['bookTitle'] ?? '');
            $author = trim($_POST['bookAuthor'] ?? '');
            $description = trim($_POST['bookDescription'] ?? '');
            $whereToBuy = trim($_POST['whereToBuy'] ?? '');
            $remoteCover = trim($_POST['coverArtUrl'] ?? '');

            if ($title === '' || $author === '') {
                jsonResponse(['ok' => false, 'error' => 'Book title and author are required.'], 400);
            }

            $validRemoteCover = null;
            if ($remoteCover !== '' && filter_var($remoteCover, FILTER_VALIDATE_URL)) {
                $scheme = strtolower((string) parse_url($remoteCover, PHP_URL_SCHEME));
                if (in_array($scheme, ['http', 'https'], true)) {
                    $validRemoteCover = $remoteCover;
                }
            }

            $coverUrl = handleImageUpload('coverArt') ?? $validRemoteCover ?? 'img/books.jpg';

            // New book suggestions enter the Voting / Suggestions section (readingStatus = 3)
            $ins = $conn->prepare("
                INSERT INTO books (clubId, bookTitle, bookAuthor, chosenBy, coverArtURL, chapter, pageNumber, customGoal, readingStatus, groupPicture, whereToBuy, bookDescription)
                VALUES (?, ?, ?, ?, ?, '', 0, 'Set Goal', 3, '', ?, ?)
            ");
            $ins->execute([(int) $club['clubId'], $title, $author, $user['uidUsers'], $coverUrl, $whereToBuy, $description]);
            jsonResponse(['ok' => true, 'bookId' => (int) $conn->lastInsertId()]);
        }

        case 'book_remove_suggestion': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);

            $stmt = $conn->prepare("SELECT chosenBy, readingStatus FROM books WHERE bookId = ? AND clubId = ?");
            $stmt->execute([$bookId, $clubId]);
            $bk = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$bk || (int) $bk['readingStatus'] !== 3) {
                jsonResponse(['ok' => false, 'error' => 'Suggestion not found.'], 404);
            }
            if ($bk['chosenBy'] !== $user['uidUsers'] && !isClubStaff($conn, $user['idUsers'], $clubId)) {
                jsonResponse(['ok' => false, 'error' => 'Not authorized to remove this suggestion.'], 403);
            }

            $inOpenPoll = $conn->prepare("
                SELECT 1
                FROM bookPollOptions o
                INNER JOIN bookPolls p ON o.pollId = p.pollId
                WHERE o.bookId = ? AND p.status = 'open'
                LIMIT 1
            ");
            $inOpenPoll->execute([$bookId]);
            if ($inOpenPoll->fetchColumn()) {
                jsonResponse(['ok' => false, 'error' => 'Cannot remove a book that is currently in an active vote.'], 400);
            }

            $conn->prepare("DELETE FROM books WHERE bookId = ? AND clubId = ?")->execute([$bookId, $clubId]);
            jsonResponse(['ok' => true]);
        }

        case 'book_poll_start': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];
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

            sendClubDiscordWebhook(
                $club,
                "**{$user['displayName']}** started a new book vote: **{$title}**! Voting is open for {$durationValue} {$durationUnit}."
            );

            jsonResponse(['ok' => true, 'pollId' => $pollId]);
        }

        case 'book_poll_vote': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            finalizeExpiredPolls($conn, $club);
            $clubId = (int) $club['clubId'];
            $body = getJsonBody();
            $pollId = (int) ($body['pollId'] ?? 0);
            $bookId = (int) ($body['bookId'] ?? 0);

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

            $bStmt = $conn->prepare("SELECT bookTitle, bookAuthor FROM books WHERE bookId = ?");
            $bStmt->execute([$bookId]);
            if ($bk = $bStmt->fetch(PDO::FETCH_ASSOC)) {
                sendClubDiscordWebhook($club, "We are now reading **{$bk['bookTitle']}** by {$bk['bookAuthor']}!");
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

            $pageNum = 0;
            $chapter = '';
            $custom = '';
            if ($goalType === 'page') {
                $pageNum = (int) $goalValue;
            } elseif ($goalType === 'chapter') {
                $chapter = $goalValue;
            } else {
                $custom = $goalValue !== '' ? $goalValue : 'Set Goal';
            }

            $conn->prepare("UPDATE books SET pageNumber = ?, chapter = ?, customGoal = ? WHERE bookId = ? AND clubId = ?")
                ->execute([$pageNum, $chapter, $custom, $bookId, $clubId]);

            sendClubDiscordWebhook($club, "{$user['displayName']} updated the reading goal to: **{$goalValue}**");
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
            $rating = max(1, min(5, (int) ($body['rating'] ?? 0)));

            $chk = $conn->prepare("SELECT ratingId FROM bookRatings WHERE bookId = ? AND uidUsers = ?");
            $chk->execute([$bookId, $user['uidUsers']]);
            if ($chk->fetch()) {
                $conn->prepare("UPDATE bookRatings SET rating = ? WHERE bookId = ? AND uidUsers = ?")
                    ->execute([$rating, $bookId, $user['uidUsers']]);
            } else {
                $conn->prepare("INSERT INTO bookRatings (uidUsers, bookId, rating) VALUES (?, ?, ?)")
                    ->execute([$user['uidUsers'], $bookId, $rating]);
            }
            jsonResponse(['ok' => true]);
        }

        case 'book_comment': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $bookId = (int) ($body['bookId'] ?? 0);
            $text = trim($body['commentText'] ?? '');
            $spoiler = !empty($body['spoiler']) ? 1 : 0;
            if ($text === '') {
                jsonResponse(['ok' => false, 'error' => 'Comment cannot be empty.'], 400);
            }
            $conn->prepare("INSERT INTO booksComments (bookId, uidUsers, profilepic, commentText, spoiler) VALUES (?, ?, ?, ?, ?)")
                ->execute([$bookId, $user['uidUsers'], $user['profilepic'], $text, $spoiler]);
            jsonResponse(['ok' => true]);
        }

        // ==================== DISCUSSION BOARD ====================
        case 'discussions_list': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $clubId = (int) $club['clubId'];

            $stmt = $conn->prepare("
                SELECT t.*, u.firstName, u.lastName, u.displayPreference, u.profilepic,
                       (SELECT COUNT(*) FROM discussionReplies r WHERE r.threadId = t.threadId) AS replyCount
                FROM discussionThreads t
                LEFT JOIN users u ON t.userId = u.idUsers
                WHERE t.clubId = ?
                ORDER BY t.isPinned DESC, t.updatedAt DESC
            ");
            $stmt->execute([$clubId]);
            $threads = array_map(function ($t) use ($user) {
                $t['threadId'] = (int) $t['threadId'];
                $t['replyCount'] = (int) $t['replyCount'];
                $t['isPinned'] = (int) $t['isPinned'];
                $t['authorName'] = formatDisplayName($t);
                $t['authorAvatar'] = normalizeAvatar($t['profilepic']);
                $t['isOwner'] = ((int) $t['userId'] === $user['idUsers']);
                return $t;
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));

            jsonResponse(['ok' => true, 'threads' => $threads]);
        }

        case 'discussion_create': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $body = getJsonBody();
            $title = trim($body['title'] ?? '');
            $content = trim($body['body'] ?? '');
            if ($title === '' || $content === '') {
                jsonResponse(['ok' => false, 'error' => 'Title and discussion body are required.'], 400);
            }
            $ins = $conn->prepare("
                INSERT INTO discussionThreads (clubId, userId, uidUsers, title, body)
                VALUES (?, ?, ?, ?, ?)
            ");
            $ins->execute([(int) $club['clubId'], $user['idUsers'], $user['uidUsers'], $title, $content]);
            $threadId = (int) $conn->lastInsertId();
            sendClubDiscordWebhook($club, "New discussion topic started by **{$user['displayName']}**: **{$title}**");
            jsonResponse(['ok' => true, 'threadId' => $threadId]);
        }

        case 'discussion_detail': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $threadId = (int) ($_GET['threadId'] ?? 0);

            $stmt = $conn->prepare("
                SELECT t.*, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM discussionThreads t
                LEFT JOIN users u ON t.userId = u.idUsers
                WHERE t.threadId = ? AND t.clubId = ?
            ");
            $stmt->execute([$threadId, (int) $club['clubId']]);
            $thread = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$thread) {
                jsonResponse(['ok' => false, 'error' => 'Discussion thread not found.'], 404);
            }
            $thread['threadId'] = (int) $thread['threadId'];
            $thread['authorName'] = formatDisplayName($thread);
            $thread['authorAvatar'] = normalizeAvatar($thread['profilepic']);
            $thread['canDelete'] = ((int) $thread['userId'] === $user['idUsers'] || isClubStaff($conn, $user['idUsers'], (int) $club['clubId']));

            $repStmt = $conn->prepare("
                SELECT r.*, u.firstName, u.lastName, u.displayPreference, u.profilepic
                FROM discussionReplies r
                LEFT JOIN users u ON r.userId = u.idUsers
                WHERE r.threadId = ?
                ORDER BY r.replyId ASC
            ");
            $repStmt->execute([$threadId]);
            $replies = array_map(function ($r) {
                $r['replyId'] = (int) $r['replyId'];
                $r['authorName'] = formatDisplayName($r);
                $r['authorAvatar'] = normalizeAvatar($r['profilepic']);
                return $r;
            }, $repStmt->fetchAll(PDO::FETCH_ASSOC));

            jsonResponse(['ok' => true, 'thread' => $thread, 'replies' => $replies]);
        }

        case 'discussion_reply': {
            $user = requireAuth($conn);
            $club = requireActiveClub($conn, $user);
            $body = getJsonBody();
            $threadId = (int) ($body['threadId'] ?? 0);
            $content = trim($body['body'] ?? '');
            if ($content === '') {
                jsonResponse(['ok' => false, 'error' => 'Reply cannot be empty.'], 400);
            }

            $chk = $conn->prepare("SELECT threadId, uidUsers, title FROM discussionThreads WHERE threadId = ? AND clubId = ?");
            $chk->execute([$threadId, (int) $club['clubId']]);
            $thread = $chk->fetch(PDO::FETCH_ASSOC);
            if (!$thread) {
                jsonResponse(['ok' => false, 'error' => 'Discussion thread not found.'], 404);
            }

            $conn->prepare("INSERT INTO discussionReplies (threadId, userId, uidUsers, body) VALUES (?, ?, ?, ?)")
                ->execute([$threadId, $user['idUsers'], $user['uidUsers'], $content]);
            $conn->prepare("UPDATE discussionThreads SET updatedAt = NOW() WHERE threadId = ?")->execute([$threadId]);

            if ($thread['uidUsers'] !== $user['uidUsers']) {
                $hash = bin2hex(random_bytes(8));
                $conn->prepare("
                    INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash)
                    VALUES (?, ?, ?, ?, 1, ?)
                ")->execute([$user['uidUsers'], $thread['uidUsers'], ' replied to your discussion "' . $thread['title'] . '"', '#/discussions/' . $threadId, $hash]);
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
            $conn->prepare("DELETE FROM discussionReplies WHERE threadId = ?")->execute([$threadId]);
            $conn->prepare("DELETE FROM discussionThreads WHERE threadId = ?")->execute([$threadId]);
            jsonResponse(['ok' => true]);
        }

        // ==================== PROFILE & NOTIFICATIONS ====================
        case 'profile_get': {
            $user = requireAuth($conn);
            $targetUid = trim($_GET['user'] ?? $user['uidUsers']);
            $stmt = $conn->prepare("
                SELECT idUsers, uidUsers, firstName, lastName, displayPreference, emailUsers, altEmail,
                       profilepic, about, program, website, goodreads, profileLinks, favoriteBooks, favoriteAuthors, coverPhotoURL, lastLogin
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
            $profile['links'] = parseProfileLinks($profile);
            $favBooks = !empty($profile['favoriteBooks']) ? json_decode((string) $profile['favoriteBooks'], true) : [];
            $favAuthors = !empty($profile['favoriteAuthors']) ? json_decode((string) $profile['favoriteAuthors'], true) : [];
            $profile['favoriteBooks'] = is_array($favBooks) ? $favBooks : [];
            $profile['favoriteAuthors'] = is_array($favAuthors) ? $favAuthors : [];
            unset($profile['profileLinks']);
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
            ]);
        }

        case 'profile_add_fav_book': {
            $user = requireAuth($conn);
            $body = getJsonBody();
            $title = trim((string) ($body['title'] ?? ''));
            $author = trim((string) ($body['author'] ?? ''));
            $infoLink = normalizeHttpUrl((string) ($body['infoLink'] ?? ''));
            $remoteCover = normalizeHttpUrl((string) ($body['coverUrl'] ?? ''));
            $coverUrl = handleImageUpload('coverFile') ?? ($remoteCover !== '' ? $remoteCover : 'img/books.jpg');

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
            $about = trim($_POST['about'] ?? '');
            $altEmail = trim($_POST['altEmail'] ?? '');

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

            $conn->prepare("
                UPDATE users
                SET displayPreference = ?, firstName = ?, lastName = ?, about = ?, website = ?, goodreads = ?, profileLinks = ?, altEmail = ?, profilepic = ?, onboardingComplete = 1
                WHERE idUsers = ?
            ")->execute([$displayPref, $firstName, $lastName, $about, $website, $goodreads, $linksJson, $altEmail, $profilePic, $user['idUsers']]);

            $_SESSION['firstName'] = $firstName;
            $_SESSION['lastName'] = $lastName;
            $_SESSION['profilepic'] = $profilePic;

            jsonResponse(buildBootstrap($conn));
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
