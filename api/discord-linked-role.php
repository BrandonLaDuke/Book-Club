<?php
declare(strict_types=1);

/**
 * SB Bookworm — Discord Linked Roles Verification URL
 *
 * Paste this URL into the Discord Developer Portal under:
 *   General Information -> Linked Roles Verification URL:
 *   https://yourdomain.com/api/discord-linked-role.php
 *
 * When a user selects a Spineless Bound Linked Role inside Discord,
 * Discord sends them here to authorize via OAuth2 (role_connections.write)
 * and push their verified Spineless Bound reader stats to Discord.
 */

header('Location: discord-oauth.php?mode=linked_role');
exit();
