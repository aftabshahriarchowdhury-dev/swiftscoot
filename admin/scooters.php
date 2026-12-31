<?php
require_once "../config/db.php";

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../auth/login.php");
    exit();
}

$admin_id = intval($_SESSION["user_id"]);
$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "add_scooter") {
        $model_id = intval($_POST["model_id"] ?? 0);
        $plate_no = strtoupper(trim($_POST["plate_no"] ?? ""));
        $status_in = $_POST["status"] ?? "available";
        $status = in_array($status_in, ["available", "rented", "maintenance"], true) ? $status_in : "available";

        if ($model_id <= 0 || $plate_no === "") {
            $error = "Please provide a valid model and plate number.";
        } else {
            $safe_plate = mysqli_real_escape_string($conn, $plate_no);
            $safe_st    = mysqli_real_escape_string($conn, $status);
            $ins = "INSERT INTO SCOOTERS (model_id, plate_no, status) VALUES ($model_id, '$safe_plate', '$safe_st')";
            if (mysqli_query($conn, $ins)) {
                $success = "Scooter $plate_no added.";
            } else {
                $error = "Error adding scooter: " . mysqli_error($conn);
            }
        }
    } elseif ($action === "update_status") {
        $scooter_id = intval($_POST["scooter_id"] ?? 0);
        $status_in  = $_POST["status"] ?? "available";
        $status = in_array($status_in, ["available", "rented", "maintenance"], true) ? $status_in : "available";
        $safe_st = mysqli_real_escape_string($conn, $status);

        if (mysqli_query($conn, "UPDATE SCOOTERS SET status = '$safe_st' WHERE scooter_id = $scooter_id")) {
            $success = "Scooter #$scooter_id status updated to $status.";
        } else {
            $error = "Status update error: " . mysqli_error($conn);
        }
    } elseif ($action === "log_maintenance") {
        $scooter_id = intval($_POST["scooter_id"] ?? 0);
        $issue      = trim($_POST["issue"] ?? "");
        $start_date = trim($_POST["start_date"] ?? date("Y-m-d"));
        $cost       = max(0, floatval($_POST["cost"] ?? 0));

        if ($scooter_id <= 0 || $issue === "") {
            $error = "Please select a scooter and enter maintenance details.";
        } else {
            $safe_issue = mysqli_real_escape_string($conn, $issue);
            $safe_date  = mysqli_real_escape_string($conn, $start_date);
            $ins_m = "INSERT INTO MAINTENANCE_LOGS (scooter_id, admin_id, issue, start_date, end_date, cost)
                      VALUES ($scooter_id, $admin_id, '$safe_issue', '$safe_date', NULL, $cost)";
            if (mysqli_query($conn, $ins_m)) {
                mysqli_query($conn, "UPDATE SCOOTERS SET status = 'maintenance' WHERE scooter_id = $scooter_id");
                $success = "Maintenance log added and scooter #$scooter_id set to maintenance.";
            } else {
                $error = "Maintenance log error: " . mysqli_error($conn);
            }
        }
    }
}

$models_list = [];
$mr = mysqli_query($conn, "SELECT model_id, brand, model_name FROM SCOOTER_MODELS ORDER BY brand ASC");
while ($m = mysqli_fetch_assoc($mr)) {
    $models_list[] = $m;
}

