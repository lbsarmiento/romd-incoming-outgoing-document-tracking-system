<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

Auth::csrfVerify();

$user_id   = (int) Auth::id();
$user_name = $_SESSION['fullname'] ?? '';
$role      = (int) Auth::role();
$isSA      = ($role === ROLE_SUPERADMIN);

// Defence-in-depth: notification messages render server-side as plain text
// already (the client uses textContent, never innerHTML), but we strip any
// tags from user-controlled fields before they hit the DB anyway.
$user_name_safe = trim(strip_tags($user_name));

$r_no               = (string) ($_POST['routeslip_no'] ?? '');
$old_r_no           = $r_no;
$new_status         = (string) ($_POST['status']         ?? '');
$new_actions_taken  = (string) ($_POST['actions_taken']  ?? '');
$new_remarks        = (string) ($_POST['remarks']        ?? '');
$new_reference      = (string) ($_POST['reference']      ?? '');
$new_drafts         = (string) ($_POST['drafts']         ?? '');
$new_scanned_copy   = (string) ($_POST['scanned_copy']   ?? '');
$new_assigned_users = (string) ($_POST['focal_assigned'] ?? '');
$new_instructions   = (string) ($_POST['instruction']    ?? '');
$new_urgency        = trim((string) ($_POST['urgency'] ?? ''));
if ($new_urgency === '') {
    $new_urgency = 'Normal';
}

if ($r_no === '') {
    $_SESSION['error'] = 'Missing routeslip number.';
    redirect('dashboard.php');
}

$routeslip = Database::first('SELECT * FROM main WHERE r_no = ?', 's', [$r_no]);
if (!$routeslip) {
    $_SESSION['error'] = 'Routeslip not found.';
    redirect('routeslip_info.php?r_no=' . urlencode($r_no));
}

$changes = [];

