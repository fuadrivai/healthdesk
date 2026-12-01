<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

// DATABASE CONFIGURATION
$host = "localhost";
$user = "root";
$password = "5d287b312469a6e9";
$database = "school";

// CONNECT TO DATABASE
$conn = new mysqli($host, $user, $password, $database);
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Database connection failed"]);
    exit;
}

// Query all visitors where status = 0
$stmt = $conn->prepare("SELECT id, name, nis, xendit, date, time, intervention, result, note FROM visitor WHERE status = 0");
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status" => "success", "message" => "No pending notifications found"]);
    $stmt->close();
    $conn->close();
    exit;
}

$processed = [];
$webhook_url = "https://whatsapp.mhis.link/filewebhook/app/index.php";

// Prepare update statement to set status = 1
$update_stmt = $conn->prepare("UPDATE visitor SET status = 1 WHERE id = ?");

while ($visitor = $result->fetch_assoc()) {

    $visitTime = !empty($visitor['time']) ? $visitor['time'] : date('H:i');

    // Prepare JSON payload for the webhook
    $payload = json_encode([
        "type"          => "healthdesk",
        "name"          => $visitor['name'],
        "nis"           => $visitor['nis'],
        "xendit"        => $visitor['xendit'],
        "visit"         => $visitTime
    ]);

    // Send POST request with JSON payload via cURL
    $ch = curl_init($webhook_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($payload)
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err = curl_error($ch);
    curl_close($ch);

    if ($curl_err) {
        $processed[] = [
            "id" => $visitor['id'],
            "status" => "error",
            "message" => "Curl error: " . $curl_err
        ];
    } else {
        // Update status to 1 after sending successfully
        $update_stmt->bind_param("i", $visitor['id']);
        $update_stmt->execute();
        
        $processed[] = [
            "id" => $visitor['id'],
            "status" => "success",
            "webhook_response" => json_decode($response, true) ?? $response,
            "webhook_http_code" => $http_code
        ];
    }
}

$stmt->close();
$update_stmt->close();
$conn->close();

echo json_encode([
    "status" => "success",
    "message" => "Processed " . count($processed) . " notifications",
    "details" => $processed
]);
?>
