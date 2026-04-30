<?php
include "auth/db.php";

if (!isset($conn)) {
    die("Database connection not established.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../dashboard/auth/sign-in.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['fullname'];
$position = $_SESSION['position'];

// Fetch the profile picture from the database
$stmt = $conn->prepare("SELECT profilepic FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($profilepic);
$stmt->fetch();
$stmt->close();

// If no profile picture is set, use the default image
$profilepic = $profilepic ?? '../assets/images/avatars/01.png';

// Fetch user notification preferences
$pref_stmt = $conn->prepare("SELECT preferences FROM notification_preferences WHERE user_id = ?");
$pref_stmt->bind_param("i", $user_id);
$pref_stmt->execute();
$preferences_result = $pref_stmt->get_result();
$preferences = $preferences_result->fetch_assoc()['preferences'] ?? '{}';
$preferences = json_decode($preferences, true);

$csrf_token = class_exists('Auth') ? Auth::csrfToken() : ($_SESSION[CSRF_TOKEN_NAME ?? '_csrf'] ?? '');
?>

<link rel="stylesheet" href="../assets/css/header.css">

<!--Nav Start-->
<nav class="nav navbar navbar-expand-xl navbar-light iq-navbar">
    <div class="container-fluid navbar-inner">
        <div class="input-group search-input">
            <span class="input-group-text" id="search-input">
                <svg class="icon-18" width="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="11.7669" cy="11.7666" r="8.98856" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></circle>
                    <path d="M18.0186 18.4851L21.5426 22" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
            </span>
            <input type="search" class="form-control" id="search" placeholder="Search...">
            <div id="autocomplete-list" class="list-group" style="position: fixed; z-index:1000; top: 55px;"></div>
        </div>
        <div class="sidebar-toggle" data-toggle="sidebar" data-active="true">
            <i class="icon">
                <svg width="20px" class="icon-20" viewBox="0 0 24 24">
                    <path fill="currentColor" d="M4,11V13H16L10.5,18.5L11.92,19.92L19.84,12L11.92,4.08L10.5,5.5L16,11H4Z"/>
                </svg>
            </i>
        </div>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon">
                <span class="mt-2 navbar-toggler-bar bar1"></span>
                <span class="navbar-toggler-bar bar2"></span>
                <span class="navbar-toggler-bar bar3"></span>
            </span>
        </button>
        <div class="collapse navbar-collapse" id="navbarSupportedContent">
            <ul class="mb-2 navbar-nav ms-auto align-items-center navbar-list mb-lg-0">
                <!-- Add Notification Trigger -->
                <li class="nav-item dropdown">
                    <a class="nav-link notification-trigger" href="#" role="button"
                       aria-label="Open notifications (Alt+N)"
                       aria-haspopup="dialog" aria-expanded="false"
                       title="Notifications (Alt+N)">
                        <i class="icon" aria-hidden="true">
                            <svg width="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" class="icon-20">
                                <path d="M12.02 2.91C8.71 2.91 6.02 5.6 6.02 8.91V11.8C6.02 12.41 5.76 13.34 5.45 13.86L4.3 15.77C3.59 16.95 4.08 18.26 5.38 18.7C9.69 20.14 14.34 20.14 18.65 18.7C19.86 18.3 20.39 16.87 19.73 15.77L18.58 13.86C18.28 13.34 18.02 12.41 18.02 11.8V8.91C18.02 5.61 15.32 2.91 12.02 2.91Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M13.87 3.2C13.56 3.11 13.24 3.04 12.91 3C11.95 2.88 11.03 2.95 10.17 3.2C10.46 2.46 11.18 1.94 12.02 1.94C12.86 1.94 13.58 2.46 13.87 3.2Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M15.02 19.06C15.02 20.71 13.67 22.06 12.02 22.06C11.2 22.06 10.44 21.72 9.89999 21.18C9.35999 20.64 9.02002 19.88 9.02002 19.06" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </i>
                        <span class="notification-badge" style="display: none;"
                              aria-live="polite" aria-atomic="true"
                              aria-label="0 unread notifications">0</span>
                    </a>
                </li>
                <li class="nav-item dropdown custom-drop">
                    <a class="py-0 nav-link d-flex align-items-center" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <img src="<?= htmlspecialchars($profilepic)?>" alt="User-Profile" class="img-fluid avatar avatar-50 avatar-rounded">
                        <div class="caption ms-3 d-none d-md-block">
                            <h6 class="mb-0 caption-title"><?= htmlspecialchars($fullname) ?></h6>
                            <p class="mb-0 caption-sub-title"><?= htmlspecialchars($position) ?></p>
                        </div>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                        <li><a class="dropdown-item" href="../dashboard/userprofile.php">Change Password</a></li>
                        <li><a class="dropdown-item" href="../dashboard/auth/logout.php">Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Notification Panel -->
<div class="notification-overlay"></div>
<div class="notification-sidebar">
    <div class="notification-header">
        <h5>Notifications</h5>
        <div class="notification-header-actions">
            <button id="notifBulkToggle" type="button"
                    class="btn btn-sm btn-outline-secondary"
                    title="Select multiple">
                <i class="fas fa-check-square"></i>
            </button>
            <button id="notifPrefsToggle" type="button"
                    class="btn btn-sm btn-outline-secondary"
                    title="Notification preferences">
                <i class="fas fa-cog"></i>
            </button>
            <button id="notifSoundToggle" type="button"
                    class="btn btn-sm btn-outline-secondary"
                    title="Toggle notification sound">
                <i class="fas fa-volume-up"></i>
            </button>
            <div class="notif-snooze-wrap">
                <button id="notifSnoozeToggle" type="button"
                        class="btn btn-sm btn-outline-secondary"
                        title="Snooze notifications">
                    <i class="far fa-bell-slash"></i>
                </button>
                <div id="notifSnoozeMenu" class="notif-snooze-menu" hidden>
                    <button type="button" data-snooze="15">15 minutes</button>
                    <button type="button" data-snooze="60">1 hour</button>
                    <button type="button" data-snooze="480">8 hours</button>
                    <button type="button" data-snooze="tomorrow">Until tomorrow</button>
                    <hr>
                    <button type="button" data-snooze="0" class="notif-snooze-off">Turn off</button>
                </div>
            </div>
            <button id="markAllRead" class="btn btn-sm btn-primary">Mark all as read</button>
            <button id="closeNotifications" class="btn-close"></button>
        </div>
    </div>
    <div class="notification-tabs">
        <button class="notification-tab active" data-tab="unread">Unread</button>
        <button class="notification-tab"        data-tab="read">Read</button>
        <button class="notification-tab"        data-tab="all">All</button>
    </div>
    <div class="notification-typefilter" role="tablist" aria-label="Filter by type">
        <button class="notif-typepill active" data-type="all" title="All types">
            <i class="fas fa-layer-group"></i><span>All</span><span class="notif-typecount" data-count-for="all">0</span>
        </button>
        <button class="notif-typepill" data-type="mention" title="Mentions">
            <i class="fas fa-at"></i><span>Mentions</span><span class="notif-typecount" data-count-for="mention">0</span>
        </button>
        <button class="notif-typepill" data-type="routeslip_assignment" title="Assignments">
            <i class="fas fa-user-plus"></i><span>Assigned</span><span class="notif-typecount" data-count-for="routeslip_assignment">0</span>
        </button>
        <button class="notif-typepill" data-type="routeslip_update" title="Updates">
            <i class="fas fa-pen-to-square"></i><span>Updates</span><span class="notif-typecount" data-count-for="routeslip_update">0</span>
        </button>
        <button class="notif-typepill" data-type="routeslip_completed" title="Completed">
            <i class="fas fa-check-circle"></i><span>Done</span><span class="notif-typecount" data-count-for="routeslip_completed">0</span>
        </button>
        <button class="notif-typepill" data-type="routeslip_endorsed" title="Endorsed">
            <i class="fas fa-user-check"></i><span>Endorsed</span><span class="notif-typecount" data-count-for="routeslip_endorsed">0</span>
        </button>
    </div>
    <div id="notifBulkBar" class="notif-bulkbar" hidden>
        <label class="notif-bulkbar-select-all">
            <input type="checkbox" id="notifBulkSelectAll">
            <span><span id="notifBulkCount">0</span> selected</span>
        </label>
        <div class="notif-bulkbar-actions">
            <button id="notifBulkMarkRead" class="btn btn-sm btn-outline-primary" disabled>
                <i class="fas fa-envelope-open"></i> Mark read
            </button>
            <button id="notifBulkDelete" class="btn btn-sm btn-outline-danger" disabled>
                <i class="fas fa-trash"></i> Delete
            </button>
            <button id="notifBulkCancel" class="btn btn-sm btn-outline-secondary">
                Cancel
            </button>
        </div>
    </div>
    <div class="notification-list" role="list" aria-label="Notifications"></div>

    <!-- Preferences popover (anchored inside the sidebar) -->
    <div id="notifPrefsPanel" class="notif-prefs-panel" hidden>
        <div class="notif-prefs-header">
            <strong>Notification preferences</strong>
            <button id="notifPrefsClose" type="button" class="btn-close btn-close-white" aria-label="Close"></button>
        </div>
        <p class="notif-prefs-help">
            Per-type delivery. Untick <em>In&#8209;app</em> to hide that
            type from your panel and badge entirely.
        </p>
        <div class="notif-prefs-table">
            <div class="notif-prefs-row notif-prefs-row-head">
                <div></div>
                <div title="Show in panel">In-app</div>
                <div title="Play chime">Sound</div>
                <div title="Browser pop-up">Desktop</div>
                <div title="Daily digest email">Email</div>
            </div>
            <div class="notif-prefs-row" data-type="mention">
                <label><i class="fas fa-at"></i> Mentions</label>
                <input type="checkbox" data-channel="inapp"   checked>
                <input type="checkbox" data-channel="sound"   checked>
                <input type="checkbox" data-channel="desktop" checked>
                <input type="checkbox" data-channel="email">
            </div>
            <div class="notif-prefs-row" data-type="routeslip_assignment">
                <label><i class="fas fa-user-plus"></i> Assignments</label>
                <input type="checkbox" data-channel="inapp"   checked>
                <input type="checkbox" data-channel="sound"   checked>
                <input type="checkbox" data-channel="desktop" checked>
                <input type="checkbox" data-channel="email">
            </div>
            <div class="notif-prefs-row" data-type="routeslip_update">
                <label><i class="fas fa-pen-to-square"></i> Updates</label>
                <input type="checkbox" data-channel="inapp"   checked>
                <input type="checkbox" data-channel="sound"   checked>
                <input type="checkbox" data-channel="desktop" checked>
                <input type="checkbox" data-channel="email">
            </div>
            <div class="notif-prefs-row" data-type="routeslip_completed">
                <label><i class="fas fa-check-circle"></i> Completed</label>
                <input type="checkbox" data-channel="inapp"   checked>
                <input type="checkbox" data-channel="sound"   checked>
                <input type="checkbox" data-channel="desktop" checked>
                <input type="checkbox" data-channel="email">
            </div>
            <div class="notif-prefs-row" data-type="routeslip_endorsed">
                <label><i class="fas fa-user-check"></i> Endorsed</label>
                <input type="checkbox" data-channel="inapp"   checked>
                <input type="checkbox" data-channel="sound"   checked>
                <input type="checkbox" data-channel="desktop" checked>
                <input type="checkbox" data-channel="email">
            </div>
            <div class="notif-prefs-row" data-type="routeslip_overdue">
                <label><i class="fas fa-exclamation-triangle"></i> Overdue alerts</label>
                <input type="checkbox" data-channel="inapp"   checked>
                <input type="checkbox" data-channel="sound"   checked>
                <input type="checkbox" data-channel="desktop" checked>
                <input type="checkbox" data-channel="email">
            </div>
        </div>
        <div class="notif-prefs-footer">
            <span id="notifPrefsStatus" class="notif-prefs-status"></span>
            <button id="notifPrefsSave" type="button" class="btn btn-sm btn-primary">Save</button>
        </div>
    </div>
</div>

<!-- Toast container for live notification pop-ups -->
<div id="notifToastContainer" class="notif-toast-container" aria-live="polite"></div>

<script type="text/javascript">
window.CSRF_TOKEN = <?= json_encode($csrf_token) ?>;
window.CSRF_FIELD = <?= json_encode(defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf') ?>;

$(document).ready(function () {
    $("#search").on("input", function () {
        let query = $(this).val().trim();
        if (query.length > 0) {
            $.ajax({
                url: "search_autocomplete.php",
                method: "GET",
                data: { search: query },
                success: function (data) {
                    $("#autocomplete-list").html(data);
                    $("#autocomplete-list").show();
                }
            });
        } else {
            $("#autocomplete-list").hide();
        }
    });

    // Hide suggestions when clicking outside
    $(document).on("click", function (e) {
        if (!$(e.target).closest("#search, #autocomplete-list").length) {
            $("#autocomplete-list").hide();
        }
    });
});

/* =============================================================
 * Notification System (Phases 1-3)
 *  P1 - auto-polling, toast, bell shake, sound, desktop, "All" tab
 *  P2 - CSRF on writes, safe DOM rendering, lazy index/retention
 *  P3 - per-type preferences, type filter, bulk actions, type-aware
 *       polling (sound/desktop honour per-type prefs)
 * ============================================================= */
let loading            = false;
let hasMore            = true;
let currentPage        = 1;
let currentTab         = 'unread';
let currentType        = 'all';
let lastUnreadCount    = 0;
let lastSeenId         = 0;
let pollIntervalId     = null;
let soundEnabled       = localStorage.getItem('notifSoundEnabled') !== 'false';
let desktopPermAsked   = false;
let bulkMode           = false;
let bulkSelected       = new Set();
let userPreferences    = null; // populated on first prefs load
const POLL_INTERVAL_MS = 30000;
const NOTIF_TYPES      = ['mention','routeslip_assignment','routeslip_update','routeslip_completed','routeslip_endorsed'];

function updateBadge(count) {
    const badge = document.querySelector('.notification-badge');
    if (!badge) return;
    if (count > 0) {
        badge.textContent  = count > 99 ? '99+' : count;
        badge.style.display = 'block';
    } else {
        badge.style.display = 'none';
    }
    badge.setAttribute('aria-label',
        `${count} unread notification${count === 1 ? '' : 's'}`);
}

function shakeBell() {
    const trigger = document.querySelector('.notification-trigger');
    if (!trigger) return;
    trigger.classList.remove('notif-shake');
    void trigger.offsetWidth;
    trigger.classList.add('notif-shake');
    setTimeout(() => trigger.classList.remove('notif-shake'), 1100);
}

/* ---------- Sound ---------- */
function playNotifSound() {
    if (!soundEnabled) return;
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        const ctx = new Ctx();
        const beep = (freq, when, duration) => {
            const osc  = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type   = 'sine';
            osc.frequency.value = freq;
            osc.connect(gain).connect(ctx.destination);
            gain.gain.setValueAtTime(0.0001, ctx.currentTime + when);
            gain.gain.exponentialRampToValueAtTime(0.18, ctx.currentTime + when + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + when + duration);
            osc.start(ctx.currentTime + when);
            osc.stop (ctx.currentTime + when + duration);
        };
        beep(880, 0.00, 0.18);
        beep(660, 0.18, 0.30);
    } catch (e) { /* AudioContext blocked until user gesture; safe to ignore */ }
}

function updateSoundIcon() {
    const btn = document.getElementById('notifSoundToggle');
    if (!btn) return;
    const icon = btn.querySelector('i');
    icon.className = soundEnabled ? 'fas fa-volume-up' : 'fas fa-volume-mute';
    btn.title = soundEnabled ? 'Mute notification sound' : 'Enable notification sound';
    btn.classList.toggle('btn-outline-secondary', soundEnabled);
    btn.classList.toggle('btn-outline-danger',   !soundEnabled);
}

/* ---------- Desktop notification ---------- */
function requestDesktopPermission() {
    if (desktopPermAsked) return;
    desktopPermAsked = true;
    if (!('Notification' in window)) return;
    if (Notification.permission === 'default') {
        Notification.requestPermission().catch(() => {});
    }
}

function showDesktopNotification(title, body) {
    if (!('Notification' in window)) return;
    if (Notification.permission !== 'granted')   return;
    try {
        const n = new Notification(title, {
            body: body,
            icon: '../assets/images/dashboard/top-header.png',
            tag:  'romd-notif',
            renotify: true,
        });
        n.onclick = () => {
            window.focus();
            const trigger = document.querySelector('.notification-trigger');
            if (trigger) trigger.click();
            n.close();
        };
        setTimeout(() => n.close(), 8000);
    } catch (e) { /* ignore */ }
}

/* ---------- Toast ---------- */
function showToast(count) {
    const container = document.getElementById('notifToastContainer');
    if (!container) return;
    const toast = document.createElement('div');
    toast.className = 'notif-toast';
    const headline = count > 1 ? `${count} new notifications` : 'New notification';
    toast.innerHTML = `
        <div class="notif-toast-icon"><i class="fas fa-bell"></i></div>
        <div class="notif-toast-body">
            <strong>${headline}</strong>
            <span>Click to view</span>
        </div>
        <button class="notif-toast-close" aria-label="Dismiss">&times;</button>
    `;
    container.appendChild(toast);
    requestAnimationFrame(() => toast.classList.add('show'));

    const dismiss = () => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
    };
    toast.querySelector('.notif-toast-close').addEventListener('click', e => {
        e.stopPropagation();
        dismiss();
    });
    toast.addEventListener('click', () => {
        const trigger = document.querySelector('.notification-trigger');
        if (trigger) trigger.click();
        dismiss();
    });
    setTimeout(dismiss, 7000);
}

/* ---------- Polling ---------- */

/**
 * Returns the user's per-channel preference for a given type.
 * Defaults to allowing every channel until prefs have loaded.
 */
function prefAllows(type, channel) {
    if (!userPreferences || !userPreferences.types) return true;
    const cfg = userPreferences.types[type];
    if (!cfg) return true;
    return cfg[channel] !== false;
}

function updateTypeCounts(counts) {
    if (!counts) return;
    document.querySelectorAll('.notif-typecount').forEach(el => {
        const key = el.dataset.countFor;
        const n = parseInt(counts[key] || 0, 10) || 0;
        el.textContent = n;
        el.classList.toggle('zero', n === 0);
    });
}

function pollUnread(silent = false) {
    if (document.hidden) return;
    const url = `api/notifications.php?action=poll&since_id=${encodeURIComponent(lastSeenId)}`;
    fetch(url, { cache: 'no-store', headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(data => {
            const newCount = parseInt(data.count, 10) || 0;
            updateBadge(newCount);
            updateTypeCounts(data.counts);

            const newItems = Array.isArray(data.new) ? data.new : [];
            if (newItems.length) {
                const maxId = parseInt(data.max_id, 10) || lastSeenId;
                if (maxId > lastSeenId) lastSeenId = maxId;
            }

            // Drive sound / desktop / toast based on per-type preferences.
            if (!silent && newItems.length && lastUnreadCount >= 0) {
                shakeBell();
                if (newItems.some(n => prefAllows(n.type, 'sound'))) {
                    playNotifSound();
                }
                showToast(newItems.length);
                const desktopItem = newItems.find(n => prefAllows(n.type, 'desktop'));
                if (desktopItem) {
                    const title = newItems.length > 1
                        ? `${newItems.length} new notifications`
                        : 'New notification';
                    const body = desktopItem.message
                        ? desktopItem.message.slice(0, 140)
                        : 'You have new updates in ROMD-DMS';
                    showDesktopNotification(title, body);
                }
            }
            lastUnreadCount = newCount;
        })
        .catch(() => {});
}

function updateNotificationCount() { pollUnread(true); }

/**
 * Build the notification DOM defensively. Every user-controlled field
 * is set via textContent, never innerHTML, so a malicious message can
 * never inject script tags. The clickable area is a real <a> with an
 * href derived from the server-supplied routeslip_no / link.
 */
function createNotificationElement(notification) {
    const item = document.createElement('div');
    item.className = `notification-item ${notification.status === 'read' ? 'read' : 'unread'}`;
    item.dataset.id = String(notification.id);
    item.dataset.type = notification.type || '';
    item.setAttribute('role', 'listitem');
    item.setAttribute('tabindex', '0');
    item.setAttribute('aria-label',
        `${notification.status === 'read' ? 'Read' : 'Unread'} ${humanizeType(notification.type) || 'notification'}: ${notification.message || ''}`);
    // Enter on a focused item activates the link (if any).
    item.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            const a = item.querySelector('a.notification-link');
            if (a) {
                e.preventDefault();
                a.click();
            }
        }
    });

    if (bulkMode) {
        const cbWrap = document.createElement('label');
        cbWrap.className = 'notification-select';
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.className = 'notif-bulk-cb';
        cb.dataset.id = String(notification.id);
        cb.checked = bulkSelected.has(notification.id);
        cbWrap.appendChild(cb);
        item.appendChild(cbWrap);
    }

    const iconWrap = document.createElement('div');
    iconWrap.className = 'notification-icon';
    const icon = document.createElement('i');
    icon.className = getNotificationIcon(notification.type);
    iconWrap.appendChild(icon);

    const content = document.createElement('div');
    content.className = 'notification-content';

    // Header (message + time) — anchor if a routeslip link is present.
    const headerHost = document.createElement(notification.link ? 'a' : 'div');
    headerHost.className = 'notification-link';
    if (notification.link) {
        headerHost.href = notification.link;
        headerHost.dataset.id = String(notification.id);
    }

    const msg = document.createElement('p');
    msg.className = 'notification-message';
    msg.textContent = notification.message || '';

    const time = document.createElement('div');
    time.className = 'notification-time';
    time.textContent = formatDate(notification.created_at);

    headerHost.appendChild(msg);
    headerHost.appendChild(time);
    content.appendChild(headerHost);

    const actions = document.createElement('div');
    actions.className = 'notification-actions';

    if (notification.status === 'unread') {
        const markBtn = document.createElement('button');
        markBtn.className = 'mark-read';
        markBtn.dataset.id = String(notification.id);
        markBtn.textContent = 'Mark as read';
        actions.appendChild(markBtn);
    } else {
        const unreadBtn = document.createElement('button');
        unreadBtn.className = 'mark-unread';
        unreadBtn.dataset.id = String(notification.id);
        unreadBtn.textContent = 'Mark as unread';
        actions.appendChild(unreadBtn);
    }
    const delBtn = document.createElement('button');
    delBtn.className = 'delete-notification';
    delBtn.dataset.id = String(notification.id);
    delBtn.textContent = 'Delete';
    actions.appendChild(delBtn);

    content.appendChild(actions);

    item.appendChild(iconWrap);
    item.appendChild(content);
    return item;
}

/**
 * POST helper that always attaches the CSRF token + JSON Accept header.
 * Accepts either a plain object or a URLSearchParams instance.
 */
function notifPost(body) {
    const params = body instanceof URLSearchParams
        ? body
        : new URLSearchParams(body || {});
    if (window.CSRF_FIELD && window.CSRF_TOKEN && !params.has(window.CSRF_FIELD)) {
        params.set(window.CSRF_FIELD, window.CSRF_TOKEN);
    }
    return fetch('api/notifications.php', {
        method: 'POST',
        headers: {
            'Content-Type':     'application/x-www-form-urlencoded',
            'Accept':           'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token':     window.CSRF_TOKEN || '',
        },
        body: params,
    });
}

function getNotificationIcon(type) {
    const icons = {
        // Generic legacy types (kept for back-compat)
        'routeslip':            'fas fa-envelope-open-text',
        'system':               'fas fa-cog',
        'alert':                'fas fa-exclamation-triangle',
        'info':                 'fas fa-info-circle',
        // Real types written by update_routeslip.php / save_routeslips.php
        'mention':              'fas fa-at',
        'routeslip_assignment': 'fas fa-user-plus',
        'routeslip_update':     'fas fa-pen-to-square',
        'routeslip_completed':  'fas fa-check-circle',
        'routeslip_endorsed':   'fas fa-user-check',
    };
    return icons[type] || 'fas fa-bell';
}

/* Relative time ("just now", "5m ago", "2h ago", "3d ago", or short date). */
function formatDate(dateString) {
    if (!dateString) return '';
    // MySQL DATETIME ("YYYY-MM-DD HH:MM:SS") — make it ISO-friendly
    const iso  = String(dateString).replace(' ', 'T');
    const date = new Date(iso);
    if (isNaN(date.getTime())) return String(dateString);

    const diffSec = Math.floor((Date.now() - date.getTime()) / 1000);
    if (diffSec < 0)        return date.toLocaleString();
    if (diffSec < 30)       return 'just now';
    if (diffSec < 60)       return `${diffSec}s ago`;
    if (diffSec < 3600)     return `${Math.floor(diffSec / 60)}m ago`;
    if (diffSec < 86400)    return `${Math.floor(diffSec / 3600)}h ago`;
    if (diffSec < 86400*7)  return `${Math.floor(diffSec / 86400)}d ago`;
    if (diffSec < 86400*30) return `${Math.floor(diffSec / 86400 / 7)}w ago`;
    return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
}

function loadNotifications(page = 1, append = false) {
    if (loading || (!append && !hasMore)) return;

    loading = true;
    if (!append) {
        document.querySelector('.notification-list').innerHTML = '<div class="notification-loading"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';
    }

    fetch('api/notifications.php?' + new URLSearchParams({
        action: 'get',
        page:   page,
        limit:  10,
        filter: currentTab,
        type:   currentType
    }), { headers: { 'Accept': 'application/json' } })
    .then(response => response.json())
    .then(response => {
        const container = document.querySelector('.notification-list');

        if (!append) {
            container.innerHTML = '';
        }

        if (response.notifications && response.notifications.length > 0) {
            response.notifications.forEach(notification => {
                container.appendChild(createNotificationElement(notification));
            });

            hasMore = page < response.pages;
            currentPage = page;
        } else if (!append) {
            container.innerHTML = `
                <div class="notification-empty">
                    <i class="fas fa-bell-slash"></i>
                    <p>No ${currentTab}${currentType !== 'all' ? ' ' + humanizeType(currentType) : ''} notifications available</p>
                </div>
            `;
        }

        if (response.counts) updateTypeCounts(response.counts);
        if (typeof response.unread_count === 'number') updateBadge(response.unread_count);

        loading = false;
        if (currentTab === 'unread') {
            updateNotificationCount();
        }
        updateBulkBar();
    })
    .catch(error => {
        console.error('Error loading notifications:', error);
        if (!append) {
            document.querySelector('.notification-list').innerHTML = `
                <div class="notification-empty">
                    <i class="fas fa-exclamation-circle"></i>
                    <p>Error loading notifications</p>
                </div>
            `;
        }
        loading = false;
    });
}

function humanizeType(t) {
    const map = {
        mention: 'mention',
        routeslip_assignment: 'assignment',
        routeslip_update:     'update',
        routeslip_completed:  'completed',
        routeslip_endorsed:   'endorsed',
    };
    return map[t] || t;
}

// Event handlers
function openNotificationPanel() {
    requestDesktopPermission(); // user gesture — safest moment to ask
    const sidebar = document.querySelector('.notification-sidebar');
    const overlay = document.querySelector('.notification-overlay');
    const trigger = document.querySelector('.notification-trigger');
    if (sidebar) sidebar.classList.add('active');
    if (overlay) overlay.classList.add('active');
    if (trigger) trigger.setAttribute('aria-expanded', 'true');
    loadNotifications();
    // Move focus into the panel so screen-reader / keyboard users land here.
    setTimeout(() => {
        const closer = document.getElementById('closeNotifications');
        if (closer) closer.focus();
    }, 50);
}

function closeNotificationPanel() {
    const sidebar = document.querySelector('.notification-sidebar');
    const overlay = document.querySelector('.notification-overlay');
    const trigger = document.querySelector('.notification-trigger');
    if (sidebar) sidebar.classList.remove('active');
    if (overlay) overlay.classList.remove('active');
    if (trigger) trigger.setAttribute('aria-expanded', 'false');
}

document.querySelector('.notification-trigger').addEventListener('click', function(e) {
    e.preventDefault();
    openNotificationPanel();
});

// Keyboard shortcut: Alt+N opens/closes the panel; Esc closes when open.
document.addEventListener('keydown', function (e) {
    const target = e.target;
    const isTyping = target && (
        target.tagName === 'INPUT' ||
        target.tagName === 'TEXTAREA' ||
        target.isContentEditable
    );
    if (e.altKey && (e.key === 'n' || e.key === 'N')) {
        e.preventDefault();
        const sidebar = document.querySelector('.notification-sidebar');
        if (sidebar && sidebar.classList.contains('active')) {
            closeNotificationPanel();
        } else {
            openNotificationPanel();
        }
    } else if (e.key === 'Escape' && !isTyping) {
        const sidebar = document.querySelector('.notification-sidebar');
        if (sidebar && sidebar.classList.contains('active')) {
            closeNotificationPanel();
        }
    }
});

// Sound toggle
const soundToggleBtn = document.getElementById('notifSoundToggle');
if (soundToggleBtn) {
    soundToggleBtn.addEventListener('click', () => {
        soundEnabled = !soundEnabled;
        localStorage.setItem('notifSoundEnabled', soundEnabled ? 'true' : 'false');
        updateSoundIcon();
        if (soundEnabled) playNotifSound(); // immediate audible confirmation
    });
    updateSoundIcon();
}

document.getElementById('closeNotifications').addEventListener('click', closeNotificationPanel);
document.querySelector('.notification-overlay').addEventListener('click', closeNotificationPanel);

document.querySelectorAll('.notification-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        document.querySelectorAll('.notification-tab').forEach(t => t.classList.remove('active'));
        this.classList.add('active');
        currentTab = this.dataset.tab;

        currentPage = 1;
        hasMore = true;
        bulkSelected.clear();

        document.querySelector('.notification-list').innerHTML = '<div class="notification-loading"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';

        loadNotifications(1);
    });
});

