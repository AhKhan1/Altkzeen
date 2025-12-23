<?php
// Handle CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit();
}

// Get the JSON data from request body
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON data']);
    exit();
}

// Validate required fields
if (empty($data['legalIdentity']['companyName']) || empty($data['legalIdentity']['crNumber'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Company name and CR number are required']);
    exit();
}

// Create filename based on company name and CR number
$companyName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $data['legalIdentity']['companyName']);
$crNumber = preg_replace('/[^a-zA-Z0-9_-]/', '_', $data['legalIdentity']['crNumber']);
$filename = $companyName . '_' . $crNumber . '.json';

// Create data directory if it doesn't exist (for local backup)
$dataDir = __DIR__ . '/../data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}

// Prepare JSON content
$jsonContent = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

// Save JSON file locally (optional backup)
$filepath = $dataDir . '/' . $filename;
if (!file_exists($filepath)) {
    @file_put_contents($filepath, $jsonContent);
}

// Email configuration
$recipientEmail = 'sportsmedia149@gmail.com';
$senderEmail = 'noreply@' . $_SERVER['HTTP_HOST'];
$subject = 'Company Information Submission - ' . $data['legalIdentity']['companyName'];

// Create email body with company details
$emailBody = "Company Information Submission\n";
$emailBody .= "=====================================\n\n";
$emailBody .= "Legal Identity:\n";
$emailBody .= "- Company Name: " . $data['legalIdentity']['companyName'] . "\n";
$emailBody .= "- CR Number: " . $data['legalIdentity']['crNumber'] . "\n";
$emailBody .= "- Country: " . $data['legalIdentity']['country'] . "\n";
$emailBody .= "- VAT Number: " . $data['legalIdentity']['vatNumber'] . "\n";
$emailBody .= "- Office Address: " . $data['legalIdentity']['officeAddress'] . "\n";
$emailBody .= "- Phone Number: " . $data['legalIdentity']['phoneNumber'] . "\n\n";

$emailBody .= "Additional Info:\n";
$emailBody .= "- Website: " . $data['additionalInfo']['website'] . "\n";
$emailBody .= "- Email: " . $data['additionalInfo']['email'] . "\n";
$emailBody .= "- Social Media: " . $data['additionalInfo']['socialMedia'] . "\n\n";

$emailBody .= "Authorized Person Details:\n";
$emailBody .= "- Full Name: " . $data['authorizedPerson']['fullName'] . "\n";
$emailBody .= "- Designation: " . $data['authorizedPerson']['designation'] . "\n";
$emailBody .= "- ID Number: " . $data['authorizedPerson']['idNumber'] . "\n";
$emailBody .= "- Email: " . $data['authorizedPerson']['email'] . "\n";
$emailBody .= "- Phone Number: " . $data['authorizedPerson']['phoneNumber'] . "\n";
$emailBody .= "- Submission Date: " . $data['submissionDate'] . "\n";
$emailBody .= "- Photo: Included as attachment\n";

// Create a boundary for multipart email
$boundary = md5(time());
$headers = "From: " . $senderEmail . "\r\n";
$headers .= "Reply-To: " . $data['additionalInfo']['email'] . "\r\n";
$headers .= "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: multipart/mixed; boundary=\"" . $boundary . "\"\r\n";

// Prepare JSON attachment
$jsonAttachment = chunk_split(base64_encode($jsonContent));

// Build email message with attachments
$message = "--" . $boundary . "\r\n";
$message .= "Content-Type: text/plain; charset=\"UTF-8\"\r\n";
$message .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
$message .= $emailBody . "\r\n";

// Attach JSON file
$message .= "--" . $boundary . "\r\n";
$message .= "Content-Type: application/json; name=\"" . $filename . "\"\r\n";
$message .= "Content-Disposition: attachment; filename=\"" . $filename . "\"\r\n";
$message .= "Content-Transfer-Encoding: base64\r\n\r\n";
$message .= $jsonAttachment . "\r\n";

// Attach photo if exists
if (!empty($data['authorizedPerson']['photo'])) {
    $photoData = $data['authorizedPerson']['photo'];
    
    // Extract base64 data and image type
    if (preg_match('/data:image\/(\w+);base64,/', $photoData, $matches)) {
        $imageType = $matches[1];
        $photoBase64 = preg_replace('/data:image\/\w+;base64,/', '', $photoData);
        $photoFilename = $companyName . '_' . $crNumber . '_photo.' . $imageType;
        
        $message .= "--" . $boundary . "\r\n";
        $message .= "Content-Type: image/" . $imageType . "; name=\"" . $photoFilename . "\"\r\n";
        $message .= "Content-Disposition: attachment; filename=\"" . $photoFilename . "\"\r\n";
        $message .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $message .= chunk_split($photoBase64) . "\r\n";
    }
}

$message .= "--" . $boundary . "--\r\n";

// Send email
$emailSent = mail($recipientEmail, $subject, $message, $headers);

if ($emailSent) {
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Data submitted successfully! Email sent with JSON file and photo.',
        'filename' => $filename,
        'email' => $recipientEmail
    ]);
} else {
    // Email failed, but data was saved locally
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Data received but email delivery failed. Please check server mail configuration.'
    ]);
}
?>

