<?php
/**
 * SB Bookworm — Discord OAuth2 & Bot Integration Configuration
 *
 * Copy this file to `includes/discord.config.php` and fill in the credentials
 * from your Discord Developer Portal application (https://discord.com/developers/applications).
 *
 * Name your Discord Application & Bot: "SB Bookworm"
 * - OAuth2 Redirect URI: https://yourdomain.com/api/discord-oauth.php
 * - Interactions Endpoint URL: https://yourdomain.com/api/discord-interactions.php
 * - Linked Roles Verification URL: https://yourdomain.com/api/discord-linked-role.php
 * - Discord Activity URL Mapping: https://yourdomain.com/discord-activity.html
 * - Cron Reminder URL: https://yourdomain.com/api/discord-reminders.php?key=YOUR_CRON_SECRET
 */

return [
    'bot_name'      => 'SB Bookworm',
    'client_id'     => '', // Discord Application ID / Client ID
    'client_secret' => '', // Discord OAuth2 Client Secret
    'public_key'    => '', // Discord Application Public Key (hex, for Interactions Ed25519 verification)
    'bot_token'     => '', // Discord Bot Token (for Scheduled Events, Auto-Threads, Role/Mod Sync, Slash Command registration)
    'redirect_uri'  => '', // Optional override (auto-detected to /api/discord-oauth.php if left blank)
    'app_base_url'  => '', // Optional public base URL for clickable deep-links in Discord embeds (e.g. https://spinelessbound.com)
    'cron_secret'   => '', // Secret token for api/discord-reminders.php?key=...
];
