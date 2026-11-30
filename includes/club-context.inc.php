<?php

if (!function_exists('getUserClubs')) {
    function getUserClubs(PDO $conn, int $userId): array {
        $sql = "SELECT c.*, cm.role, cm.joinedAt,
                       (SELECT COUNT(*) FROM clubMembers cm2 WHERE cm2.clubId = c.clubId) AS memberCount
                FROM clubs c
                INNER JOIN clubMembers cm ON c.clubId = cm.clubId
                WHERE cm.userId = ?
                ORDER BY c.clubName ASC";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('getActiveClub')) {
    function getActiveClub(PDO $conn, int $userId): ?array {
        $clubs = getUserClubs($conn, $userId);
        if (empty($clubs)) {
            unset($_SESSION['activeClubId'], $_SESSION['activeClubName'], $_SESSION['activeClubRole']);
            return null;
        }

        $requestedId = isset($_SESSION['activeClubId']) ? (int) $_SESSION['activeClubId'] : 0;
        foreach ($clubs as $club) {
            if ((int) $club['clubId'] === $requestedId) {
                $_SESSION['activeClubId'] = (int) $club['clubId'];
                $_SESSION['activeClubName'] = $club['clubName'];
                $_SESSION['activeClubRole'] = $club['role'];
                return $club;
            }
        }

        // Fall back to the user's first club
        $first = $clubs[0];
        $_SESSION['activeClubId'] = (int) $first['clubId'];
        $_SESSION['activeClubName'] = $first['clubName'];
        $_SESSION['activeClubRole'] = $first['role'];
        return $first;
    }
}

if (!function_exists('isClubAdmin')) {
    function isClubAdmin(PDO $conn, int $userId, int $clubId): bool {
        if (!empty($_SESSION['admin'])) {
            return true;
        }
        $stmt = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
        $stmt->execute([$clubId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row && $row['role'] === 'admin';
    }
}

if (!function_exists('isClubStaff')) {
    function isClubStaff(PDO $conn, int $userId, int $clubId): bool {
        if (!empty($_SESSION['admin'])) {
            return true;
        }
        $stmt = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
        $stmt->execute([$clubId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row && in_array($row['role'], ['admin', 'moderator'], true);
    }
}

if (!function_exists('generateInviteCode')) {
    function generateInviteCode(int $length = 8): string {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        $max = strlen($chars) - 1;
        for ($i = 0; $i < $length; $i++) {
            $code .= $chars[random_int(0, $max)];
        }
        return $code;
    }
}

if (!function_exists('slugifyClubName')) {
    function slugifyClubName(string $name): string {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : 'club-' . random_int(1000, 9999);
    }
}