// Type filter pills
document.querySelectorAll('.notif-typepill').forEach(pill => {
    pill.addEventListener('click', function () {
        document.querySelectorAll('.notif-typepill').forEach(p => p.classList.remove('active'));
        this.classList.add('active');
        currentType = this.dataset.type || 'all';
        currentPage  = 1;
        hasMore      = true;
        bulkSelected.clear();
        loadNotifications(1);
    });
});

/* ---------- Bulk selection mode ---------- */

function setBulkMode(on) {
    bulkMode = !!on;
    bulkSelected.clear();
    document.body.classList.toggle('notif-bulk-mode', bulkMode);
    const bar = document.getElementById('notifBulkBar');
    if (bar) bar.hidden = !bulkMode;
    const toggleBtn = document.getElementById('notifBulkToggle');
    if (toggleBtn) toggleBtn.classList.toggle('btn-primary', bulkMode);

    // Re-render to show/hide checkboxes
    loadNotifications(1);
    updateBulkBar();
}

function updateBulkBar() {
    const bar = document.getElementById('notifBulkBar');
    if (!bar || !bulkMode) return;
    const countEl = document.getElementById('notifBulkCount');
    const markBtn = document.getElementById('notifBulkMarkRead');
    const delBtn  = document.getElementById('notifBulkDelete');
    const all     = document.getElementById('notifBulkSelectAll');

    if (countEl) countEl.textContent = bulkSelected.size;
    if (markBtn) markBtn.disabled    = bulkSelected.size === 0;
    if (delBtn)  delBtn.disabled     = bulkSelected.size === 0;

    const visibleCbs = document.querySelectorAll('.notif-bulk-cb');
    const checkedCbs = Array.from(visibleCbs).filter(cb => cb.checked);
    if (all) {
        all.checked = visibleCbs.length > 0 && checkedCbs.length === visibleCbs.length;
        all.indeterminate = checkedCbs.length > 0 && checkedCbs.length < visibleCbs.length;
    }
}

