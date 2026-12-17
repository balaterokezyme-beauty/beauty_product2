
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../front-end/login.html");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to KainCart</title>
    <link rel="stylesheet" href="../front-end/style.css">
</head>
<body class="form-page">

<div class="form-box">
    <h1>Welcome to KainCart!</h1>

    <h2>
        Log in successfully!
    </h2>

    <p>
        Welcome, <?php echo htmlspecialchars($_SESSION["first_name"]); ?>!
    </p>

    <p>
        Account Type:
        <?php echo htmlspecialchars($_SESSION["role"]); ?>
    </p>

    <a href="logout.php">
        <button type="button">Log Out</button>
    </a>
</div>

</body>
</html>
