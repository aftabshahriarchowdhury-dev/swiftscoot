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

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_reservation_id"])) {
    $res_id = intval($_POST["cancel_reservation_id"]);
    $reason = trim($_POST["reason"] ?? "Cancelled by user");

    $r_sql = "SELECT * FROM RESERVATIONS WHERE reservation_id = $res_id AND customer_id = $uid LIMIT 1";
    $r_row = mysqli_fetch_assoc(mysqli_query($conn, $r_sql));

    if (!$r_row) {
        $error = "Reservation not found.";
    } elseif ($r_row["status"] === "cancelled" || $r_row["status"] === "completed") {
        $error = "Only active reservations can be cancelled.";
    } else {
        $hours_before = max(0, (strtotime($r_row["start_time"]) - time()) / 3600);
        $pol_sql = "SELECT * FROM CANCELLATION_POLICIES
                    WHERE min_hours_before <= $hours_before
                    ORDER BY min_hours_before DESC
                    LIMIT 1";
        $pol_row = mysqli_fetch_assoc(mysqli_query($conn, $pol_sql));
        $policy_id = $pol_row ? intval($pol_row["policy_id"]) : 3;
        $refund_pct = $pol_row ? floatval($pol_row["refund_percent"]) : 0.0;
        $refund_amt = round(floatval($r_row["total_amount"]) * ($refund_pct / 100), 2);

        $safe_reason = mysqli_real_escape_string($conn, $reason);
        $ins_c = "INSERT INTO CANCELLATIONS (reservation_id, policy_id, reason, refund_amount)
                  VALUES ($res_id, $policy_id, '$safe_reason', $refund_amt)";

        if (mysqli_query($conn, $ins_c)) {
            mysqli_query($conn, "UPDATE RESERVATIONS SET status = 'cancelled' WHERE reservation_id = $res_id");
            $sc_id = intval($r_row["scooter_id"]);
            mysqli_query($conn, "UPDATE SCOOTERS SET status = 'available' WHERE scooter_id = $sc_id");
            if ($refund_amt > 0) {
                mysqli_query($conn, "INSERT INTO TRANSACTIONS (user_id, reservation_id, type, amount, method, status)
                                     VALUES ($uid, $res_id, 'refund', $refund_amt, 'bKash', 'refunded')");
            }
            $n_msg = mysqli_real_escape_string($conn, "Booking #$res_id cancelled. Refund: BDT $refund_amt ($refund_pct%).");
            mysqli_query($conn, "INSERT INTO NOTIFICATIONS (user_id, reservation_id, type, message, is_read)
                                 VALUES ($uid, $res_id, 'Booking Cancelled', '$n_msg', 0)");
            $success = "Booking #$res_id cancelled. Refund amount: BDT " . number_format($refund_amt, 2);
        } else {
            $error = "Cancellation error: " . mysqli_error($conn);
        }
    }
}

$trips_sql = "SELECT r.reservation_id, r.start_time, r.d_time, r.total_amount, r.status,
                     s.plate_no, m.brand, m.model_name, p.name AS package_name
              FROM RESERVATIONS r
              INNER JOIN SCOOTERS s ON r.scooter_id = s.scooter_id
              INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
              INNER JOIN RENTAL_PACKAGES p ON r.package_id = p.package_id
              WHERE r.customer_id = $uid
              ORDER BY r.created_at DESC";
$trips_res = mysqli_query($conn, $trips_sql);

$tx_sql = "SELECT txn_id, reservation_id, type, amount, method, status, created_at
           FROM TRANSACTIONS
           WHERE user_id = $uid
           ORDER BY created_at DESC";
$tx_res = mysqli_query($conn, $tx_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Trips &amp; Payments</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #1e3a5f; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .panel { background: #fff; padding: 18px 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 20px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { padding: 9px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 13px; }
    th { background: #f8fafc; }
    .err { color: #b91c1c; font-weight: bold; }
    .ok { color: #15803d; font-weight: bold; }
    button { padding: 5px 10px; background: #dc2626; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot</strong> — Rental History &amp; Transactions</div>
  <div>
    <a href="dashboard.php">Scooters</a>
    <a href="book.php">Book Ride</a>
    <a href="emergency.php">Emergency Help</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if ($success): ?><p class="ok"><?= htmlspecialchars($success) ?></p><?php endif; ?>

<div class="panel">
  <h3>My Reservations</h3>
  <table>
    <tr>
      <th>ID</th><th>Scooter</th><th>Package</th><th>Start</th><th>End (d_time)</th><th>Total</th><th>Status</th><th>Cancel</th>
    </tr>
    <?php while ($t = mysqli_fetch_assoc($trips_res)): ?>
      <tr>
        <td>#<?= intval($t["reservation_id"]) ?></td>
        <td><?= htmlspecialchars($t["brand"] . " " . $t["model_name"] . " (" . $t["plate_no"] . ")") ?></td>
        <td><?= htmlspecialchars($t["package_name"]) ?></td>
        <td><?= htmlspecialchars($t["start_time"]) ?></td>
        <td><?= htmlspecialchars($t["d_time"]) ?></td>
        <td>BDT <?= number_format((float)$t["total_amount"], 2) ?></td>
        <td><?= htmlspecialchars($t["status"]) ?></td>
        <td>
          <?php if ($t["status"] === "confirmed" || $t["status"] === "pending"): ?>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="cancel_reservation_id" value="<?= intval($t["reservation_id"]) ?>">
              <input type="text" name="reason" placeholder="Reason" style="width:110px; padding:4px;">
              <button type="submit">Cancel</button>
            </form>
          <?php else: ?>
            —
          <?php endif; ?>
        </td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

<div class="panel">
  <h3>Payment &amp; Refund Transactions</h3>
  <table>
    <tr><th>Txn ID</th><th>Booking #</th><th>Type</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr>
    <?php while ($tx = mysqli_fetch_assoc($tx_res)): ?>
      <tr>
        <td>#<?= intval($tx["txn_id"]) ?></td>
        <td>#<?= intval($tx["reservation_id"]) ?></td>
        <td><?= htmlspecialchars($tx["type"]) ?></td>
        <td>BDT <?= number_format((float)$tx["amount"], 2) ?></td>
        <td><?= htmlspecialchars($tx["method"]) ?></td>
        <td><?= htmlspecialchars($tx["status"]) ?></td>
        <td><?= htmlspecialchars($tx["created_at"]) ?></td>
      </tr>
    <?php endwhile; ?>
  </table>
</div>

</body>
</html>