const bulkToggleBtn = document.getElementById('notifBulkToggle');
if (bulkToggleBtn) {
    bulkToggleBtn.addEventListener('click', () => setBulkMode(!bulkMode));
}
const bulkCancelBtn = document.getElementById('notifBulkCancel');
if (bulkCancelBtn) {
    bulkCancelBtn.addEventListener('click', () => setBulkMode(false));
}
const bulkSelectAll = document.getElementById('notifBulkSelectAll');
if (bulkSelectAll) {
    bulkSelectAll.addEventListener('change', function () {
        const cbs = document.querySelectorAll('.notif-bulk-cb');
        cbs.forEach(cb => {
            cb.checked = this.checked;
            const id = parseInt(cb.dataset.id, 10);
            if (this.checked) bulkSelected.add(id);
            else bulkSelected.delete(id);
        });
        updateBulkBar();
    });
}
document.addEventListener('change', function (e) {
    if (!e.target.classList || !e.target.classList.contains('notif-bulk-cb')) return;
    const id = parseInt(e.target.dataset.id, 10);
    if (!id) return;
    if (e.target.checked) bulkSelected.add(id);
    else                  bulkSelected.delete(id);
    updateBulkBar();
});

const bulkMarkBtn = document.getElementById('notifBulkMarkRead');
if (bulkMarkBtn) {
    bulkMarkBtn.addEventListener('click', () => {
        if (bulkSelected.size === 0) return;
        const ids = Array.from(bulkSelected);
        notifPost({ action: 'mark_read', ids: JSON.stringify(ids) })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    bulkSelected.clear();
                    loadNotifications(1);
                    updateNotificationCount();
                }
            })
            .catch(err => console.error('Bulk mark read failed:', err));
    });
}
const bulkDelBtn = document.getElementById('notifBulkDelete');
if (bulkDelBtn) {
    bulkDelBtn.addEventListener('click', () => {
        if (bulkSelected.size === 0) return;
        if (!confirm(`Delete ${bulkSelected.size} notification(s)?`)) return;
        const ids = Array.from(bulkSelected);
        notifPost({ action: 'delete', ids: JSON.stringify(ids) })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    bulkSelected.clear();
                    loadNotifications(1);
                    updateNotificationCount();
                }
            })
            .catch(err => console.error('Bulk delete failed:', err));
    });
}

