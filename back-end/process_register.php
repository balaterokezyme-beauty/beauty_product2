
<?php
require_once "db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../front-end/register.html");
    exit();
}

$last_name = trim($_POST["last_name"] ?? "");
$first_name = trim($_POST["first_name"] ?? "");
$middle_name = trim($_POST["middle_name"] ?? "");
$birthdate = $_POST["birthdate"] ?? "";
$age = $_POST["age"] ?? "";
$username = trim($_POST["username"] ?? "");
$email = trim($_POST["email"] ?? "");
$contact = trim($_POST["contact"] ?? "");
$address = trim($_POST["address"] ?? "");
$password = $_POST["password"] ?? "";
$confirm_password = $_POST["confirm_password"] ?? "";
$role = $_POST["role"] ?? "";

function registerError($message) {
    header("Location: ../front-end/register.html?status=" . urlencode($message));
    exit();
}

if (
    $last_name === "" || $first_name === "" ||
    $middle_name === "" || $birthdate === "" ||
    $age === "" || $username === "" ||
    $email === "" || $contact === "" ||
    $address === "" || $password === "" ||
    $confirm_password === ""
) {
    registerError("Please fill in all required fields.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    registerError("Invalid email address.");
}

if (!ctype_digit($age) || (int)$age < 1 || (int)$age > 999) {
    registerError("Please enter a valid age.");
}

if (!preg_match("/^[0-9]{11}$/", $contact)) {
    registerError("Contact number must contain exactly 11 digits.");
}

if (strlen($password) < 6) {
    registerError("Password must be at least 6 characters.");
}

if ($password !== $confirm_password) {
    registerError("Password and Confirm Password do not match.");
}

if (!in_array($role, ["Customer", "Seller"], true)) {
    registerError("Please select a valid account role.");
}

$check = $conn->prepare(
    "SELECT id FROM users WHERE username = ? OR email = ?"
);

$check->bind_param("ss", $username, $email);
$check->execute();
$result = $check->get_result();

if ($result->num_rows > 0) {
    registerError("Username or Gmail already exists. Please use another one.");
}

$hashed_password = password_hash($password, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "INSERT INTO users
    (last_name, first_name, middle_name, birthdate, age,
    username, email, contact, address, password, role)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "ssssissssss",
    $last_name,
    $first_name,
    $middle_name,
    $birthdate,
    $age,
    $username,
    $email,
    $contact,
    $address,
    $hashed_password,
    $role
);

if ($stmt->execute()) {
    header("Location: ../front-end/login.html?status=registered");
    exit();
} else {
    if ($conn->errno == 1062) {
        registerError("Username or Gmail already exists.");
    }

    registerError("Account creation failed. Please try again.");
}

$stmt->close();
$conn->close();
?>