$conn->begin_transaction();
try {

    /* ============================================================
     * SuperAdmin: cascade rename across the 5 linked tables.
     * Runs first so the rest of the request operates under the
     * NEW r_no. Rolls back as part of the surrounding transaction
     * if anything later fails.
     * ============================================================ */
    if ($isSA) {
        $sa_new_r_no = trim((string) ($_POST['sa_new_r_no'] ?? $r_no));
        if ($sa_new_r_no === '') {
            throw new RuntimeException('Routeslip number cannot be empty.');
        }
        if ($sa_new_r_no !== $r_no) {
            $clash = Database::first(
                'SELECT id FROM main WHERE r_no = ? AND id <> ? LIMIT 1',
                'si',
                [$sa_new_r_no, (int) $routeslip['id']]
            );
            if ($clash) {
                throw new RuntimeException(
                    "Routeslip number '$sa_new_r_no' is already in use by another record."
                );
            }

            Database::execute(
                'UPDATE routeslip_history SET routeslip_no = ? WHERE routeslip_no = ?',
                'ss', [$sa_new_r_no, $r_no]
            );
            Database::execute(
                'UPDATE routeslip_assigned_focals SET routeslip_no = ? WHERE routeslip_no = ?',
                'ss', [$sa_new_r_no, $r_no]
            );
            Database::execute(
                'UPDATE events SET routeslip_number = ? WHERE routeslip_number = ?',
                'ss', [$sa_new_r_no, $r_no]
            );
            Database::execute(
                'UPDATE notifications SET routeslip_id = ? WHERE routeslip_id = ?',
                'ss', [$sa_new_r_no, $r_no]
            );
            Database::execute(
                'UPDATE main SET r_no = ? WHERE id = ?',
                'si', [$sa_new_r_no, (int) $routeslip['id']]
            );

            $changes[] = "$user_name (SuperAdmin) renamed routeslip from '$r_no' to '$sa_new_r_no'";
            $r_no = $sa_new_r_no;
        }
    }

    /* ============================================================
     * Original change-tracking flow (preserved verbatim, rewritten
     * to use Database::* helpers, all inside the transaction).
     * ============================================================ */

    if ((string) ($routeslip['r_urgency'] ?? '') !== $new_urgency) {
        $changes[] = "$user_name changed urgency from '{$routeslip['r_urgency']}' to '$new_urgency'";
    }
    if ($routeslip['r_status'] !== $new_status) {
        $changes[] = "$user_name changed status from '{$routeslip['r_status']}' to '$new_status'";
    }

    if ($routeslip['r_action_taken'] !== $new_actions_taken) {
        $changes[] = "$user_name updated action taken from '{$routeslip['r_action_taken']}' to '$new_actions_taken'";

        if ($new_actions_taken === 'Completed') {
            $completed_date = date('Y-m-d H:i:s');
            $changes[] = "$user_name marked the routeslip as completed on $completed_date";

            $duration_row = Database::first(
                'SELECT DATEDIFF(?, r_start_date) AS days_taken FROM main WHERE r_no = ?',
                'ss',
                [$completed_date, $r_no]
            );
            $days_taken = (int) ($duration_row['days_taken'] ?? 0);

            Database::execute(
                'UPDATE main SET r_action_completed = ?, r_timeleft = ? WHERE r_no = ?',
                'sis',
                [$completed_date, $days_taken, $r_no]
            );
        }
    }

    if ($routeslip['remarks'] !== $new_remarks) {
        $changes[] = "$user_name updated remarks from '{$routeslip['remarks']}' to '$new_remarks'";

        // Mention notifications. Supports two syntaxes:
        //   @[Full Name]   - emitted by the autocomplete (preferred for names with spaces)
        //   @username      - legacy single-word mention
        $mentioned_users = [];
        if (preg_match_all('/@\[([^\]]+)\]/', $new_remarks, $bracketMatches)) {
            $mentioned_users = array_merge($mentioned_users, $bracketMatches[1]);
        }
        if (preg_match_all('/(?<![\w\[])@([^\s\[\],]+)/', $new_remarks, $simpleMatches)) {
            $mentioned_users = array_merge($mentioned_users, $simpleMatches[1]);
        }
        $mentioned_users = array_unique(array_map('trim', array_filter($mentioned_users, static function ($v) {
            return is_string($v) && trim($v) !== '';
        })));

        if ($mentioned_users) {
            Notifications::send(
                $mentioned_users,
                'mention',
                "$user_name_safe mentioned you in routeslip #$r_no",
                $r_no,
                $user_name
            );
        }
    }

    if ($routeslip['r_reference'] !== $new_reference) {
        $changes[] = "$user_name updated reference from '{$routeslip['r_reference']}' to '$new_reference'";
    }
    if ($routeslip['r_drafts'] !== $new_drafts) {
        $changes[] = "$user_name updated drafts from '{$routeslip['r_drafts']}' to '$new_drafts'";
    }
    if ($routeslip['r_scanned_copy'] !== $new_scanned_copy) {
        $changes[] = "$user_name updated scanned copy from '{$routeslip['r_scanned_copy']}' to '$new_scanned_copy'";
    }

    if ($routeslip['r_assigned_to'] !== $new_assigned_users) {
        $changes[] = "$user_name updated assigned focals from '{$routeslip['r_assigned_to']}' to '$new_assigned_users'";

        // Only notify focals who are *new* on this routeslip — avoid spamming
        // people who were already assigned before this edit.
        $previous = array_filter(array_map('trim', explode(',', $routeslip['r_assigned_to'] ?? '')));
        $current  = array_filter(array_map('trim', explode(',', $new_assigned_users)));
        $newly    = array_values(array_diff($current, $previous));
        if ($newly) {
            Notifications::send(
                $newly,
                'routeslip_assignment',
                "A new routeslip ($r_no) has been assigned to you.",
                $r_no,
                $user_name
            );
        }
    }

    $start_date = null;
    if ($routeslip['r_instructions'] !== $new_instructions) {
        if (empty($routeslip['r_instructions']) && !empty($new_instructions)) {
            // First time adding instructions -> auto-status
            $new_status        = 'For Printing Routeslip';
            $new_actions_taken = 'Forwarded to focal';
            $changes[] = "$user_name updated action taken from '{$routeslip['r_status']}' to '$new_status'";
            $changes[] = "$user_name updated action taken from '{$routeslip['r_action_taken']}' to '$new_actions_taken'";

            $start_date = date('Y-m-d H:i:s');
            $changes[] = "$user_name started the day timer on $start_date";
        }

        $changes[] = "$user_name updated the instruction from '{$routeslip['r_instructions']}' to '$new_instructions'";
    }

    /* Apply the regular UPDATE if anything in the standard fields changed. */
    if (!empty($changes)) {
        $update_query = 'UPDATE main SET r_urgency = ?, r_status = ?, r_action_taken = ?, remarks = ?, r_reference = ?, r_drafts = ?, r_scanned_copy = ?, r_assigned_to = ?, r_instructions = ?';
        $params = [$new_urgency, $new_status, $new_actions_taken, $new_remarks, $new_reference, $new_drafts, $new_scanned_copy, $new_assigned_users, $new_instructions];
        $types  = 'sssssssss';

        if ($start_date !== null) {
            $update_query .= ', r_start_date = ?';
            $params[]      = $start_date;
            $types        .= 's';
        }

        $update_query .= ' WHERE r_no = ?';
        $params[]      = $r_no;
        $types        .= 's';

        Database::execute($update_query, $types, $params);
    }

    /* ============================================================
     * SuperAdmin: extra columns that aren't part of the regular
     * update (subject, division, group, to_for, paps tag, memo,
     * from, signatory, document type, received date/time, etc.)
     * Only writes columns that actually changed.
     * ============================================================ */
    if ($isSA) {
        $sa_map = [
            'r_subject'                => 'sa_r_subject',
            'r_division'               => 'sa_r_division',
            'r_group_id'               => 'sa_r_group_id',
            'r_to_for'                 => 'sa_r_to_for',
            'r_paps_tag'               => 'sa_r_paps_tag',
            'r_memo_no'                => 'sa_r_memo_no',
            'r_from'                   => 'sa_r_from',
            'r_signatory'              => 'sa_r_signatory',
            'r_document_type'          => 'sa_r_document_type',
            'r_document_received_date' => 'sa_r_document_received_date',
            'r_document_received_time' => 'sa_r_document_received_time',
            'r_date_documents'         => 'sa_r_date_documents',
            'r_start_date'             => 'sa_r_start_date',
            'r_action_taken_date'      => 'sa_r_action_taken_date',
            'r_action_completed'       => 'sa_r_action_completed',
            'r_timeleft'               => 'sa_r_timeleft',
        ];

        $sa_set    = [];
        $sa_types  = '';
        $sa_params = [];

        foreach ($sa_map as $col => $key) {
            if (!array_key_exists($key, $_POST)) {
                continue;
            }
            $newVal = trim((string) $_POST[$key]);
            $oldVal = (string) ($routeslip[$col] ?? '');
            if (trim($oldVal) === $newVal) {
                continue;
            }
            $sa_set[]    = "$col = ?";
            $sa_types   .= 's';
            $sa_params[] = $newVal;

            $oldShort = mb_strlen($oldVal) > 80 ? mb_substr($oldVal, 0, 77) . '...' : $oldVal;
            $newShort = mb_strlen($newVal) > 80 ? mb_substr($newVal, 0, 77) . '...' : $newVal;
            $changes[] = "$user_name (SuperAdmin) changed $col from \"$oldShort\" to \"$newShort\"";
        }

        if (!empty($sa_set)) {
            $sa_types   .= 's';
            $sa_params[] = $r_no;
            Database::execute(
                'UPDATE main SET ' . implode(', ', $sa_set) . ' WHERE r_no = ?',
                $sa_types,
                $sa_params
            );
        }
    }

    /* ============================================================
     * History rows + assignment-update notifications
     * ============================================================ */
    if (!empty($changes)) {
        // Use PHP wall-clock (APP_TZ), same as save_routeslips.php — not raw MySQL NOW().
        foreach ($changes as $change) {
            $ts = date('Y-m-d H:i:s');
            Database::execute(
                'INSERT INTO routeslip_history (routeslip_no, user_id, action, created_at)
                 VALUES (?, ?, ?, ?)',
                'siss',
                [$r_no, $user_id, $change, $ts]
            );
        }

        // Notify all currently assigned focals about the change set.
        // Notifications::send() handles the comma-split + dedupe internally.
        Notifications::send(
            $new_assigned_users,
            'routeslip_update',
            "Routeslip #$r_no has been updated.",
            $r_no,
            $user_name
        );
    }

    $conn->commit();

    if (empty($changes)) {
        $_SESSION['info'] = 'No changes were made to the routeslip.';
    } else {
        $_SESSION['alert'] = [
            'type'    => 'success',
            'message' => $isSA && $r_no !== $old_r_no
                ? "Routeslip updated. Number changed from <strong>$old_r_no</strong> to <strong>$r_no</strong> (all linked records renamed)."
                : 'Routeslip updated successfully.',
        ];
    }

} catch (\Throwable $e) {
    $conn->rollback();
    error_log('[update_routeslip] ' . $e->getMessage());
    $_SESSION['error'] = 'Failed to update routeslip: ' . $e->getMessage();
    redirect('routeslip_info.php?r_no=' . urlencode($old_r_no));
}

/* External sync (kept outside the transaction; non-fatal if it fails). */
if (!empty($changes)) {
    try {
        include __DIR__ . '/main_to_sheet.php';
    } catch (\Throwable $e) {
        error_log('[update_routeslip] sheet sync failed: ' . $e->getMessage());
    }
}

redirect('routeslip_info.php?r_no=' . urlencode($r_no));
