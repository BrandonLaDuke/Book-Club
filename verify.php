<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "includes/dbh.inc.php";
if (file_exists('includes/bookworm.inc.php')) {
    require 'includes/bookworm.inc.php';
}

if (isset($_GET['email']) && !empty($_GET['email']) && isset($_GET['hash']) && !empty($_GET['hash'])) {
    $email = $_GET['email'];
    $hash = $_GET['hash'];

    try {
        $stmt = $conn->prepare("
            SELECT idUsers, uidUsers, firstName, lastName, profilepic, admin, emailUsers, hash, active
            FROM users
            WHERE emailUsers = ? AND hash = ? AND active = 0
        ");
        $stmt->execute([$email, $hash]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $upd = $conn->prepare("UPDATE users SET active = 1, hash = '', lastLogin = NOW() WHERE idUsers = ?");
            $upd->execute([(int) $row['idUsers']]);

            // Auto-login verified user so they immediately land on the profile onboarding step
            $_SESSION['userId'] = (int) $row['idUsers'];
            $_SESSION['userUid'] = $row['uidUsers'];
            $_SESSION['firstName'] = $row['firstName'];
            $_SESSION['lastName'] = $row['lastName'];
            $_SESSION['profilepic'] = !empty($row['profilepic']) ? $row['profilepic'] : 'img/pic.png';
            $_SESSION['admin'] = (int) $row['admin'];

            header("Location: index.php#/onboarding");
            exit();
        } else {
            header("Location: index.php?verified=invalid#/auth");
            exit();
        }
    } catch (PDOException $e) {
        header("Location: index.php?verified=error#/auth");
        exit();
    }
}

header("Location: index.php#/auth");
exit();
