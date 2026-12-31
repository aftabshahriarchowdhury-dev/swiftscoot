<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "../config/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

$uid = intval($_SESSION["user_id"]);
$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $scooter_id  = intval($_POST["scooter_id"] ?? 0);
    $type_in     = $_POST["type"] ?? "Breakdown";
    $allowed_t   = ["Breakdown", "Accident", "Battery Dead", "Flat Tire", "Other"];
    $type        = in_array($type_in, $allowed_t, true) ? $type_in : "Other";
    $description = trim($_POST["description"] ?? "");
    $lat_raw     = trim($_POST["latitude"] ?? "");
    $lng_raw     = trim($_POST["longitude"] ?? "");

    if ($scooter_id <= 0 || $description === "") {
        $error = "Please select a scooter and describe the issue.";
    } else {
        $safe_type = mysqli_real_escape_string($conn, $type);
        $safe_desc = mysqli_real_escape_string($conn, $description);
        $lat_sql   = ($lat_raw !== "" && is_numeric($lat_raw)) ? floatval($lat_raw) : "NULL";
        $lng_sql   = ($lng_raw !== "" && is_numeric($lng_raw)) ? floatval($lng_raw) : "NULL";

        $ins_sql = "INSERT INTO EMERGENCY_REPORTS (user_id, scooter_id, type, description, latitude, longitude, status)
                    VALUES ($uid, $scooter_id, '$safe_type', '$safe_desc', $lat_sql, $lng_sql, 'open')";
        if (mysqli_query($conn, $ins_sql)) {
            $n_msg = mysqli_real_escape_string($conn, "Emergency ($type) reported for scooter #$scooter_id.");
            mysqli_query($conn, "INSERT INTO NOTIFICATIONS (user_id, reservation_id, type, message, is_read)
                                 VALUES ($uid, NULL, 'Emergency Alert', '$n_msg', 0)");
            $success = "Emergency report submitted. Support has been notified.";
        } else {
            $error = "Failed to submit report: " . mysqli_error($conn);
        }
    }
}

$sc_res = mysqli_query($conn, "SELECT s.scooter_id, s.plate_no, m.model_name
                               FROM SCOOTERS s
                               INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
                               ORDER BY s.scooter_id ASC");

$my_reports = mysqli_query($conn, "SELECT report_id, scooter_id, type, description, status, reported_at
                                   FROM EMERGENCY_REPORTS
                                   WHERE user_id = $uid
                                   ORDER BY reported_at DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Emergency Assistance</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #1e3a5f; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .panel { max-width: 640px; margin: 0 auto 20px auto; background: #fff; padding: 22px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); }
    label { display: block; margin-top: 10px; font-weight: bold; font-size: 14px; }
    input, select, textarea { width: 100%; padding: 8px; margin-top: 4px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 4px; }
    button { margin-top: 14px; padding: 10px 16px; background: #dc2626; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { padding: 8px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 13px; }
    .err { color: #b91c1c; font-weight: bold; }
    .ok { color: #15803d; font-weight: bold; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot</strong> — Emergency &amp; Breakdown Assistance</div>
  <div>
    <a href="dashboard.php">Scooters</a>
    <a href="book.php">Book Ride</a>
    <a href="history.php">My Trips &amp; Payments</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<div class="panel">
  <h2>Report Breakdown or Emergency</h2>
  <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
  <?php if ($success): ?><p class="ok"><?= htmlspecialchars($success) ?></p><?php endif; ?>

  <form method="POST">
    <label>Scooter</label>
    <select name="scooter_id" required>
      <?php while ($sc = mysqli_fetch_assoc($sc_res)): ?>
        <option value="<?= intval($sc["scooter_id"]) ?>">
          <?= htmlspecialchars("#" . $sc["scooter_id"] . " — " . $sc["model_name"] . " (" . $sc["plate_no"] . ")") ?>
        </option>
      <?php endwhile; ?>
    </select>

    <label>Emergency Type</label>
    <select name="type">
      <option value="Breakdown">Breakdown</option>
      <option value="Flat Tire">Flat Tire</option>
      <option value="Battery Dead">Battery Dead</option>
      <option value="Accident">Accident</option>
      <option value="Other">Other</option>
    </select>

    <label>Description &amp; Location Details in Dhaka</label>
    <textarea name="description" rows="3" required placeholder="e.g., Flat rear tire near Mirpur Road, Dhaka"></textarea>

    <label>Latitude (Optional)</label>
    <input type="text" name="latitude" placeholder="e.g., 23.7516">

    <label>Longitude (Optional)</label>
    <input type="text" name="longitude" placeholder="e.g., 90.3684">

    <button type="submit">Send Emergency Request</button>
  </form>
</div>

<div class="panel">
  <h3>My Submitted Emergency Reports</h3>
  <table>
    <tr><th>ID</th><th>Scooter</th><th>Type</th><th>Status</th><th>Reported At</th></tr>
    <?php while ($rep = mysqli_fetch_assoc($my_reports)): ?>
      <tr>
        <td>#<?= intval($rep["report_id"]) ?></td>
        <td>#<?= intval($rep["scooter_id"]) ?></td>
        <td><?= htmlspecialchars($rep["type"]) ?></td>
        <td><?= htmlspecialchars($rep["status"]) ?></td>
        <td><?= htmlspecialchars($rep["reported_at"]) ?></td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

</body>
</html>