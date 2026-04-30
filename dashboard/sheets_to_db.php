<?php
require_once __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/vendor/autoload.php';

// HTTP callers must be privileged; CLI callers (cron) are allowed.
if (PHP_SAPI !== 'cli') {
    Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);
}

// Configure the Google Client
$client = new \Google_Client();
$client->setApplicationName('ROMD_Incoming/Outgoing Documents 2025');
$client->setScopes([\Google_Service_Sheets::SPREADSHEETS]);
$client->setAccessType('offline');
$client->setAuthConfig('credentials.json');

// Configure the Sheets Service
$service = new Google_Service_Sheets($client);

// Spreadsheet details
$spreadsheetId = '1_lhxXBnIPFbfRu6G4LJot7Y19liANyjdC50vGYbK1E4';
$range = '2025 ROMD Document No.!A3:L';

// Fetch values
$response = $service->spreadsheets_values->get($spreadsheetId, $range);
$values = $response->getValues();

// Check database connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Process data
if (!empty($values)) {
    foreach ($values as $row) {
        $document_type = $conn->real_escape_string($row[0] ?? '');
        $document_no = $conn->real_escape_string($row[1] ?? '');
        $to_for = $conn->real_escape_string($row[2] ?? '');
        $attention = $conn->real_escape_string($row[3] ?? '');
        $thru = $conn->real_escape_string($row[4] ?? '');
        $from = $conn->real_escape_string($row[5] ?? '');
        $document_date = $conn->real_escape_string($row[6] ?? '');
        $subject = $conn->real_escape_string($row[7] ?? '');
        $scanned_copy = $conn->real_escape_string($row[8] ?? '');
        $status = $conn->real_escape_string($row[9] ?? '');
        $subject_link = $conn->real_escape_string($row[10] ?? '');
        $scanned_copy_link = $conn->real_escape_string($row[11] ?? '');

        // Check if the document already exists
        $checkQuery = "SELECT * FROM documents WHERE document_no = '$document_no'";
        $result = $conn->query($checkQuery);

        if ($result->num_rows > 0) {
            // Fetch existing data
            $existingData = $result->fetch_assoc();

            // Check if any column has changed
            if (
                $existingData['document_type'] !== $document_type ||
                $existingData['to_for'] !== $to_for ||
                $existingData['attention'] !== $attention ||
                $existingData['thru'] !== $thru ||
                $existingData['from_field'] !== $from ||
                $existingData['document_date'] !== $document_date ||
                $existingData['subject'] !== $subject ||
                $existingData['scanned_copy'] !== $scanned_copy ||
                $existingData['status'] !== $status ||
                $existingData['subject_link'] !== $subject_link ||
                $existingData['scanned_copy_link'] !== $scanned_copy_link
            ) {
                // Update record if any value changed
                $updateQuery = "
                    UPDATE documents SET 
                        document_type = '$document_type',
                        to_for = '$to_for',
                        attention = '$attention',
                        thru = '$thru',
                        from_field = '$from',
                        document_date = '$document_date',
                        subject = '$subject',
                        scanned_copy = '$scanned_copy',
                        status = '$status',
                        subject_link = '$subject_link',
                        scanned_copy_link = '$scanned_copy_link'
                    WHERE document_no = '$document_no'
                ";
                $conn->query($updateQuery);
            }
        } else {
            // Insert new document if it doesn't exist
            $insertQuery = "
                INSERT INTO documents 
                (document_type, document_no, to_for, attention, thru, from_field, document_date, subject, subject_link, scanned_copy, scanned_copy_link, status)
                VALUES 
                ('$document_type', '$document_no', '$to_for', '$attention', '$thru', '$from', '$document_date', '$subject', '$subject_link', '$scanned_copy', '$scanned_copy_link', '$status')
            ";
            $conn->query($insertQuery);
        }
    }
    echo "Data synchronization completed!";
} else {
    echo "No data found in the spreadsheet.";
}

$conn->close();
?>
