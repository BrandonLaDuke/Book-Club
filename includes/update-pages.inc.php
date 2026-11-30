<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
if (isset($_POST['updatepgnum'])) {
  require 'dbh.inc.php';
  require 'bookworm.inc.php';

  $sql = "SELECT * FROM books;";
  $stmtCheck = $conn->query($sql);
  $books = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($books) > 0) {
  foreach ($books as $row) {
    if ($row['bookId'] == $_POST['bookId']) {
      $match = true;
      $idbook = $row['bookId'];
      $pagenum = $_POST['pagenum'];
      $chapterGoal = "";
      $customGoal = "";
      $username = $_POST['userUid'];

      $sql3 = "UPDATE books
      SET pageNumber = ?, chapter = ?, customGoal = ?
      WHERE bookId = ?";
      try {
        $stmt2 = $conn->prepare($sql3);
        $stmt2->execute([$pagenum, $chapterGoal, $customGoal, $idbook]);

        //Have Book Worm Bot notify members of new member
        $rand = rand(1,5);
        if ($rand == 1) {
          $msg = "$username has updated the reading goal for this week to read up to page **$pagenum**";
        } else if ($rand == 2) {
          $msg = "New reading goal this week! $username told me that the reading goal for this week will be to read up to page **$pagenum**";
        } else if ($rand == 3) {
          $msg = "Howdy guys! The reading goal for this week will be to read up to page **$pagenum**";
        } else if ($rand == 4) {
          $msg = "Hi! The reading goal for this week will be to read up to page **$pagenum**";
        } else if ($rand == 5) {
          $msg = "AHOY Friends! The reading goal for this week will be to read up to page **$pagenum**";
        } else {
          $msg = "The reading goal for this week will be to read up to page **$pagenum**";
        }

        // $msg = "Hi everyone, my name is **Book Worm**. It is great to meet you! I am a bot created by Brandon LaDuke to bring you updates from the SpinelessBound website right into Discord!";

        $webhookurl = $bookworm_webhook__book_update;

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

        header("Location: ../index.php?book=$idbook&goal=$pagenum&success=readingGoal");
      } catch (PDOException $e) {
        header("Location: ../index.php?book=$idbook&error=sqlerror");
        exit();
      }
    }
  }
  }
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['updatechapter'])) {
  require 'dbh.inc.php';
  require 'bookworm.inc.php';

  $sql = "SELECT * FROM books;";
  $stmtCheck = $conn->query($sql);
  $books = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($books) > 0) {
  foreach ($books as $row) {
    if ($row['bookId'] == $_POST['bookId']) {
      $match = true;
      $idbook = $row['bookId'];
      $pagenum = 0;
      $chapterGoal = $_POST['chapterGoal'];
      $customGoal = "";
      $username = $_POST['userUid'];

      $sql3 = "UPDATE books
      SET pageNumber = ?, chapter = ?, customGoal = ?
      WHERE bookId = ?";
      try {
        $stmt2 = $conn->prepare($sql3);
        $stmt2->execute([$pagenum, $chapterGoal, $customGoal, $idbook]);

        $rand = rand(1,5);
        if ($rand == 1) {
          $msg = "$username has updated the reading goal for this week to read up to chapter **$chapterGoal**";
        } else if ($rand == 2) {
          $msg = "New reading goal this week! $username told me that the reading goal for this week will be to read up to chapter **$chapterGoal**";
        } else if ($rand == 3) {
          $msg = "Howdy guys! The reading goal for this week will be to read up to chapter **$chapterGoal**";
        } else if ($rand == 4) {
          $msg = "Hi! The reading goal for this week will be to read up to chapter **$chapterGoal**";
        } else if ($rand == 5) {
          $msg = "AHOY Friends! The reading goal for this week will be to read up to chapter **$chapterGoal**";
        } else {
          $msg = "The reading goal for this week will be to read up to page **$chapterGoal**";
        }

        // $msg = "Hi everyone, my name is **Book Worm**. It is great to meet you! I am a bot created by Brandon LaDuke to bring you updates from the SpinelessBound website right into Discord!";

        $webhookurl = $bookworm_webhook__book_update;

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

        header("Location: ../index.php?book=$pagenum&success=readingGoal");
      } catch (PDOException $e) {
        header("Location: ../index.php?book=$idbook&error=sqlerror");
        exit();
      }
    }
  }
  }
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['updatecustomgoal'])) {
  require 'dbh.inc.php';
  require 'bookworm.inc.php';

  $sql = "SELECT * FROM books;";
  $stmtCheck = $conn->query($sql);
  $books = $stmtCheck->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($books) > 0) {
  foreach ($books as $row) {
    if ($row['bookId'] == $_POST['bookId']) {
      $match = true;
      $idbook = $row['bookId'];
      $pagenum = 0;
      $chapterGoal = "";
      $customGoal = $_POST['customGoal'];
      $username = $_POST['userUid'];

      $sql3 = "UPDATE books
      SET pageNumber = ?, chapter = ?, customGoal = ?
      WHERE bookId = ?";
      try {
        $stmt2 = $conn->prepare($sql3);
        $stmt2->execute([$pagenum, $chapterGoal, $customGoal, $idbook]);

        $rand = rand(1,5);
        if ($rand == 1) {
          $msg = "@everyone $username has updated the reading goal for this week to **$customGoal**";
        } else if ($rand == 2) {
          $msg = "@everyone New reading goal this week! $username told me that the reading goal for this week will be to **$customGoal**";
        } else if ($rand == 3) {
          $msg = "@everyone Howdy guys! The reading goal for this week will be to **$customGoal**";
        } else if ($rand == 4) {
          $msg = "@everyone Hi! The reading goal for this week will be to **$customGoal**";
        } else if ($rand == 5) {
          $msg = "@everyone AHOY Friends! The reading goal for this week will be to **$customGoal**";
        } else {
          $msg = "@everyone The reading goal for this week will be to **$customGoal**";
        }

        // $msg = "Hi everyone, my name is **Book Worm**. It is great to meet you! I am a bot created by Brandon LaDuke to bring you updates from the SpinelessBound website right into Discord!";

        $webhookurl = $bookworm_webhook__book_update;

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

        header("Location: ../index.php?book=$pagenum&success=readingGoal");
      } catch (PDOException $e) {
        header("Location: ../index.php?book=$idbook&error=sqlerror");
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
