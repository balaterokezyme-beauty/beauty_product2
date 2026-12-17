
<?php
session_start();
require_once "db.php";

$role = strtolower(trim($_SESSION["role"] ?? ""));

if (
    !isset($_SESSION["user_id"]) ||
    !in_array($role, ["admin", "staff"], true)
) {
    http_response_code(403);
    exit("Access denied.");
}

$paymentId = (int)($_GET["id"] ?? 0);

if ($paymentId <= 0) {
    exit("Invalid payment ID.");
}

$stmt = $conn->prepare("
    SELECT proof_image
    FROM payments
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $paymentId);
$stmt->execute();

$result = $stmt->get_result();
$payment = $result->fetch_assoc();
$stmt->close();

if (!$payment || empty($payment["proof_image"])) {
    exit("Payment proof not found.");
}

$filename = basename(str_replace("\\", "/", $payment["proof_image"]));

$folder = realpath(__DIR__ . "/uploads/payment_proofs");

if ($folder === false) {
    exit("Payment proof folder not found.");
}

$filePath = realpath($folder . DIRECTORY_SEPARATOR . $filename);

if (
    $filePath === false ||
    !is_file($filePath) ||
    dirname($filePath) !== $folder
) {
    exit("Uploaded image not found.");
}

$imageInfo = getimagesize($filePath);

if (!$imageInfo) {
    exit("Invalid image file.");
}

$mime = $imageInfo["mime"];

if (!in_array($mime, ["image/jpeg", "image/png", "image/webp"], true)) {
    exit("Unsupported image format.");
}

$imageData = base64_encode(file_get_contents($filePath));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Customer GCash Payment Proof</title>

<style>
body {
    margin: 0;
    padding: 25px;
    background: #f7f1e9;
    font-family: Arial, sans-serif;
    text-align: center;
    color: #593d2b;
}

.container {
    max-width: 850px;
    margin: 20px auto;
    padding: 25px;
    background: white;
    border-radius: 10px;
}

img {
    display: block;
    max-width: 100%;
    max-height: 750px;
    height: auto;
    margin: 20px auto;
    object-fit: contain;
}

h2 {
    margin-bottom: 10px;
}
</style>
</head>

<body>
<div class="container">
    <h2>Customer GCash Payment Proof</h2>
    <p>Payment ID: <?= (int)$paymentId ?></p>

    <img
        src="data:<?= htmlspecialchars($mime) ?>;base64,<?= $imageData ?>"
        alt="Customer GCash Payment Receipt"
    >
</div>
</body>
</html>
