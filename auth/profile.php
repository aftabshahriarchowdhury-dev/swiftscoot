<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "../config/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$uid = intval($_SESSION["user_id"]);
$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name  = trim($_POST["name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    if ($name === "" || $phone === "") {
        $error = "Name and phone cannot be empty.";
    } else {
        $safe_name  = mysqli_real_escape_string($conn, $name);
        $safe_phone = mysqli_real_escape_string($conn, $phone);
        $upd_sql = "UPDATE USERS SET name = '$safe_name', phone = '$safe_phone' WHERE user_id = $uid";
        if (mysqli_query($conn, $upd_sql)) {
            $_SESSION["name"] = $name;
            $message = "Profile updated.";
        } else {
            $error = "Update failed: " . mysqli_error($conn);
        }
    }
}

$res = mysqli_query($conn, "SELECT name, email, phone, role FROM USERS WHERE user_id = $uid");
$user = mysqli_fetch_assoc($res);
$back_url = ($_SESSION["role"] === "admin") ? "../admin/dashboard.php" : "../customer/dashboard.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Profile — SwiftScoot</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 40px; }
    .box { max-width: 440px; margin: auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
    label { display: block; margin-top: 12px; font-weight: bold; }
    input { width: 100%; padding: 8px; margin-top: 4px; box-sizing: border-box; }
    button { margin-top: 16px; width: 100%; padding: 10px; background: #1e3a5f; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
    .err { color: #b91c1c; margin-top: 10px; }
    .ok { color: #15803d; margin-top: 10px; }
  </style>
</head>
<body>
<div class="box">
  <h2>Edit Profile (<?= htmlspecialchars($user["role"]) ?>)</h2>
  <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
  <?php if ($message): ?><p class="ok"><?= htmlspecialchars($message) ?></p><?php endif; ?>
  <form method="POST">
    <label>Email (read-only)</label>
    <input type="email" value="<?= htmlspecialchars($user["email"]) ?>" disabled>

    <label>Full Name</label>
    <input type="text" name="name" value="<?= htmlspecialchars($user["name"]) ?>" required>

    <label>Phone</label>
    <input type="text" name="phone" value="<?= htmlspecialchars($user["phone"]) ?>" required>

    <button type="submit">Save Changes</button>
  </form>
  <p style="margin-top: 14px;"><a href="<?= $back_url ?>">Back to Dashboard</a> | <a href="logout.php">Log out</a></p>
</div>
</body>
</html>