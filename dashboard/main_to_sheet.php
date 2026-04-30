<?php
require_once __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/vendor/autoload.php';

// Called from other authenticated pages (or CLI); don't re-require login.
if (PHP_SAPI !== 'cli' && !Auth::check()) {
    http_response_code(401);
    exit;
}

// Initialize Google Sheets API
$client = new \Google_Client();
$client->setApplicationName('ROMD Outgoing Documents Sync');
$client->setScopes([\Google_Service_Sheets::SPREADSHEETS]);
$client->setAccessType('offline');
$client->setAuthConfig(__DIR__ . '/credentials.json');

$service = new Google_Service_Sheets($client);

// Google Sheets Details
$spreadsheetId = "1_lhxXBnIPFbfRu6G4LJot7Y19liANyjdC50vGYbK1E4"; // Your Sheet ID
$range = "raw!A2"; // Start from row 2

// Fetch all routeslips from `main` table
$sql = "SELECT 
    r_no, r_document_received_date, r_document_received_time, 
    r_document_type, r_paps_tag, r_memo_no, r_subject, 
    r_group_id, r_from, r_signatory, r_date_documents, 
    r_to_for, r_reference, r_assigned_to, r_urgency, 
    r_status, r_start_date, r_action_completed, r_timeleft, 
    r_drafts, r_scanned_copy, r_action_taken, 
    r_instructions, remarks, r_action_taken_date, created_at
    FROM main
    ORDER BY 
        r_document_received_date ASC,  -- Orders by date first (oldest to newest)
        STR_TO_DATE(r_document_received_time, '%h:%i %p') ASC;  -- Orders by time within the same date";

$stmt = $conn->prepare($sql);
$stmt->execute();
$results = $stmt->get_result();

$values = [];

if ($results->num_rows > 0) {
    while ($row = $results->fetch_assoc()) {
        // Fetch remarks from `routeslip_history` for this `routeslip_no`
        $historyQuery = $conn->prepare("SELECT action, created_at FROM routeslip_history WHERE routeslip_no = ? AND action LIKE '%updated remarks%' ORDER BY created_at ASC");
        $historyQuery->bind_param("s", $row['r_no']);
        $historyQuery->execute();
        $historyResult = $historyQuery->get_result();

        $remarksCombined = "";
        while ($history = $historyResult->fetch_assoc()) {
            $remarksCombined .= $history['action'] ." - " . date("M d Y h:i A", strtotime($history['created_at'])) .  "\n\n";
        }

        // If no remarks exist, put "No remarks yet"
        if (empty($remarksCombined)) {
            $remarksCombined = "No remarks yet";
        }

        // Prepare row for Google Sheets
        $values[] = [
            $row['r_no'] ?? '',
            $row['r_document_received_date'] ?? '',
            $row['r_document_received_time'] ?? '',
            $row['r_document_type'] ?? '',
            $row['r_paps_tag'] ?? '',
            $row['r_memo_no'] ?? '',
            $row['r_subject'] ?? '',
            $row['r_group_id'] ?? '',
            $row['r_from'] ?? '',
            $row['r_signatory'] ?? '',
            $row['r_date_documents'] ?? '',
            $row['r_to_for'] ?? '',
            $row['r_reference'] ?? '',
            $row['r_assigned_to'] ?? '',
            $row['r_urgency'] ?? '',
            $row['r_status'] ?? '',
            $row['r_start_date'] ?? '',
            $row['r_action_completed'] ?? '',
            $row['r_timeleft'] ?? '',
            $row['r_drafts'] ?? '',
            $row['r_scanned_copy'] ?? '',
            $row['r_action_taken'] ?? '',
            $row['r_instructions'] ?? '',
            $remarksCombined, // Store all remarks in one cell
            $row['r_action_taken_date'] ?? '',
            $row['created_at'] ?? '',
        ];
    }
} else {
    echo "No data found in `main` table.";
    exit();
}


// Set column headers (Optional)
$headers = [[
    'Routeslip No', 'Received Date', 'Received Time', 'Document Type', 'PAPS Tag', 
    'Memo No', 'Subject', 'Group ID', 'From', 'Signatory', 'Date Documents', 
    'To/For', 'Reference', 'Assigned To', 'Urgency', 'Status', 
    'Start Date', 'Action Completed', 'Time Left', 'Drafts', 'Scanned Copy', 
    'Action Taken', 'Instructions', 'Remarks (With History)', 'Action Taken Date', 'Created At'
]];

// Combine headers and data
$values = array_merge($headers, $values);

// Prepare body for Google Sheets API
$body = new Google_Service_Sheets_ValueRange([
    'values' => $values
]);

$params = [
    'valueInputOption' => 'RAW'
];

// Update Google Sheets with the data
$result = $service->spreadsheets_values->update(
    $spreadsheetId,
    $range,
    $body,
    $params
);

// Check if the data was successfully updated
if ($result->getUpdatedCells() > 0) {
    echo "Data successfully uploaded to Google Sheets!";
} else {
    echo "Failed to update Google Sheets.";
}

$conn->close();
?>
