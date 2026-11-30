<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);

if (isset($_POST['ratebook'])) {

  require 'dbh.inc.php';

  $bookId = $_POST['bookId'];
  $uidUsers = $_POST['uidUsers'];
  $rating = $_POST['rating'];



  if (empty($bookId) || empty($uidUsers) || empty($rating)) {
    header("Location: ../book.php?bookid=$bookId&error=emptyfields&booktitle=$booktitle&author=$author&chosenby=$chosenby");
    exit();
  } else {

    $sql = "SELECT uidUsers, bookId FROM bookRatings WHERE uidUsers=? AND bookId=?";
    try {
      $stmt = $conn->prepare($sql);
      $stmt->execute([$uidUsers, $bookId]);
      if ($stmt->fetch(PDO::FETCH_ASSOC)) {

        //UPDATE Rating?
        $sql3 = "UPDATE bookRatings
        SET rating = ?
        WHERE bookId = ? AND uidUsers = ?";
        try {
          $stmt2 = $conn->prepare($sql3);
          $stmt2->execute([$rating, $bookId, $uidUsers]);
          header("Location: ../book.php?bookid=$bookId&success=updateRating");
        } catch (PDOException $e) {
          header("Location: ../index.php?book=$bookId&error=sqlerror");
          exit();
        }
        exit();
      } else {
        $sql = "INSERT INTO bookRatings (uidUsers, bookId, rating) VALUES (?, ?, ?)";
        try {
          $stmt = $conn->prepare($sql);
          $stmt->execute([$uidUsers, $bookId, $rating]);
          header("Location: ../book.php?bookid=$bookId&success=addRating");
          exit();
        } catch (PDOException $e) {
          header("Location: ../book.php?bookid=$bookId&error=sqlerror");
          exit();
        }
      }
    } catch (PDOException $e) {
      header("Location: ../index.php?error=sqlerror");
      exit();
    }
  }
}
