<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
if (isset($_POST['createannouncement'])) {
  require 'dbh.inc.php';

  $sql = "SELECT announcement FROM announcements;";
  $stmtCheck = $conn->query($sql);
  $rows = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
  foreach ($rows as $row) {

    $match = true;
    $idAnnouncement = 1;
    $announcement = $_POST['announcement'];

    try {
      $sql3 = "UPDATE announcements
      SET announcement = ?
      WHERE idAnnouncement = ?";
      $stmt2 = $conn->prepare($sql3);
      $stmt2->execute([$announcement, $idAnnouncement]);
      header("Location: ../adminpanel.php?success=updatedannouncement");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }

  }
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['deleteannouncement'])) {
  require 'dbh.inc.php';

  $sql = "SELECT * FROM announcements;";
  $stmtCheck = $conn->query($sql);
  $rows = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
  foreach ($rows as $row) {

    $match = true;
    $idAnnouncement = 1;
    $announcement = "";

    try {
      $sql3 = "UPDATE announcements
      SET announcement = ?
      WHERE idAnnouncement = ?";
      $stmt2 = $conn->prepare($sql3);
      $stmt2->execute([$announcement, $idAnnouncement]);
      header("Location: ../adminpanel.php?success=updatedannouncement");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }

  }
  $stmt2 = null;
  $conn = null;

} else if (isset($_POST['upcomming-book-submit'])){
  require 'dbh.inc.php';
  $booktitle = $_POST['upbooktitle'];
  $author = $_POST['upbookauthor'];
  $bookURL = $_POST['upbookurl'];



  if (empty($booktitle) || empty($author)) {
    header("Location: ../adminpanel.php?error=emptyfields&booktitle=".$booktitle."&author=".$author);
    exit();
  } else {
    $sql = "INSERT INTO upcommingBooks (bookTitle, bookAuthor, bookUrl) VALUES (?, ?, ?)";
    try {
      $stmt = $conn->prepare($sql);
      $stmt->execute([$booktitle, $author, $bookURL]);
      header("Location: ../adminpanel.php?add_book=success");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }


$stmt = null;
$conn = null;
} else {
  header("Location: ../index.php");
  exit();
}
