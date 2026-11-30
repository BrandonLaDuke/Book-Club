<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);

if (isset($_POST['bookworm-message'])) {
  $msg = $_POST['announcement'];
  require 'bookworm.inc.php';
  $webhookurl = $bookworm_webhook;

  $json_data = array ('content'=>"$msg", "username" => "Bookworm");
  $make_json = json_encode($json_data);
  $ch = curl_init( $webhookurl );
  curl_setopt( $ch, CURLOPT_HTTPHEADER, array('Content-type: application/json'));
  curl_setopt( $ch, CURLOPT_POST, 1);
  curl_setopt( $ch, CURLOPT_POSTFIELDS, $make_json);
  curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 1);
  curl_setopt( $ch, CURLOPT_HEADER, 0);
  curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1);
  $response = curl_exec( $ch );
  header("Location: ../adminpanel.php?success=messagesent");
  exit();

} else if (isset($_POST['email-blast'])) {

  require 'dbh.inc.php';
  $sql = "SELECT emailUsers FROM users WHERE active = 1 AND notiEmail = 1";
  $stmt = $conn->query($sql);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
    foreach ($rows as $row) {
      $msg = $_POST['body'];
      $to = $row['emailUsers'];
      $subject = $_POST['subject'];
      $message = $msg . '

      If you wish to stop reciving these messages, you may unsubscribe from the Spineless Bound Email List in the Settings menu: https://www.spinelessbound.com/settings.php

      Spineless Bound
      Sullivan University
      2222 Wendell Ave
      Louisville, KY 40205
      '; // End message
      $headers = 'From:noreply@spinelessbound.com' . "\r\n"; // Set from headers
      mail($to, $subject, $message, $headers); // Send our email
      // End email
        header("Location: ../index.php?success=emailblast");
    }
  }

} else if (isset($_POST['edituser'])) {

  require 'dbh.inc.php';

  $username = $_POST['userUid'];
  $active = $_POST['verified'];
  $admin = $_POST['admin'];

  $sql = "UPDATE users
  SET active = ?, admin = ?
  WHERE uidUsers = ?";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$active, $admin, $username]);
    header("Location: ../adminpanel.php?success=userupdated");
  } catch (PDOException $e) {
    header("Location: ../adminpanel.php?error=sqlerror");
    exit();
  }

} else if (isset($_POST['editbook'])) {

  require 'dbh.inc.php';

  $bookId = $_POST['bookId'];
  $title = $_POST['bookTitleE'];
  $author = $_POST['bookAuthorE'];
  $description = $_POST['bookDescriptionE'];
  $storeLink = $_POST['bookStoreLinkE'];

  $sql = "UPDATE books
  SET bookTitle = ?, bookAuthor = ?, bookDescription = ?, whereToBuy = ?
  WHERE bookId = ?";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$title, $author, $description, $storeLink, $bookId]);
    header("Location: ../adminpanel.php?success=bookupdated");
  } catch (PDOException $e) {
    header("Location: ../adminpanel.php?error=sqlerror");
    exit();
  }

} else if (isset($_POST['editusername'])) {





















} else if (isset($_POST['deleteUserConfirm'])) {
  require 'dbh.inc.php';

  $username = $_POST['userUid'];
  $confirmUsername = $_POST['confirmUsername'];
  $isAdmin = $_POST['admin'];
  if ($isAdmin == 1) {
    header("Location: ../adminpanel.php?error=adminuser");
  } else {
    if ($username === $confirmUsername) {

      //Delete user from Users
      $stmt = $conn->prepare("DELETE FROM users WHERE uidUsers = ?");
      $stmt->execute([$username]);

      //Delete user from userProfileLayout
      $stmt1 = $conn->prepare("DELETE FROM userProfileLayout WHERE uidUsers = ?");
      $stmt1->execute([$username]);

      //Delete user posts
      $stmt2 = $conn->prepare("DELETE FROM posts WHERE uidUsers = ?");
      $stmt2->execute([$username]);

      //Delete user postComments
      $stmt3 = $conn->prepare("DELETE FROM postComments WHERE uidUsers = ?");
      $stmt3->execute([$username]);

      //Delete user booksComments
      $stmt4 = $conn->prepare("DELETE FROM booksComments WHERE uidUsers = ?");
      $stmt4->execute([$username]);

      //Delete postLikes
      $stmt5 = $conn->prepare("DELETE FROM postLikes WHERE userId = ?");
      $stmt5->execute([$username]);

      header("Location: ../adminpanel.php?success=userdeleted&username=$username");

    } else {
      header("Location: ../adminpanel.php?error=uidnomatch");
    }
  }


} else if (isset($_POST['savePolicy'])) {

  require 'dbh.inc.php';

  $sql = "SELECT policy FROM announcements;";
  $stmtCheck = $conn->query($sql);
  $rows = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
  foreach ($rows as $row) {

    $match = true;
    $idAnnouncement = 1;
    $policy = $_POST['policyText'];

    try {
      $sql3 = "UPDATE announcements
      SET policy = ?
      WHERE idAnnouncement = ?";
      $stmt2 = $conn->prepare($sql3);
      $stmt2->execute([$policy, $idAnnouncement]);
      header("Location: ../adminpanel.php?success=updatedpolicy");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }

  }
  $stmt2 = null;
  $conn = null;

} else if (isset($_POST['saveAbout'])) {

  require 'dbh.inc.php';

  $sql = "SELECT about FROM announcements;";
  $stmtCheck = $conn->query($sql);
  $rows = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
  foreach ($rows as $row) {

    $match = true;
    $idAnnouncement = 1;
    $about = $_POST['aboutText'];

    try {
      $sql3 = "UPDATE announcements
      SET about = ?
      WHERE idAnnouncement = ?";
      $stmt2 = $conn->prepare($sql3);
      $stmt2->execute([$about, $idAnnouncement]);
      header("Location: ../adminpanel.php?success=updatedabout");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }

  }
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['saveFAQ'])) {

  require 'dbh.inc.php';

  $sql = "SELECT faq FROM announcements;";
  $stmtCheck = $conn->query($sql);
  $rows = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
  foreach ($rows as $row) {

    $match = true;
    $idAnnouncement = 1;
    $faq = $_POST['faqText'];

    try {
      $sql3 = "UPDATE announcements
      SET faq = ?
      WHERE idAnnouncement = ?";
      $stmt2 = $conn->prepare($sql3);
      $stmt2->execute([$faq, $idAnnouncement]);
      header("Location: ../adminpanel.php?success=updatedfaq");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }

  }
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['saveLegal'])) {

  require 'dbh.inc.php';

  $sql = "SELECT legal FROM announcements;";
  $stmtCheck = $conn->query($sql);
  $rows = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($rows) > 0) {
  foreach ($rows as $row) {

    $match = true;
    $idAnnouncement = 1;
    $legal = $_POST['legalText'];

    try {
      $sql3 = "UPDATE announcements
      SET legal = ?
      WHERE idAnnouncement = ?";
      $stmt2 = $conn->prepare($sql3);
      $stmt2->execute([$legal, $idAnnouncement]);
      header("Location: ../adminpanel.php?success=updatedlegal");
    } catch (PDOException $e) {
      header("Location: ../adminpanel.php?error=sqlerror");
      exit();
    }
    }

  }
  $stmt2 = null;
  $conn = null;

} else {
  header("Location: ../index.php");
  exit();
}
