<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "../config/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    $safe_email = mysqli_real_escape_string($conn, $email);
    $sql = "SELECT user_id, name, email, phone, password_hash, role, is_active
            FROM USERS
            WHERE email = '$safe_email'
            LIMIT 1";
    $res = mysqli_query($conn, $sql);

    if ($res && $user = mysqli_fetch_assoc($res)) {
        if (!$user["is_active"]) {
            $error = "Your account is inactive.";
        } elseif (password_verify($password, $user["password_hash"]) || $password === $user["password_hash"]) {
            $_SESSION["user_id"] = $user["user_id"];
            $_SESSION["name"]    = $user["name"];
            $_SESSION["role"]    = $user["role"];

            if ($user["role"] === "admin") {
                header("Location: ../admin/dashboard.php");
            } else {
                header("Location: ../customer/dashboard.php");
            }
            exit();
        } else {
            $error = "Invalid email or password.";
        }
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Log In</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 40px; }
    .box { max-width: 420px; margin: auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
    label { display: block; margin-top: 12px; font-weight: bold; }
    input { width: 100%; padding: 8px; margin-top: 4px; box-sizing: border-box; }
    button { margin-top: 16px; width: 100%; padding: 10px; background: #1e3a5f; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
    .err { color: #b91c1c; margin-top: 10px; }
    .hint { font-size: 12px; color: #555; background: #f8fafc; padding: 10px; border-radius: 4px; margin-top: 16px; }
  </style>
</head>
<body>
<div class="box">
  <h2>SwiftScoot Login</h2>
  <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
  <form method="POST">
    <label>Email</label>
    <input type="email" name="email" required>

    <label>Password</label>
    <input type="password" name="password" required>

    <button type="submit">Log In</button>
  </form>
  <p style="margin-top: 14px;">New user? <a href="register.php">Sign up</a></p>
  <div class="hint">
    <strong>Seed Accounts:</strong><br>
    Admin: <code>admin@swiftscoot.bd</code> / <code>admin123</code><br>
    Customer: <code>nusrat.dhanmondi@gmail.com</code> / <code>pass123</code><br>
    Agent: <code>rafiul.agent@swiftscoot.bd</code> / <code>agent123</code>
  </div>
</div>
</body>
</html>