
<?php
session_start();
require_once "db.php";

if (!isset($_SESSION["user_id"]) || strtolower(trim($_SESSION["role"] ?? "")) !== "admin") {
    header("Location: ../FRONT-END/login.html");
    exit;
}

$adminId = (int)$_SESSION["user_id"];
$message = "";
$messageType = "success";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function logActivity($conn, $userId, $activity) {
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity) VALUES (?, ?)");
    $stmt->bind_param("is", $userId, $activity);
    $stmt->execute();
    $stmt->close();
}

function redirectMessage($page, $message, $type = "success") {
    header("Location: admin-dashboard.php?page=" . urlencode($page) . "&msg=" . urlencode($message) . "&type=" . urlencode($type));
    exit;
}

$page = $_GET["page"] ?? "dashboard";

if (isset($_GET["msg"])) {
    $message = $_GET["msg"];
    $messageType = $_GET["type"] ?? "success";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    try {
        if ($action === "save_user") {
            $id = (int)($_POST["id"] ?? 0);
            $first = trim($_POST["first_name"] ?? "");
            $middle = trim($_POST["middle_name"] ?? "");
            $last = trim($_POST["last_name"] ?? "");
            $username = trim($_POST["username"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $contact = trim($_POST["contact"] ?? "");
            $address = trim($_POST["address"] ?? "");
            $role = $_POST["role"] ?? "customer";
            $password = $_POST["password"] ?? "";

            if ($first === "" || $last === "" || $username === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Please complete the required fields.");
            }

            if (!in_array($role, ["staff", "customer"], true)) {
                throw new Exception("Invalid account role.");
            }

            if ($contact !== "" && !preg_match('/^[0-9]{11}$/', $contact)) {
                throw new Exception("Contact number must contain exactly 11 digits.");
            }

            if ($id > 0) {
                if ($password !== "") {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET first_name=?, middle_name=?, last_name=?, username=?, email=?, contact=?, address=?, role=?, password=? WHERE id=? AND role IN ('staff','customer')");
                    $stmt->bind_param("sssssssssi", $first, $middle, $last, $username, $email, $contact, $address, $role, $hashed, $id);
                } else {
                    $stmt = $conn->prepare("UPDATE users SET first_name=?, middle_name=?, last_name=?, username=?, email=?, contact=?, address=?, role=? WHERE id=? AND role IN ('staff','customer')");
                    $stmt->bind_param("ssssssssi", $first, $middle, $last, $username, $email, $contact, $address, $role, $id);
                }
                $stmt->execute();
                $stmt->close();
                logActivity($conn, $adminId, "Updated user account: " . $username);
            } else {
                if ($password === "") {
                    throw new Exception("Password is required for new accounts.");
                }
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (first_name,middle_name,last_name,username,email,contact,address,password,role,email_verified) VALUES (?,?,?,?,?,?,?,?,?,1)");
                $stmt->bind_param("sssssssss", $first, $middle, $last, $username, $email, $contact, $address, $hashed, $role);
                $stmt->execute();
                $stmt->close();
                logActivity($conn, $adminId, "Created " . $role . " account: " . $username);
            }

            redirectMessage($role === "staff" ? "staff" : "customers", "Account saved successfully!");
        }

        if ($action === "delete_user") {
            $id = (int)$_POST["id"];
            $stmt = $conn->prepare("DELETE FROM users WHERE id=? AND role IN ('staff','customer')");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, $adminId, "Deleted user account ID " . $id);
            redirectMessage("staff", "Account deleted successfully.");
        }

        if ($action === "save_product") {
            $id = (int)($_POST["id"] ?? 0);
            $name = trim($_POST["product_name"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $category = (int)($_POST["category_id"] ?? 0);
            $price = (float)($_POST["price"] ?? 0);
            $stock = (int)($_POST["stock"] ?? 0);
            $status = $_POST["status"] ?? "Available";
            $imagePath = $_POST["old_image"] ?? "";

            if ($name === "" || $price < 0 || $stock < 0) {
                throw new Exception("Please enter valid product information.");
            }

            if (!in_array($status, ["Available", "Unavailable"], true)) {
                throw new Exception("Invalid product status.");
            }

            if (!empty($_FILES["image"]["name"])) {
                $allowed = ["jpg", "jpeg", "png", "webp"];
                $ext = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));

                if (!in_array($ext, $allowed, true) || $_FILES["image"]["size"] > 5 * 1024 * 1024) {
                    throw new Exception("Image must be JPG, PNG, or WEBP and not more than 5MB.");
                }

                $folder = "../uploads/products/";
                if (!is_dir($folder)) {
                    mkdir($folder, 0777, true);
                }

                $fileName = uniqid("product_", true) . "." . $ext;
                if (!move_uploaded_file($_FILES["image"]["tmp_name"], $folder . $fileName)) {
                    throw new Exception("Unable to upload product image.");
                }
                $imagePath = "uploads/products/" . $fileName;
            }

            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE products SET category_id=?, product_name=?, description=?, price=?, stock=?, image=?, status=? WHERE id=?");
                $stmt->bind_param("issdissi", $category, $name, $description, $price, $stock, $imagePath, $status, $id);
                $stmt->execute();
                $stmt->close();
                logActivity($conn, $adminId, "Updated product: " . $name);
            } else {
                $stmt = $conn->prepare("INSERT INTO products (category_id,product_name,description,price,stock,image,status) VALUES (?,?,?,?,?,?,?)");
                $stmt->bind_param("issdiss", $category, $name, $description, $price, $stock, $imagePath, $status);
                $stmt->execute();
                $stmt->close();
                logActivity($conn, $adminId, "Added product: " . $name);
            }

            redirectMessage("products", "Product saved successfully!");
        }

        if ($action === "delete_product") {
            $id = (int)$_POST["id"];
            $stmt = $conn->prepare("DELETE FROM products WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, $adminId, "Deleted product ID " . $id);
            redirectMessage("products", "Product deleted successfully.");
        }

        if ($action === "save_category") {
            $id = (int)($_POST["id"] ?? 0);
            $name = trim($_POST["category_name"] ?? "");
            $description = trim($_POST["description"] ?? "");

            if ($name === "") {
                throw new Exception("Category name is required.");
            }

            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE categories SET category_name=?, description=? WHERE id=?");
                $stmt->bind_param("ssi", $name, $description, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO categories (category_name,description) VALUES (?,?)");
                $stmt->bind_param("ss", $name, $description);
            }
            $stmt->execute();
            $stmt->close();
            logActivity($conn, $adminId, "Saved category: " . $name);
            redirectMessage("categories", "Category saved successfully!");
        }

        if ($action === "delete_category") {
            $id = (int)$_POST["id"];
            $stmt = $conn->prepare("DELETE FROM categories WHERE id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, $adminId, "Deleted category ID " . $id);
            redirectMessage("categories", "Category deleted successfully.");
        }

        if ($action === "update_delivery") {
            $id = (int)$_POST["id"];
            $status = $_POST["delivery_status"];
            $date = trim($_POST["delivery_date"] ?? "");

            if (!in_array($status, ["Preparing Order", "Out for Delivery", "Delivered"], true)) {
                throw new Exception("Invalid delivery status.");
            }

            $stmt = $conn->prepare("UPDATE deliveries SET delivery_status=?, delivery_date=? WHERE id=?");
            $stmt->bind_param("ssi", $status, $date, $id);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, $adminId, "Updated delivery ID " . $id);
            redirectMessage("deliveries", "Delivery updated successfully!");
        }

        if ($action === "update_payment") {
            $id = (int)$_POST["id"];
            $status = $_POST["payment_status"];

            if (!in_array($status, ["Confirmed", "Rejected"], true)) {
                throw new Exception("Invalid payment status.");
            }

            $stmt = $conn->prepare("UPDATE payments SET payment_status=?, verified_by=? WHERE id=? AND payment_method='GCash'");
            $stmt->bind_param("sii", $status, $adminId, $id);
            $stmt->execute();
            $stmt->close();

            $orderStatus = $status === "Confirmed" ? "Paid" : "Rejected";
            $stmt = $conn->prepare("UPDATE orders o JOIN payments p ON p.order_id=o.id SET o.payment_status=? WHERE p.id=?");
            $stmt->bind_param("si", $orderStatus, $id);
            $stmt->execute();
            $stmt->close();

            logActivity($conn, $adminId, "Updated payment ID " . $id . " to " . $status);
            redirectMessage("payments", "Payment status updated!");
        }

        if ($action === "update_order") {
            $id = (int)$_POST["id"];
            $status = $_POST["order_status"];

            if (!in_array($status, ["Pending", "Processing", "Completed", "Cancelled"], true)) {
                throw new Exception("Invalid order status.");
            }

            $stmt = $conn->prepare("UPDATE orders SET order_status=? WHERE id=?");
            $stmt->bind_param("si", $status, $id);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, $adminId, "Updated order ID " . $id . " to " . $status);
            redirectMessage("orders", "Order status updated!");
        }

    } catch (mysqli_sql_exception $ex) {
        $message = "Unable to complete the action. Check if the record is being used by another transaction or if the information already exists.";
        $messageType = "error";
    } catch (Exception $ex) {
        $message = $ex->getMessage();
        $messageType = "error";
    }
}

