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
            `pronouns` VARCHAR(60) NOT NULL DEFAULT '',
            `displayPreference` VARCHAR(20) NOT NULL DEFAULT 'username',
            `onboardingComplete` TINYINT(1) NOT NULL DEFAULT 0,
            `emailUsers` VARCHAR(255) NOT NULL,
            `altEmail` VARCHAR(255) NOT NULL DEFAULT '',
            `pwdUsers` VARCHAR(255) NOT NULL,
            `profilepic` VARCHAR(512) NOT NULL DEFAULT 'img/pic.png',
            `about` TEXT,
            `program` VARCHAR(255) NOT NULL DEFAULT '',
            `website` VARCHAR(512) NOT NULL DEFAULT '',
            `goodreads` VARCHAR(512) NOT NULL DEFAULT '',
            `profileLinks` TEXT,
            `profileTags` TEXT,
            `favoriteBooks` TEXT,
            `favoriteAuthors` TEXT,
            `discordUserId` VARCHAR(32) NOT NULL DEFAULT '',
            `discordUsername` VARCHAR(80) NOT NULL DEFAULT '',
            `discordAvatar` VARCHAR(128) NOT NULL DEFAULT '',
            `discordAccessToken` VARCHAR(512) NOT NULL DEFAULT '',
            `discordRefreshToken` VARCHAR(512) NOT NULL DEFAULT '',
            `discordTokenExpiresAt` DATETIME NULL DEFAULT NULL,
            `ageConfirmedAt` DATETIME NULL DEFAULT NULL,
            `termsAcceptedAt` DATETIME NULL DEFAULT NULL,
            `adultConfirmedAt` DATETIME NULL DEFAULT NULL,
            `hash` VARCHAR(255) NOT NULL DEFAULT '',
            `active` TINYINT(1) NOT NULL DEFAULT 0,
            `admin` TINYINT(1) NOT NULL DEFAULT 0,
            `bkgColor` VARCHAR(50) NOT NULL DEFAULT 'inherit',
            `textColor` VARCHAR(50) NOT NULL DEFAULT 'inherit',
            `coverPhotoURL` VARCHAR(512) NOT NULL DEFAULT 'img/colors.jpg',
            `coverPhotoPosition` VARCHAR(50) NOT NULL DEFAULT 'center',
            `endpoint` TEXT,
            `notiEmail` TINYINT(1) NOT NULL DEFAULT 1,
            `lastLogin` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `clubs` (
            `clubId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubName` VARCHAR(255) NOT NULL UNIQUE,
            `clubSlug` VARCHAR(255) NOT NULL UNIQUE,
            `clubDescription` TEXT,
            `isPrivate` TINYINT(1) NOT NULL DEFAULT 0,
            `isAdult` TINYINT(1) NOT NULL DEFAULT 0,
            `autoModWords` TEXT,
            `inviteCode` VARCHAR(64) NOT NULL DEFAULT '',
            `discordInviteUrl` VARCHAR(512) NOT NULL DEFAULT '',
            `discordServerId` VARCHAR(64) NOT NULL DEFAULT '',
            `discordWebhookUrl` VARCHAR(512) NOT NULL DEFAULT '',
            `discordSettings` TEXT,
            `discordConfig` TEXT,
            `clubBannerUrl` VARCHAR(512) NOT NULL DEFAULT '',
            `clubIcon` VARCHAR(512) NOT NULL DEFAULT '',
            `createdBy` INT NOT NULL DEFAULT 0,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        INSERT IGNORE INTO `clubs` (`clubId`, `clubName`, `clubSlug`, `clubDescription`, `isPrivate`, `inviteCode`, `createdBy`)
        VALUES (1, 'Spineless Bound', 'spineless-bound', 'The original community book club.', 0, 'SPINELESS1', 0);
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `clubMembers` (
            `membershipId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `userId` INT NOT NULL,
            `role` VARCHAR(20) NOT NULL DEFAULT 'member',
            `timedOutUntil` DATETIME NULL DEFAULT NULL,
            `timeoutReason` VARCHAR(255) NOT NULL DEFAULT '',
            `timedOutBy` INT NULL DEFAULT NULL,
            `joinedAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_club_user` (`clubId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `clubBans` (
            `banId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `userId` INT NOT NULL,
            `bannedBy` INT NOT NULL,
            `reason` VARCHAR(255) NOT NULL DEFAULT '',
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_club_ban` (`clubId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `clubJoinRequests` (
            `requestId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `userId` INT NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_club_request` (`clubId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `discussionThreads` (
            `threadId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `userId` INT NOT NULL,
            `uidUsers` VARCHAR(255) NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `flair` VARCHAR(60) NOT NULL DEFAULT '',
            `body` TEXT NOT NULL,
            `isPinned` TINYINT(1) NOT NULL DEFAULT 0,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updatedAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `discussionReplies` (
            `replyId` INT AUTO_INCREMENT PRIMARY KEY,
            `threadId` INT NOT NULL,
            `parentReplyId` INT NULL DEFAULT NULL,
            `userId` INT NOT NULL,
            `uidUsers` VARCHAR(255) NOT NULL,
            `body` TEXT NOT NULL,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `discussionVotes` (
            `voteId` INT AUTO_INCREMENT PRIMARY KEY,
            `targetType` VARCHAR(16) NOT NULL,
            `targetId` INT NOT NULL,
            `userId` INT NOT NULL,
            `vote` TINYINT NOT NULL,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_disc_vote` (`targetType`, `targetId`, `userId`)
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
            `clubId` INT NOT NULL DEFAULT 1,
            `bookTitle` VARCHAR(255) NOT NULL,
            `bookAuthor` VARCHAR(255) NOT NULL,
            `chosenBy` VARCHAR(255) NOT NULL,
            `coverArtURL` VARCHAR(512) NOT NULL DEFAULT '',
            `chapter` VARCHAR(255) NOT NULL DEFAULT '',
            `pageNumber` INT NOT NULL DEFAULT 0,
            `customGoal` VARCHAR(255) NOT NULL DEFAULT 'Set Goal',
            `goalDueDate` DATE NULL DEFAULT NULL,
            `readingStatus` TINYINT(1) NOT NULL DEFAULT 2,
            `groupPicture` VARCHAR(512) NOT NULL DEFAULT '',
            `groupPhotoPosition` VARCHAR(50) NOT NULL DEFAULT 'center',
            `whereToBuy` VARCHAR(512) NOT NULL DEFAULT '',
            `workType` VARCHAR(32) NOT NULL DEFAULT 'book',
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
        CREATE TABLE IF NOT EXISTS `bookPolls` (
            `pollId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `createdBy` INT NOT NULL,
            `title` VARCHAR(255) NOT NULL DEFAULT 'Vote for Next Book',
            `status` VARCHAR(20) NOT NULL DEFAULT 'open',
            `endsAt` DATETIME NOT NULL,
            `winnerBookId` INT NULL DEFAULT NULL,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `bookPollOptions` (
            `optionId` INT AUTO_INCREMENT PRIMARY KEY,
            `pollId` INT NOT NULL,
            `bookId` INT NOT NULL,
            UNIQUE KEY `unique_poll_book` (`pollId`, `bookId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `bookPollVotes` (
            `voteId` INT AUTO_INCREMENT PRIMARY KEY,
            `pollId` INT NOT NULL,
            `bookId` INT NOT NULL,
            `userId` INT NOT NULL,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_poll_user` (`pollId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `clubEvents` (
            `eventId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `createdBy` INT NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `eventType` VARCHAR(30) NOT NULL DEFAULT 'meeting',
            `meetingMode` VARCHAR(30) NOT NULL DEFAULT 'zoom',
            `meetingUrl` VARCHAR(512) NOT NULL DEFAULT '',
            `location` VARCHAR(255) NOT NULL DEFAULT '',
            `description` TEXT,
            `startsAt` DATETIME NOT NULL,
            `endsAt` DATETIME NULL DEFAULT NULL,
            `discordEventId` VARCHAR(64) NOT NULL DEFAULT '',
            `discordChannelId` VARCHAR(64) NOT NULL DEFAULT '',
            `discordChannelType` VARCHAR(16) NOT NULL DEFAULT '',
            `jitsiRoom` VARCHAR(120) NOT NULL DEFAULT '',
            `reminderSent` TINYINT(1) NOT NULL DEFAULT 0,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `readingSprints` (
            `sprintId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `bookId` INT NULL DEFAULT NULL,
            `createdBy` INT NOT NULL,
            `title` VARCHAR(180) NOT NULL DEFAULT 'Group Reading Sprint',
            `durationMinutes` INT NOT NULL DEFAULT 25,
            `startsAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `endsAt` DATETIME NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'active',
            `reminderSent` TINYINT(1) NOT NULL DEFAULT 0,
            `discordMessageId` VARCHAR(64) NOT NULL DEFAULT '',
            `discordChannelId` VARCHAR(64) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `readingSprintParticipants` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `sprintId` INT NOT NULL,
            `userId` INT NOT NULL,
            `pagesRead` INT NOT NULL DEFAULT 0,
            `joinedAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_sprint_user` (`sprintId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `userBookProgress` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL,
            `bookId` INT NOT NULL,
            `userId` INT NOT NULL,
            `currentChapter` VARCHAR(80) NOT NULL DEFAULT '',
            `currentPage` INT NOT NULL DEFAULT 0,
            `status` VARCHAR(24) NOT NULL DEFAULT 'reading',
            `optedInRole` TINYINT(1) NOT NULL DEFAULT 0,
            `updatedAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_book_user` (`bookId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `clubEventRsvps` (
            `rsvpId` INT AUTO_INCREMENT PRIMARY KEY,
            `eventId` INT NOT NULL,
            `userId` INT NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'going',
            `updatedAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_event_user` (`eventId`, `userId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=$dbCharset;
    ");

    $conn->exec("
        CREATE TABLE IF NOT EXISTS `posts` (
            `postId` INT AUTO_INCREMENT PRIMARY KEY,
            `clubId` INT NOT NULL DEFAULT 1,
            `uidUsers` VARCHAR(255) NOT NULL,
            `postType` VARCHAR(32) NOT NULL DEFAULT 'user',
            `postMeta` TEXT,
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
        CREATE TABLE IF NOT EXISTS `postCommentLikes` (
            `likeId` INT AUTO_INCREMENT PRIMARY KEY,
            `commentId` INT NOT NULL,
            `userId` INT NOT NULL,
            `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_comment_user` (`commentId`, `userId`)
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

    // Incremental column migrations for existing databases
    $migrations = [
        ['books', 'clubId', "ALTER TABLE `books` ADD COLUMN `clubId` INT NOT NULL DEFAULT 1 AFTER `bookId`"],
        ['books', 'goalDueDate', "ALTER TABLE `books` ADD COLUMN `goalDueDate` DATE NULL DEFAULT NULL AFTER `customGoal`"],
        ['books', 'goalReminderSent', "ALTER TABLE `books` ADD COLUMN `goalReminderSent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `goalDueDate`"],
        ['books', 'workType', "ALTER TABLE `books` ADD COLUMN `workType` VARCHAR(32) NOT NULL DEFAULT 'book' AFTER `whereToBuy`"],
        ['bookPolls', 'reminderSent', "ALTER TABLE `bookPolls` ADD COLUMN `reminderSent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `endsAt`"],
        ['clubEvents', 'discordEventId', "ALTER TABLE `clubEvents` ADD COLUMN `discordEventId` VARCHAR(64) NOT NULL DEFAULT '' AFTER `endsAt`"],
        ['clubEvents', 'discordChannelId', "ALTER TABLE `clubEvents` ADD COLUMN `discordChannelId` VARCHAR(64) NOT NULL DEFAULT '' AFTER `discordEventId`"],
        ['clubEvents', 'discordChannelType', "ALTER TABLE `clubEvents` ADD COLUMN `discordChannelType` VARCHAR(16) NOT NULL DEFAULT '' AFTER `discordChannelId`"],
        ['clubEvents', 'jitsiRoom', "ALTER TABLE `clubEvents` ADD COLUMN `jitsiRoom` VARCHAR(120) NOT NULL DEFAULT '' AFTER `discordChannelType`"],
        ['clubEvents', 'reminderSent', "ALTER TABLE `clubEvents` ADD COLUMN `reminderSent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `discordEventId`"],
        ['posts', 'clubId', "ALTER TABLE `posts` ADD COLUMN `clubId` INT NOT NULL DEFAULT 1 AFTER `postId`"],
        ['posts', 'postType', "ALTER TABLE `posts` ADD COLUMN `postType` VARCHAR(32) NOT NULL DEFAULT 'user' AFTER `uidUsers`"],
        ['posts', 'postMeta', "ALTER TABLE `posts` ADD COLUMN `postMeta` TEXT AFTER `postType`"],
        ['users', 'pronouns', "ALTER TABLE `users` ADD COLUMN `pronouns` VARCHAR(60) NOT NULL DEFAULT '' AFTER `lastName`"],
        ['users', 'displayPreference', "ALTER TABLE `users` ADD COLUMN `displayPreference` VARCHAR(20) NOT NULL DEFAULT 'username' AFTER `lastName`"],
        ['users', 'onboardingComplete', "ALTER TABLE `users` ADD COLUMN `onboardingComplete` TINYINT(1) NOT NULL DEFAULT 0 AFTER `displayPreference`"],
        ['users', 'profileLinks', "ALTER TABLE `users` ADD COLUMN `profileLinks` TEXT AFTER `goodreads`"],
        ['users', 'profileTags', "ALTER TABLE `users` ADD COLUMN `profileTags` TEXT AFTER `profileLinks`"],
        ['users', 'favoriteBooks', "ALTER TABLE `users` ADD COLUMN `favoriteBooks` TEXT AFTER `profileLinks`"],
        ['users', 'favoriteAuthors', "ALTER TABLE `users` ADD COLUMN `favoriteAuthors` TEXT AFTER `favoriteBooks`"],
        ['users', 'discordUserId', "ALTER TABLE `users` ADD COLUMN `discordUserId` VARCHAR(32) NOT NULL DEFAULT '' AFTER `favoriteAuthors`"],
        ['users', 'discordUsername', "ALTER TABLE `users` ADD COLUMN `discordUsername` VARCHAR(80) NOT NULL DEFAULT '' AFTER `discordUserId`"],
        ['users', 'discordAvatar', "ALTER TABLE `users` ADD COLUMN `discordAvatar` VARCHAR(128) NOT NULL DEFAULT '' AFTER `discordUsername`"],
        ['users', 'discordAccessToken', "ALTER TABLE `users` ADD COLUMN `discordAccessToken` VARCHAR(512) NOT NULL DEFAULT '' AFTER `discordAvatar`"],
        ['users', 'discordRefreshToken', "ALTER TABLE `users` ADD COLUMN `discordRefreshToken` VARCHAR(512) NOT NULL DEFAULT '' AFTER `discordAccessToken`"],
        ['users', 'discordTokenExpiresAt', "ALTER TABLE `users` ADD COLUMN `discordTokenExpiresAt` DATETIME NULL DEFAULT NULL AFTER `discordRefreshToken`"],
        ['users', 'ageConfirmedAt', "ALTER TABLE `users` ADD COLUMN `ageConfirmedAt` DATETIME NULL DEFAULT NULL AFTER `discordAvatar`"],
        ['users', 'termsAcceptedAt', "ALTER TABLE `users` ADD COLUMN `termsAcceptedAt` DATETIME NULL DEFAULT NULL AFTER `ageConfirmedAt`"],
        ['users', 'adultConfirmedAt', "ALTER TABLE `users` ADD COLUMN `adultConfirmedAt` DATETIME NULL DEFAULT NULL AFTER `termsAcceptedAt`"],
        ['clubs', 'isAdult', "ALTER TABLE `clubs` ADD COLUMN `isAdult` TINYINT(1) NOT NULL DEFAULT 0 AFTER `isPrivate`"],
        ['clubs', 'autoModWords', "ALTER TABLE `clubs` ADD COLUMN `autoModWords` TEXT AFTER `isAdult`"],
        ['clubs', 'discordInviteUrl', "ALTER TABLE `clubs` ADD COLUMN `discordInviteUrl` VARCHAR(512) NOT NULL DEFAULT '' AFTER `inviteCode`"],
        ['clubs', 'discordServerId', "ALTER TABLE `clubs` ADD COLUMN `discordServerId` VARCHAR(64) NOT NULL DEFAULT '' AFTER `discordInviteUrl`"],
        ['clubs', 'discordWebhookUrl', "ALTER TABLE `clubs` ADD COLUMN `discordWebhookUrl` VARCHAR(512) NOT NULL DEFAULT '' AFTER `discordServerId`"],
        ['clubs', 'discordSettings', "ALTER TABLE `clubs` ADD COLUMN `discordSettings` TEXT AFTER `discordWebhookUrl`"],
        ['clubs', 'discordConfig', "ALTER TABLE `clubs` ADD COLUMN `discordConfig` TEXT AFTER `discordSettings`"],
        ['clubs', 'clubBannerUrl', "ALTER TABLE `clubs` ADD COLUMN `clubBannerUrl` VARCHAR(512) NOT NULL DEFAULT '' AFTER `discordSettings`"],
        ['clubs', 'clubIcon', "ALTER TABLE `clubs` ADD COLUMN `clubIcon` VARCHAR(512) NOT NULL DEFAULT '' AFTER `clubBannerUrl`"],
        ['discussionThreads', 'flair', "ALTER TABLE `discussionThreads` ADD COLUMN `flair` VARCHAR(60) NOT NULL DEFAULT '' AFTER `title`"],
        ['discussionThreads', 'discordThreadId', "ALTER TABLE `discussionThreads` ADD COLUMN `discordThreadId` VARCHAR(64) NOT NULL DEFAULT '' AFTER `isPinned`"],
        ['discussionReplies', 'parentReplyId', "ALTER TABLE `discussionReplies` ADD COLUMN `parentReplyId` INT NULL DEFAULT NULL AFTER `threadId`"],
        ['clubMembers', 'timedOutUntil', "ALTER TABLE `clubMembers` ADD COLUMN `timedOutUntil` DATETIME NULL DEFAULT NULL AFTER `role`"],
        ['clubMembers', 'timeoutReason', "ALTER TABLE `clubMembers` ADD COLUMN `timeoutReason` VARCHAR(255) NOT NULL DEFAULT '' AFTER `timedOutUntil`"],
        ['clubMembers', 'timedOutBy', "ALTER TABLE `clubMembers` ADD COLUMN `timedOutBy` INT NULL DEFAULT NULL AFTER `timeoutReason`"],
    ];

    $colCheck = $conn->prepare("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    foreach ($migrations as [$table, $col, $alterSql]) {
        $colCheck->execute([$dbName, $table, $col]);
        if ((int) $colCheck->fetchColumn() === 0) {
            $conn->exec($alterSql);
        }
    }
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