/* ---------- Preferences ---------- */

function applyPreferencesToUI(prefs) {
    if (!prefs || !prefs.types) return;
    document.querySelectorAll('.notif-prefs-row[data-type]').forEach(row => {
        const t   = row.dataset.type;
        const cfg = prefs.types[t] || { inapp: true, sound: true, desktop: true };
        ['inapp','sound','desktop'].forEach(ch => {
            const cb = row.querySelector(`input[data-channel="${ch}"]`);
            if (cb) cb.checked = cfg[ch] !== false;
        });
    });
}

function readPreferencesFromUI() {
    const types = {};
    document.querySelectorAll('.notif-prefs-row[data-type]').forEach(row => {
        const t = row.dataset.type;
        types[t] = {
            inapp:   !!row.querySelector('input[data-channel="inapp"]')?.checked,
            sound:   !!row.querySelector('input[data-channel="sound"]')?.checked,
            desktop: !!row.querySelector('input[data-channel="desktop"]')?.checked,
        };
    });
    return { types };
}

function loadPreferences() {
    return fetch('api/notifications.php?action=get_preferences', {
        cache: 'no-store',
        headers: { 'Accept': 'application/json' }
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.preferences) {
            userPreferences = data.preferences;
            applyPreferencesToUI(userPreferences);
        }
        return userPreferences;
    })
    .catch(() => null);
}

