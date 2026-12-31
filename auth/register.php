<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "../config/db.php";

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name     = trim($_POST["name"] ?? "");
    $email    = trim($_POST["email"] ?? "");
    $phone    = trim($_POST["phone"] ?? "");
    $password = $_POST["password"] ?? "";
    $role     = ($_POST["role"] ?? "customer") === "agent" ? "agent" : "customer";

    if ($name === "" || $email === "" || $phone === "" || $password === "") {
        $error = "Please fill in all fields.";
    } else {
        $safe_name  = mysqli_real_escape_string($conn, $name);
        $safe_email = mysqli_real_escape_string($conn, $email);
        $safe_phone = mysqli_real_escape_string($conn, $phone);
        $hash       = password_hash($password, PASSWORD_DEFAULT);
        $safe_hash  = mysqli_real_escape_string($conn, $hash);
        $safe_role  = mysqli_real_escape_string($conn, $role);

        $check_sql = "SELECT user_id FROM USERS WHERE email = '$safe_email' LIMIT 1";
        $check_res = mysqli_query($conn, $check_sql);

        if ($check_res && mysqli_num_rows($check_res) > 0) {
            $error = "An account with this email already exists.";
        } else {
            $insert_sql = "INSERT INTO USERS (name, email, phone, password_hash, role, is_active)
                           VALUES ('$safe_name', '$safe_email', '$safe_phone', '$safe_hash', '$safe_role', 1)";
            if (mysqli_query($conn, $insert_sql)) {
                $message = "Account created successfully. You can now log in.";
            } else {
                $error = "Registration failed: " . mysqli_error($conn);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Sign Up</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 40px; }
    .box { max-width: 420px; margin: auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
    label { display: block; margin-top: 12px; font-weight: bold; }
    input, select { width: 100%; padding: 8px; margin-top: 4px; box-sizing: border-box; }
    button { margin-top: 16px; width: 100%; padding: 10px; background: #1e3a5f; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
    .err { color: #b91c1c; margin-top: 10px; }
    .ok { color: #15803d; margin-top: 10px; }
  </style>
</head>
<body>
<div class="box">
  <h2>Create SwiftScoot Account</h2>
  <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
  <?php if ($message): ?><p class="ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
  <form method="POST">
    <label>Full Name</label>
    <input type="text" name="name" required>

    <label>Email</label>
    <input type="email" name="email" required>

    <label>Phone</label>
    <input type="text" name="phone" required>

    <label>Password</label>
    <input type="password" name="password" required>

    <label>Role</label>
    <select name="role">
      <option value="customer">Customer</option>
      <option value="agent">Delivery Agent</option>
    </select>

    <button type="submit">Sign Up</button>
  </form>
  <p style="margin-top: 14px;">Already have an account? <a href="login.php">Log in</a></p>
</div>
</body>
</html>