$scooters_list = [];
$sr = mysqli_query($conn, "SELECT s.scooter_id, s.plate_no, s.status, m.brand, m.model_name
                           FROM SCOOTERS s
                           INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
                           ORDER BY s.scooter_id ASC");
while ($s = mysqli_fetch_assoc($scooters_list ? $sr : $sr)) {
    $scooters_list[] = $s;
}

$maint_res = mysqli_query($conn, "SELECT ml.log_id, ml.scooter_id, s.plate_no, ml.issue, ml.start_date, ml.end_date, ml.cost
                                  FROM MAINTENANCE_LOGS ml
                                  INNER JOIN SCOOTERS s ON ml.scooter_id = s.scooter_id
                                  ORDER BY ml.log_id DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Scooters &amp; Maintenance</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #0f172a; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .grid2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; margin-bottom: 20px; }
    .panel { background: #fff; padding: 18px 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
    label { display: block; margin-top: 10px; font-weight: bold; font-size: 13px; }
    input, select { width: 100%; padding: 8px; margin-top: 4px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 4px; }
    button { margin-top: 12px; padding: 8px 14px; background: #1e3a5f; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { padding: 8px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 13px; }
    th { background: #f8fafc; }
    .err { color: #b91c1c; font-weight: bold; }
    .ok { color: #15803d; font-weight: bold; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot Admin</strong> — Scooters &amp; Maintenance</div>
  <div>
    <a href="dashboard.php">Insights</a>
    <a href="scooters.php">Scooters &amp; Maintenance</a>
    <a href="emergencies.php">Emergency Reports</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if ($success): ?><p class="ok"><?= htmlspecialchars($success) ?></p><?php endif; ?>

<div class="grid2">
  <div class="panel">
    <h3>Add New Scooter</h3>
    <form method="POST">
      <input type="hidden" name="action" value="add_scooter">
      <label>Model</label>
      <select name="model_id" required>
        <?php foreach ($models_list as $m): ?>
          <option value="<?= intval($m["model_id"]) ?>"><?= htmlspecialchars($m["brand"] . " " . $m["model_name"]) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Plate Number</label>
      <input type="text" name="plate_no" placeholder="e.g., DHAKA-METRO-HA-16-9001" required>
      <label>Initial Status</label>
      <select name="status">
        <option value="available">available</option>
        <option value="rented">rented</option>
        <option value="maintenance">maintenance</option>
      </select>
      <button type="submit">Add Scooter</button>
    </form>
  </div>

  <div class="panel">
    <h3>Log Maintenance Issue</h3>
    <form method="POST">
      <input type="hidden" name="action" value="log_maintenance">
      <label>Scooter</label>
      <select name="scooter_id" required>
        <?php foreach ($scooters_list as $s): ?>
          <option value="<?= intval($s["scooter_id"]) ?>"><?= htmlspecialchars("#" . $s["scooter_id"] . " — " . $s["plate_no"] . " (" . $s["model_name"] . ")") ?></option>
        <?php endforeach; ?>
      </select>
      <label>Issue Description</label>
      <input type="text" name="issue" placeholder="e.g., Brake pad replacement" required>
      <label>Start Date</label>
      <input type="date" name="start_date" value="<?= date("Y-m-d") ?>" required>
      <label>Cost (BDT)</label>
      <input type="number" step="0.01" name="cost" value="0.00" required>
      <button type="submit">Save Maintenance Log</button>
    </form>
  </div>
</div>

<div class="panel">
  <h3>All Scooters (Update Status)</h3>
  <table>
    <tr><th>ID</th><th>Plate No</th><th>Model</th><th>Current Status</th><th>Change Status</th></tr>
    <?php foreach ($scooters_list as $s): ?>
      <tr>
        <td>#<?= intval($s["scooter_id"]) ?></td>
        <td><?= htmlspecialchars($s["plate_no"]) ?></td>
        <td><?= htmlspecialchars($s["brand"] . " " . $s["model_name"]) ?></td>
        <td><?= htmlspecialchars($s["status"]) ?></td>
        <td>
          <form method="POST" style="display:inline;">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="scooter_id" value="<?= intval($s["scooter_id"]) ?>">
            <select name="status" style="width:auto; padding:4px;">
              <option value="available" <?= $s["status"] === "available" ? "selected" : "" ?>>available</option>
              <option value="rented" <?= $s["status"] === "rented" ? "selected" : "" ?>>rented</option>
              <option value="maintenance" <?= $s["status"] === "maintenance" ? "selected" : "" ?>>maintenance</option>
            </select>
            <button type="submit" style="margin-top:0; padding:5px 10px;">Update</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="panel">
  <h3>Maintenance Logs</h3>
  <table>
    <tr><th>Log ID</th><th>Scooter</th><th>Issue</th><th>Start Date</th><th>End Date</th><th>Cost</th></tr>
    <?php while ($ml = mysqli_fetch_assoc($maint_res)): ?>
      <tr>
        <td>#<?= intval($ml["log_id"]) ?></td>
        <td><?= htmlspecialchars("#" . $ml["scooter_id"] . " (" . $ml["plate_no"] . ")") ?></td>
        <td><?= htmlspecialchars($ml["issue"]) ?></td>
        <td><?= htmlspecialchars($ml["start_date"]) ?></td>
        <td><?= htmlspecialchars($ml["end_date"] ?? "Ongoing") ?></td>
        <td>BDT <?= number_format((float)$ml["cost"], 2) ?></td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

</body>
</html>