function setPrefsStatus(msg, isError = false) {
    const el = document.getElementById('notifPrefsStatus');
    if (!el) return;
    el.textContent = msg || '';
    el.classList.toggle('error', !!isError);
    if (msg) {
        clearTimeout(setPrefsStatus._t);
        setPrefsStatus._t = setTimeout(() => { el.textContent = ''; }, 3000);
    }
}

const prefsToggleBtn = document.getElementById('notifPrefsToggle');
const prefsPanel     = document.getElementById('notifPrefsPanel');
const prefsCloseBtn  = document.getElementById('notifPrefsClose');
const prefsSaveBtn   = document.getElementById('notifPrefsSave');

if (prefsToggleBtn && prefsPanel) {
    prefsToggleBtn.addEventListener('click', () => {
        const willOpen = prefsPanel.hidden;
        prefsPanel.hidden = !willOpen;
        prefsToggleBtn.classList.toggle('btn-primary', willOpen);
        if (willOpen) loadPreferences();
    });
}
if (prefsCloseBtn) {
    prefsCloseBtn.addEventListener('click', () => {
        prefsPanel.hidden = true;
        if (prefsToggleBtn) prefsToggleBtn.classList.remove('btn-primary');
    });
}
if (prefsSaveBtn) {
    prefsSaveBtn.addEventListener('click', () => {
        const prefs = readPreferencesFromUI();
        prefsSaveBtn.disabled = true;
        notifPost({ action: 'save_preferences', preferences: JSON.stringify(prefs) })
            .then(r => r.json())
            .then(data => {
                prefsSaveBtn.disabled = false;
                if (data.success) {
                    userPreferences = data.preferences || prefs;
                    setPrefsStatus('Saved');
                    // Refresh list/counts because in-app prefs may now hide types.
                    loadNotifications(1);
                    updateNotificationCount();
                } else {
                    setPrefsStatus('Save failed', true);
                }
            })
            .catch(() => {
                prefsSaveBtn.disabled = false;
                setPrefsStatus('Save failed', true);
            });
    });
}

