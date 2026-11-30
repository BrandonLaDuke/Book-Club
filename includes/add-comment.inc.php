<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);

if (isset($_POST['add-comment-submit'])) {

  require 'dbh.inc.php';

  $idbook = $_POST['bookId'];
  $uidUsers = $_POST['userUid'];
  $commentText = $_POST['comment'];
  $spoiler = $_POST['spoiler'];
  $profilepic = $_POST['profilepic'];


  if (empty($idbook) || empty($uidUsers) || empty($commentText)) {
    header("Location: ../book.php?bookid=".$idbook."&error=emptyfields");
    exit();
  } else {
    $sql = "INSERT INTO booksComments (bookId, uidUsers, profilepic, commentText, spoiler) VALUES (?, ?, ?, ?, ?)";
    try {
      $stmt = $conn->prepare($sql);
      $stmt->execute([$idbook, $uidUsers, $profilepic, $commentText, $spoiler]);
      header("Location: ../book.php?bookid=".$idbook."&add_comment=success");
      exit();
    } catch (PDOException $e) {
      header("Location: ../book.php?error=sqlerror");
      exit();
    }
    }
    $stmt = null;
    $conn = null;
  } else if (isset($_POST['edit-book-comment'])) {
    require 'dbh.inc.php';

    $idbook = $_POST['bookId'];
    $commentText = $_POST['comment'];


    if (empty($idbook) || empty($commentText)) {
      header("Location: ../book.php?bookid=".$idbook."&error=emptyfields");
      exit();
    } else {
      $sql = "UPDATE booksComments
      SET commentText = ?
      WHERE bookId = ?";
      try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$commentText, $idbook]);

        $webhookurl = $bookworm_webhook;
        $msg = $username . "New comment on book: https://spinelessbound.com/book.php?bookid=" . $idbook;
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

        header("Location: ../book.php?bookid=".$idbook."&success=edit-comment");
        exit();
      } catch (PDOException $e) {
        header("Location: ../book.php?error=sqlerror");
        exit();
      }
      }
      $stmt = null;
      $conn = null;
  } else {
    header("Location: ../index.php");
    exit();
  }
