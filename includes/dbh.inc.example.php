<?php

$dbServername = "localhost";
$dbUsername = "root";
$dbPassword = "";
$dbName = "bookclub";
$dbCharset = "utf8mb4";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    // Connect to MySQL server first so we can create the database if it doesn't exist
    $conn = new PDO("mysql:host=$dbServername;charset=$dbCharset", $dbUsername, $dbPassword, $options);

    // Create database if it does not exist and select it
    $conn->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET $dbCharset COLLATE {$dbCharset}_unicode_ci");
    $conn->exec("USE `$dbName`");

    // Initialize tables if they do not exist
    $conn->exec("
        CREATE TABLE IF NOT EXISTS `users` (
            `idUsers` INT AUTO_INCREMENT PRIMARY KEY,
            `uidUsers` VARCHAR(255) NOT NULL,
            `firstName` VARCHAR(255) NOT NULL DEFAULT '',
            `lastName` VARCHAR(255) NOT NULL DEFAULT '',
            `emailUsers` VARCHAR(255) NOT NULL,
            `altEmail` VARCHAR(255) NOT NULL DEFAULT '',
            `pwdUsers` VARCHAR(255) NOT NULL,
            `profilepic` VARCHAR(512) NOT NULL DEFAULT 'https://www.spinelessbound.com/img/pic.png',
            `about` TEXT,
            `program` VARCHAR(255) NOT NULL DEFAULT '',
            `website` VARCHAR(512) NOT NULL DEFAULT '',
            `goodreads` VARCHAR(512) NOT NULL DEFAULT '',
            `hash` VARCHAR(255) NOT NULL DEFAULT '',
            `active` TINYINT(1) NOT NULL DEFAULT 0,
            `admin` TINYINT(1) NOT NULL DEFAULT 0,
            `bkgColor` VARCHAR(50) NOT NULL DEFAULT 'inherit',
            `textColor` VARCHAR(50) NOT NULL DEFAULT 'inherit',
            `coverPhotoURL` VARCHAR(512) NOT NULL DEFAULT 'https://www.spinelessbound.com/img/colors.jpg',
            `coverPhotoPosition` VARCHAR(50) NOT NULL DEFAULT 'center',
            `endpoint` TEXT,
            `notiEmail` TINYINT(1) NOT NULL DEFAULT 1,
            `lastLogin` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `announcements` (
            `idAnnouncement` INT AUTO_INCREMENT PRIMARY KEY,
            `announcement` TEXT,
            `about` LONGTEXT,
            `policy` LONGTEXT,
            `faq` LONGTEXT,
            `legal` LONGTEXT
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        INSERT IGNORE INTO `announcements` (`idAnnouncement`, `announcement`, `about`, `policy`, `faq`, `legal`)
        VALUES (1, '', '', '', '', '');
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `books` (
            `bookId` INT AUTO_INCREMENT PRIMARY KEY,
            `bookTitle` VARCHAR(255) NOT NULL,
            `bookAuthor` VARCHAR(255) NOT NULL,
            `chosenBy` VARCHAR(255) NOT NULL,
            `coverArtURL` VARCHAR(512) NOT NULL DEFAULT '',
            `chapter` VARCHAR(255) NOT NULL DEFAULT '',
            `pageNumber` INT NOT NULL DEFAULT 0,
            `customGoal` VARCHAR(255) NOT NULL DEFAULT 'Set Goal',
            `readingStatus` TINYINT(1) NOT NULL DEFAULT 2,
            `groupPicture` VARCHAR(512) NOT NULL DEFAULT '',
            `groupPhotoPosition` VARCHAR(50) NOT NULL DEFAULT 'center',
            `whereToBuy` VARCHAR(512) NOT NULL DEFAULT '',
            `bookDescription` TEXT
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `booksComments` (
            `commentId` INT AUTO_INCREMENT PRIMARY KEY,
            `bookId` INT NOT NULL,
            `uidUsers` VARCHAR(255) NOT NULL,
            `profilepic` VARCHAR(512) NOT NULL DEFAULT '',
            `commentText` TEXT NOT NULL,
            `spoiler` TINYINT(1) NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `bookRatings` (
            `ratingId` INT AUTO_INCREMENT PRIMARY KEY,
            `uidUsers` VARCHAR(255) NOT NULL,
            `bookId` INT NOT NULL,
            `rating` INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `posts` (
            `postId` INT AUTO_INCREMENT PRIMARY KEY,
            `uidUsers` VARCHAR(255) NOT NULL,
            `postText` TEXT,
            `postImg` VARCHAR(512) NOT NULL DEFAULT '',
            `yTVideo` VARCHAR(512) NOT NULL DEFAULT '',
            `likeNumPost` INT NOT NULL DEFAULT 0,
            `timeStamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `postsLikes` (
            `likeId` INT AUTO_INCREMENT PRIMARY KEY,
            `postId` INT NOT NULL,
            `userId` INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `postLikes` (
            `likeId` INT AUTO_INCREMENT PRIMARY KEY,
            `postId` INT NOT NULL,
            `userId` VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `postComments` (
            `commentId` INT AUTO_INCREMENT PRIMARY KEY,
            `postId` INT NOT NULL,
            `uidUsers` VARCHAR(255) NOT NULL,
            `commentText` TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `postFollowing` (
            `followId` INT AUTO_INCREMENT PRIMARY KEY,
            `postId` INT NOT NULL,
            `username` VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `notifications` (
            `notificationID` INT AUTO_INCREMENT PRIMARY KEY,
            `notiUser` VARCHAR(255) NOT NULL,
            `notiRecever` VARCHAR(255) NOT NULL,
            `notiMessage` TEXT NOT NULL,
            `notiAction` VARCHAR(512) NOT NULL DEFAULT '',
            `notiStatus` TINYINT(1) NOT NULL DEFAULT 1,
            `notiHash` VARCHAR(255) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `upcommingBooks` (
            `bookId` INT AUTO_INCREMENT PRIMARY KEY,
            `bookTitle` VARCHAR(255) NOT NULL,
            `bookAuthor` VARCHAR(255) NOT NULL,
            `bookUrl` VARCHAR(512) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `userProfileLayout` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `uidUsers` VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