function countRows($conn, $sql) {
    $result = $conn->query($sql);
    return $result ? (int)$result->fetch_row()[0] : 0;
}

function rows($conn, $sql) {
    $result = $conn->query($sql);
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}

$staffCount = countRows($conn, "SELECT COUNT(*) FROM users WHERE role='staff'");
$customerCount = countRows($conn, "SELECT COUNT(*) FROM users WHERE role='customer'");
$productCount = countRows($conn, "SELECT COUNT(*) FROM products");
$orderCount = countRows($conn, "SELECT COUNT(*) FROM orders");
$categoryCount = countRows($conn, "SELECT COUNT(*) FROM categories");
$salesTotal = countRows($conn, "SELECT COUNT(*) FROM orders WHERE order_status='Completed'");
$salesResult = $conn->query("SELECT COALESCE(SUM(total_amount),0) AS total FROM orders WHERE order_status='Completed'");
$totalSales = $salesResult ? $salesResult->fetch_assoc()["total"] : 0;

$categories = rows($conn, "SELECT * FROM categories ORDER BY category_name");
$editUser = isset($_GET["edit_user"]) ? (int)$_GET["edit_user"] : 0;
$editProduct = isset($_GET["edit_product"]) ? (int)$_GET["edit_product"] : 0;
$editCategory = isset($_GET["edit_category"]) ? (int)$_GET["edit_category"] : 0;

