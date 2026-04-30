<?php
/**
 * @deprecated Replaced by Notifications + NotificationMaintenance.
 *
 * The original `NotificationDelivery` class assumed a separate
 * `notification_queue` table and an external worker process draining it.
 * The current architecture is simpler and 100% in-process:
 *
 *   - Creation goes through {@see Notifications::send()} (type validation,
 *     self-skip, dedupe, comma-separated fan-out).
 *   - Delivery to the browser is handled by Server-Sent Events
 *     ({@see dashboard/api/notifications_stream.php}) with polling fallback.
 *   - Email is delivered out-of-band by the daily digest cron
 *     ({@see dashboard/tools/notification_digest.php}).
 *   - Schema migrations, retention and indexing are owned by
 *     {@see NotificationMaintenance}.
 *
 * This file is left in place so any legacy `require_once` doesn't fatal,
 * but it intentionally exposes nothing.
 */
