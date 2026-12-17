<?php
session_start();
require_once "db.php";

if (
    !isset($_SESSION["user_id"]) ||
    strtolower(trim($_SESSION["role"] ?? "")) !== "customer"
) {
    header("Location: ../FRONT-END/login.html");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$firstName = $_SESSION["first_name"] ?? "Customer";
$username = $_SESSION["username"] ?? "";
$gcashNumber = "09122962356";
$gcashAccountName = "Kezyme Balatero";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function redirectPage($section, $status = "", $type = "status") {
    $url = "customer-dashboard.php?section=" . urlencode($section);

    if ($status !== "") {
        $url .= "&" . $type . "=" . urlencode($status);
    }

    header("Location: " . $url);
    exit;
}

$messages = [
    "profile_saved" => "Your profile has been successfully updated!",
    "cart_added" => "Product successfully added to your shopping cart!",
    "cart_updated" => "Shopping cart successfully updated!",
    "cart_removed" => "Product successfully removed from your cart!",
    "order_placed" => "Your order has been placed! Please complete your GCash payment.",
    "order_cancelled" => "Your order has been successfully cancelled!",
    "proof_submitted" => "GCash payment proof successfully submitted! Please wait for staff verification.",
    "address_saved" => "Delivery address successfully saved!"
];

$errors = [
    "invalid" => "Please check the information you entered.",
    "stock" => "Insufficient product stock.",
    "empty_cart" => "Your shopping cart is empty.",
    "email_used" => "This email address is already being used.",
    "failed" => "Unable to complete your request. Please try again."
];

$message = $messages[$_GET["status"] ?? ""] ?? "";
$error = $errors[$_GET["error"] ?? ""] ?? "";


/* POST ACTIONS */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";


    /* UPDATE PROFILE */

    if ($action === "save_profile") {

        $first = trim($_POST["first_name"] ?? "");
        $middle = trim($_POST["middle_name"] ?? "");
        $last = trim($_POST["last_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $contact = trim($_POST["contact"] ?? "");

        if (
            $first === "" ||
            $last === "" ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^[0-9]{11}$/', $contact)
        ) {
            redirectPage("profile", "invalid", "error");
        }

        $stmt = $conn->prepare(
            "SELECT id FROM users WHERE email=? AND id<>?"
        );

        $stmt->bind_param("si", $email, $userId);
        $stmt->execute();

        if ($stmt->get_result()->num_rows > 0) {
            redirectPage("profile", "email_used", "error");
        }

        $stmt = $conn->prepare(
            "SELECT profile_picture FROM users
             WHERE id=? AND role='customer'"
        );

        $stmt->bind_param("i", $userId);
        $stmt->execute();

        $currentUser = $stmt->get_result()->fetch_assoc();

        if (!$currentUser) {
            redirectPage("profile", "failed", "error");
        }

        $picture = $currentUser["profile_picture"] ?? null;

        if (
            isset($_FILES["profile_picture"]) &&
            $_FILES["profile_picture"]["error"] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES["profile_picture"]["error"] !== UPLOAD_ERR_OK) {
                redirectPage("profile", "invalid", "error");
            }

            $tmp = $_FILES["profile_picture"]["tmp_name"];
            $size = (int)$_FILES["profile_picture"]["size"];
            $mime = mime_content_type($tmp);

            $types = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (!isset($types[$mime]) || $size > 5 * 1024 * 1024) {
                redirectPage("profile", "invalid", "error");
            }

            $uploadDir = __DIR__ . "/uploads/profile_pictures/";

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $fileName = bin2hex(random_bytes(12)) . "." . $types[$mime];

            if (!move_uploaded_file($tmp, $uploadDir . $fileName)) {
                redirectPage("profile", "failed", "error");
            }

            $picture = "uploads/profile_pictures/" . $fileName;
        }

        $stmt = $conn->prepare(
            "UPDATE users
             SET first_name=?, middle_name=?, last_name=?,
                 email=?, contact=?, profile_picture=?
             WHERE id=? AND role='customer'"
        );

        $stmt->bind_param(
            "ssssssi",
            $first,
            $middle,
            $last,
            $email,
            $contact,
            $picture,
            $userId
        );

        if ($stmt->execute()) {
            $_SESSION["first_name"] = $first;
            redirectPage("profile", "profile_saved");
        }

        redirectPage("profile", "failed", "error");
    }


    /* ADD TO CART */

    if ($action === "add_cart") {

        $productId = (int)($_POST["product_id"] ?? 0);
        $quantity = max(1, (int)($_POST["quantity"] ?? 1));

        $stmt = $conn->prepare(
            "SELECT stock, status FROM products WHERE id=?"
        );

        $stmt->bind_param("i", $productId);
        $stmt->execute();

        $product = $stmt->get_result()->fetch_assoc();

        if (
            !$product ||
            $product["status"] !== "Available" ||
            $quantity > (int)$product["stock"]
        ) {
            redirectPage("browse", "stock", "error");
        }

        $stmt = $conn->prepare(
            "SELECT id, quantity FROM cart
             WHERE customer_id=? AND product_id=?"
        );

        $stmt->bind_param("ii", $userId, $productId);
        $stmt->execute();

        $existing = $stmt->get_result()->fetch_assoc();

        if ($existing) {

            $newQuantity = (int)$existing["quantity"] + $quantity;

            if ($newQuantity > (int)$product["stock"]) {
                redirectPage("cart", "stock", "error");
            }

            $stmt = $conn->prepare(
                "UPDATE cart SET quantity=?
                 WHERE id=? AND customer_id=?"
            );

            $stmt->bind_param(
                "iii",
                $newQuantity,
                $existing["id"],
                $userId
            );

        } else {

            $stmt = $conn->prepare(
                "INSERT INTO cart (customer_id, product_id, quantity)
                 VALUES (?, ?, ?)"
            );

            $stmt->bind_param(
                "iii",
                $userId,
                $productId,
                $quantity
            );
        }

        if ($stmt->execute()) {
            redirectPage("cart", "cart_added");
        }

        redirectPage("browse", "failed", "error");
    }


    /* CHANGE CART QUANTITY */

    if ($action === "change_cart") {

        $cartId = (int)($_POST["cart_id"] ?? 0);
        $change = (int)($_POST["change"] ?? 0);

        $stmt = $conn->prepare(
            "SELECT c.quantity, p.stock
             FROM cart c
             JOIN products p ON p.id=c.product_id
             WHERE c.id=? AND c.customer_id=?"
        );

        $stmt->bind_param("ii", $cartId, $userId);
        $stmt->execute();

        $item = $stmt->get_result()->fetch_assoc();

        if (!$item) {
            redirectPage("cart", "failed", "error");
        }

        $quantity = (int)$item["quantity"] + $change;

        if ($quantity <= 0) {

            $stmt = $conn->prepare(
                "DELETE FROM cart WHERE id=? AND customer_id=?"
            );

            $stmt->bind_param("ii", $cartId, $userId);

        } elseif ($quantity <= (int)$item["stock"]) {

            $stmt = $conn->prepare(
                "UPDATE cart SET quantity=?
                 WHERE id=? AND customer_id=?"
            );

            $stmt->bind_param(
                "iii",
                $quantity,
                $cartId,
                $userId
            );

        } else {
            redirectPage("cart", "stock", "error");
        }

        $stmt->execute();
        redirectPage("cart", "cart_updated");
    }


    /* REMOVE CART ITEM */

    if ($action === "remove_cart") {

        $cartId = (int)($_POST["cart_id"] ?? 0);

        $stmt = $conn->prepare(
            "DELETE FROM cart WHERE id=? AND customer_id=?"
        );

        $stmt->bind_param("ii", $cartId, $userId);
        $stmt->execute();

        redirectPage("cart", "cart_removed");
    }


    /* PLACE ORDER */

    if ($action === "place_order") {

        $paymentMethod = $_POST["payment_method"] ?? "";
        $notes = trim($_POST["order_notes"] ?? "");

        if (!in_array($paymentMethod, ["GCash", "COD"], true)) {
            redirectPage("checkout", "invalid", "error");
        }

        $conn->begin_transaction();

        try {

            $stmt = $conn->prepare(
                "SELECT c.product_id, c.quantity,
                        p.product_name, p.price, p.stock, p.status
                 FROM cart c
                 JOIN products p ON p.id=c.product_id
                 WHERE c.customer_id=?
                 FOR UPDATE"
            );

            $stmt->bind_param("i", $userId);
            $stmt->execute();

            $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            if (!$items) {
                $conn->rollback();
                redirectPage("cart", "empty_cart", "error");
            }

            $total = 0;

            foreach ($items as $item) {

                if (
                    $item["status"] !== "Available" ||
                    (int)$item["quantity"] > (int)$item["stock"]
                ) {
                    $conn->rollback();
                    redirectPage("cart", "stock", "error");
                }

                $total +=
                    (float)$item["price"] *
                    (int)$item["quantity"];
            }

            $stmt = $conn->prepare(
                "SELECT contact, address
                 FROM users WHERE id=?"
            );

            $stmt->bind_param("i", $userId);
            $stmt->execute();

            $customer = $stmt->get_result()->fetch_assoc();

            if (
                !$customer ||
                empty($customer["contact"]) ||
                empty($customer["address"])
            ) {
                $conn->rollback();
                redirectPage("address", "invalid", "error");
            }

            $orderNumber = "BP" . date("YmdHis") . random_int(100, 999);

            $paymentStatus = $paymentMethod === "COD"
                ? "COD"
                : "Pending";

            $orderStatus = "Pending";

            $stmt = $conn->prepare(
                "INSERT INTO orders
                (order_number, customer_id, total_amount,
                 payment_method, payment_status, order_status,
                 delivery_address, contact_number, order_notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sidssssss",
                $orderNumber,
                $userId,
                $total,
                $paymentMethod,
                $paymentStatus,
                $orderStatus,
                $customer["address"],
                $customer["contact"],
                $notes
            );

            $stmt->execute();
            $orderId = $conn->insert_id;

            foreach ($items as $item) {

                $subtotal =
                    (float)$item["price"] *
                    (int)$item["quantity"];

                $stmt = $conn->prepare(
                    "INSERT INTO order_items
                    (order_id, product_id, product_name,
                     price, quantity, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "iisdid",
                    $orderId,
                    $item["product_id"],
                    $item["product_name"],
                    $item["price"],
                    $item["quantity"],
                    $subtotal
                );

                $stmt->execute();

                $stmt = $conn->prepare(
                    "UPDATE products
                     SET stock=stock-?,
                     status=IF(stock-? > 0,
                     'Available','Unavailable')
                     WHERE id=? AND stock>=?"
                );

                $stmt->bind_param(
                    "iiii",
                    $item["quantity"],
                    $item["quantity"],
                    $item["product_id"],
                    $item["quantity"]
                );

                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    throw new Exception("Stock update failed");
                }
            }

            $stmt = $conn->prepare(
                "INSERT INTO payments
                (order_id, payment_method, amount, payment_status)
                VALUES (?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "isds",
                $orderId,
                $paymentMethod,
                $total,
                $paymentStatus
            );

            $stmt->execute();

            $stmt = $conn->prepare(
                "DELETE FROM cart WHERE customer_id=?"
            );

            $stmt->bind_param("i", $userId);
            $stmt->execute();

            $conn->commit();

               if ($paymentMethod === "GCash") {
               header("Location: customer-dashboard.php?section=proof&order_id=" . $orderId . "&status=order_placed");
               exit;
            }

            redirectPage("history", "order_placed");

        } catch (Throwable $e) {

            $conn->rollback();
            redirectPage("checkout", "failed", "error");
        }
    }


    /* SUBMIT GCASH PROOF */

    if ($action === "submit_proof") {

        $orderId = (int)($_POST["order_id"] ?? 0);
        $accountName = trim($_POST["gcash_account_name"] ?? "");
        $reference = trim($_POST["reference_number"] ?? "");
        $amount = (float)($_POST["amount"] ?? 0);

        $stmt = $conn->prepare(
            "SELECT total_amount FROM orders
             WHERE id=? AND customer_id=?
             AND payment_method='GCash'
             AND payment_status='Pending'"
        );

        $stmt->bind_param("ii", $orderId, $userId);
        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();

        if (
            !$order ||
            $accountName === "" ||
            $reference === "" ||
            $amount <= 0 ||
            empty($_FILES["proof_image"]["name"])
        ) {
            redirectPage("proof", "invalid", "error");
        }

        if (abs($amount - (float)$order["total_amount"]) > 0.01) {
            redirectPage("proof", "invalid", "error");
        }

        if ($_FILES["proof_image"]["error"] !== UPLOAD_ERR_OK) {
            redirectPage("proof", "invalid", "error");
        }

        $tmp = $_FILES["proof_image"]["tmp_name"];
        $size = (int)$_FILES["proof_image"]["size"];
        $mime = mime_content_type($tmp);

        $types = [
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/webp" => "webp"
        ];

        if (!isset($types[$mime]) || $size > 5 * 1024 * 1024) {
            redirectPage("proof", "invalid", "error");
        }

        $stmt = $conn->prepare(
            "SELECT id FROM payments
             WHERE order_id=? AND payment_method='GCash'"
        );

        $stmt->bind_param("i", $orderId);
        $stmt->execute();

        $payment = $stmt->get_result()->fetch_assoc();

        if (!$payment) {
            redirectPage("proof", "failed", "error");
        }

        $uploadDir = __DIR__ . "/uploads/payment_proofs/";

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $fileName = bin2hex(random_bytes(12)) . "." . $types[$mime];

        if (!move_uploaded_file($tmp, $uploadDir . $fileName)) {
            redirectPage("proof", "failed", "error");
        }

        $proofPath = "uploads/payment_proofs/" . $fileName;

        $stmt = $conn->prepare(
            "UPDATE payments
             SET gcash_account_name=?,
                 reference_number=?,
                 proof_image=?,
                 amount=?,
                 payment_status='Pending'
             WHERE id=?"
        );

        $stmt->bind_param(
            "sssdi",
            $accountName,
            $reference,
            $proofPath,
            $amount,
            $payment["id"]
        );

        if ($stmt->execute()) {
            redirectPage("status", "proof_submitted");
        }

        redirectPage("proof", "failed", "error");
    }


    /* SAVE DELIVERY ADDRESS */

    if ($action === "save_address") {

        $contact = trim($_POST["contact"] ?? "");
        $house = trim($_POST["house_number"] ?? "");
        $street = trim($_POST["street"] ?? "");
        $barangay = trim($_POST["barangay"] ?? "");
        $municipality = trim($_POST["municipality"] ?? "");
        $province = trim($_POST["province"] ?? "");
        $zip = trim($_POST["zip_code"] ?? "");

        if (
            !preg_match('/^[0-9]{11}$/', $contact) ||
            $house === "" ||
            $street === "" ||
            $barangay === "" ||
            $municipality === "" ||
            $province === "" ||
            $zip === ""
        ) {
            redirectPage("address", "invalid", "error");
        }

        $address = $house . ", " . $street .
            ", Barangay " . $barangay .
            ", " . $municipality .
            ", " . $province .
            " " . $zip;

        $stmt = $conn->prepare(
            "UPDATE users
             SET contact=?, address=?,
                 house_number=?, street=?, barangay=?,
                 municipality=?, province=?, zip_code=?
             WHERE id=? AND role='customer'"
        );

        $stmt->bind_param(
            "ssssssssi",
            $contact,
            $address,
            $house,
            $street,
            $barangay,
            $municipality,
            $province,
            $zip,
            $userId
        );

        if ($stmt->execute()) {
            redirectPage("address", "address_saved");
        }

        redirectPage("address", "failed", "error");
    }


    /* CANCEL ORDER */

    if ($action === "cancel_order") {

        $orderId = (int)($_POST["order_id"] ?? 0);

        $stmt = $conn->prepare(
            "UPDATE orders SET order_status='Cancelled'
             WHERE id=? AND customer_id=?
             AND order_status='Pending'"
        );

        $stmt->bind_param("ii", $orderId, $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            redirectPage("history", "order_cancelled");
        }

        redirectPage("history", "failed", "error");
    }
}


/* CUSTOMER INFORMATION */

$stmt = $conn->prepare(
    "SELECT * FROM users WHERE id=? AND role='customer'"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    session_destroy();
    header("Location: ../FRONT-END/login.html");
    exit;
}


/* PRODUCTS */

$search = trim($_GET["q"] ?? "");
$categoryFilter = (int)($_GET["category"] ?? 0);

$sql = "
    SELECT p.*, c.category_name
    FROM products p
    LEFT JOIN categories c ON c.id=p.category_id
    WHERE p.status='Available' AND p.stock>0
";

if ($search !== "") {
    $sql .= " AND p.product_name LIKE '%" .
        $conn->real_escape_string($search) . "%'";
}

if ($categoryFilter > 0) {
    $sql .= " AND p.category_id=" . $categoryFilter;
}

$sql .= " ORDER BY p.created_at DESC";

$products = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);


/* CATEGORIES */

$categories = $conn->query(
    "SELECT * FROM categories ORDER BY category_name"
)->fetch_all(MYSQLI_ASSOC);


/* CART */

$stmt = $conn->prepare(
    "SELECT c.id AS cart_id, c.quantity,
            p.id AS product_id, p.product_name,
            p.price, p.image, p.stock,
            (c.quantity*p.price) AS subtotal
     FROM cart c
     JOIN products p ON p.id=c.product_id
     WHERE c.customer_id=?"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$cartItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$cartTotal = 0;

foreach ($cartItems as $item) {
    $cartTotal += (float)$item["subtotal"];
}


/* ORDERS */

$stmt = $conn->prepare(
    "SELECT * FROM orders
     WHERE customer_id=?
     ORDER BY created_at DESC"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);


/* PAYMENTS */

$stmt = $conn->prepare(
    "SELECT p.*, o.order_number
     FROM payments p
     JOIN orders o ON o.id=p.order_id
     WHERE o.customer_id=?
     ORDER BY p.created_at DESC"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);


/* DELIVERIES */

$stmt = $conn->prepare(
    "SELECT d.*, o.order_number,
            o.delivery_address, o.contact_number
     FROM deliveries d
     JOIN orders o ON o.id=d.order_id
     WHERE o.customer_id=?
     ORDER BY d.id DESC"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$deliveries = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);


/* SELECTED PRODUCT */

$selectedProduct = null;

if (isset($_GET["product"])) {

    $productId = (int)$_GET["product"];

    $stmt = $conn->prepare(
        "SELECT p.*, c.category_name
         FROM products p
         LEFT JOIN categories c ON c.id=p.category_id
         WHERE p.id=? AND p.status='Available'"
    );

    $stmt->bind_param("i", $productId);
    $stmt->execute();

    $selectedProduct = $stmt->get_result()->fetch_assoc();
}


/* SECTIONS */

$section = $_GET["section"] ?? "overview";

$allowedSections = [
    "overview",
    "profile",
    "browse",
    "details",
    "cart",
    "checkout",
    "history",
    "status",
    "proof",
    "tracking",
    "address",
    "delivery"
];

if (!in_array($section, $allowedSections, true)) {
    $section = "overview";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Customer Dashboard | Beauty Products</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #f7f1e9;
    color: #3d2b20;
}

.sidebar {
    width: 245px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #593d2b;
    color: white;
    padding: 20px 12px;
    overflow-y: auto;
}

.sidebar h2 {
    text-align: center;
    margin-bottom: 22px;
}

.sidebar a {
    display: block;
    padding: 12px;
    margin: 5px 0;
    border-radius: 6px;
    color: white;
    text-decoration: none;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #806047;
}

.logout {
    background: #9a4538;
    margin-top: 20px !important;
}

.main {
    margin-left: 245px;
    padding: 28px;
}

.header,
.panel,
.card {
    background: white;
    padding: 22px;
    border-radius: 10px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.header h1 {
    margin-bottom: 8px;
}

h2 {
    margin-bottom: 16px;
}

.cards,
.product-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 15px;
}

.card h3 {
    color: #805638;
    margin-bottom: 10px;
}

.notice {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 18px;
    font-weight: bold;
}

.success {
    background: #e4f5e7;
    color: #246b35;
    border: 1px solid #a8d5b0;
}

.error {
    background: #fce8e6;
    color: #a12622;
    border: 1px solid #e5aaa5;
}

.product {
    background: white;
    border: 1px solid #eee2d5;
    padding: 14px;
    border-radius: 9px;
}

.product img {
    width: 100%;
    height: 160px;
    object-fit: contain;
    background: #faf7f2;
    margin-bottom: 10px;
}

.price {
    color: #805638;
    font-weight: bold;
    margin: 8px 0;
}

input,
textarea,
select {
    width: 100%;
    padding: 10px;
    border: 1px solid #d8c8b9;
    border-radius: 6px;
    margin: 6px 0 12px;
}

button,
.btn {
    border: none;
    background: #805638;
    color: white;
    padding: 10px 14px;
    border-radius: 6px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
}

button:hover,
.btn:hover {
    background: #593d2b;
}

.secondary {
    background: #9b806a;
}

.danger {
    background: #9a4538;
}

.inline {
    display: inline-block;
}

table {
    width: 100%;
    border-collapse: collapse;
    background: white;
}

th,
td {
    padding: 11px;
    border-bottom: 1px solid #eee;
    text-align: left;
    font-size: 14px;
}

th {
    background: #f4ece3;
}

.table-wrap {
    overflow-x: auto;
}

.profile-picture {
    width: 120px;
    height: 120px;
    object-fit: cover;
    border-radius: 50%;
    border: 3px solid #d8c8b9;
    margin: 10px 0 15px;
}

@media(max-width:750px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 14px;
    }
}
</style>

</head>

<body>

<aside class="sidebar">

<h2>Customer Panel</h2>

<?php
$menus = [
    "overview" => "Dashboard",
    "profile" => "My Profile",
    "browse" => "Shop Products",
    "cart" => "Shopping Cart",
    "history" => "My Orders",
    "status" => "Payment History",
    "proof" => "Submit GCash Proof",
    "tracking" => "Track My Order",
    "address" => "My Delivery Address",
    "delivery" => "Delivery Information"
];

foreach ($menus as $key => $label):
?>

<a
    href="customer-dashboard.php?section=<?= e($key) ?>"
    class="<?= $section === $key ? 'active' : '' ?>"
>
    <?= e($label) ?>
</a>

<?php endforeach; ?>

<a class="logout" href="logout.php">Logout</a>

</aside>


<main class="main">

<div class="header">

<h1>Welcome, <?= e($firstName) ?>!</h1>

<p>Customer Dashboard | Username: <?= e($username) ?></p>

</div>


<?php if (!empty($message)): ?>

<div class="notice success">
    <?= e($message) ?>
</div>

<?php endif; ?>


<?php if (!empty($error)): ?>

<div class="notice error">
    <?= e($error) ?>
</div>

<?php endif; ?>


<?php if ($section === "overview"): ?>

<h2>My Dashboard</h2>

<div class="cards">

    <div class="card">
        <h3>Beauty Products</h3>
        <p><?= count($products) ?> available products.</p>
    </div>

    <div class="card">
        <h3>Shopping Cart</h3>
        <p><?= count($cartItems) ?> product types.</p>
        <p>Total: ₱<?= number_format($cartTotal, 2) ?></p>
    </div>

    <div class="card">
        <h3>My Orders</h3>
        <p><?= count($orders) ?> order records.</p>
    </div>

    <div class="card">
        <h3>Payment History</h3>
        <p><?= count($payments) ?> payment records.</p>
    </div>

</div>


<?php elseif ($section === "profile"): ?>

<div class="panel">

<h2>My Profile</h2>

<form method="POST" enctype="multipart/form-data">

<input type="hidden" name="action" value="save_profile">

<?php if (!empty($user["profile_picture"])): ?>

<p>Current Profile Picture</p>

<img
    src="<?= e("../BACK-END/" . $user["profile_picture"]) ?>"
    class="profile-picture"
    alt="Profile Picture"
>

<?php endif; ?>

<label>Upload Profile Picture</label>

<input
    type="file"
    name="profile_picture"
    accept="image/jpeg,image/png,image/webp"
>

<label>First Name</label>

<input
    name="first_name"
    required
    value="<?= e($user["first_name"] ?? "") ?>"
>

<label>Middle Name</label>

<input
    name="middle_name"
    value="<?= e($user["middle_name"] ?? "") ?>"
>

<label>Last Name</label>

<input
    name="last_name"
    required
    value="<?= e($user["last_name"] ?? "") ?>"
>

<label>Email Address</label>

<input
    type="email"
    name="email"
    required
    value="<?= e($user["email"] ?? "") ?>"
>

<label>Contact Number</label>

<input
    name="contact"
    maxlength="11"
    pattern="[0-9]{11}"
    required
    value="<?= e($user["contact"] ?? "") ?>"
>

<button type="submit">Save Changes</button>

</form>

</div>


<?php elseif ($section === "browse"): ?>

<div class="panel">

<h2>Shop Beauty Products</h2>

<form method="GET">

<input type="hidden" name="section" value="browse">

<label>Search Product</label>

<input
    name="q"
    placeholder="Enter product name"
    value="<?= e($search) ?>"
>

<label>Product Category</label>

<select name="category">

<option value="0">All Categories</option>

<?php foreach ($categories as $cat): ?>

<option
    value="<?= (int)$cat["id"] ?>"
    <?= $categoryFilter == (int)$cat["id"] ? "selected" : "" ?>
>
    <?= e($cat["category_name"]) ?>
</option>

<?php endforeach; ?>

</select>

<button type="submit">Search</button>

<a
    class="btn secondary"
    href="customer-dashboard.php?section=browse"
>
    Clear Search
</a>

</form>

</div>


<div class="product-grid">

<?php foreach ($products as $p): ?>

<div class="product">

<?php if (!empty($p["image"])): ?>

<img
    src="<?= e("../BACK-END/" . $p["image"]) ?>"
    alt="<?= e($p["product_name"]) ?>"
>

<?php endif; ?>

<h3><?= e($p["product_name"]) ?></h3>

<p><?= e($p["category_name"] ?? "Uncategorized") ?></p>

<p class="price">
    ₱<?= number_format((float)$p["price"], 2) ?>
</p>

<p>Available Stocks: <?= (int)$p["stock"] ?></p>

<p><?= e($p["description"] ?? "") ?></p>

<a
    class="btn secondary"
    href="customer-dashboard.php?section=details&product=<?= (int)$p["id"] ?>"
>
    View Details
</a>

<form method="POST">

<input type="hidden" name="action" value="add_cart">

<input
    type="hidden"
    name="product_id"
    value="<?= (int)$p["id"] ?>"
>

<label>Quantity</label>

<input
    type="number"
    name="quantity"
    min="1"
    max="<?= (int)$p["stock"] ?>"
    value="1"
>

<button type="submit">Add to Cart</button>

</form>

</div>

<?php endforeach; ?>


<?php if (!$products): ?>

<p>No available products found.</p>

<?php endif; ?>

</div>


<?php elseif ($section === "details"): ?>

<div class="panel">

<h2>Product Details and Prices</h2>

<?php if ($selectedProduct): ?>

<?php if (!empty($selectedProduct["image"])): ?>

<img
    src="<?= e("../BACK-END/" . $selectedProduct["image"]) ?>"
    style="width:220px;height:220px;object-fit:contain"
    alt="<?= e($selectedProduct["product_name"]) ?>"
>

<?php endif; ?>

<h3><?= e($selectedProduct["product_name"]) ?></h3>

<p>
    Category:
    <?= e($selectedProduct["category_name"] ?? "") ?>
</p>

<p><?= e($selectedProduct["description"] ?? "") ?></p>

<p class="price">
    ₱<?= number_format((float)$selectedProduct["price"], 2) ?>
</p>

<p>Available Quantity: <?= (int)$selectedProduct["stock"] ?></p>

<p>Availability: <?= e($selectedProduct["status"]) ?></p>

<form method="POST">

<input type="hidden" name="action" value="add_cart">

<input
    type="hidden"
    name="product_id"
    value="<?= (int)$selectedProduct["id"] ?>"
>

<label>Quantity</label>

<input
    type="number"
    name="quantity"
    min="1"
    max="<?= (int)$selectedProduct["stock"] ?>"
    value="1"
>

<button type="submit">Add to Cart</button>

</form>

<?php else: ?>

<p>Product not found or unavailable.</p>

<?php endif; ?>

</div>


<?php elseif ($section === "cart"): ?>

<div class="panel">

<h2>Shopping Cart</h2>

<?php if ($cartItems): ?>

<div class="table-wrap">

<table>

<tr>
    <th>Product</th>
    <th>Price</th>
    <th>Quantity</th>
    <th>Subtotal</th>
    <th>Action</th>
</tr>

<?php foreach ($cartItems as $item): ?>

<tr>

<td><?= e($item["product_name"]) ?></td>

<td>
    ₱<?= number_format((float)$item["price"], 2) ?>
</td>

<td>

<form method="POST" class="inline">

<input type="hidden" name="action" value="change_cart">

<input
    type="hidden"
    name="cart_id"
    value="<?= (int)$item["cart_id"] ?>"
>

<input type="hidden" name="change" value="-1">

<button class="secondary">−</button>

</form>

<?= (int)$item["quantity"] ?>

<form method="POST" class="inline">

<input type="hidden" name="action" value="change_cart">

<input
    type="hidden"
    name="cart_id"
    value="<?= (int)$item["cart_id"] ?>"
>

<input type="hidden" name="change" value="1">

<button class="secondary">+</button>

</form>

</td>

<td>
    ₱<?= number_format((float)$item["subtotal"], 2) ?>
</td>

<td>

<form method="POST">

<input type="hidden" name="action" value="remove_cart">

<input
    type="hidden"
    name="cart_id"
    value="<?= (int)$item["cart_id"] ?>"
>

<button class="danger">Remove</button>

</form>

</td>

</tr>

<?php endforeach; ?>

</table>

</div>

<h3 style="margin:18px 0">
    Total Amount: ₱<?= number_format($cartTotal, 2) ?>
</h3>

<a class="btn" href="customer-dashboard.php?section=checkout">
    Proceed to Checkout
</a>

<?php else: ?>

<p>Your shopping cart is empty.</p>

<?php endif; ?>

</div>


<?php elseif ($section === "checkout"): ?>

<div class="panel">

<h2>Place Order</h2>

<p>
    Total Amount:
    ₱<?= number_format($cartTotal, 2) ?>
</p>

<p>
    Delivery Address:
    <?= e($user["address"] ?? "No address saved") ?>
</p>

<p>
    Contact Number:
    <?= e($user["contact"] ?? "No contact number") ?>
</p>

<form method="POST">

<input type="hidden" name="action" value="place_order">

<label>Order Notes</label>

<textarea
    name="order_notes"
    placeholder="Optional order notes"
></textarea>

<label>Payment Method</label>

<select name="payment_method" required>

<option value="">Select Payment Method</option>

<option value="GCash">GCash</option>

<option value="COD">Cash on Delivery (COD)</option>

</select>

<button type="submit">Confirm Order</button>

</form>

</div>


<?php elseif ($section === "history"): ?>

<div class="panel">

<h2>My Orders / Order History</h2>

<div class="table-wrap">

<table>

<tr>
    <th>Order Number</th>
    <th>Date</th>
    <th>Total</th>
    <th>Payment</th>
    <th>Payment Status</th>
    <th>Order Status</th>
    <th>Action</th>
</tr>

<?php foreach ($orders as $o): ?>

<tr>

<td><?= e($o["order_number"]) ?></td>

<td><?= e($o["created_at"]) ?></td>

<td>
    ₱<?= number_format((float)$o["total_amount"], 2) ?>
</td>

<td><?= e($o["payment_method"]) ?></td>

<td><?= e($o["payment_status"]) ?></td>

<td><?= e($o["order_status"]) ?></td>

<td>

<?php if ($o["order_status"] === "Pending"): ?>

<form method="POST">

<input type="hidden" name="action" value="cancel_order">

<input
    type="hidden"
    name="order_id"
    value="<?= (int)$o["id"] ?>"
>

<button class="danger">Cancel Order</button>

</form>

<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

</table>

</div>

</div>


<?php elseif ($section === "status"): ?>

<div class="panel">

<h2>Payment History and Status</h2>

<div class="table-wrap">

<table>

<tr>
    <th>Payment ID</th>
    <th>Order</th>
    <th>Method</th>
    <th>GCash Account Name</th>
    <th>Reference Number</th>
    <th>Amount</th>
    <th>Date</th>
    <th>Status</th>
</tr>

<?php foreach ($payments as $pay): ?>

<tr>

<td><?= (int)$pay["id"] ?></td>

<td><?= e($pay["order_number"]) ?></td>

<td><?= e($pay["payment_method"]) ?></td>

<td><?= e($pay["gcash_account_name"] ?? "—") ?></td>

<td><?= e($pay["reference_number"] ?? "—") ?></td>

<td>
    ₱<?= number_format((float)$pay["amount"], 2) ?>
</td>

<td><?= e($pay["created_at"]) ?></td>

<td><?= e($pay["payment_status"]) ?></td>

</tr>

<?php endforeach; ?>

</table>

</div>

</div>



<?php elseif ($section === "proof"): ?>

<?php
$selectedOrderId = (int)($_GET["order_id"] ?? 0);

$pendingGcashOrders = [];

foreach ($orders as $o) {
    if (
        $o["payment_method"] === "GCash" &&
        $o["payment_status"] === "Pending"
    ) {
        $pendingGcashOrders[] = $o;
    }
}

$selectedGcashOrder = null;

foreach ($pendingGcashOrders as $o) {
    if ((int)$o["id"] === $selectedOrderId) {
        $selectedGcashOrder = $o;
        break;
    }
}

if (!$selectedGcashOrder && !empty($pendingGcashOrders)) {
    $selectedGcashOrder = $pendingGcashOrders[0];
}
?>

<div class="panel">

<h2>GCash Payment</h2>

<?php if ($selectedGcashOrder): ?>

<div style="background:#f7f1e9;padding:20px;border-radius:10px;margin-bottom:20px;">

<h3>Send Your Payment To:</h3>

<p style="margin-top:12px;">GCash Account Name</p>

<h3><?= e($gcashAccountName) ?></h3>

<p style="margin-top:12px;">GCash Number</p>

<h2 style="color:#16834a;">
<?= e($gcashNumber) ?>
</h2>

<hr style="margin:15px 0;border:1px solid #ddd;">

<p>Order Number:</p>

<strong><?= e($selectedGcashOrder["order_number"]) ?></strong>

<p style="margin-top:12px;">Exact Amount to Pay:</p>

<h1 style="color:#16834a;">
₱<?= number_format((float)$selectedGcashOrder["total_amount"], 2) ?>
</h1>

<p style="margin-top:12px;color:#805638;">
Please check the account name and number before sending your payment.
</p>

</div>

<h3>Payment Instructions</h3>

<ol style="padding-left:22px;line-height:2;margin-bottom:20px;">
<li>Open your GCash application.</li>
<li>Select Send Money.</li>
<li>Enter the GCash number shown above.</li>
<li>Check the recipient name.</li>
<li>Enter the exact amount of your order.</li>
<li>Confirm your payment.</li>
<li>Save your transaction receipt.</li>
</ol>

<form method="POST" enctype="multipart/form-data">

<input type="hidden" name="action" value="submit_proof">

<input
    type="hidden"
    name="order_id"
    value="<?= (int)$selectedGcashOrder["id"] ?>"
>

<label>GCash Account Name Used</label>

<input
    type="text"
    name="gcash_account_name"
    placeholder="Enter your GCash account name"
    required
>

<label>GCash Reference Number</label>

<input
    type="text"
    name="reference_number"
    placeholder="Enter reference number"
    required
>

<label>Amount Paid</label>

<input
    type="number"
    name="amount"
    min="0.01"
    step="0.01"
    value="<?= e($selectedGcashOrder["total_amount"]) ?>"
    required
>

<label>Upload GCash Receipt Screenshot</label>

<input
    type="file"
    name="proof_image"
    accept="image/jpeg,image/png,image/webp"
    required
>

<button type="submit">Submit Payment Proof</button>

</form>

<p style="margin-top:15px;color:#805638;">
Your payment will remain Pending until the Staff verifies your transaction.
</p>

<?php else: ?>

<p>You have no pending GCash payments.</p>

<a class="btn" href="customer-dashboard.php?section=history">
View My Orders
</a>

<?php endif; ?>

</div>

<?php elseif ($section === "tracking"): ?>


<div class="panel">

<h2>Submit GCash Payment Proof</h2>

<form method="POST" enctype="multipart/form-data">

<input type="hidden" name="action" value="submit_proof">

<label>Select GCash Order</label>

<select name="order_id" required>

<option value="">Select GCash Order</option>

<?php foreach ($orders as $o): ?>

<?php if (
    $o["payment_method"] === "GCash" &&
    $o["payment_status"] === "Pending"
): ?>

<option value="<?= (int)$o["id"] ?>">

<?= e($o["order_number"]) ?> —
₱<?= number_format((float)$o["total_amount"], 2) ?>

</option>

<?php endif; ?>

<?php endforeach; ?>

</select>

<label>GCash Account Name</label>

<input
    type="text"
    name="gcash_account_name"
    placeholder="Enter GCash account name"
    required
>

<label>GCash Reference Number</label>

<input
    type="text"
    name="reference_number"
    placeholder="Enter reference number"
    required
>

<label>Amount Paid</label>

<input
    type="number"
    name="amount"
    min="0.01"
    step="0.01"
    placeholder="Enter amount paid"
    required
>

<label>Upload Payment Screenshot</label>

<input
    type="file"
    name="proof_image"
    accept="image/jpeg,image/png,image/webp"
    required
>

<button type="submit">Submit Payment Proof</button>

</form>

</div>


<?php elseif ($section === "tracking"): ?>

<div class="panel">

<h2>Track My Order</h2>

<div class="table-wrap">

<table>

<tr>
    <th>Order Number</th>
    <th>Order Date</th>
    <th>Order Status</th>
</tr>

<?php foreach ($orders as $o): ?>

<tr>

<td><?= e($o["order_number"]) ?></td>

<td><?= e($o["created_at"]) ?></td>

<td><?= e($o["order_status"]) ?></td>

</tr>

<?php endforeach; ?>

</table>

</div>

</div>


<?php elseif ($section === "address"): ?>

<div class="panel">

<h2>My Delivery Address</h2>

<form method="POST">

<input type="hidden" name="action" value="save_address">

<label>Contact Number</label>

<input
    name="contact"
    maxlength="11"
    pattern="[0-9]{11}"
    required
    value="<?= e($user["contact"] ?? "") ?>"
>

<label>House Number</label>

<input
    name="house_number"
    placeholder="Enter house number"
    required
    value="<?= e($user["house_number"] ?? "") ?>"
>

<label>Street</label>

<input
    name="street"
    placeholder="Enter street"
    required
    value="<?= e($user["street"] ?? "") ?>"
>

<label>Barangay</label>

<input
    name="barangay"
    placeholder="Enter barangay"
    required
    value="<?= e($user["barangay"] ?? "") ?>"
>

<label>Municipality</label>

<input
    name="municipality"
    placeholder="Enter municipality"
    required
    value="<?= e($user["municipality"] ?? "") ?>"
>

<label>Province</label>

<input
    name="province"
    placeholder="Enter province"
    required
    value="<?= e($user["province"] ?? "") ?>"
>

<label>ZIP Code</label>

<input
    name="zip_code"
    placeholder="Enter ZIP code"
    required
    value="<?= e($user["zip_code"] ?? "") ?>"
>

<button type="submit">Save Address</button>

</form>

</div>


<?php elseif ($section === "delivery"): ?>

<div class="panel">

<h2>Delivery Information</h2>

<div class="table-wrap">

<table>

<tr>
    <th>Order Number</th>
    <th>Recipient</th>
    <th>Contact</th>
    <th>Delivery Address</th>
    <th>Delivery Date</th>
    <th>Delivery Status</th>
    <th>Delivery Remarks</th>
</tr>

<?php foreach ($deliveries as $d): ?>

<tr>

<td><?= e($d["order_number"]) ?></td>

<td>
    <?= e($user["first_name"] . " " . $user["last_name"]) ?>
</td>

<td><?= e($d["contact_number"]) ?></td>

<td><?= e($d["delivery_address"]) ?></td>

<td>
    <?= e($d["delivery_date"] ?? "Not scheduled") ?>
</td>

<td><?= e($d["delivery_status"]) ?></td>

<td>
    <?= e($d["delivery_remarks"] ?? "No remarks yet") ?>
</td>

</tr>

<?php endforeach; ?>

</table>

</div>

<?php if (!$deliveries): ?>

<p>No delivery information available yet.</p>

<?php endif; ?>

</div>

<?php endif; ?>

</main>

</body>
</html>