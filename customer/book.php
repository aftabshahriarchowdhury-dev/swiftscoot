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

// Fetch available scooters + model rates
$scooters = [];
$sc_sql = "SELECT s.scooter_id, s.plate_no, s.status, m.brand, m.model_name, m.fuel_type, m.base_hourly_rate
           FROM SCOOTERS s
           INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
           WHERE s.status = 'available'
           ORDER BY s.scooter_id ASC";
$sc_res = mysqli_query($conn, $sc_sql);
while ($row = mysqli_fetch_assoc($sc_res)) {
    $scooters[] = $row;
}

// Fetch rental packages
$packages = [];
$pkg_sql = "SELECT package_id, name, duration_hours, discount_percent
            FROM RENTAL_PACKAGES
            ORDER BY duration_hours ASC";
$pkg_res = mysqli_query($conn, $pkg_sql);
while ($row = mysqli_fetch_assoc($pkg_res)) {
    $packages[] = $row;
}

// Helper: calculate fare using package discount + optional promo code (no price caps)
function calculate_fare(float $hourly_rate, int $duration_hours, int $qty, float $discount_percent, ?array $promo): array {
    $qty = max(1, $qty);
    $raw_subtotal = $hourly_rate * $duration_hours * $qty;
    $package_discount = $raw_subtotal * ($discount_percent / 100.0);
    $subtotal = max(0.0, $raw_subtotal - $package_discount);

    $promo_discount = 0.0;
    if ($promo !== null) {
        $min_amt = floatval($promo["min_amount"]);
        if ($subtotal >= $min_amt) {
            if ($promo["discount_type"] === "percent") {
                $promo_discount = $subtotal * (floatval($promo["discount_value"]) / 100.0);
            } else {
                $promo_discount = floatval($promo["discount_value"]);
            }
        }
    }

    $promo_discount = min($promo_discount, $subtotal);
    $total = round(max(0.0, $subtotal - $promo_discount), 2);

    return [
        "raw_subtotal"   => round($raw_subtotal, 2),
        "subtotal"       => round($subtotal, 2),
        "promo_discount" => round($promo_discount, 2),
        "total"          => $total,
    ];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $scooter_id = intval($_POST["scooter_id"] ?? 0);
    $package_id = intval($_POST["package_id"] ?? 0);
    $quantity   = max(1, intval($_POST["quantity"] ?? 1));
    $start_raw  = trim($_POST["start_time"] ?? "");
    $promo_code = strtoupper(trim($_POST["promo_code"] ?? ""));
    $method_in  = $_POST["payment_method"] ?? "bKash";
    $allowed_m  = ["bKash", "Nagad", "Card", "Cash"];
    $method     = in_array($method_in, $allowed_m, true) ? $method_in : "bKash";

    $start_ts = strtotime($start_raw);
    if ($scooter_id <= 0 || $package_id <= 0 || $start_ts === false) {
        $error = "Please select a scooter, rental package, and valid start time.";
    } else {
        // Verify scooter & hourly rate
        $s_q = mysqli_query($conn, "SELECT s.scooter_id, s.status, m.base_hourly_rate
                                    FROM SCOOTERS s
                                    INNER JOIN SCOOTER_MODELS m ON s.model_id = m.model_id
                                    WHERE s.scooter_id = $scooter_id LIMIT 1");
        $scooter = mysqli_fetch_assoc($s_q);

        // Verify package
        $p_q = mysqli_query($conn, "SELECT package_id, duration_hours, discount_percent
                                    FROM RENTAL_PACKAGES
                                    WHERE package_id = $package_id LIMIT 1");
        $package = mysqli_fetch_assoc($p_q);

        if (!$scooter || $scooter["status"] !== "available") {
            $error = "Selected scooter is not currently available.";
        } elseif (!$package) {
            $error = "Selected rental package does not exist.";
        } else {
            $duration_hours = intval($package["duration_hours"]);
            $start_dt = date("Y-m-d H:i:s", $start_ts);
            $end_dt   = date("Y-m-d H:i:s", $start_ts + ($duration_hours * 3600));

            // Double-booking overlap check
            $esc_start = mysqli_real_escape_string($conn, $start_dt);
            $esc_end   = mysqli_real_escape_string($conn, $end_dt);
            $ov_q = mysqli_query($conn, "SELECT COUNT(*) AS cnt
                                         FROM RESERVATIONS
                                         WHERE scooter_id = $scooter_id
                                           AND status IN ('pending', 'confirmed')
                                           AND NOT (d_time <= '$esc_start' OR start_time >= '$esc_end')");
            $ov_row = mysqli_fetch_assoc($ov_q);

            if (intval($ov_row["cnt"] ?? 0) > 0) {
                $error = "This scooter is already reserved during that time window.";
            } else {
                // Optional promo lookup
                $promo = null;
                $promo_id_sql = "NULL";
                if ($promo_code !== "") {
                    $esc_code = mysqli_real_escape_string($conn, $promo_code);
                    $pr_q = mysqli_query($conn, "SELECT * FROM PROMO_CODES
                                                 WHERE code = '$esc_code'
                                                   AND is_active = 1
                                                   AND CURDATE() BETWEEN valid_from AND valid_to
                                                 LIMIT 1");
                    $promo = mysqli_fetch_assoc($pr_q) ?: null;
                    if ($promo === null) {
                        $error = "Invalid or expired promo code.";
                    } else {
                        $promo_id_sql = intval($promo["promo_id"]);
                    }
                }

                if ($error === "") {
                    $calc = calculate_fare(
                        floatval($scooter["base_hourly_rate"]),
                        $duration_hours,
                        $quantity,
                        floatval($package["discount_percent"]),
                        $promo
                    );

                    mysqli_begin_transaction($conn);
                    try {
                        $ins_res = "INSERT INTO RESERVATIONS
                                      (customer_id, scooter_id, package_id, promo_id, quantity, start_time, d_time, subtotal, total_amount, status)
                                      VALUES ($uid, $scooter_id, $package_id, $promo_id_sql, $quantity, '$esc_start', '$esc_end', {$calc['subtotal']}, {$calc['total']}, 'confirmed')";
                        if (!mysqli_query($conn, $ins_res)) {
                            throw new Exception(mysqli_error($conn));
                        }
                        $res_id = mysqli_insert_id($conn);

                        if (!mysqli_query($conn, "UPDATE SCOOTERS SET status = 'rented' WHERE scooter_id = $scooter_id")) {
                            throw new Exception(mysqli_error($conn));
                        }

                        $esc_method = mysqli_real_escape_string($conn, $method);
                        $ins_txn = "INSERT INTO TRANSACTIONS
                                      (user_id, reservation_id, type, amount, method, status)
                                      VALUES ($uid, $res_id, 'payment', {$calc['total']}, '$esc_method', 'paid')";
                        if (!mysqli_query($conn, $ins_txn)) {
                            throw new Exception(mysqli_error($conn));
                        }

                        $msg = mysqli_real_escape_string(
                            $conn,
                            "Booking #$res_id confirmed for scooter #$scooter_id (BDT " . number_format($calc["total"], 2) . ")."
                        );
                        mysqli_query($conn, "INSERT INTO NOTIFICATIONS (user_id, reservation_id, type, message, is_read)
                                             VALUES ($uid, $res_id, 'Booking Confirmed', '$msg', 0)");

                        mysqli_commit($conn);
                        $success = "Booking #$res_id confirmed! Total paid: BDT " . number_format($calc["total"], 2);
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $error = "Booking failed: " . $e->getMessage();
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>SwiftScoot — Book a Scooter</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 24px; color: #1e293b; }
    .topbar { display: flex; justify-content: space-between; align-items: center; background: #1e3a5f; color: #fff; padding: 14px 20px; border-radius: 8px; margin-bottom: 20px; }
    .topbar a { color: #e2e8f0; margin-left: 14px; text-decoration: none; font-weight: bold; }
    .panel { max-width: 640px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); }
    label { display: block; margin-top: 12px; font-weight: bold; font-size: 14px; }
    input, select { width: 100%; padding: 9px; margin-top: 4px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 4px; }
    .estimate { margin-top: 16px; padding: 12px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; }
    button { margin-top: 16px; width: 100%; padding: 11px; background: #1e3a5f; color: #fff; border: none; border-radius: 4px; font-size: 15px; cursor: pointer; }
    .err { color: #b91c1c; font-weight: bold; }
    .ok { color: #15803d; font-weight: bold; }
  </style>
</head>
<body>

<div class="topbar">
  <div><strong>SwiftScoot</strong> — Book a Ride</div>
  <div>
    <a href="dashboard.php">Scooters</a>
    <a href="history.php">My Trips &amp; Payments</a>
    <a href="emergency.php">Emergency Help</a>
    <a href="../auth/logout.php">Logout</a>
  </div>
</div>

<div class="panel">
  <h2>Reserve a Scooter</h2>
  <?php if ($error): ?><p class="err"><?= htmlspecialchars($error) ?></p><?php endif; ?>
  <?php if ($success): ?><p class="ok"><?= htmlspecialchars($success) ?></p><?php endif; ?>

  <form method="POST">
    <label>Available Scooter</label>
    <select name="scooter_id" id="scooter_id" required onchange="updateEstimate()">
      <?php foreach ($scooters as $sc): ?>
        <option value="<?= intval($sc["scooter_id"]) ?>" data-rate="<?= floatval($sc["base_hourly_rate"]) ?>">
          <?= htmlspecialchars("#" . $sc["scooter_id"] . " — " . $sc["brand"] . " " . $sc["model_name"] . " (" . $sc["plate_no"] . ") — BDT " . $sc["base_hourly_rate"] . "/hr") ?>
        </option>
      <?php endforeach; ?>
    </select>

    <label>Rental Package</label>
    <select name="package_id" id="package_id" required onchange="updateEstimate()">
      <?php foreach ($packages as $pkg): ?>
        <option
          value="<?= intval($pkg["package_id"]) ?>"
          data-hours="<?= intval($pkg["duration_hours"]) ?>"
          data-discount="<?= floatval($pkg["discount_percent"]) ?>">
          <?= htmlspecialchars($pkg["name"] . " (" . $pkg["duration_hours"] . "h, " . $pkg["discount_percent"] . "% off)") ?>
        </option>
      <?php endforeach; ?>
    </select>

    <label>Quantity</label>
    <input type="number" name="quantity" id="quantity" min="1" max="5" value="1" required oninput="updateEstimate()">

    <label>Start Date &amp; Time</label>
    <input type="datetime-local" name="start_time" value="<?= date('Y-m-d\TH:i', strtotime('+26 hours')) ?>" required>

    <label>Promo Code (Optional)</label>
    <input type="text" name="promo_code" placeholder="e.g., DHAKA20 or BRACU100">

    <label>Payment Method</label>
    <select name="payment_method">
      <option value="bKash">bKash</option>
      <option value="Nagad">Nagad</option>
      <option value="Card">Card</option>
      <option value="Cash">Cash</option>
    </select>

    <div class="estimate" id="estimateBox">Estimated Total: BDT 0.00</div>

    <button type="submit">Confirm Booking</button>
  </form>
</div>

<script>
function updateEstimate() {
  const scSel = document.getElementById("scooter_id");
  const pkgSel = document.getElementById("package_id");
  const qty = Math.max(1, parseInt(document.getElementById("quantity").value || "1", 10));

  const scOpt = scSel.options[scSel.selectedIndex];
  const pkgOpt = pkgSel.options[pkgSel.selectedIndex];
  if (!scOpt || !pkgOpt) return;

  const rate = parseFloat(scOpt.dataset.rate || "0");
  const hours = parseInt(pkgOpt.dataset.hours || "1", 10);
  const discount = parseFloat(pkgOpt.dataset.discount || "0");

  const subtotal = rate * hours * qty * (1 - discount / 100);

  document.getElementById("estimateBox").textContent =
    "Estimated Total (before promo): BDT " + subtotal.toFixed(2);
}
updateEstimate();
</script>
</body>
</html>