<?php
/**
 * @deprecated Replaced by Server-Sent Events.
 *
 * The original Ratchet/WebSocket scaffold here was never operational on the
 * XAMPP target environment because it required a long-running PHP daemon
 * (and would have needed `composer require cboden/ratchet` plus its
 * dependencies installed and a service manager running it).
 *
 * Phase 4 replaced the design with `dashboard/api/notifications_stream.php`,
 * a Server-Sent Events endpoint that runs through normal Apache + mod_php,
 * has the same sub-second push semantics, and falls back transparently to
 * 30-second polling when EventSource isn't available.
 *
 * This file is kept as a stub so nothing that may still reference it
 * crashes outright. See `dashboard/instructions/NOTIFICATIONS.md`.
 */

http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
echo "Gone — notification_server.php was deprecated in Phase 4.\n";
echo "Use Server-Sent Events at /dashboard/api/notifications_stream.php instead.\n";
