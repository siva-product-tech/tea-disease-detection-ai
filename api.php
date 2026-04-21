<?php
// =====================================================
// TeaCare AI - Backend API (Sanitized Version)
// NOTE:
// - Credentials and API keys removed for security
// - This is a simplified version for demonstration
// =====================================================

header("Content-Type: application/json");

// 🔐 CONFIG (Replace with environment variables in production)
$DB_HOST = "localhost";
$DB_NAME = "DB_NAME";
$DB_USER = "DB_USER";
$DB_PASS = "DB_PASSWORD";

$OPENAI_API_KEY = "YOUR_API_KEY";

// =====================================================
// 🔹 DB CONNECTION
// =====================================================
try {
    $pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME", $DB_USER, $DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    echo json_encode(["error" => "Database connection failed"]);
    exit;
}

// =====================================================
// 🔹 VALIDATE IMAGE
// =====================================================
if (!isset($_FILES['image']) || $_FILES['image']['error'] !== 0) {
    echo json_encode(["error" => "No image uploaded"]);
    exit;
}

$tmpPath = $_FILES['image']['tmp_name'];
$imageData = base64_encode(file_get_contents($tmpPath));
$image_data_url = "data:image/jpeg;base64," . $imageData;

// =====================================================
// 🔹 PROMPT
// =====================================================
$PROMPT = <<<EOT
Step 1: Check if the image contains a tea leaf.

If NOT a tea leaf, return:
{"error":"invalid_image"}

Step 2: If it is a tea leaf, classify into:

- Healthy
- Disease

Return JSON only:
{"disease":"","type":"","confidence":"","reason":""}
EOT;

// =====================================================
// 🔹 CALL OPENAI API
// =====================================================
$data = [
    "model" => "gpt-4.1-mini",
    "input" => [[
        "role" => "user",
        "content" => [
            ["type" => "input_text", "text" => $PROMPT],
            ["type" => "input_image", "image_url" => $image_data_url]
        ]
    ]],
    "max_output_tokens" => 120,
    "temperature" => 0.2
];

$ch = curl_init("https://api.openai.com/v1/responses");

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        "Authorization: Bearer $OPENAI_API_KEY",
        "Content-Type: application/json"
    ],
    CURLOPT_POSTFIELDS => json_encode($data),

    // NOTE: Enable SSL verification in production
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2
]);

$response = curl_exec($ch);

if ($response === false) {
    echo json_encode(["error" => "API request failed"]);
    curl_close($ch);
    exit;
}

curl_close($ch);

$result = json_decode($response, true);

// =====================================================
// 🔹 PARSE RESPONSE
// =====================================================
$raw = $result["output"][0]["content"][0]["text"] ?? null;

if (!$raw) {
    echo json_encode(["error" => "Invalid API response"]);
    exit;
}

// Clean markdown if present
$raw = str_replace(["```json", "```"], "", trim($raw));

$parsed = json_decode($raw, true);

// =====================================================
// 🔹 FALLBACK HANDLING
// =====================================================
if (!$parsed) {
    echo json_encode([
        "disease" => "Unknown",
        "confidence" => "low",
        "reason" => $raw
    ]);
    exit;
}

// =====================================================
// 🔹 NORMALIZATION
// =====================================================
$disease = ucfirst(strtolower($parsed["disease"] ?? "Unknown"));
$type = strtolower($parsed["type"] ?? "");
$confidence = $parsed["confidence"] ?? "low";
$reason = $parsed["reason"] ?? "";

// =====================================================
// 🔹 OPTIONAL DB LOOKUP (SAFE)
// =====================================================
$prophylaxis = [];

try {
    $stmt = $pdo->prepare("SELECT * FROM tea_diseases WHERE disease_name = ?");
    $stmt->execute([$disease]);

    $dbData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($dbData) {
        $prophylaxis = [
            "en" => $dbData['prophylaxis_en'] ?? "",
            "hi" => $dbData['prophylaxis_hi'] ?? "",
            "ta" => $dbData['prophylaxis_ta'] ?? "",
            "ml" => $dbData['prophylaxis_ml'] ?? "",
            "as" => $dbData['prophylaxis_as'] ?? "",
            "bn" => $dbData['prophylaxis_bn'] ?? ""
        ];
    }

} catch (Exception $e) {
    // fail silently
}

// =====================================================
// 🔹 RESPONSE
// =====================================================
echo json_encode([
    "disease" => $disease,
    "type" => $type,
    "confidence" => $confidence,
    "reason" => $reason,
    "prophylaxis" => $prophylaxis
]);