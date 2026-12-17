
<?php
session_start();
require_once "db.php";

if (
    !isset($_SESSION["user_id"]) ||
    strtolower(trim($_SESSION["role"] ?? "")) !== "staff"
) {
    header("Location: ../FRONT-END/login.html");
    exit;
}

$staffId = (int) $_SESSION["user_id"];
$message = "";
$error = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function logActivity($conn, $userId, $activity) {
    $stmt = $conn->prepare(
        "INSERT INTO activity_logs (user_id, activity) VALUES (?, ?)"
    );
    $stmt->bind_param("is", $userId, $activity);
    $stmt->execute();
    $stmt->close();
}

function uploadProductImage($field) {
    if (
        !isset($_FILES[$field]) ||
        $_FILES[$field]["error"] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($_FILES[$field]["error"] !== UPLOAD_ERR_OK) {
        throw new Exception("Image upload failed.");
    }

    if ($_FILES[$field]["size"] > 5 * 1024 * 1024) {
        throw new Exception("Image must not exceed 5MB.");
    }

    $info = getimagesize($_FILES[$field]["tmp_name"]);

    if (!$info) {
        throw new Exception("Please upload a valid image.");
    }

    $allowed = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    $mime = $info["mime"];

    if (!isset($allowed[$mime])) {
        throw new Exception("Only JPG, PNG, and WEBP images are allowed.");
    }

    $folder = __DIR__ . "/uploads/products/";

    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . "." . $allowed[$mime];

    if (!move_uploaded_file($_FILES[$field]["tmp_name"], $folder . $filename)) {
        throw new Exception("Unable to save the image.");
    }

    return "uploads/products/" . $filename;
}

function redirectPage($section = "overview", $status = "success") {
    header("Location: staff-dashboard.php?section=" . urlencode($section) . "&status=" . urlencode($status));
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    try {

        // ADD PRODUCT
        if ($action === "add_product") {
            $name = trim($_POST["product_name"] ?? "");
            $category = (int)($_POST["category_id"] ?? 0);
            $description = trim($_POST["description"] ?? "");
            $price = (float)($_POST["price"] ?? 0);
            $stock = (int)($_POST["stock"] ?? 0);
            $image = uploadProductImage("image");

            if ($name === "" || $price <= 0 || $stock < 0) {
                throw new Exception("Please enter valid product information.");
            }

            $stmt = $conn->prepare(
                "INSERT INTO products
                (category_id, product_name, description, price, stock, image)
                VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("issdis", $category, $name, $description, $price, $stock, $image);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Added product: " . $name);
            redirectPage("products", "add_product");
            redirectPage("update", "update_product");
            redirectPage("images", "update_image");
            redirectPage("prices", "update_price");
            redirectPage("stocks", "update_stock");
            redirectPage("availability", "update_availability");
            redirectPage("products", "delete_product");
            redirectPage("orderstatus", "update_order");
            redirectPage("assign", "assign_delivery");
            redirectPage("monitor", "update_delivery");
            redirectPage("gcash", "verify_payment");
            redirectPage("profile", "update_profile");
        }

        // UPDATE PRODUCT INFORMATION
        if ($action === "update_product") {
            $id = (int)$_POST["product_id"];
            $name = trim($_POST["product_name"] ?? "");
            $category = (int)($_POST["category_id"] ?? 0);
            $description = trim($_POST["description"] ?? "");

            $stmt = $conn->prepare(
                "UPDATE products SET category_id=?, product_name=?, description=? WHERE id=?"
            );
            $stmt->bind_param("issi", $category, $name, $description, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Updated product information ID: " . $id);
            redirectPage("update");
        }

        // UPDATE PRODUCT IMAGE
        if ($action === "update_image") {
            $id = (int)$_POST["product_id"];
            $image = uploadProductImage("image");

            if (!$image) {
                throw new Exception("Please select an image.");
            }

            $stmt = $conn->prepare("UPDATE products SET image=? WHERE id=?");
            $stmt->bind_param("si", $image, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Updated product image ID: " . $id);
            redirectPage("images");
        }

        // UPDATE PRICE
        if ($action === "update_price") {
            $id = (int)$_POST["product_id"];
            $price = (float)$_POST["price"];

            if ($price <= 0) {
                throw new Exception("Price must be greater than zero.");
            }

            $stmt = $conn->prepare("UPDATE products SET price=? WHERE id=?");
            $stmt->bind_param("di", $price, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Updated product price ID: " . $id);
            redirectPage("prices");
        }

        // UPDATE STOCK
        if ($action === "update_stock") {
            $id = (int)$_POST["product_id"];
            $stock = (int)$_POST["stock"];

            if ($stock < 0) {
                throw new Exception("Stock cannot be negative.");
            }

            $status = $stock > 0 ? "Available" : "Unavailable";

            $stmt = $conn->prepare(
                "UPDATE products SET stock=?, status=? WHERE id=?"
            );
            $stmt->bind_param("isi", $stock, $status, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Updated stock for product ID: " . $id);
            redirectPage("stocks");
        }

        // PRODUCT AVAILABILITY
        if ($action === "update_availability") {
            $id = (int)$_POST["product_id"];
            $status = $_POST["status"] ?? "Unavailable";

            if (!in_array($status, ["Available", "Unavailable"], true)) {
                throw new Exception("Invalid availability status.");
            }

            $stmt = $conn->prepare("UPDATE products SET status=? WHERE id=?");
            $stmt->bind_param("si", $status, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Changed product availability ID: " . $id);
            redirectPage("availability");
        }

        // DELETE PRODUCT
        if ($action === "delete_product") {
            $id = (int)$_POST["product_id"];

            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS total FROM order_items WHERE product_id=?"
            );
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $used = $stmt->get_result()->fetch_assoc()["total"];
            $stmt->close();

            if ($used > 0) {
                throw new Exception("This product is already included in an order. Set it to Unavailable instead.");
            }

            $stmt = $conn->prepare("DELETE FROM products WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Deleted product ID: " . $id);
            redirectPage("products");
        }

        // UPDATE ORDER STATUS
        if ($action === "update_order") {
            $id = (int)$_POST["order_id"];
            $status = $_POST["order_status"] ?? "";

            $allowed = ["Pending", "Processing", "Completed", "Cancelled"];

            if (!in_array($status, $allowed, true)) {
                throw new Exception("Invalid order status.");
            }

            $stmt = $conn->prepare("UPDATE orders SET order_status=? WHERE id=?");
            $stmt->bind_param("si", $status, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Updated order status ID: " . $id);
            redirectPage("orderstatus");
        }

        // VERIFY PAYMENT
        if ($action === "verify_payment") {
            $id = (int)$_POST["payment_id"];
            $status = $_POST["payment_status"] ?? "";

            if (!in_array($status, ["Confirmed", "Rejected"], true)) {
                throw new Exception("Invalid payment status.");
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT order_id FROM payments WHERE id=? FOR UPDATE"
            );
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $payment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$payment) {
                throw new Exception("Payment record not found.");
            }

            $orderId = (int)$payment["order_id"];

            $stmt = $conn->prepare(
                "UPDATE payments SET payment_status=?, verified_by=? WHERE id=?"
            );
            $stmt->bind_param("sii", $status, $staffId, $id);
            $stmt->execute();
            $stmt->close();

            $orderPayment = $status === "Confirmed" ? "Paid" : "Rejected";

            $stmt = $conn->prepare(
                "UPDATE orders SET payment_status=? WHERE id=?"
            );
            $stmt->bind_param("si", $orderPayment, $orderId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            logActivity($conn, $staffId, "Verified payment ID: " . $id . " as " . $status);
            redirectPage("gcash");
        }

        // ASSIGN ORDER FOR DELIVERY
        if ($action === "assign_delivery") {
            $orderId = (int)$_POST["order_id"];

            $stmt = $conn->prepare("SELECT id FROM orders WHERE id=?");
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if (!$exists) {
                throw new Exception("Order not found.");
            }

            $stmt = $conn->prepare(
                "SELECT id FROM deliveries WHERE order_id=? LIMIT 1"
            );
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $delivery = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($delivery) {
                throw new Exception("This order already has a delivery record.");
            }

            $stmt = $conn->prepare(
                "INSERT INTO deliveries (order_id) VALUES (?)"
            );
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Assigned order for delivery: " . $orderId);
            redirectPage("assign");
        }

        // UPDATE DELIVERY STATUS
        if ($action === "update_delivery") {
            $id = (int)$_POST["delivery_id"];
            $status = $_POST["delivery_status"] ?? "";

            $allowed = ["Preparing Order", "Out for Delivery", "Delivered"];

            if (!in_array($status, $allowed, true)) {
                throw new Exception("Invalid delivery status.");
            }

            $date = $status === "Delivered" ? date("Y-m-d H:i:s") : null;

            $stmt = $conn->prepare(
                "UPDATE deliveries SET delivery_status=?, delivery_date=? WHERE id=?"
            );
            $stmt->bind_param("ssi", $status, $date, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $staffId, "Updated delivery ID: " . $id . " to " . $status);
            redirectPage("monitor");
        }

        // UPDATE PROFILE
        if ($action === "update_profile") {
            $first = trim($_POST["first_name"] ?? "");
            $middle = trim($_POST["middle_name"] ?? "");
            $last = trim($_POST["last_name"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $contact = trim($_POST["contact"] ?? "");
            $address = trim($_POST["address"] ?? "");

            if ($first === "" || $last === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Please enter a valid name and email.");
            }

            if ($contact !== "" && !preg_match("/^[0-9]{11}$/", $contact)) {
                throw new Exception("Contact number must contain exactly 11 digits.");
            }

            $stmt = $conn->prepare(
                "UPDATE users SET first_name=?, middle_name=?, last_name=?, email=?, contact=?, address=? WHERE id=?"
            );
            $stmt->bind_param("ssssssi", $first, $middle, $last, $email, $contact, $address, $staffId);
            $stmt->execute();
            $stmt->close();

            $_SESSION["first_name"] = $first;

            logActivity($conn, $staffId, "Updated staff profile.");
            redirectPage("profile");
        }

    } catch (Throwable $ex) {
        if ($conn->errno) {
            try {
                $conn->rollback();
            } catch (Throwable $ignored) {
            }
        }
        $error = $ex->getMessage();
    }
}

// FLASH MESSAGE
$messages = [
    "add_product" => "Product successfully added!",
    "update_product" => "Product information successfully updated!",
    "update_image" => "Product image successfully uploaded!",
    "update_price" => "Product price successfully updated!",
    "update_stock" => "Product stock successfully updated!",
    "update_availability" => "Product availability successfully changed!",
    "delete_product" => "Product successfully deleted!",
    "update_order" => "Order status successfully updated!",
    "assign_delivery" => "Order successfully assigned for delivery!",
    "update_delivery" => "Delivery status successfully updated!",
    "verify_payment" => "GCash payment successfully verified!",
    "update_profile" => "Staff profile successfully updated!"
];

if (isset($_GET["status"])) {
    $message = $messages[$_GET["status"]] ?? "";
}

// STAFF INFORMATION
$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $staffId);
$stmt->execute();
$staff = $stmt->get_result()->fetch_assoc();
$stmt->close();

$firstName = $staff["first_name"] ?? "Staff";
$username = $staff["username"] ?? "";

// DASHBOARD COUNTS
$counts = [];
$queries = [
    "products" => "SELECT COUNT(*) AS total FROM products",
    "customers" => "SELECT COUNT(*) AS total FROM users WHERE role='customer'",
    "orders" => "SELECT COUNT(*) AS total FROM orders",
    "pending" => "SELECT COUNT(*) AS total FROM orders WHERE order_status='Pending'",
    "payments" => "SELECT COUNT(*) AS total FROM payments WHERE payment_status='Pending'",
    "deliveries" => "SELECT COUNT(*) AS total FROM deliveries WHERE delivery_status!='Delivered'"
];

foreach ($queries as $key => $sql) {
    $counts[$key] = $conn->query($sql)->fetch_assoc()["total"];
}

$sales = $conn->query(
    "SELECT COALESCE(SUM(total_amount),0) AS total FROM orders WHERE payment_status='Paid'"
)->fetch_assoc()["total"];

// DATA
$categories = $conn->query("SELECT * FROM categories ORDER BY category_name");
$products = $conn->query(
    "SELECT p.*, c.category_name FROM products p
     LEFT JOIN categories c ON p.category_id=c.id ORDER BY p.id DESC"
);

$orders = $conn->query(
    "SELECT o.*, u.first_name, u.last_name
     FROM orders o JOIN users u ON o.customer_id=u.id
     ORDER BY o.created_at DESC"
);

$payments = $conn->query(
    "SELECT p.*, o.order_number, u.first_name, u.last_name
     FROM payments p
     JOIN orders o ON p.order_id=o.id
     JOIN users u ON o.customer_id=u.id
     ORDER BY p.created_at DESC"
);

$deliveries = $conn->query(
    "SELECT d.*, o.order_number, o.delivery_address, o.contact_number,
     u.first_name, u.last_name
     FROM deliveries d
     JOIN orders o ON d.order_id=o.id
     JOIN users u ON o.customer_id=u.id
     ORDER BY d.id DESC"
);

$allOrders = $conn->query(
    "SELECT id, order_number FROM orders ORDER BY id DESC"
);

$transactions = $conn->query(
    "SELECT p.*, o.order_number, u.first_name, u.last_name
     FROM payments p
     JOIN orders o ON p.order_id=o.id
     JOIN users u ON o.customer_id=u.id
     ORDER BY p.created_at DESC"
);

$activities = $conn->query(
    "SELECT a.*, u.username FROM activity_logs a
     LEFT JOIN users u ON a.user_id=u.id
     ORDER BY a.created_at DESC LIMIT 20"
);

$section = $_GET["section"] ?? "overview";
$allowedSections = [
    "overview", "products", "update", "images", "prices", "stocks",
    "availability", "orders", "process", "orderstatus", "transactions",
    "deliverydetails", "assign", "monitor", "deliverystatus",
    "deliveryrecords", "gcash", "payments", "profile"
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
<title>Staff Dashboard | Beauty Products</title>

<style>
*{box-sizing:border-box;margin:0;padding:0;font-family:Arial,sans-serif}
body{background:#f7f1e9;color:#3d2b20}
.sidebar{width:250px;height:100vh;position:fixed;top:0;left:0;background:#593d2b;color:white;padding:20px 12px;overflow-y:auto}
.sidebar h2{text-align:center;margin-bottom:25px;font-size:22px}
.sidebar button{display:block;width:100%;padding:13px;margin:5px 0;border:0;border-radius:6px;background:transparent;color:white;text-align:left;cursor:pointer;font-size:14px}
.sidebar button:hover,.sidebar button.active{background:#806047}
.logout{background:#9a4538!important;margin-top:20px!important}
.main{margin-left:250px;padding:30px}
.header,.panel,.card{background:white;padding:22px;border-radius:10px;margin-bottom:20px;box-shadow:0 3px 12px rgba(0,0,0,.05)}
.header h1{margin-bottom:10px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:15px;margin-top:18px}
.card h3{margin-bottom:12px;color:#805638}
.card strong{font-size:27px}
.section[hidden]{display:none}
.panel h2{margin-bottom:18px}
form{margin:12px 0}
input,select,textarea{width:100%;padding:10px;margin:6px 0 13px;border:1px solid #d6c5b5;border-radius:5px}
textarea{min-height:80px}
button,.btn{background:#684a34;color:white;padding:10px 14px;border:0;border-radius:5px;cursor:pointer;text-decoration:none;display:inline-block}
button:hover,.btn:hover{background:#806047}
.danger{background:#9a4538}
.success{background:#e7f5e8;color:#25652c;padding:12px;margin-bottom:15px;border-radius:5px}
.error{background:#ffe8e5;color:#9a2c20;padding:12px;margin-bottom:15px;border-radius:5px}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:650px;margin-top:12px}
th,td{padding:11px;border-bottom:1px solid #eee;text-align:left;font-size:14px;vertical-align:middle}
th{background:#f1e7dc;color:#593d2b}
td img{width:60px;height:60px;object-fit:cover;border-radius:5px}
.inline-form{display:flex;gap:6px;align-items:center}
.inline-form select{min-width:140px;margin:0}
.inline-form button{white-space:nowrap}
.small{font-size:12px;color:#777}
@media(max-width:700px){.sidebar{position:relative;width:100%;height:auto}.main{margin:0;padding:15px}}
</style>
</head>

<body>

<aside class="sidebar">
<h2>Staff Panel</h2>

<?php
$menus = [
"overview"=>"Dashboard Overview",
"products"=>"Add Beauty Products",
"update"=>"Update Product Information",
"images"=>"Upload Product Images",
"prices"=>"Update Product Prices",
"stocks"=>"Manage Product Stocks",
"availability"=>"Check Product Availability",
"orders"=>"View Customer Orders",
"process"=>"Process Customer Orders",
"orderstatus"=>"Update Order Status",
"transactions"=>"View Transaction Records",
"deliverydetails"=>"Manage Delivery Details",
"assign"=>"Assign Orders for Delivery",
"monitor"=>"Monitor Deliveries",
"deliverystatus"=>"Update Delivery Status",
"deliveryrecords"=>"Manage Delivery Records",
"gcash"=>"Verify GCash Payments",
"payments"=>"Manage Payment Records",
"profile"=>"My Profile"
];

foreach ($menus as $key=>$label):
?>
<button class="<?= $section===$key ? 'active':'' ?>"
onclick="showSection('<?= $key ?>',this)">
<?= e($label) ?>
</button>
<?php endforeach; ?>

<button class="logout" onclick="location.href='logout.php'">Logout</button>
</aside>

<main class="main">

<<div class="header">
    <h1>Welcome, <?= e($firstName) ?>!</h1>
    <p>Staff Dashboard | Username: <?= e($username) ?></p>
</div>

<?php if (!empty($message)): ?>
    <div class="success">
        <?= e($message) ?>
    </div>
<?php endif; ?>

<?php if (!empty($error)): ?>
    <div class="error">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<!-- OVERVIEW -->
<section id="overview" class="section panel" <?= $section!=="overview"?"hidden":"" ?>>
<h2>Dashboard Overview</h2>
<div class="cards">
<div class="card"><h3>Beauty Products</h3><strong><?= $counts["products"] ?></strong></div>
<div class="card"><h3>Customers</h3><strong><?= $counts["customers"] ?></strong></div>
<div class="card"><h3>Customer Orders</h3><strong><?= $counts["orders"] ?></strong></div>
<div class="card"><h3>Pending Orders</h3><strong><?= $counts["pending"] ?></strong></div>
<div class="card"><h3>Pending Payments</h3><strong><?= $counts["payments"] ?></strong></div>
<div class="card"><h3>Ongoing Deliveries</h3><strong><?= $counts["deliveries"] ?></strong></div>
<div class="card"><h3>Paid Sales</h3><strong>₱<?= number_format((float)$sales,2) ?></strong></div>
</div>

<h2 style="margin-top:25px">Recent Staff Activities</h2>
<div class="table-wrap"><table>
<tr><th>Staff</th><th>Activity</th><th>Date</th></tr>
<?php while($a=$activities->fetch_assoc()): ?>
<tr><td><?= e($a["username"] ?? "Unknown") ?></td><td><?= e($a["activity"]) ?></td><td><?= e($a["created_at"]) ?></td></tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- ADD PRODUCTS -->
<section id="products" class="section panel" <?= $section!=="products"?"hidden":"" ?>>
<h2>Add Beauty Products</h2>
<form method="POST" enctype="multipart/form-data">
<input type="hidden" name="action" value="add_product">
<label>Product Name</label><input name="product_name" required>
<label>Category</label>
<select name="category_id" required>
<option value="">Select Category</option>
<?php while($c=$categories->fetch_assoc()): ?>
<option value="<?= $c["id"] ?>"><?= e($c["category_name"]) ?></option>
<?php endwhile; ?>
</select>
<label>Description</label><textarea name="description"></textarea>
<label>Price</label><input type="number" name="price" min="0.01" step="0.01" required>
<label>Stock</label><input type="number" name="stock" min="0" required>
<label>Product Image</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp">
<button type="submit">Add Product</button>
</form>
</section>

<!-- UPDATE PRODUCT INFORMATION -->
<section id="update" class="section panel" <?= $section!=="update"?"hidden":"" ?>>
<h2>Update Product Information</h2>
<div class="table-wrap"><table>
<tr><th>Product</th><th>Category</th><th>Description</th><th>Update</th></tr>
<?php
$r=$conn->query("SELECT * FROM products ORDER BY id DESC");
while($p=$r->fetch_assoc()):
?>
<tr>
<td><?= e($p["product_name"]) ?></td>
<td>
<form method="POST">
<input type="hidden" name="action" value="update_product">
<input type="hidden" name="product_id" value="<?= $p["id"] ?>">
<select name="category_id">
<?php
$cats=$conn->query("SELECT * FROM categories");
while($c=$cats->fetch_assoc()):
?>
<option value="<?= $c["id"] ?>" <?= $c["id"]==$p["category_id"]?"selected":"" ?>><?= e($c["category_name"]) ?></option>
<?php endwhile; ?>
</select>
</td>
<td>
<input name="product_name" value="<?= e($p["product_name"]) ?>" required>
<textarea name="description"><?= e($p["description"]) ?></textarea>
</td>
<td><button>Save Changes</button></form></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- IMAGES -->
<section id="images" class="section panel" <?= $section!=="images"?"hidden":"" ?>>
<h2>Upload Product Images</h2>
<div class="table-wrap"><table>
<tr><th>Product</th><th>Current Image</th><th>New Image</th></tr>
<?php
$r=$conn->query("SELECT * FROM products ORDER BY id DESC");
while($p=$r->fetch_assoc()):
?>
<tr>
<td><?= e($p["product_name"]) ?></td>
<td><?php if($p["image"]): ?><img src="<?= e($p["image"]) ?>" alt="Product"><?php else: ?>No image<?php endif; ?></td>
<td>
<form method="POST" enctype="multipart/form-data">
<input type="hidden" name="action" value="update_image">
<input type="hidden" name="product_id" value="<?= $p["id"] ?>">
<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
<button>Upload</button>
</form>
</td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- PRICES -->
<section id="prices" class="section panel" <?= $section!=="prices"?"hidden":"" ?>>
<h2>Update Product Prices</h2>
<div class="table-wrap"><table>
<tr><th>Product</th><th>Current Price</th><th>New Price</th></tr>
<?php
$r=$conn->query("SELECT * FROM products ORDER BY product_name");
while($p=$r->fetch_assoc()):
?>
<tr><td><?= e($p["product_name"]) ?></td><td>₱<?= number_format($p["price"],2) ?></td>
<td><form method="POST" class="inline-form">
<input type="hidden" name="action" value="update_price">
<input type="hidden" name="product_id" value="<?= $p["id"] ?>">
<input type="number" name="price" min="0.01" step="0.01" value="<?= e($p["price"]) ?>" required>
<button>Save</button></form></td></tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- STOCKS -->
<section id="stocks" class="section panel" <?= $section!=="stocks"?"hidden":"" ?>>
<h2>Manage Product Stocks</h2>
<div class="table-wrap"><table>
<tr><th>Product</th><th>Current Stock</th><th>New Stock</th></tr>
<?php
$r=$conn->query("SELECT * FROM products ORDER BY product_name");
while($p=$r->fetch_assoc()):
?>
<tr><td><?= e($p["product_name"]) ?></td><td><?= $p["stock"] ?></td>
<td><form method="POST" class="inline-form">
<input type="hidden" name="action" value="update_stock">
<input type="hidden" name="product_id" value="<?= $p["id"] ?>">
<input type="number" name="stock" min="0" value="<?= $p["stock"] ?>" required>
<button>Update Stock</button></form></td></tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- AVAILABILITY -->
<section id="availability" class="section panel" <?= $section!=="availability"?"hidden":"" ?>>
<h2>Check Product Availability</h2>
<div class="table-wrap"><table>
<tr><th>Product</th><th>Stock</th><th>Status</th><th>Change Status</th></tr>
<?php
$r=$conn->query("SELECT * FROM products ORDER BY product_name");
while($p=$r->fetch_assoc()):
?>
<tr><td><?= e($p["product_name"]) ?></td><td><?= $p["stock"] ?></td><td><?= e($p["status"]) ?></td>
<td><form method="POST" class="inline-form">
<input type="hidden" name="action" value="update_availability">
<input type="hidden" name="product_id" value="<?= $p["id"] ?>">
<select name="status">
<option <?= $p["status"]==="Available"?"selected":"" ?>>Available</option>
<option <?= $p["status"]==="Unavailable"?"selected":"" ?>>Unavailable</option>
</select><button>Save</button></form></td></tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- CUSTOMER ORDERS -->
<section id="orders" class="section panel" <?= $section!=="orders"?"hidden":"" ?>>
<h2>View Customer Orders</h2>
<div class="table-wrap"><table>
<tr><th>Order Number</th><th>Customer</th><th>Total</th><th>Payment</th><th>Order Status</th><th>Date</th></tr>
<?php while($o=$orders->fetch_assoc()): ?>
<tr>
<td><?= e($o["order_number"]) ?></td>
<td><?= e($o["first_name"]." ".$o["last_name"]) ?></td>
<td>₱<?= number_format($o["total_amount"],2) ?></td>
<td><?= e($o["payment_status"]) ?> (<?= e($o["payment_method"]) ?>)</td>
<td><?= e($o["order_status"]) ?></td>
<td><?= e($o["created_at"]) ?></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- PROCESS ORDERS -->
<section id="process" class="section panel" <?= $section!=="process"?"hidden":"" ?>>
<h2>Process Customer Orders</h2>
<p>Review the customer orders below and update their order status.</p>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Customer</th><th>Items</th><th>Status</th></tr>
<?php
$r=$conn->query(
"SELECT o.id,o.order_number,o.order_status,u.first_name,u.last_name,
(SELECT COUNT(*) FROM order_items i WHERE i.order_id=o.id) AS item_count
FROM orders o JOIN users u ON o.customer_id=u.id ORDER BY o.id DESC"
);
while($o=$r->fetch_assoc()):
?>
<tr>
<td><?= e($o["order_number"]) ?></td>
<td><?= e($o["first_name"]." ".$o["last_name"]) ?></td>
<td><?= $o["item_count"] ?></td>
<td><?= e($o["order_status"]) ?></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- ORDER STATUS -->
<section id="orderstatus" class="section panel" <?= $section!=="orderstatus"?"hidden":"" ?>>
<h2>Update Order Status</h2>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Customer</th><th>Current Status</th><th>Update</th></tr>
<?php
$r=$conn->query("SELECT o.*,u.first_name,u.last_name FROM orders o JOIN users u ON o.customer_id=u.id ORDER BY o.id DESC");
while($o=$r->fetch_assoc()):
?>
<tr>
<td><?= e($o["order_number"]) ?></td>
<td><?= e($o["first_name"]." ".$o["last_name"]) ?></td>
<td><?= e($o["order_status"]) ?></td>
<td><form method="POST" class="inline-form">
<input type="hidden" name="action" value="update_order">
<input type="hidden" name="order_id" value="<?= $o["id"] ?>">
<select name="order_status">
<?php foreach(["Pending","Processing","Completed","Cancelled"] as $s): ?>
<option <?= $o["order_status"]===$s?"selected":"" ?>><?= $s ?></option>
<?php endforeach; ?>
</select><button>Update</button></form></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- TRANSACTIONS -->
<section id="transactions" class="section panel" <?= $section!=="transactions"?"hidden":"" ?>>
<h2>View Transaction Records</h2>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Customer</th><th>Method</th><th>Amount</th><th>Status</th><th>Date</th></tr>
<?php while($t=$transactions->fetch_assoc()): ?>
<tr>
<td><?= e($t["order_number"]) ?></td>
<td><?= e($t["first_name"]." ".$t["last_name"]) ?></td>
<td><?= e($t["payment_method"]) ?></td>
<td>₱<?= number_format((float)$t["amount"],2) ?></td>
<td><?= e($t["payment_status"]) ?></td>
<td><?= e($t["created_at"]) ?></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- DELIVERY DETAILS -->
<section id="deliverydetails" class="section panel" <?= $section!=="deliverydetails"?"hidden":"" ?>>
<h2>Manage Delivery Details</h2>
<p>Delivery address and contact information are taken from the customer's order.</p>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Customer</th><th>Delivery Address</th><th>Contact</th></tr>
<?php
$r=$conn->query("SELECT o.*,u.first_name,u.last_name FROM orders o JOIN users u ON o.customer_id=u.id ORDER BY o.id DESC");
while($o=$r->fetch_assoc()):
?>
<tr>
<td><?= e($o["order_number"]) ?></td>
<td><?= e($o["first_name"]." ".$o["last_name"]) ?></td>
<td><?= e($o["delivery_address"]) ?></td>
<td><?= e($o["contact_number"]) ?></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- ASSIGN DELIVERY -->
<section id="assign" class="section panel" <?= $section!=="assign"?"hidden":"" ?>>
<h2>Assign Orders for Delivery</h2>
<form method="POST">
<input type="hidden" name="action" value="assign_delivery">
<label>Select Order</label>
<select name="order_id" required>
<option value="">Choose Order</option>
<?php while($o=$allOrders->fetch_assoc()): ?>
<option value="<?= $o["id"] ?>"><?= e($o["order_number"]) ?></option>
<?php endwhile; ?>
</select>
<button>Assign for Delivery</button>
</form>
</section>

<!-- MONITOR DELIVERY -->
<section id="monitor" class="section panel" <?= $section!=="monitor"?"hidden":"" ?>>
<h2>Monitor Deliveries</h2>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Customer</th><th>Address</th><th>Delivery Status</th><th>Delivery Date</th></tr>
<?php while($d=$deliveries->fetch_assoc()): ?>
<tr>
<td><?= e($d["order_number"]) ?></td>
<td><?= e($d["first_name"]." ".$d["last_name"]) ?></td>
<td><?= e($d["delivery_address"]) ?></td>
<td><?= e($d["delivery_status"]) ?></td>
<td><?= e($d["delivery_date"] ?? "Not delivered") ?></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- DELIVERY STATUS -->
<section id="deliverystatus" class="section panel" <?= $section!=="deliverystatus"?"hidden":"" ?>>
<h2>Update Delivery Status</h2>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Current Status</th><th>Update Status</th></tr>
<?php
$r=$conn->query("SELECT d.*,o.order_number FROM deliveries d JOIN orders o ON d.order_id=o.id ORDER BY d.id DESC");
while($d=$r->fetch_assoc()):
?>
<tr>
<td><?= e($d["order_number"]) ?></td><td><?= e($d["delivery_status"]) ?></td>
<td><form method="POST" class="inline-form">
<input type="hidden" name="action" value="update_delivery">
<input type="hidden" name="delivery_id" value="<?= $d["id"] ?>">
<select name="delivery_status">
<?php foreach(["Preparing Order","Out for Delivery","Delivered"] as $s): ?>
<option <?= $d["delivery_status"]===$s?"selected":"" ?>><?= $s ?></option>
<?php endforeach; ?>
</select><button>Update</button></form></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- DELIVERY RECORDS -->
<section id="deliveryrecords" class="section panel" <?= $section!=="deliveryrecords"?"hidden":"" ?>>
<h2>Manage Delivery Records</h2>
<div class="table-wrap"><table>
<tr><th>Delivery ID</th><th>Order ID</th><th>Status</th><th>Delivery Date</th></tr>
<?php
$r=$conn->query("SELECT * FROM deliveries ORDER BY id DESC");
while($d=$r->fetch_assoc()):
?>
<tr><td><?= $d["id"] ?></td><td><?= $d["order_id"] ?></td><td><?= e($d["delivery_status"]) ?></td><td><?= e($d["delivery_date"] ?? "Not delivered") ?></td></tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- GCASH VERIFICATION -->
<section id="gcash" class="section panel" <?= $section!=="gcash"?"hidden":"" ?>>
<h2>Verify GCash Payments</h2>
<div class="table-wrap"><table>
<tr><th>Order</th><th>Customer</th><th>Reference Number</th><th>Proof</th><th>Amount</th><th>Status</th><th>Verify</th></tr>
<?php
$r=$conn->query(
"SELECT p.*,o.order_number,u.first_name,u.last_name
FROM payments p JOIN orders o ON p.order_id=o.id
JOIN users u ON o.customer_id=u.id
WHERE p.payment_method='GCash' ORDER BY p.id DESC"
);
while($p=$r->fetch_assoc()):
?>
<tr>
<td><?= e($p["order_number"]) ?></td>
<td><?= e($p["first_name"]." ".$p["last_name"]) ?></td>
<td><?= e($p["reference_number"]) ?></td>
<td>
<?php if($p["proof_image"]): ?>
<a href="view-proof.php?id=<?= (int)$p['id'] ?>" target="_blank">
    View Proof
</a>
<?php else: ?>No proof<?php endif; ?>
</td>
<td>₱<?= number_format((float)$p["amount"],2) ?></td>
<td><?= e($p["payment_status"]) ?></td>
<td>
<?php if($p["payment_status"]==="Pending"): ?>
<form method="POST">
<input type="hidden" name="action" value="verify_payment">
<input type="hidden" name="payment_id" value="<?= $p["id"] ?>">
<select name="payment_status">
<option value="Confirmed">Confirm</option>
<option value="Rejected">Reject</option>
</select>
<button>Submit</button>
</form>
<?php else: ?>Verified<?php endif; ?>
</td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- PAYMENTS -->
<section id="payments" class="section panel" <?= $section!=="payments"?"hidden":"" ?>>
<h2>Manage Payment Records</h2>
<div class="table-wrap"><table>
<tr><th>Payment ID</th><th>Order ID</th><th>Method</th><th>Reference</th><th>Amount</th><th>Status</th><th>Verified By</th></tr>
<?php
$r=$conn->query("SELECT * FROM payments ORDER BY id DESC");
while($p=$r->fetch_assoc()):
?>
<tr>
<td><?= $p["id"] ?></td><td><?= $p["order_id"] ?></td>
<td><?= e($p["payment_method"]) ?></td><td><?= e($p["reference_number"]) ?></td>
<td>₱<?= number_format((float)$p["amount"],2) ?></td>
<td><?= e($p["payment_status"]) ?></td><td><?= e($p["verified_by"] ?? "Not verified") ?></td>
</tr>
<?php endwhile; ?>
</table></div>
</section>

<!-- PROFILE -->
<section id="profile" class="section panel" <?= $section!=="profile"?"hidden":"" ?>>
<h2>My Profile</h2>
<form method="POST">
<input type="hidden" name="action" value="update_profile">
<label>First Name</label><input name="first_name" value="<?= e($staff["first_name"]) ?>" required>
<label>Middle Name</label><input name="middle_name" value="<?= e($staff["middle_name"]) ?>">
<label>Last Name</label><input name="last_name" value="<?= e($staff["last_name"]) ?>" required>
<label>Username</label><input value="<?= e($staff["username"]) ?>" disabled>
<label>Email</label><input type="email" name="email" value="<?= e($staff["email"]) ?>" required>
<label>Contact Number</label><input name="contact" maxlength="11" value="<?= e($staff["contact"]) ?>">
<label>Address</label><textarea name="address"><?= e($staff["address"]) ?></textarea>
<button>Save Profile</button>
</form>
<p><strong>Role:</strong> Staff</p>
</section>

</main>

<script>
function showSection(id, button) {
    document.querySelectorAll(".section").forEach(section => {
        section.hidden = true;
    });

    document.getElementById(id).hidden = false;

    document.querySelectorAll(".sidebar button").forEach(btn => {
        btn.classList.remove("active");
    });

    button.classList.add("active");

    const url = new URL(window.location.href);
    url.searchParams.set("section", id);
    window.history.replaceState({}, "", url);
}

window.addEventListener("DOMContentLoaded", function() {
    const current = "<?= e($section) ?>";
    const buttons = document.querySelectorAll(".sidebar button");

    buttons.forEach(button => {
        if (button.getAttribute("onclick")?.includes("'" + current + "'")) {
            button.classList.add("active");
        }
    });
});
</script>

</body>
</html>
