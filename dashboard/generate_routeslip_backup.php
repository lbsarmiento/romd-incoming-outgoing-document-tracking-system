<?php
session_start();
include "auth/db.php";
require 'vendor/autoload.php';

if (!isset($conn)) {
    die("Database connection not established.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../dashboard/auth/sign-in.php");
    exit;
}

$fullname = $_SESSION['fullname'];
$position = $_SESSION['position'];
$role = $_SESSION['role'];

// Load mPDF
$mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8']);

// Fetch r_no from the URL parameter
$r_no = isset($_GET['r_no']) ? $conn->real_escape_string($_GET['r_no']) : '';
if (empty($r_no)) {
    die("No routeslip number provided.");
}

// Fetch data from the 'main' database
$query = "SELECT * FROM main WHERE r_no = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $r_no);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    die("No data found for the provided routeslip number.");
}

$data = $result->fetch_assoc();

// Load the PDF template
$pageCount = $mpdf->SetSourceFile('routeslip_format_white.pdf');
$tplId = $mpdf->ImportPage(1);
$mpdf->UseTemplate($tplId);

// Add text for r_no
$mpdf->SetXY(15, 5); // Position for r_no
$mpdf->Write(0, $data['r_no'], 170);

$subject = trim($data['r_subject']); // Get subject & remove extra spaces

// Define character limits for each line
$firstLineLimit = 85;   // Max characters for first line
$secondLineLimit = 65;  // Max characters for second line
$firstLineSpaces = 17;  // Number of spaces to add at the start of the first line

// Step 1: Determine the first line text
if (strlen($subject) <= $firstLineLimit) {
    // If subject is short, print as is (no extra spaces or line breaks)
    $formattedSubject = str_repeat(' ', $firstLineSpaces) . $subject;
} else {
    // Find the last space before the first line limit
    $firstBreak = strrpos(substr($subject, 0, $firstLineLimit), ' ');
    if ($firstBreak !== false) {
        $firstLineText = substr($subject, 0, $firstBreak);
    } else {
        $firstLineText = substr($subject, 0, $firstLineLimit); // Hard cut if no space
    }
    
    $firstLine = str_repeat(' ', $firstLineSpaces) . $firstLineText;

    // Step 2: Get remaining text after the first line
    $remainingText = trim(substr($subject, strlen($firstLineText)));

    // Step 3: Check if remaining text can fit in the second line
    if (strlen($remainingText) <= $secondLineLimit) {
        // If the remaining text is short, keep it in the second line
        $secondLine = $remainingText;
        $finalText = ''; // No third line needed
    } else {
        // Find the last space before the second line limit
        $secondBreak = strrpos(substr($remainingText, 0, $secondLineLimit), ' ');
        if ($secondBreak !== false) {
            $secondLine = substr($remainingText, 0, $secondBreak);
        } else {
            $secondLine = substr($remainingText, 0, $secondLineLimit); // Hard cut if no space
        }

        // Step 4: Remaining text moves to the final third line
        $finalText = trim(substr($remainingText, strlen($secondLine)));
    }

    // Step 5: Combine with line breaks
    $formattedSubject = $firstLine . "\n" . $secondLine;
    if (!empty($finalText)) {
        $formattedSubject .= "\n" . $finalText;
    }
}

// Step 6: Write to PDF with MultiCell
$mpdf->SetXY(16, 25);
$mpdf->MultiCell(180, 6, $formattedSubject, 0, 'L');

// Add text for r_from
$mpdf->SetXY(156, 35); // Position for r_from
$mpdf->MultiCell(43, 5, $data['r_from'], 0, 'L', false); // Adjust width, height, and alignment

$assigned_to = $data['r_assigned_to'];
$names = explode(',', $assigned_to);
$formatted_names = implode("\n", array_map('trim', $names));

// Add text for r_from
$mpdf->SetXY(16, 63); // Position for r_assigned to
$mpdf->MultiCell(40, 5, $formatted_names, 0, 'L', false); // Adjust width, height, and alignment

// Add text for r_instructions within the specified rectangle
$mpdf->SetXY(99, 63); // Position inside REQUESTED ACTION/MESSAGE/REMARKS box
$mpdf->MultiCell(54, 5, $data['r_instructions'], 0, 'L', false); // Adjust width, height, and alignment