$editingUser = $editUser ? ($conn->query("SELECT * FROM users WHERE id=$editUser AND role IN ('staff','customer')")->fetch_assoc() ?: []) : [];
$editingProduct = $editProduct ? ($conn->query("SELECT * FROM products WHERE id=$editProduct")->fetch_assoc() ?: []) : [];
$editingCategory = $editCategory ? ($conn->query("SELECT * FROM categories WHERE id=$editCategory")->fetch_assoc() ?: []) : [];

$search = trim($_GET["search"] ?? "");
$like = "%" . $search . "%";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard | Beauty Products</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f7f1e8;color:#49382c}
.sidebar{position:fixed;left:0;top:0;width:245px;height:100vh;background:#49352a;color:#fff;padding:22px 15px;overflow-y:auto}
.brand{font-size:21px;font-weight:bold;padding:8px 12px 25px}
.sidebar a{display:block;color:#f7eadb;text-decoration:none;padding:12px 14px;border-radius:8px;margin:4px 0;font-size:14px}
.sidebar a:hover,.sidebar a.active{background:#85664e;color:white}
.main{margin-left:245px;padding:25px;min-height:100vh}
.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:22px}
h1{font-size:25px;margin:0 0 7px}
.sub{color:#8a7869;font-size:13px}
.card{background:#fff;border:1px solid #eadfd3;border-radius:12px;padding:18px;margin-bottom:20px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:15px;margin-bottom:20px}
.stat{background:#fff;border:1px solid #eadfd3;border-radius:12px;padding:18px}
.stat small{color:#8a7869}
.stat h2{margin:10px 0 0;color:#72533d}
.message{padding:13px 16px;border-radius:8px;margin-bottom:18px}
.success{background:#e5f4e8;color:#246339}
.error{background:#fde8e5;color:#9d3025}
.grid-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}
input,select,textarea{width:100%;padding:11px;border:1px solid #d9c9ba;border-radius:7px;background:#fff;font:inherit;color:#49382c}
textarea{min-height:75px;resize:vertical}
label{font-size:13px;font-weight:bold;display:block;margin-bottom:6px}
.field{margin-bottom:12px}
button,.btn{border:0;border-radius:7px;background:#79583f;color:#fff;padding:10px 14px;cursor:pointer;text-decoration:none;display:inline-block;font-size:13px}
button:hover,.btn:hover{background:#5b402e}
.btn-light{background:#e9ded2;color:#49382c}
.btn-danger{background:#a94438}
.btn-green{background:#3e7950}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:650px}
th,td{text-align:left;padding:12px;border-bottom:1px solid #eee4da;font-size:13px;vertical-align:middle}
th{background:#f7f0e8;color:#654a36}
.actions{display:flex;gap:6px;flex-wrap:wrap}
.inline{display:inline}
.thumb{width:48px;height:48px;object-fit:cover;border-radius:7px}
.search{display:flex;gap:8px;margin-bottom:15px;max-width:500px}
.search input{flex:1}
.badge{padding:5px 8px;border-radius:20px;background:#eee2d4;font-size:11px}
@media(max-width:800px){.sidebar{width:190px}.main{margin-left:190px;padding:15px}.grid-form{grid-template-columns:1fr}}
@media(max-width:550px){.sidebar{position:relative;width:100%;height:auto}.main{margin-left:0}.sidebar a{display:inline-block}.brand{padding-bottom:10px}}
</style>
</head>
<body>

<aside class="sidebar">
<div class="brand">Beauty Products<br><small style="font-size:12px;font-weight:normal">ADMIN PANEL</small></div>
<a class="<?= $page==='dashboard'?'active':'' ?>" href="?page=dashboard">Dashboard Overview</a>
<a class="<?= $page==='staff'?'active':'' ?>" href="?page=staff">Manage Staff Accounts</a>
<a class="<?= $page==='customers'?'active':'' ?>" href="?page=customers">Manage Customer Accounts</a>
<a class="<?= $page==='products'?'active':'' ?>" href="?page=products">Manage Beauty Products</a>
<a class="<?= $page==='categories'?'active':'' ?>" href="?page=categories">Manage Categories</a>
<a class="<?= $page==='inventory'?'active':'' ?>" href="?page=inventory">Monitor Inventory</a>
<a class="<?= $page==='orders'?'active':'' ?>" href="?page=orders">Customer Orders</a>
<a class="<?= $page==='reports'?'active':'' ?>" href="?page=reports">Sales Reports</a>
<a class="<?= $page==='activities'?'active':'' ?>" href="?page=activities">System Activities</a>
<a class="<?= $page==='settings'?'active':'' ?>" href="?page=settings">System Settings</a>
<a class="<?= $page==='deliveries'?'active':'' ?>" href="?page=deliveries">Monitor Deliveries</a>
<a class="<?= $page==='payments'?'active':'' ?>" href="?page=payments">Monitor Payments</a>
<a href="logout.php">Logout</a>
</aside>

<main class="main">
<div class="top">
<div>
<h1><?= e(ucwords(str_replace("_"," ",$page))) ?></h1>
<div class="sub">Welcome, <?= e($_SESSION["first_name"] ?? "Admin") ?>! Manage your Beauty Products Management System.</div>
</div>
<div><?= date("F d, Y") ?></div>
</div>

<?php if ($message !== ""): ?>
<div class="message <?= $messageType === "error" ? "error" : "success" ?>"><?= e($message) ?></div>
<?php endif; ?>

<?php if ($page === "dashboard"): ?>
<div class="cards">
<div class="stat"><small>Total Staff</small><h2><?= $staffCount ?></h2></div>
<div class="stat"><small>Total Customers</small><h2><?= $customerCount ?></h2></div>
<div class="stat"><small>Total Products</small><h2><?= $productCount ?></h2></div>
<div class="stat"><small>Total Categories</small><h2><?= $categoryCount ?></h2></div>
<div class="stat"><small>Total Orders</small><h2><?= $orderCount ?></h2></div>
<div class="stat"><small>Completed Sales</small><h2><?= peso($totalSales) ?></h2></div>
</div>
<div class="card">
<h3>Recent Orders</h3>
<div class="table-wrap"><table><tr><th>Order Number</th><th>Customer</th><th>Total</th><th>Payment</th><th>Status</th></tr>
<?php foreach (rows($conn,"SELECT o.*, CONCAT(u.first_name,' ',u.last_name) customer FROM orders o JOIN users u ON o.customer_id=u.id ORDER BY o.created_at DESC LIMIT 5") as $r): ?>
<tr><td><?= e($r["order_number"]) ?></td><td><?= e($r["customer"]) ?></td><td><?= peso($r["total_amount"]) ?></td><td><?= e($r["payment_status"]) ?></td><td><?= e($r["order_status"]) ?></td></tr>
<?php endforeach; ?>
</table></div>
</div>

<?php elseif ($page === "staff" || $page === "customers"): ?>
<?php
$role = $page === "staff" ? "staff" : "customer";
$edit = $editingUser;
?>
<div class="card">
<h3><?= $edit ? "Edit Account" : "Add New " . ucfirst($role) ?></h3>
<form method="POST">
<input type="hidden" name="action" value="save_user">
<input type="hidden" name="id" value="<?= e($edit["id"] ?? 0) ?>">
<input type="hidden" name="role" value="<?= e($role) ?>">
<div class="grid-form">
<div class="field"><label>First Name *</label><input name="first_name" required value="<?= e($edit["first_name"] ?? "") ?>"></div>
<div class="field"><label>Middle Name</label><input name="middle_name" value="<?= e($edit["middle_name"] ?? "") ?>"></div>
<div class="field"><label>Last Name *</label><input name="last_name" required value="<?= e($edit["last_name"] ?? "") ?>"></div>
<div class="field"><label>Username *</label><input name="username" required value="<?= e($edit["username"] ?? "") ?>"></div>
<div class="field"><label>Email *</label><input type="email" name="email" required value="<?= e($edit["email"] ?? "") ?>"></div>
<div class="field"><label>Contact (11 digits)</label><input name="contact" maxlength="11" pattern="[0-9]{11}" value="<?= e($edit["contact"] ?? "") ?>"></div>
<div class="field"><label>Address</label><input name="address" value="<?= e($edit["address"] ?? "") ?>"></div>
<div class="field"><label>Password <?= $edit ? "(Leave blank to keep current)" : "*" ?></label><input type="password" name="password" <?= $edit ? "" : "required" ?>></div>
</div>
<button type="submit"><?= $edit ? "Update Account" : "Add Account" ?></button>
<?php if ($edit): ?><a class="btn btn-light" href="?page=<?= e($page) ?>">Cancel</a><?php endif; ?>
</form>
</div>
<form class="search" method="GET"><input type="hidden" name="page" value="<?= e($page) ?>"><input name="search" placeholder="Search name, username or email" value="<?= e($search) ?>"><button>Search</button></form>
<div class="card table-wrap"><table>
<tr><th>Name</th><th>Username</th><th>Email</th><th>Contact</th><th>Actions</th></tr>
<?php
$stmt = $conn->prepare("SELECT * FROM users WHERE role=? AND (first_name LIKE ? OR last_name LIKE ? OR username LIKE ? OR email LIKE ?) ORDER BY id DESC");
$stmt->bind_param("sssss",$role,$like,$like,$like,$like);
$stmt->execute();
$list = $stmt->get_result();
while ($r = $list->fetch_assoc()):
?>
<tr>
<td><?= e($r["first_name"]." ".$r["last_name"]) ?></td>
<td><?= e($r["username"]) ?></td><td><?= e($r["email"]) ?></td><td><?= e($r["contact"]) ?></td>
<td><div class="actions">
<a class="btn" href="?page=<?= e($page) ?>&edit_user=<?= $r["id"] ?>">Edit</a>
<form method="POST" class="inline" onsubmit="return confirm('Delete this account?')">
<input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?= $r["id"] ?>">
<button class="btn-danger">Delete</button></form>
</div></td>
</tr>
<?php endwhile; $stmt->close(); ?>
</table></div>

<?php elseif ($page === "products"): ?>
<div class="card">
<h3><?= $editingProduct ? "Edit Product" : "Add Beauty Product" ?></h3>
<form method="POST" enctype="multipart/form-data">
<input type="hidden" name="action" value="save_product">
<input type="hidden" name="id" value="<?= e($editingProduct["id"] ?? 0) ?>">
<input type="hidden" name="old_image" value="<?= e($editingProduct["image"] ?? "") ?>">
<div class="grid-form">
<div class="field"><label>Product Name *</label><input name="product_name" required value="<?= e($editingProduct["product_name"] ?? "") ?>"></div>
<div class="field"><label>Category</label><select name="category_id"><option value="0">No Category</option>
<?php foreach ($categories as $c): ?><option value="<?= $c["id"] ?>" <?= (int)($editingProduct["category_id"] ?? 0)===$c["id"]?"selected":"" ?>><?= e($c["category_name"]) ?></option><?php endforeach; ?>
</select></div>
<div class="field"><label>Price *</label><input type="number" step="0.01" min="0" name="price" required value="<?= e($editingProduct["price"] ?? "") ?>"></div>
<div class="field"><label>Stock *</label><input type="number" min="0" name="stock" required value="<?= e($editingProduct["stock"] ?? 0) ?>"></div>
<div class="field"><label>Status</label><select name="status"><option>Available</option><option <?= ($editingProduct["status"] ?? "")==="Unavailable"?"selected":"" ?>>Unavailable</option></select></div>
<div class="field"><label>Product Image</label><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp"></div>
</div>
<div class="field"><label>Description</label><textarea name="description"><?= e($editingProduct["description"] ?? "") ?></textarea></div>
<button>Save Product</button>
<?php if ($editingProduct): ?><a class="btn btn-light" href="?page=products">Cancel</a><?php endif; ?>
</form>
</div>
<div class="card table-wrap"><table>
<tr><th>Image</th><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th><th>Actions</th></tr>
<?php foreach (rows($conn,"SELECT p.*,c.category_name FROM products p LEFT JOIN categories c ON p.category_id=c.id ORDER BY p.id DESC") as $r): ?>
<tr>
<td><?php if ($r["image"]): ?><img class="thumb" src="../<?= e($r["image"]) ?>"><?php else: ?>No image<?php endif; ?></td>
<td><?= e($r["product_name"]) ?></td><td><?= e($r["category_name"] ?? "None") ?></td><td><?= peso($r["price"]) ?></td><td><?= e($r["stock"]) ?></td><td><?= e($r["status"]) ?></td>
<td><div class="actions"><a class="btn" href="?page=products&edit_product=<?= $r["id"] ?>">Edit</a>
<form method="POST" class="inline" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="id" value="<?= $r["id"] ?>"><button class="btn-danger">Delete</button></form></div></td>
</tr>
<?php endforeach; ?>
</table></div>

<?php elseif ($page === "categories"): ?>
<div class="card">
<h3><?= $editingCategory ? "Edit Category" : "Add Category" ?></h3>
<form method="POST">
<input type="hidden" name="action" value="save_category"><input type="hidden" name="id" value="<?= e($editingCategory["id"] ?? 0) ?>">
<div class="field"><label>Category Name</label><input name="category_name" required value="<?= e($editingCategory["category_name"] ?? "") ?>"></div>
<div class="field"><label>Description</label><textarea name="description"><?= e($editingCategory["description"] ?? "") ?></textarea></div>
<button>Save Category</button>
<?php if ($editingCategory): ?><a class="btn btn-light" href="?page=categories">Cancel</a><?php endif; ?>
</form>
</div>
<div class="card table-wrap"><table><tr><th>Category</th><th>Description</th><th>Actions</th></tr>
<?php foreach ($categories as $c): ?><tr><td><?= e($c["category_name"]) ?></td><td><?= e($c["description"]) ?></td><td><div class="actions"><a class="btn" href="?page=categories&edit_category=<?= $c["id"] ?>">Edit</a><form method="POST" class="inline" onsubmit="return confirm('Delete category?')"><input type="hidden" name="action" value="delete_category"><input type="hidden" name="id" value="<?= $c["id"] ?>"><button class="btn-danger">Delete</button></form></div></td></tr><?php endforeach; ?>
</table></div>

<?php elseif ($page === "inventory"): ?>
<div class="card table-wrap"><table><tr><th>Product</th><th>Category</th><th>Stock</th><th>Availability</th></tr>
<?php foreach (rows($conn,"SELECT p.product_name,p.stock,p.status,c.category_name FROM products p LEFT JOIN categories c ON p.category_id=c.id ORDER BY p.stock ASC") as $r): ?>
<tr><td><?= e($r["product_name"]) ?></td><td><?= e($r["category_name"] ?? "None") ?></td><td><?= e($r["stock"]) ?></td><td><span class="badge"><?= $r["stock"]<=0?"Out of Stock":e($r["status"]) ?></span></td></tr>
<?php endforeach; ?>
</table></div>

<?php elseif ($page === "orders"): ?>
<div class="card table-wrap"><table><tr><th>Order No.</th><th>Customer</th><th>Total</th><th>Payment Method</th><th>Payment Status</th><th>Order Status</th><th>Date</th><th>Items</th><th>Update</th></tr>
<?php foreach (rows($conn,"SELECT o.*,u.first_name,u.last_name FROM orders o JOIN users u ON o.customer_id=u.id ORDER BY o.created_at DESC") as $r): ?>
<tr>
<td><?= e($r["order_number"]) ?></td><td><?= e($r["first_name"]." ".$r["last_name"]) ?></td><td><?= peso($r["total_amount"]) ?></td><td><?= e($r["payment_method"]) ?></td><td><?= e($r["payment_status"]) ?></td><td><?= e($r["order_status"]) ?></td><td><?= e($r["created_at"]) ?></td>
<td><a class="btn btn-light" href="?page=order_details&id=<?= $r["id"] ?>">View Items</a></td>
<td><form method="POST"><input type="hidden" name="action" value="update_order"><input type="hidden" name="id" value="<?= $r["id"] ?>"><select name="order_status"><?php foreach (["Pending","Processing","Completed","Cancelled"] as $s): ?><option <?= $r["order_status"]===$s?"selected":"" ?>><?= $s ?></option><?php endforeach; ?></select><button>Save</button></form></td>
</tr>
<?php endforeach; ?>
</table></div>

<?php elseif ($page === "order_details"): ?>
<?php $oid=(int)($_GET["id"] ?? 0); ?>
<div class="card table-wrap"><h3>Order Items</h3><table><tr><th>Product</th><th>Price</th><th>Quantity</th><th>Subtotal</th></tr>
<?php foreach (rows($conn,"SELECT * FROM order_items WHERE order_id=$oid") as $r): ?><tr><td><?= e($r["product_name"]) ?></td><td><?= peso($r["price"]) ?></td><td><?= e($r["quantity"]) ?></td><td><?= peso($r["subtotal"]) ?></td></tr><?php endforeach; ?>
</table><a class="btn btn-light" href="?page=orders">Back to Orders</a></div>

<?php elseif ($page === "reports"): ?>
<div class="card">
<h3>Sales Report</h3>
<form method="GET" class="search"><input type="hidden" name="page" value="reports"><input type="date" name="from" value="<?= e($_GET["from"] ?? "") ?>"><input type="date" name="to" value="<?= e($_GET["to"] ?? "") ?>"><button>Filter</button></form>
<?php
$from = $_GET["from"] ?? "";
$to = $_GET["to"] ?? "";
$condition = "order_status='Completed'";
if ($from !== "" && $to !== "") {
    $fromSafe = $conn->real_escape_string($from);
    $toSafe = $conn->real_escape_string($to);
    $condition .= " AND DATE(created_at) BETWEEN '$fromSafe' AND '$toSafe'";
}
$report = $conn->query("SELECT COUNT(*) total_orders, COALESCE(SUM(total_amount),0) total_sales FROM orders WHERE $condition")->fetch_assoc();
?>
<p>Completed Orders: <strong><?= e($report["total_orders"]) ?></strong></p>
<p>Total Sales: <strong><?= peso($report["total_sales"]) ?></strong></p>
</div>
<div class="card table-wrap"><table><tr><th>Order Number</th><th>Total</th><th>Payment</th><th>Date</th></tr>
<?php foreach (rows($conn,"SELECT order_number,total_amount,payment_method,created_at FROM orders WHERE $condition ORDER BY created_at DESC") as $r): ?><tr><td><?= e($r["order_number"]) ?></td><td><?= peso($r["total_amount"]) ?></td><td><?= e($r["payment_method"]) ?></td><td><?= e($r["created_at"]) ?></td></tr><?php endforeach; ?>
</table></div>

<?php elseif ($page === "activities"): ?>
<div class="card table-wrap"><table><tr><th>User</th><th>Activity</th><th>Date</th></tr>
<?php foreach (rows($conn,"SELECT a.*,u.username FROM activity_logs a LEFT JOIN users u ON a.user_id=u.id ORDER BY a.created_at DESC") as $r): ?><tr><td><?= e($r["username"] ?? "Unknown") ?></td><td><?= e($r["activity"]) ?></td><td><?= e($r["created_at"]) ?></td></tr><?php endforeach; ?>
</table></div>

<?php elseif ($page === "settings"): ?>
<div class="card">
<h3>System Information</h3>
<p><strong>System Name:</strong> Beauty Products Management System</p>
<p><strong>Database:</strong> beauty_product_db</p>
<p><strong>Administrator:</strong> <?= e($_SESSION["username"] ?? "Admin") ?></p>
<p><strong>System Date:</strong> <?= date("F d, Y") ?></p>
<p class="sub">This section currently displays system information. Editable settings require a separate settings table in the database.</p>
</div>

<?php elseif ($page === "deliveries"): ?>
<div class="card table-wrap"><table><tr><th>Order No.</th><th>Customer</th><th>Address</th><th>Delivery Status</th><th>Delivery Date</th><th>Update</th></tr>
<?php foreach (rows($conn,"SELECT d.*,o.order_number,o.delivery_address,u.first_name,u.last_name FROM deliveries d JOIN orders o ON d.order_id=o.id JOIN users u ON o.customer_id=u.id ORDER BY d.id DESC") as $r): ?>
<tr><td><?= e($r["order_number"]) ?></td><td><?= e($r["first_name"]." ".$r["last_name"]) ?></td><td><?= e($r["delivery_address"]) ?></td><td><?= e($r["delivery_status"]) ?></td><td><?= e($r["delivery_date"]) ?></td>
<td><form method="POST"><input type="hidden" name="action" value="update_delivery"><input type="hidden" name="id" value="<?= $r["id"] ?>"><select name="delivery_status"><?php foreach (["Preparing Order","Out for Delivery","Delivered"] as $s): ?><option <?= $r["delivery_status"]===$s?"selected":"" ?>><?= $s ?></option><?php endforeach; ?></select><input type="datetime-local" name="delivery_date" value="<?= $r["delivery_date"] ? date("Y-m-d\TH:i",strtotime($r["delivery_date"])) : "" ?>"><button>Save</button></form></td></tr>
<?php endforeach; ?>
</table></div>


<?php elseif ($page === "payments"): ?>

<div class="card table-wrap">
<table>
<tr>
    <th>Order</th>
    <th>Customer</th>
    <th>Method</th>
    <th>Reference</th>
    <th>Amount</th>
    <th>Proof</th>
    <th>Status</th>
    <th>Action</th>
</tr>

<?php
$paymentRecords = rows($conn, "
    SELECT p.*, o.order_number, u.first_name, u.last_name
    FROM payments p
    JOIN orders o ON p.order_id=o.id
    JOIN users u ON o.customer_id=u.id
    ORDER BY p.created_at DESC
");
?>

<?php foreach ($paymentRecords as $r): ?>

<tr>
    <td><?= e($r["order_number"]) ?></td>

    <td><?= e($r["first_name"] . " " . $r["last_name"]) ?></td>

    <td><?= e($r["payment_method"]) ?></td>

    <td><?= e($r["reference_number"]) ?></td>

    <td><?= peso($r["amount"]) ?></td>

    <td>
        <?php if (!empty($r["proof_image"])): ?>
            <a class="btn"
               href="view-proof.php?id=<?= (int)$r["id"] ?>"
               target="_blank">
                View Proof
            </a>
        <?php else: ?>
            No payment proof uploaded
        <?php endif; ?>
    </td>

    <td><?= e($r["payment_status"]) ?></td>

    <td>
        <?php if (
            $r["payment_method"] === "GCash" &&
            $r["payment_status"] === "Pending"
        ): ?>
            <form method="POST">
                <input type="hidden" name="action" value="update_payment">
                <input type="hidden" name="id" value="<?= (int)$r["id"] ?>">

                <select name="payment_status">
                    <option value="Confirmed">Confirmed</option>
                    <option value="Rejected">Rejected</option>
                </select>

                <button type="submit">Verify</button>
            </form>
        <?php else: ?>
            Verified
        <?php endif; ?>
    </td>
</tr>

<?php endforeach; ?>

</table>
</div>


<?php else: ?>
<div class="card">Page not found. <a href="?page=dashboard">Return to Dashboard</a></div>
<?php endif; ?>

</main>
</body>
</html>
