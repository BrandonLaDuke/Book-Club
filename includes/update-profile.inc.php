<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
if (isset($_POST['update-profile-submit'])) {
  require 'dbh.inc.php';

  $sql = "SELECT * FROM users;";
  $stmtCheck = $conn->query($sql);
  $users = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($users) > 0) {
  foreach ($users as $row) {
    if ($row['uidUsers'] == $_POST['username']) {
      $match = true;
      $idU = $row['idUsers'];
      $username = $row['uidUsers'];
      if (!empty($_POST['firstName'])) {
        $firstName = $_POST['firstName'];
      } else {
        $firstName = "";
      }

      $lastName = $_POST['lastName'];
      $email = $row['emailUsers'];
      $altEmail = $_POST['altEmail'];
      $password = $row['pwdUsers'];
      $profilepic = $row['profilepic'];
      $about = $_POST['about'];
      $program = $_POST['program'];
      $website = $_POST['website'];
      $goodreads = $_POST['goodreads'];

      $sql3 = "UPDATE users
      SET firstName = ?, lastName = ?, about = ?, program = ?, website = ?, goodreads = ?, altEmail = ?
      WHERE idUsers = ?";
      try {
        $stmt2 = $conn->prepare($sql3);
        $stmt2->execute([$firstName, $lastName, $about, $program, $website, $goodreads, $altEmail, $idU]);
        header("Location: ../profile.php?user=$username&success=update");
      } catch (PDOException $e) {
        header("Location: ../editprofile.php?user=$username&error=sqlerror");
        exit();
      }
    }
  }
  }
  $stmt2 = null;
  $conn = null;
} else {
  header("Location: ../index.php");
  exit();
}