// Add text for Chief
$mpdf->SetXY(175, 65); 
$mpdf->MultiCell(15, 5, 'Oneill', 0, 'L', false); // Adjust width, height, and alignment

$datetime = $data['r_document_received_date'] . ' ' . $data['r_document_received_time'];
$f_datetime = date('M d, Y h:i A', strtotime($datetime));
// Add text for r_instructions within the specified rectangle
$mpdf->SetXY(152, 142); // Position inside REQUESTED ACTION/MESSAGE/REMARKS box
$mpdf->MultiCell(45, 5, $f_datetime, 1, 'L', false); // Adjust width, height, and alignment

if ($data['r_urgency'] == 'Urgent') {
   // Add text for r_from
    $mpdf->SetXY(164, 10); // Position for r_from
    $mpdf->MultiCell(30, 5, 'URGENT', 1, 'C', false); // Adjust width, height, and alignment
}

// Fetch the earliest instruction update timestamp
$query = "SELECT created_at FROM routeslip_history WHERE routeslip_no = ? 
          AND action LIKE '%updated the instruction%' ORDER BY created_at DESC LIMIT 1";

$stmt = $conn->prepare($query);
$stmt->bind_param("s", $r_no);
$stmt->execute();
$result = $stmt->get_result();

$created_at = "N/A"; // Default value if no record is found

if ($result->num_rows > 0) {
    $r_data = $result->fetch_assoc();
    $d_created_at = date('M d', strtotime($r_data['created_at'])); // Format the date
    $t_created_at = date('h:i A', strtotime($r_data['created_at'])); // Format the date
}

$mpdf->SetFont('Arial', 'B', 8); // 'B' = Bold, 12 = Font size
// Write to PDF
$mpdf->SetXY(153, 63);
$mpdf->MultiCell(10, 5, $d_created_at, 0, 'C', false);


// Write to PDF
$mpdf->SetXY(161, 63);
$mpdf->MultiCell(15, 5, $t_created_at, 0, 'C', false);

// Save generated routeslip to a temporary file
$tempFile = "temp_routeslips/routeslip_$r_no.pdf";
$mpdf->Output($tempFile, 'F');

// Handle Google Drive reference files
$referenceLinks = explode(',', $data['r_reference']); // Supports multiple links
$googleDriveFiles = [];

foreach ($referenceLinks as $link) {
    if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/', $link, $matches)) {
        $fileId = $matches[1];
        $downloadedFile = downloadGoogleDriveFile($fileId);
        if ($downloadedFile) {
            $googleDriveFiles[] = $downloadedFile;
        }
    }
}

// **STEP 3: Merge All PDFs**
$finalPdf = new \Mpdf\Mpdf();
$finalPdf->SetSourceFile($tempFile); // Use saved file instead of memory content
$tplId = $finalPdf->ImportPage(1);
$finalPdf->UseTemplate($tplId);

// Merge Google Drive files
foreach ($googleDriveFiles as $filePath) {
    $pageCount = $finalPdf->SetSourceFile($filePath);
    for ($i = 1; $i <= $pageCount; $i++) {
        $tplId = $finalPdf->ImportPage($i);
        $finalPdf->AddPage();
        $finalPdf->UseTemplate($tplId);
    }
}

// Output final merged PDF
$finalPdf->Output('['.$r_no.'] '.$data['r_subject'].'.pdf', 'I');

$conn->close();

/**
 * ✅ Function to Download Google Drive File as PDF
 */
function downloadGoogleDriveFile($fileId) {
    $client = new \Google_Client();
    $client->setApplicationName('ROMD Routeslip Generator');
    $client->setScopes([\Google_Service_Drive::DRIVE]);
    $client->setAccessType('offline');
    $client->setAuthConfig('googledrive.json'); // Ensure you have Google Drive API enabled

    $service = new Google_Service_Drive($client);
    try {
        $file = $service->files->get($fileId, ['alt' => 'media']);
        $filePath = "temp_drive_files/$fileId.pdf";
        file_put_contents($filePath, $file->getBody());
        return $filePath;
    } catch (Exception $e) {
        return null; // Skip file if error occurs
    }
}
?>
