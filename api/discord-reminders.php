<?php
declare(strict_types=1);

/**
 * Automated Discord Reminders Runner (Cron / Windows Task Scheduler)
 *
 * Run via CLI:
 *   php c:\xampp\htdocs\Book-Club\api\discord-reminders.php
 *
 * Or via HTTP Cron:
 *   https://yourdomain.com/api/discord-reminders.php?key=YOUR_CRON_SECRET
 */

require_once __DIR__ . '/../includes/dbh.inc.php';
require_once __DIR__ . '/../includes/discord.inc.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    $cfg = getDiscordGlobalConfig();
    $secret = trim((string) ($cfg['cron_secret'] ?? ''));
    $provided = trim((string) ($_GET['key'] ?? ''));
    if ($secret !== '' && !hash_equals($secret, $provided)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid cron key.']);
        exit();
    }
}

$clubs = $conn->query("SELECT * FROM clubs")->fetchAll(PDO::FETCH_ASSOC);
$summary = ['clubsChecked' => 0, 'events' => 0, 'votes' => 0, 'goals' => 0];

foreach ($clubs as $club) {
    $summary['clubsChecked']++;
    $counts = runClubDiscordReminders($conn, $club);
    $summary['events'] += $counts['events'];
    $summary['votes'] += $counts['votes'];
    $summary['goals'] += $counts['goals'];
}

$output = json_encode(['ok' => true, 'bot' => SB_DISCORD_BOT_NAME, 'summary' => $summary]);
echo $output . ($isCli ? "\n" : '');
