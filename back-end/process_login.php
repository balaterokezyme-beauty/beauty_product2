
<?php
session_start();
require_once "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../FRONT-END/login.html");
    exit;
}

$login = trim($_POST["username"] ?? "");
$password = $_POST["password"] ?? "";

if ($login === "" || $password === "") {
    header("Location: ../FRONT-END/login.html?status=invalid");
    exit;
}

$stmt = $conn->prepare(
    "SELECT id, first_name, username, password, role
     FROM users
     WHERE username = ? OR email = ?
     LIMIT 1"
);

$stmt->bind_param("ss", $login, $login);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user || !password_verify($password, $user["password"])) {
    header("Location: ../FRONT-END/login.html?status=invalid");
    exit;
}

$role = strtolower(trim($user["role"]));

if (!in_array($role, ["customer", "staff","admin"], true)) {
    header("Location: ../FRONT-END/login.html?status=invalid");
    exit;
}


session_regenerate_id(true);

$_SESSION["user_id"] = $user["id"];
$_SESSION["username"] = $user["username"];
$_SESSION["first_name"] = $user["first_name"];
$_SESSION["role"] = $role;

if ($role === "admin") {
    header("Location: admin-dashboard.php");
} elseif ($role === "staff") {
    header("Location: staff-dashboard.php");
} else {
    header("Location: customer-dashboard.php");
}
exit;
?>
