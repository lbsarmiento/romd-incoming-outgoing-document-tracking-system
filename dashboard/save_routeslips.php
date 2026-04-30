<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();
    // Note: real_escape_string is redundant because these values are bound via
    // prepared statements below, but we keep the variable names stable.
    $r_no = $conn->real_escape_string($_POST['routeslip_no']);
    $r_document_received_date_time = $_POST['received'];
    $r_document_received_date = date('m/d/Y', strtotime($r_document_received_date_time));
    $r_document_received_time = date('h:i A', strtotime($r_document_received_date_time));
    $r_document_type = $conn->real_escape_string($_POST['document_type']);
    $r_paps_tag = $conn->real_escape_string($_POST['paps_tag']);
    $r_memo_no = $conn->real_escape_string($_POST['memo_no']);
    $r_subject = $conn->real_escape_string($_POST['subject']);
    $r_from = $conn->real_escape_string($_POST['from']);
    $r_signatory = $conn->real_escape_string($_POST['signatory']);
    $r_date_documents = $conn->real_escape_string($_POST['date_of_documents']);
    $r_reference = $conn->real_escape_string($_POST['reference']);
    $r_assigned_to = $conn->real_escape_string($_POST['focal_assigned']);
    $r_urgency = trim((string) ($_POST['urgency'] ?? ''));
    if ($r_urgency === '') {
        $r_urgency = 'Normal';
    }
    $r_urgency = $conn->real_escape_string($r_urgency);
    $r_status = $conn->real_escape_string($_POST['status']);
    $r_start_date = $conn->real_escape_string($_POST['start_date']);
    $r_action_completed = !empty($_POST['action_completed']) ? $conn->real_escape_string($_POST['action_completed']) : null;
    $r_drafts = $conn->real_escape_string($_POST['drafts']);
    $r_scanned_copy = $conn->real_escape_string($_POST['scanned_copy']);
    $r_action_taken = $conn->real_escape_string($_POST['actions_taken']);
    $r_instructions = $conn->real_escape_string($_POST['instructions']);
    $remarks = $conn->real_escape_string($_POST['remarks']);

    $user_id = (int) Auth::id();
    $user_name = $_SESSION['fullname'] ?? "Unknown User";

    // Check if r_no already exists
    $check_query = "SELECT r_no FROM main WHERE r_no = ?";
    $stmt = $conn->prepare($check_query);
    $stmt->bind_param("s", $r_no);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        // r_no already exists
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => "Routeslip number $r_no already exists."
        ];
        header("Location: dashboard.php");
        exit();
    }
    $stmt->close();

    // Check if the user chose to connect or not (from the modal)
    $connect_routeslips = $_POST['connect_routeslips'] ?? 'no'; // Default to 'no' if not set

    // Initialize group_id
    $group_id = null;

    if ($connect_routeslips === 'yes') {
        // If the user chose to connect, find or create a group_id
        $check_subject_query = "SELECT r_group_id FROM main WHERE r_subject = ? AND r_group_id IS NOT NULL";
        $stmt = $conn->prepare($check_subject_query);
        $stmt->bind_param("s", $r_subject);
        $stmt->execute();
        $stmt->bind_result($existing_group_id);

        while ($stmt->fetch()) {
            $existing_group_ids[] = $existing_group_id;
        }
        $stmt->close();

        if (!empty($existing_group_ids)) {
            // Use the first group_id found
            $group_id = $existing_group_ids[0];

            // Update other group_ids to merge into one group if needed
            if (count($existing_group_ids) > 1) {
                $group_id_list = implode(",", array_map(fn($id) => "'$id'", $existing_group_ids));
                $update_group_query = "UPDATE main SET r_group_id = ? WHERE r_group_id IN ($group_id_list)";
                $update_stmt = $conn->prepare($update_group_query);
                $update_stmt->bind_param("s", $group_id);
                $update_stmt->execute();
                $update_stmt->close();
            }
        } else {
            // Create a new group_id if none exists
            $group_id = uniqid("group_", true);
        }
    } else {
        // If the user chose not to connect, set group_id to a unique value
        $group_id = uniqid("group_", true);
    }

    // Insert the new routeslip
    $sql = "INSERT INTO main (
                r_no, 
                r_document_received_date, 
                r_document_received_time, 
                r_document_type, 
                r_paps_tag, 
                r_memo_no, 
                r_subject, 
                r_from, 
                r_signatory, 
                r_date_documents, 
                r_reference, 
                r_assigned_to, 
                r_urgency, 
                r_status, 
                r_start_date, 
                r_action_completed, 
                r_drafts, 
                r_scanned_copy, 
                r_action_taken, 
                r_instructions,
                r_group_id,
                remarks
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssssssssssssssssssssss",
        $r_no,
        $r_document_received_date,
        $r_document_received_time,
        $r_document_type,
        $r_paps_tag,
        $r_memo_no,
        $r_subject,
        $r_from,
        $r_signatory,
        $r_date_documents,
        $r_reference,
        $r_assigned_to,
        $r_urgency,
        $r_status,
        $r_start_date,
        $r_action_completed,
        $r_drafts, 
        $r_scanned_copy, 
        $r_action_taken,
        $r_instructions,
        $group_id,
        $remarks
    );

    if ($stmt->execute()) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => "Routeslip $r_no successfully added."
        ];

        // Add history entry
        $history_message = "$user_name added routeslip $r_no.";
        $created_at = date('Y-m-d H:i:s');
        $history_query = "INSERT INTO routeslip_history (routeslip_no, user_id, action, created_at) VALUES (?, ?, ?, ?)";
        $history_stmt = $conn->prepare($history_query);
        $history_stmt->bind_param("siss", $r_no, $user_id, $history_message, $created_at);
        $history_stmt->execute();
        $history_stmt->close();

        // Notify every focal the routeslip was assigned to. Notifications::send()
        // handles fan-out across the comma-separated $r_assigned_to list,
        // skips self-notifies, and dedupes near-duplicate emits.
        Notifications::send(
            $r_assigned_to,
            'routeslip_assignment',
            "A new routeslip ($r_no) has been assigned to you for Instruction.",
            $r_no,
            $user_name
        );

        header("Location: routeslip_info.php?r_no=$r_no");
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => "An error occurred while adding the routeslip. Please try again."
        ];
    }
    include "main_to_sheet.php";
    $stmt->close();
    $conn->close();
    header("Location: routeslip_info.php?r_no=$r_no");
    exit();
} else {
    header("Location: dashboard.php");
}
?>