document.addEventListener('click', function(e) {
    // Clicking a routeslip link should silently mark the item as read
    // before letting the browser follow the href.
    const link = e.target.closest('.notification-link');
    if (link && link.tagName === 'A' && link.dataset.id) {
        const id = parseInt(link.dataset.id, 10);
        if (id) {
            notifPost({ action: 'mark_read', ids: JSON.stringify([id]) })
                .then(() => updateNotificationCount())
                .catch(() => {});
        }
        // allow default navigation
    }

    if (e.target.classList.contains('mark-read')) {
        e.preventDefault();
        const id = e.target.dataset.id;
        const notificationItem = e.target.closest('.notification-item');

        notifPost({ action: 'mark_read', ids: JSON.stringify([parseInt(id, 10)]) })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    e.target.remove();
                    updateNotificationCount();

                    if (currentTab === 'unread') {
                        notificationItem.remove();

                        const remainingNotifications = document.querySelectorAll('.notification-item');
                        if (remainingNotifications.length === 0) {
                            document.querySelector('.notification-list').innerHTML = `
                                <div class="notification-empty">
                                    <i class="fas fa-bell-slash"></i>
                                    <p>No unread notifications available</p>
                                </div>
                            `;
                        }
                    } else {
                        loadNotifications(currentPage);
                    }
                }
            })
            .catch(error => console.error('Error marking notification as read:', error));
    }

    if (e.target.classList.contains('mark-unread')) {
        e.preventDefault();
        const id = e.target.dataset.id;
        notifPost({ action: 'mark_unread', ids: JSON.stringify([parseInt(id, 10)]) })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateNotificationCount();
                    loadNotifications(currentPage);
                }
            })
            .catch(error => console.error('Error marking notification as unread:', error));
    }

    if (e.target.classList.contains('delete-notification')) {
        e.preventDefault();
        const id = e.target.dataset.id;
        if (confirm('Are you sure you want to delete this notification?')) {
            notifPost({ action: 'delete', id: id })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        e.target.closest('.notification-item').remove();
                        updateNotificationCount();
                        if (currentTab === 'unread') {
                            loadNotifications();
                        }
                    }
                })
                .catch(error => console.error('Error deleting notification:', error));
        }
    }
});

