<?php
require_once __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/vendor/autoload.php';

Auth::requireLogin();

$fullname = $_SESSION['fullname'] ?? '';
$position = $_SESSION['position'] ?? '';
$role     = (int) Auth::role();

$mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8']);

$r_no = isset($_GET['r_no']) ? (string) $_GET['r_no'] : '';
$print_only = isset($_GET['print_only']) ? true : false;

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
$mpdf->SetXY(15, 3); // Position for r_no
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
$mpdf->SetXY(156, 33); // Position for r_from
$mpdf->MultiCell(43, 5, $data['r_from'], 0, 'L', false); // Adjust width, height, and alignment

$datetime = $data['r_document_received_date'] . ' ' . $data['r_document_received_time'];
$f_datetime = date('M d, Y h:i A', strtotime($datetime));
// Add text for r_instructions within the specified rectangle
$mpdf->SetXY(152, 139); // Position inside REQUESTED ACTION/MESSAGE/REMARKS box
$mpdf->MultiCell(45, 5, $f_datetime, 1, 'L', false); // Adjust width, height, and alignment

$mpdf->SetFont('Arial', 'B', 9); // 'B' = Bold, 12 = Font size
$assigned_to = $data['r_assigned_to'];
$names = explode(',', $assigned_to);
$formatted_names = implode("\n", array_map('trim', $names));

// Add text for r_from
$mpdf->SetXY(16, 60); // Position for r_assigned to
$mpdf->MultiCell(40, 5, $formatted_names, 0, 'L', false); // Adjust width, height, and alignment

// Add text for r_instructions within the specified rectangle
$mpdf->SetXY(99, 60); // Position inside REQUESTED ACTION/MESSAGE/REMARKS box
$mpdf->MultiCell(54, 5, $data['r_instructions'], 0, 'L', false); // Adjust width, height, and alignment

// Add text for Chief (label from config / .env — not a person’s name in code)
$mpdf->SetXY(175, 62);
$mpdf->MultiCell(15, 5, ROMD_ROUTESLIP_PDF_CHIEF_STAMP, 0, 'L', false);


if ($data['r_urgency'] == 'Urgent') {
    // Set text color to red
    $mpdf->SetTextColor(255, 0, 0);
    // Set border color to red
    $mpdf->SetDrawColor(255, 0, 0);
    // Add text for r_from
    $mpdf->SetXY(164, 9); // Position for r_from
    $mpdf->MultiCell(30, 5, 'URGENT', 1, 'C', false); // Adjust width, height, and alignment
    // Reset colors back to black
    $mpdf->SetTextColor(0, 0, 0);
    $mpdf->SetDrawColor(0, 0, 0);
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
    $d_created_at = date('m/d Y', strtotime($r_data['created_at'])); // Format the date
    $t_created_at = date('h:i A', strtotime($r_data['created_at'])); // Format the date
}

// Write to PDF
$mpdf->SetXY(152, 60);
$mpdf->MultiCell(11, 5, $d_created_at, 1, 'C', false);


// Write to PDF
$mpdf->SetXY(161, 60);
$mpdf->MultiCell(15, 5, $t_created_at, 0, 'C', false);

// Save generated routeslip to a temporary file
$tempFile = "temp_routeslips/[$r_no] $subject.pdf";
$mpdf->Output($tempFile, 'F');

// If print_only is true, just output the PDF without updating Google Drive
if ($print_only) {
    $mpdf->Output('['.$r_no.'] '.$data['r_subject'].'.pdf', 'I');
    exit;
}

// Handle Google Drive reference files
$referenceLinks = explode(',', $data['r_reference']); // Supports multiple links
$googleDriveFiles = [];

foreach ($referenceLinks as $link) {
    if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/', $link, $matches)) {
        $fileId = $matches[1];
        $downloadedFile = handleGoogleDriveFile($fileId);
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

// Output final merged PDF and update Google Drive
try {
    $finalPdfContent = $finalPdf->Output('', 'S'); // Get PDF content as string
    error_log("Generated PDF content successfully");

    // Update Google Drive files if they exist
    $referenceLinks = explode(',', $data['r_reference']);
    foreach ($referenceLinks as $link) {
        $link = trim($link); // Remove any whitespace
        error_log("Processing reference link: " . $link);
        
        if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/', $link, $matches)) {
            $fileId = $matches[1];
            error_log("Extracted file ID: " . $fileId);
            
            $updateResult = handleGoogleDriveFile($fileId, $finalPdfContent);
            if ($updateResult) {
                error_log("Successfully updated Google Drive file: " . $fileId);
            } else {
                error_log("Failed to update Google Drive file: " . $fileId);
            }
        } else {
            error_log("Link does not match Google Drive pattern: " . $link);
        }
    }

    // Output to browser
    $finalPdf->Output('['.$r_no.'] '.$data['r_subject'].'.pdf', 'I');
} catch (Exception $e) {
    error_log("Error in PDF generation/update process: " . $e->getMessage());
    die("An error occurred while processing the PDF. Please check the error logs.");
}

$conn->close();

/**
 * ✅ Function to Handle Google Drive File (Download and Update)
 */
function handleGoogleDriveFile($fileId, $updatedContent = null) {
    $client = new \Google_Client();
    $client->setApplicationName('ROMD Routeslip Generator');
    $client->setScopes([\Google_Service_Drive::DRIVE, \Google_Service_Drive::DRIVE_FILE]);
    $client->setAccessType('offline');
    $client->setAuthConfig('googledrive.json');

    $service = new Google_Service_Drive($client);
    try {
        if ($updatedContent) {
            error_log("Attempting to update Google Drive file: " . $fileId);
            
            // First verify we can access the file
            try {
                $file = $service->files->get($fileId, [
                    'supportsAllDrives' => true,
                    'fields' => 'id, name, mimeType'
                ]);
                error_log("Successfully accessed file: " . $file->getName());
            } catch (Exception $e) {
                error_log("Error accessing file: " . $e->getMessage());
                return null;
            }

            // Create temporary file with new content
            $tempPath = "temp_drive_files/temp_$fileId.pdf";
            if (!is_dir('temp_drive_files')) {
                mkdir('temp_drive_files', 0777, true);
            }
            
            if (file_put_contents($tempPath, $updatedContent) === false) {
                error_log("Error writing temporary file");
                return null;
            }
            
            try {
                // Update the file content
                $emptyFile = new Google_Service_Drive_DriveFile();
                $updatedFile = $service->files->update(
                    $fileId, 
                    $emptyFile, 
                    array(
                        'data' => file_get_contents($tempPath),
                        'mimeType' => 'application/pdf',
                        'uploadType' => 'multipart',
                        'supportsAllDrives' => true
                    )
                );
                
                error_log("File successfully updated: " . $updatedFile->getId());
                unlink($tempPath); // Clean up temp file
                return true;
            } catch (Exception $e) {
                error_log("Error updating file: " . $e->getMessage());
                if (file_exists($tempPath)) {
                    unlink($tempPath);
                }
                return null;
            }
        } else {
            // Download file logic
            error_log("Attempting to download Google Drive file: " . $fileId);
            $file = $service->files->get($fileId, [
                'alt' => 'media',
                'supportsAllDrives' => true
            ]);
            $filePath = "temp_drive_files/$fileId.pdf";
            if (!is_dir('temp_drive_files')) {
                mkdir('temp_drive_files', 0777, true);
            }
            file_put_contents($filePath, $file->getBody());
            error_log("Successfully downloaded file to: " . $filePath);
            return $filePath;
        }
    } catch (Exception $e) {
        error_log("Google Drive Error: " . $e->getMessage());
        return null;
    }
}
?>
