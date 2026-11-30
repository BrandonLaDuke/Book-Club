<?php
session_start();

if (!isset($_SESSION['userId'])) {
    header("Location: ../index.php");
    exit();
}

require_once 'dbh.inc.php';
require_once 'club-context.inc.php';

$userId = (int) $_SESSION['userId'];

if (isset($_POST['create-club'])) {
    $clubName = trim($_POST['clubName'] ?? '');
    $clubDescription = trim($_POST['clubDescription'] ?? '');
    $isPrivate = (isset($_POST['isPrivate']) && $_POST['isPrivate'] == '1') ? 1 : 0;

    if ($clubName === '') {
        header("Location: ../clubs.php?error=emptyclubname");
        exit();
    }

    if (strlen($clubName) > 100) {
        header("Location: ../clubs.php?error=clubnametoolong");
        exit();
    }

    try {
        // Ensure club name is unique (case-insensitive)
        $checkStmt = $conn->prepare("SELECT clubId FROM clubs WHERE LOWER(clubName) = LOWER(?)");
        $checkStmt->execute([$clubName]);
        if ($checkStmt->fetch(PDO::FETCH_ASSOC)) {
            header("Location: ../clubs.php?error=clubnametaken");
            exit();
        }

        // Generate a unique slug
        $baseSlug = slugifyClubName($clubName);
        $slug = $baseSlug;
        $suffix = 1;
        $slugStmt = $conn->prepare("SELECT clubId FROM clubs WHERE clubSlug = ?");
        while (true) {
            $slugStmt->execute([$slug]);
            if (!$slugStmt->fetch(PDO::FETCH_ASSOC)) {
                break;
            }
            $slug = $baseSlug . '-' . $suffix++;
        }

        // Generate a unique invite code
        $inviteCode = generateInviteCode();
        $codeStmt = $conn->prepare("SELECT clubId FROM clubs WHERE inviteCode = ?");
        while (true) {
            $codeStmt->execute([$inviteCode]);
            if (!$codeStmt->fetch(PDO::FETCH_ASSOC)) {
                break;
            }
            $inviteCode = generateInviteCode();
        }

        $insertClub = $conn->prepare("
            INSERT INTO clubs (clubName, clubSlug, clubDescription, isPrivate, inviteCode, createdBy)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $insertClub->execute([$clubName, $slug, $clubDescription, $isPrivate, $inviteCode, $userId]);
        $newClubId = (int) $conn->lastInsertId();

        // Add creator as club admin
        $insertMember = $conn->prepare("
            INSERT INTO clubMembers (clubId, userId, role)
            VALUES (?, ?, 'admin')
        ");
        $insertMember->execute([$newClubId, $userId]);

        // Switch active club to the newly created club
        $_SESSION['activeClubId'] = $newClubId;
        $_SESSION['activeClubName'] = $clubName;
        $_SESSION['activeClubRole'] = 'admin';

        header("Location: ../clubs.php?success=clubcreated");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['switch-club'])) {
    $targetClubId = (int) ($_POST['clubId'] ?? 0);
    $returnTo = $_POST['returnTo'] ?? '../index.php';
    // Only allow safe local relative paths
    if (!preg_match('/^[a-zA-Z0-9_\-\/\.\?\=\&]+$/', $returnTo) || strpos($returnTo, '://') !== false) {
        $returnTo = '../index.php';
    }

    try {
        $stmt = $conn->prepare("
            SELECT c.clubId, c.clubName, cm.role
            FROM clubs c
            INNER JOIN clubMembers cm ON c.clubId = cm.clubId
            WHERE c.clubId = ? AND cm.userId = ?
        ");
        $stmt->execute([$targetClubId, $userId]);
        if ($club = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['activeClubId'] = (int) $club['clubId'];
            $_SESSION['activeClubName'] = $club['clubName'];
            $_SESSION['activeClubRole'] = $club['role'];
        }
        header("Location: " . $returnTo);
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['join-public-club'])) {
    $clubId = (int) ($_POST['clubId'] ?? 0);

    try {
        $stmt = $conn->prepare("SELECT clubId, clubName, isPrivate FROM clubs WHERE clubId = ?");
        $stmt->execute([$clubId]);
        $club = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$club) {
            header("Location: ../clubs.php?error=clubnotfound");
            exit();
        }
        if ((int) $club['isPrivate'] === 1) {
            header("Location: ../clubs.php?error=clubisprivate");
            exit();
        }

        $joinStmt = $conn->prepare("
            INSERT IGNORE INTO clubMembers (clubId, userId, role)
            VALUES (?, ?, 'member')
        ");
        $joinStmt->execute([$clubId, $userId]);

        $_SESSION['activeClubId'] = (int) $club['clubId'];
        $_SESSION['activeClubName'] = $club['clubName'];
        $_SESSION['activeClubRole'] = 'member';

        header("Location: ../clubs.php?success=joinedclub");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['join-invite-code'])) {
    $inviteCode = strtoupper(trim($_POST['inviteCode'] ?? ''));

    if ($inviteCode === '') {
        header("Location: ../clubs.php?error=emptyinvitecode");
        exit();
    }

    try {
        $stmt = $conn->prepare("SELECT clubId, clubName FROM clubs WHERE UPPER(inviteCode) = ?");
        $stmt->execute([$inviteCode]);
        $club = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$club) {
            header("Location: ../clubs.php?error=invalidinvitecode");
            exit();
        }

        $clubId = (int) $club['clubId'];

        // Check if already a member
        $memCheck = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
        $memCheck->execute([$clubId, $userId]);
        if ($existing = $memCheck->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['activeClubId'] = $clubId;
            $_SESSION['activeClubName'] = $club['clubName'];
            $_SESSION['activeClubRole'] = $existing['role'];
            header("Location: ../clubs.php?success=alreadymember");
            exit();
        }

        $joinStmt = $conn->prepare("
            INSERT INTO clubMembers (clubId, userId, role)
            VALUES (?, ?, 'member')
        ");
        $joinStmt->execute([$clubId, $userId]);

        // Clear any pending join request for this club/user
        $delReq = $conn->prepare("DELETE FROM clubJoinRequests WHERE clubId = ? AND userId = ?");
        $delReq->execute([$clubId, $userId]);

        $_SESSION['activeClubId'] = $clubId;
        $_SESSION['activeClubName'] = $club['clubName'];
        $_SESSION['activeClubRole'] = 'member';

        header("Location: ../clubs.php?success=joinedclub");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['request-join-club'])) {
    $clubId = (int) ($_POST['clubId'] ?? 0);

    try {
        $stmt = $conn->prepare("SELECT clubId FROM clubs WHERE clubId = ?");
        $stmt->execute([$clubId]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            header("Location: ../clubs.php?error=clubnotfound");
            exit();
        }

        // Skip if already a member
        $memCheck = $conn->prepare("SELECT membershipId FROM clubMembers WHERE clubId = ? AND userId = ?");
        $memCheck->execute([$clubId, $userId]);
        if ($memCheck->fetch(PDO::FETCH_ASSOC)) {
            header("Location: ../clubs.php?success=alreadymember");
            exit();
        }

        $reqStmt = $conn->prepare("
            INSERT INTO clubJoinRequests (clubId, userId, status)
            VALUES (?, ?, 'pending')
            ON DUPLICATE KEY UPDATE status = 'pending', createdAt = CURRENT_TIMESTAMP
        ");
        $reqStmt->execute([$clubId, $userId]);

        header("Location: ../clubs.php?success=requestsent");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['approve-request']) || isset($_POST['reject-request'])) {
    $requestId = (int) ($_POST['requestId'] ?? 0);
    $approve = isset($_POST['approve-request']);

    try {
        $reqStmt = $conn->prepare("SELECT * FROM clubJoinRequests WHERE requestId = ?");
        $reqStmt->execute([$requestId]);
        $req = $reqStmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            header("Location: ../clubs.php?error=requestnotfound");
            exit();
        }

        $clubId = (int) $req['clubId'];
        if (!isClubAdmin($conn, $userId, $clubId)) {
            header("Location: ../clubs.php?error=notauthorized");
            exit();
        }

        if ($approve) {
            $addMember = $conn->prepare("
                INSERT IGNORE INTO clubMembers (clubId, userId, role)
                VALUES (?, ?, 'member')
            ");
            $addMember->execute([$clubId, (int) $req['userId']]);

            $updReq = $conn->prepare("UPDATE clubJoinRequests SET status = 'approved' WHERE requestId = ?");
            $updReq->execute([$requestId]);

            header("Location: ../clubs.php?success=requestapproved");
            exit();
        } else {
            $updReq = $conn->prepare("UPDATE clubJoinRequests SET status = 'rejected' WHERE requestId = ?");
            $updReq->execute([$requestId]);

            header("Location: ../clubs.php?success=requestrejected");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['leave-club'])) {
    $clubId = (int) ($_POST['clubId'] ?? 0);

    try {
        // Prevent sole admin from leaving if there are other members
        $roleStmt = $conn->prepare("SELECT role FROM clubMembers WHERE clubId = ? AND userId = ?");
        $roleStmt->execute([$clubId, $userId]);
        $membership = $roleStmt->fetch(PDO::FETCH_ASSOC);

        if ($membership && $membership['role'] === 'admin') {
            $adminCountStmt = $conn->prepare("SELECT COUNT(*) FROM clubMembers WHERE clubId = ? AND role = 'admin'");
            $adminCountStmt->execute([$clubId]);
            $totalCountStmt = $conn->prepare("SELECT COUNT(*) FROM clubMembers WHERE clubId = ?");
            $totalCountStmt->execute([$clubId]);

            if ((int) $adminCountStmt->fetchColumn() <= 1 && (int) $totalCountStmt->fetchColumn() > 1) {
                header("Location: ../clubs.php?error=soleadmin");
                exit();
            }
        }

        $delStmt = $conn->prepare("DELETE FROM clubMembers WHERE clubId = ? AND userId = ?");
        $delStmt->execute([$clubId, $userId]);

        if (isset($_SESSION['activeClubId']) && (int) $_SESSION['activeClubId'] === $clubId) {
            unset($_SESSION['activeClubId'], $_SESSION['activeClubName'], $_SESSION['activeClubRole']);
            getActiveClub($conn, $userId);
        }

        header("Location: ../clubs.php?success=leftclub");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['regenerate-invite'])) {
    $clubId = (int) ($_POST['clubId'] ?? 0);

    if (!isClubAdmin($conn, $userId, $clubId)) {
        header("Location: ../clubs.php?error=notauthorized");
        exit();
    }

    try {
        $inviteCode = generateInviteCode();
        $codeStmt = $conn->prepare("SELECT clubId FROM clubs WHERE inviteCode = ?");
        while (true) {
            $codeStmt->execute([$inviteCode]);
            if (!$codeStmt->fetch(PDO::FETCH_ASSOC)) {
                break;
            }
            $inviteCode = generateInviteCode();
        }

        $updStmt = $conn->prepare("UPDATE clubs SET inviteCode = ? WHERE clubId = ?");
        $updStmt->execute([$inviteCode, $clubId]);

        header("Location: ../clubs.php?success=inviteregenerated");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} elseif (isset($_POST['toggle-privacy'])) {
    $clubId = (int) ($_POST['clubId'] ?? 0);

    if (!isClubAdmin($conn, $userId, $clubId)) {
        header("Location: ../clubs.php?error=notauthorized");
        exit();
    }

    try {
        $updStmt = $conn->prepare("UPDATE clubs SET isPrivate = IF(isPrivate = 1, 0, 1) WHERE clubId = ?");
        $updStmt->execute([$clubId]);

        header("Location: ../clubs.php?success=privacyupdated");
        exit();
    } catch (PDOException $e) {
        header("Location: ../clubs.php?error=sqlerror");
        exit();
    }
} else {
    header("Location: ../clubs.php");
    exit();
}
