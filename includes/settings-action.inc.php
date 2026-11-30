<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);

if (isset($_POST['turn-on-SBEL'])) {
  require 'dbh.inc.php';
  $username = $_POST['username'];
  $sql = "UPDATE users
  SET notiEmail = 1
  WHERE uidUsers = ?";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$username]);
    header("Location: ../settings.php?success=sbel-on");
  } catch (PDOException $e) {
    header("Location: ../settings.php?error=sqlerror");
    exit();
  }
} else if (isset($_POST['turn-off-SBEL'])) {
  require 'dbh.inc.php';
  $username = $_POST['username'];
  $sql = "UPDATE users
  SET notiEmail = 0
  WHERE uidUsers = ?";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$username]);
    header("Location: ../settings.php?success=sbel-off");
  } catch (PDOException $e) {
    header("Location: ../settings.php?error=sqlerror");
    exit();
  }
} else {
  header("Location: ../index.php");
  exit();
}