// Infinite scroll
document.querySelector('.notification-list').addEventListener('scroll', function() {
    if (this.scrollHeight - this.scrollTop === this.clientHeight && hasMore && !loading) {
        loadNotifications(currentPage + 1, true);
    }
});

// Mark all as read
document.getElementById('markAllRead').addEventListener('click', function() {
    notifPost({ action: 'mark_all_read' })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            updateNotificationCount();
            
            if (currentTab === 'unread') {
                document.querySelector('.notification-list').innerHTML = `
                    <div class="notification-empty">
                        <i class="fas fa-bell-slash"></i>
                        <p>No unread notifications available</p>
                    </div>
                `;
            } else {
                loadNotifications(currentPage);
            }
        }
    })
    .catch(error => console.error('Error marking all notifications as read:', error));
});

/* =============================================================
 * Phase 4: Snooze + Real-time SSE (with polling fallback)
 * ============================================================= */

/* ---------- Snooze ---------- */
const SNOOZE_KEY = 'notifSnoozeUntil';

function getSnoozeUntil() {
    const v = parseInt(localStorage.getItem(SNOOZE_KEY) || '0', 10);
    return v && v > Date.now() ? v : 0;
}

function isSnoozed() {
    return getSnoozeUntil() > 0;
}

function setSnooze(minutes) {
    if (!minutes || minutes === '0') {
        localStorage.removeItem(SNOOZE_KEY);
    } else if (minutes === 'tomorrow') {
        const t = new Date();
        t.setDate(t.getDate() + 1);
        t.setHours(8, 0, 0, 0);
        localStorage.setItem(SNOOZE_KEY, String(t.getTime()));
    } else {
        const ms = parseInt(minutes, 10) * 60 * 1000;
        localStorage.setItem(SNOOZE_KEY, String(Date.now() + ms));
    }
    updateSnoozeUI();
}

function fmtSnoozeRemaining() {
    const until = getSnoozeUntil();
    if (!until) return '';
    const diff = until - Date.now();
    if (diff <= 0) return '';
    const mins = Math.ceil(diff / 60000);
    if (mins < 60) return `${mins}m`;
    const hrs = Math.floor(mins / 60);
    const rem = mins % 60;
    return rem ? `${hrs}h ${rem}m` : `${hrs}h`;
}

function updateSnoozeUI() {
    const btn = document.getElementById('notifSnoozeToggle');
    if (!btn) return;
    const trigger = document.querySelector('.notification-trigger');
    if (isSnoozed()) {
        btn.classList.remove('btn-outline-secondary');
        btn.classList.add('btn-warning');
        btn.title = `Snoozed (${fmtSnoozeRemaining()} left). Click to change.`;
        if (trigger) trigger.classList.add('notif-snoozed');
    } else {
        btn.classList.remove('btn-warning');
        btn.classList.add('btn-outline-secondary');
        btn.title = 'Snooze notifications';
        if (trigger) trigger.classList.remove('notif-snoozed');
    }
}

const snoozeBtn  = document.getElementById('notifSnoozeToggle');
const snoozeMenu = document.getElementById('notifSnoozeMenu');
if (snoozeBtn && snoozeMenu) {
    snoozeBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        snoozeMenu.hidden = !snoozeMenu.hidden;
    });
    snoozeMenu.querySelectorAll('button[data-snooze]').forEach(b => {
        b.addEventListener('click', () => {
            setSnooze(b.dataset.snooze);
            snoozeMenu.hidden = true;
        });
    });
    document.addEventListener('click', (e) => {
        if (!snoozeMenu.hidden && !snoozeBtn.contains(e.target) && !snoozeMenu.contains(e.target)) {
            snoozeMenu.hidden = true;
        }
    });
    setInterval(updateSnoozeUI, 60000); // refresh remaining-time tooltip
    updateSnoozeUI();
}

/* Wrap pollUnread so it suppresses bursts during snooze. The same wrapper
 * is invoked by the SSE handler for every push event. */
function bellBurst(type, message, count) {
    if (isSnoozed()) {
        return;
    }
    shakeBell();
    if (prefAllows(type, 'sound')) playNotifSound();
    if (count) showToast(count);
    if (prefAllows(type, 'desktop')) {
        showDesktopNotification(
            count > 1 ? `${count} new notifications` : 'New notification',
            message ? String(message).slice(0, 140) : 'You have new updates in ROMD-DMS'
        );
    }
}

