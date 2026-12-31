<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "config/db.php";
if (!isset($_SESSION["user_id"])) {
    header("Location: auth/login.php");
    exit();
}
if ($_SESSION["role"] === "admin") {
    header("Location: admin/dashboard.php");
} else {
    header("Location: customer/dashboard.php");
}
exit();