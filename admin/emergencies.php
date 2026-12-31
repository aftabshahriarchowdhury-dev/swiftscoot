<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/login.php");
    exit();
}

$admin_id = intval($_SESSION["user_id"]);
$success = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["report_id"])) {
    $report_id = intval($_POST["report_id"]);
    $new_st_in = $_POST["status"] ?? "resolved";
    $new_st = in_array($new_st_in, ["open", "in_progress", "resolved"], true) ? $new_st_in : "resolved";
    $safe_st = mysqli_real_escape_string($conn, $new_st);
    $resolved_sql = ($new_st === "resolved") ? "NOW()" : "NULL";

    $upd = "UPDATE EMERGENCY_REPORTS
            SET status = '$safe_st', handled_by = $admin_id, resolved_at = $resolved_sql
            WHERE report_id = $report_id";
    if (mysqli_query($conn, $upd)) {
        $success = "Emergency report #$report_id updated to $new_st.";
    } else {
        $error = "Update error: " . mysqli_error($conn);
    }
}

$rep_sql = "SELECT er.report_id, er.type, er.description, er.latitude, er.longitude,
                   er.status, er.reported_at, er.resolved_at,
                   u.name AS reporter_name, u.phone AS reporter_phone,
                   s.plate_no
            FROM EMERGENCY_REPORTS er
            INNER JOIN USERS u ON er.user_id = u.user_id
            INNER JOIN SCOOTERS s ON er.scooter_id = s.scooter_id
            ORDER BY er.reported_at DESC";
$rep_res = mysqli_query($conn, $rep_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Emergency Reports</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #0f172a; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .panel { background: #fff; padding: 18px 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { padding: 9px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 13px; }
    th { background: #f8fafc; }
    select, button { padding: 5px 8px; border-radius: 4px; }
    button { background: #1e3a5f; color: #fff; border: none; cursor: pointer; }
    .ok { color: #15803d; font-weight: bold; }
    .err { color: #b91c1c; font-weight: bold; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot Admin</strong> — Emergency Reports</div>
  <div>
    <a href="dashboard.php">Insights</a>
    <a href="scooters.php">Scooters &amp; Maintenance</a>
    <a href="emergencies.php">Emergency Reports</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if ($success): ?><p class="ok"><?= htmlspecialchars($success) ?></p><?php endif; ?>

<div class="panel">
  <h3>Reported Emergencies &amp; Breakdowns</h3>
  <table>
    <tr>
      <th>ID</th><th>User</th><th>Scooter</th><th>Type</th><th>Description</th><th>Coords</th><th>Status</th><th>Update</th>
    </tr>
    <?php while ($r = mysqli_fetch_assoc($rep_res)): ?>
      <tr>
        <td>#<?= intval($r["report_id"]) ?></td>
        <td><?= htmlspecialchars($r["reporter_name"] . " (" . $r["reporter_phone"] . ")") ?></td>
        <td><?= htmlspecialchars($r["plate_no"]) ?></td>
        <td><?= htmlspecialchars($r["type"]) ?></td>
        <td><?= htmlspecialchars($r["description"]) ?></td>
        <td><?= htmlspecialchars(($r["latitude"] ?? "-") . ", " . ($r["longitude"] ?? "-")) ?></td>
        <td><?= htmlspecialchars($r["status"]) ?></td>
        <td>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="report_id" value="<?= intval($r["report_id"]) ?>">
            <select name="status">
              <option value="open" <?= $r["status"] === "open" ? "selected" : "" ?>>open</option>
              <option value="in_progress" <?= $r["status"] === "in_progress" ? "selected" : "" ?>>in_progress</option>
              <option value="resolved" <?= $r["status"] === "resolved" ? "selected" : "" ?>>resolved</option>
            </select>
            <button type="submit">Save</button>
          </form>
        </td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

</body>
</html>