<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/login.php");
    exit();
}

$uid = intval($_SESSION["user_id"]);

// Summary counts
$total_scooters = intval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM SCOOTERS"))["cnt"]);
$avail_scooters = intval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM SCOOTERS WHERE status = 'available'"))["cnt"]);
$open_emerg     = intval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM EMERGENCY_REPORTS WHERE status != 'resolved'"))["cnt"]);
$total_rev      = floatval(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(total_amount), 0) AS rev FROM RESERVATIONS WHERE status != 'cancelled'"))["rev"]);

// Revenue per scooter (GROUP BY + HAVING)
$rev_sql = "SELECT s.scooter_id, s.plate_no, m.brand, m.model_name,
                   COUNT(r.reservation_id) AS trip_count,
                   SUM(r.total_amount) AS scooter_revenue
            FROM SCOOTERS s
            INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
            INNER JOIN RESERVATIONS r ON s.scooter_id = r.scooter_id
            WHERE r.status != 'cancelled'
            GROUP BY s.scooter_id, s.plate_no, m.brand, m.model_name
            HAVING SUM(r.total_amount) > 0
            ORDER BY scooter_revenue DESC";
$rev_res = mysqli_query($conn, $rev_sql);

// Idle scooters (no active or completed reservations)
$idle_sql = "SELECT s.scooter_id, s.plate_no, s.status, m.brand, m.model_name
             FROM SCOOTERS s
             INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
             WHERE NOT EXISTS (
                 SELECT 1 FROM RESERVATIONS r
                 WHERE r.scooter_id = s.scooter_id AND r.status != 'cancelled'
             )
             ORDER BY s.scooter_id ASC";
$idle_res = mysqli_query($conn, $idle_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Admin Insights</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #0f172a; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 20px; }
    .card { background: #fff; padding: 16px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); }
    .card .num { font-size: 22px; font-weight: bold; color: #1e3a5f; margin-top: 6px; }
    .panel { background: #fff; padding: 18px 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { padding: 9px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 13px; }
    th { background: #f8fafc; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot Admin</strong> — <?= htmlspecialchars($_SESSION["name"]) ?></div>
  <div>
    <a href="dashboard.php">Insights</a>
    <a href="scooters.php">Scooters &amp; Maintenance</a>
    <a href="emergencies.php">Emergency Reports</a>
    <a href="../auth/profile.php">Profile</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<div class="cards">
  <div class="card"><div>Total Scooters</div><div class="num"><?= $total_scooters ?></div></div>
  <div class="card"><div>Available Now</div><div class="num"><?= $avail_scooters ?></div></div>
  <div class="card"><div>Active Revenue</div><div class="num">BDT <?= number_format($total_rev, 2) ?></div></div>
  <div class="card"><div>Open Emergencies</div><div class="num"><?= $open_emerg ?></div></div>
</div>

<div class="panel">
  <h3>Revenue per Scooter (GROUP BY &amp; HAVING Report)</h3>
  <table>
    <tr><th>Scooter ID</th><th>Plate No</th><th>Model</th><th>Active/Completed Trips</th><th>Total Revenue</th></tr>
    <?php while ($row = mysqli_fetch_assoc($rev_res)): ?>
      <tr>
        <td>#<?= intval($row["scooter_id"]) ?></td>
        <td><?= htmlspecialchars($row["plate_no"]) ?></td>
        <td><?= htmlspecialchars($row["brand"] . " " . $row["model_name"]) ?></td>
        <td><?= intval($row["trip_count"]) ?></td>
        <td>BDT <?= number_format((float)$row["scooter_revenue"], 2) ?></td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

<div class="panel">
  <h3>Idle Scooters (No Non-Cancelled Reservations)</h3>
  <table>
    <tr><th>Scooter ID</th><th>Plate No</th><th>Model</th><th>Current Status</th></tr>
    <?php while ($idle = mysqli_fetch_assoc($idle_res)): ?>
      <tr>
        <td>#<?= intval($idle["scooter_id"]) ?></td>
        <td><?= htmlspecialchars($idle["plate_no"]) ?></td>
        <td><?= htmlspecialchars($idle["brand"] . " " . $idle["model_name"]) ?></td>
        <td><?= htmlspecialchars($idle["status"]) ?></td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

</body>
</html>