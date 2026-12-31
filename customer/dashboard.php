<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once "../config/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: ../auth/login.php");
    exit();
}

$uid  = intval($_SESSION["user_id"]);
$role = $_SESSION["role"] ?? "customer";

// Mark notification as read if requested
if (isset($_GET["mark_read"])) {
    $nid = intval($_GET["mark_read"]);
    mysqli_query($conn, "UPDATE NOTIFICATIONS SET is_read = 1 WHERE notification_id = $nid AND user_id = $uid");
    header("Location: dashboard.php");
    exit();
}

$search     = trim($_GET["search"] ?? "");
$max_rate   = floatval($_GET["max_rate"] ?? 500);
if ($max_rate <= 0) {
    $max_rate = 500;
}
$status_f   = $_GET["status"] ?? "all";

$safe_search = mysqli_real_escape_string($conn, $search);
$where_clauses = ["m.base_hourly_rate BETWEEN 0 AND $max_rate"];

if ($search !== "") {
    $where_clauses[] = "(m.brand LIKE '%$safe_search%' OR m.model_name LIKE '%$safe_search%' OR s.plate_no LIKE '%$safe_search%')";
}

if (in_array($status_f, ["available", "rented", "maintenance"], true)) {
    $safe_status = mysqli_real_escape_string($conn, $status_f);
    $where_clauses[] = "s.status = '$safe_status'";
}

$where_sql = implode(" AND ", $where_clauses);

$scooters_sql = "SELECT s.scooter_id, s.plate_no, s.status,
                        m.brand, m.model_name, m.fuel_type, m.top_speed_kmh, m.base_hourly_rate
                 FROM SCOOTERS s
                 INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
                 WHERE $where_sql
                 ORDER BY m.base_hourly_rate ASC, s.scooter_id ASC";
$scooters_res = mysqli_query($conn, $scooters_sql);

$notif_sql = "SELECT notification_id, type, message, is_read, created_at
              FROM NOTIFICATIONS
              WHERE user_id = $uid
              ORDER BY created_at DESC
              LIMIT 6";
$notif_res = mysqli_query($conn, $notif_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Dashboard</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #1e3a5f; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .panel { background: #fff; padding: 18px 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
    .filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; }
    .filters label { display: block; font-size: 12px; font-weight: bold; margin-bottom: 4px; }
    .filters input, .filters select, .filters button { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; }
    .filters button { background: #1e3a5f; color: #fff; border: none; cursor: pointer; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { padding: 10px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 14px; }
    th { background: #f8fafc; }
    .badge { padding: 3px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; text-transform: uppercase; }
    .available { background: #dcfce7; color: #166534; }
    .rented { background: #fef3c7; color: #92400e; }
    .maintenance { background: #fee2e2; color: #991b1b; }
    .btn-book { display: inline-block; padding: 6px 12px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 4px; font-size: 13px; }
    .unread { font-weight: bold; background: #eff6ff; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot</strong> — Welcome, <?= htmlspecialchars($_SESSION["name"]) ?> (<?= htmlspecialchars($role) ?>)</div>
  <div>
    <a href="dashboard.php">Scooters</a>
    <a href="book.php">Book Ride</a>
    <a href="history.php">My Trips &amp; Payments</a>
    <a href="emergency.php">Emergency Help</a>
    <a href="../auth/profile.php">Profile</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<div class="panel">
  <h3>Notifications &amp; Alerts</h3>
  <table>
    <tr><th>Type</th><th>Message</th><th>Time</th><th>Action</th></tr>
    <?php while ($n = mysqli_fetch_assoc($notif_res)): ?>
      <tr class="<?= $n["is_read"] ? "" : "unread" ?>">
        <td><?= htmlspecialchars($n["type"]) ?></td>
        <td><?= htmlspecialchars($n["message"]) ?></td>
        <td><?= htmlspecialchars($n["created_at"]) ?></td>
        <td>
          <?php if (!$n["is_read"]): ?>
            <a href="dashboard.php?mark_read=<?= intval($n["notification_id"]) ?>">Mark Read</a>
          <?php else: ?>
            Read
          <?php endif; ?>
        </td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

<div class="panel">
  <h3>Live Scooter Listings</h3>
  <form method="GET" class="filters">
    <div>
      <label>Search Model / Brand / Plate</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g., Akij, Dio, HA-11">
    </div>
    <div>
      <label>Max Hourly Rate (BDT)</label>
      <input type="number" name="max_rate" step="10" value="<?= htmlspecialchars((string)$max_rate) ?>">
    </div>
    <div>
      <label>Status</label>
      <select name="status">
        <option value="all" <?= $status_f === "all" ? "selected" : "" ?>>All</option>
        <option value="available" <?= $status_f === "available" ? "selected" : "" ?>>Available</option>
        <option value="rented" <?= $status_f === "rented" ? "selected" : "" ?>>Rented</option>
        <option value="maintenance" <?= $status_f === "maintenance" ? "selected" : "" ?>>Maintenance</option>
      </select>
    </div>
    <div>
      <button type="submit">Filter</button>
    </div>
  </form>

  <table>
    <tr>
      <th>Plate No</th>
      <th>Brand &amp; Model</th>
      <th>Fuel</th>
      <th>Top Speed</th>
      <th>Hourly Rate</th>
      <th>Live Status</th>
      <th>Action</th>
    </tr>
    <?php while ($s = mysqli_fetch_assoc($scooters_res)): ?>
      <tr>
        <td><?= htmlspecialchars($s["plate_no"]) ?></td>
        <td><?= htmlspecialchars($s["brand"] . " " . $s["model_name"]) ?></td>
        <td><?= htmlspecialchars($s["fuel_type"]) ?></td>
        <td><?= htmlspecialchars($s["top_speed_kmh"]) ?> km/h</td>
        <td>BDT <?= number_format((float)$s["base_hourly_rate"], 2) ?>/hr</td>
        <td><span class="badge <?= htmlspecialchars($s["status"]) ?>"><?= htmlspecialchars($s["status"]) ?></span></td>
        <td>
          <?php if ($s["status"] === "available"): ?>
            <a class="btn-book" href="book.php?scooter_id=<?= intval($s["scooter_id"]) ?>">Reserve</a>
          <?php else: ?>
            —
          <?php endif; ?>
        </td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

</body>
</html>