/* Replace the original polling burst block with one that respects snooze. */
(function patchPollBursts() {
    const original = pollUnread;
    pollUnread = function (silent = false) {
        if (document.hidden) return;
        const url = `api/notifications.php?action=poll&since_id=${encodeURIComponent(lastSeenId)}`;
        fetch(url, { cache: 'no-store', headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                const newCount = parseInt(data.count, 10) || 0;
                updateBadge(newCount);
                updateTypeCounts(data.counts);

                const newItems = Array.isArray(data.new) ? data.new : [];
                if (newItems.length) {
                    const maxId = parseInt(data.max_id, 10) || lastSeenId;
                    if (maxId > lastSeenId) lastSeenId = maxId;
                }
                if (!silent && newItems.length && lastUnreadCount >= 0) {
                    bellBurst(
                        newItems[0].type,
                        newItems[0].message,
                        newItems.length
                    );
                }
                lastUnreadCount = newCount;
            })
            .catch(() => {});
    };
})();

/* ---------- Real-time transport (SSE first, polling fallback) ---------- */
let notifSse          = null;
let notifSseFailures  = 0;
let notifTransport    = 'none'; // 'sse' | 'poll'
const SSE_MAX_RETRY   = 3;

function refreshCountsLightweight() {
    fetch('api/notifications.php?action=get_unread_count', {
        cache: 'no-store',
        headers: { 'Accept': 'application/json' }
    })
        .then(r => r.json())
        .then(d => {
            updateBadge(parseInt(d.count, 10) || 0);
            if (d.counts) updateTypeCounts(d.counts);
            lastUnreadCount = parseInt(d.count, 10) || 0;
        })
        .catch(() => {});
}

function handleStreamNotification(n) {
    if (!n || !n.id) return;
    if (n.id > lastSeenId) lastSeenId = n.id;
    bellBurst(n.type, n.message, 1);
    refreshCountsLightweight();
}

function startSseTransport() {
    if (notifTransport === 'sse') return;
    if (typeof EventSource === 'undefined') {
        startPollingTransport();
        return;
    }

    if (pollIntervalId) {
        clearInterval(pollIntervalId);
        pollIntervalId = null;
    }

    let url = 'api/notifications_stream.php';
    if (lastSeenId) url += '?last_id=' + encodeURIComponent(lastSeenId);

    try {
        notifSse = new EventSource(url, { withCredentials: true });
    } catch (e) {
        startPollingTransport();
        return;
    }

    notifTransport   = 'sse';
    notifSseFailures = 0;

    notifSse.addEventListener('hello', () => {
        notifSseFailures = 0;
    });
    notifSse.addEventListener('notification', (e) => {
        try { handleStreamNotification(JSON.parse(e.data)); } catch {}
    });
    notifSse.addEventListener('heartbeat', () => { /* keepalive only */ });
    notifSse.addEventListener('bye', () => { /* server cycling — EventSource will reconnect */ });

    notifSse.onerror = () => {
        notifSseFailures += 1;
        if (notifSseFailures >= SSE_MAX_RETRY) {
            try { notifSse.close(); } catch {}
            notifSse = null;
            notifTransport = 'none';
            console.warn('[notifications] SSE failed; falling back to polling.');
            startPollingTransport();
        }
        // otherwise let EventSource auto-reconnect
    };
}

function startPollingTransport() {
    if (notifTransport === 'poll') return;
    notifTransport = 'poll';
    pollUnread(true);
    if (pollIntervalId) clearInterval(pollIntervalId);
    pollIntervalId = setInterval(() => pollUnread(false), POLL_INTERVAL_MS);
}

/* =============================================================
 * Phase 5: Multi-tab sync via BroadcastChannel
 * ============================================================= */
let notifChannel = null;
try {
    if ('BroadcastChannel' in window) {
        notifChannel = new BroadcastChannel('notifications-sync');
    }
} catch (_) { /* unsupported */ }

function notifBroadcast(action, payload) {
    if (!notifChannel) return;
    try {
        notifChannel.postMessage({
            action: action,
            payload: payload || {},
            ts: Date.now(),
        });
    } catch (_) { /* fail silently */ }
}

if (notifChannel) {
    notifChannel.addEventListener('message', (e) => {
        const msg = e && e.data;
        if (!msg || !msg.action) return;
        switch (msg.action) {
            case 'mark_read':
            case 'mark_unread':
            case 'mark_all_read':
            case 'delete':
                // Another tab changed read/delete state; refresh count + list silently.
                refreshCountsLightweight();
                if (typeof loadNotifications === 'function') {
                    const sidebar = document.querySelector('.notification-sidebar');
                    if (sidebar && sidebar.classList.contains('active')) {
                        loadNotifications(currentPage || 1);
                    }
                }
                break;
            case 'snooze':
                // Snooze status changed in another tab; just refresh the local UI.
                if (typeof updateSnoozeUI === 'function') updateSnoozeUI();
                break;
            case 'preferences':
                // Preferences updated in another tab; reload them so this tab
                // honours the new sound/desktop/in-app whitelist.
                if (typeof loadPreferences === 'function') loadPreferences();
                break;
        }
    });
}

/* Wrap notifPost so every successful state-changing call broadcasts to peers. */
(function instrumentBroadcast() {
    if (typeof notifPost !== 'function' || !notifChannel) return;
    const original = notifPost;
    notifPost = function (body) {
        const action = body && body.action;
        return original(body).then((res) => {
            if (action && (
                action === 'mark_read' ||
                action === 'mark_unread' ||
                action === 'mark_all_read' ||
                action === 'delete' ||
                action === 'save_preferences'
            )) {
                notifBroadcast(action === 'save_preferences' ? 'preferences' : action, body);
            }
            return res;
        });
    };
})();

/* Hook into setSnooze so other tabs hear about it too. */
(function instrumentSnooze() {
    if (typeof setSnooze !== 'function' || !notifChannel) return;
    const originalSnooze = setSnooze;
    setSnooze = function (minutes) {
        const r = originalSnooze(minutes);
        notifBroadcast('snooze', { minutes });
        return r;
    };
})();

/* ---------- Bootstrap ---------- */
loadPreferences().finally(() => {
    // Establish baseline (count + lastSeenId) so we don't burst on existing items.
    pollUnread(true);
    // Then upgrade to SSE if available.
    startSseTransport();
});

document.addEventListener('visibilitychange', () => {
    if (document.hidden) return;
    if (notifTransport === 'sse' && (!notifSse || notifSse.readyState === 2 /*CLOSED*/)) {
        // SSE connection died while the tab was hidden — reopen it.
        notifTransport = 'none';
        startSseTransport();
    } else if (notifTransport === 'poll') {
        pollUnread(false);
    }
});
</script>