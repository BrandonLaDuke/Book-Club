<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
session_start();

if (isset($_POST['add-book-submit'])) {

  require 'dbh.inc.php';
  require_once 'club-context.inc.php';

  $activeClub = isset($_SESSION['userId']) ? getActiveClub($conn, (int) $_SESSION['userId']) : null;
  if (!$activeClub) {
    header("Location: ../clubs.php");
    exit();
  }
  $clubId = (int) $activeClub['clubId'];

  $booktitle = $_POST['booktitle'];
  $author = $_POST['author'];
  $chosenby = $_POST['chosenby'];
  $chapter = "";
  $pageNumber = 0;
  $customGoal = "Set Goal";

  $readingStatus = 2;
  // Read = 0
  // Currenty Reading = 1
  // Reading Queue = 2

  $groupPicture = "";
  $whereToBuy = "";
  $description = "";


  $coverart = $_FILES['coverart'];
  $coverartName = $coverart['name'];
  $coverartTmpName = $coverart['tmp_name'];
  $coverartSize = $coverart['size'];
  $coverartError = $coverart['error'];
  $coverartType = $coverart['type'];

  $fileExt = explode('.', $coverartName);
  $coverartActualExt = strtolower(end($fileExt));

  $allowed = array('jpg', 'jpeg', 'png');



  if (empty($booktitle) || empty($author) || empty($chosenby)) {
    header("Location: ../library.php?queue&error=emptyfields&booktitle=".$booktitle."&author=".$author."&chosenby=".$chosenby);
    exit();
  } else {
    $sql = "INSERT INTO books (clubId, bookTitle, bookAuthor, chosenBy, coverArtURL, chapter, pageNumber, customGoal, readingStatus, groupPicture, whereToBuy, bookDescription) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    try {
      $stmt = $conn->prepare($sql);
      if (in_array($coverartActualExt, $allowed)) {
        if ($coverartError === 0) {
          if ($coverartSize < 1000000) {
            $fileNameNew = uniqid('', true).".".$coverartActualExt;
            $fileDestination = '../uploads/'.$fileNameNew;
            move_uploaded_file($coverartTmpName, $fileDestination);
            $coverArtUrl = 'https://www.spinelessbound.com/uploads/'.$fileNameNew;
            // $coverArtUrl = 'http://localhost/sullivan/Book-Club/uploads/'.$fileNameNew;
            // $coverArtUrl = 'http://localhost/sullivan/csc364-Team2/uploads/'.$fileNameNew;
          } else {
            echo "Wow! Your file is too big!";
            header("Location: ../library.php?queue&error=filetoolarge");
            exit();
          }
        } else {
          echo "huh, There was an error uploading your file.";
          header("Location: ../library.php?queue&error=upload");
          exit();
        }
      } else {
        echo "You can  not upload files of this type.";
        header("Location: ../library.php?queue&error=invalidFileType");
        exit();
      }
      $stmt->execute([$clubId, $booktitle, $author, $chosenby, $coverArtUrl, $chapter, $pageNumber, $customGoal, $readingStatus, $groupPicture, $whereToBuy, $description]);
      header("Location: ../library.php?startbook&success=addBook&bookTitle=$booktitle");
    } catch (PDOException $e) {
      header("Location: ../library.php?queue&error=sqlerror");
      exit();
    }
    }
    $stmt = null;
    $conn = null;
  } else if (isset($_POST['start-reading'])) {
    require 'dbh.inc.php';
    require_once 'club-context.inc.php';

    $activeClub = isset($_SESSION['userId']) ? getActiveClub($conn, (int) $_SESSION['userId']) : null;
    if (!$activeClub || !isClubAdmin($conn, (int) $_SESSION['userId'], (int) $activeClub['clubId'])) {
      header("Location: ../library.php?startbook&error=notauthorized");
      exit();
    }
    $clubId = (int) $activeClub['clubId'];

    $idbook = $_POST['bookId'];
    $booktitle = $_POST['booktitle'];
    $readingStatus = 1;
    $previousBook = 1;
    $previousBookNewStatus = 0;
    // Read = 0
    // Currenty Reading = 1
    // Reading Queue = 2

    //Update $previousBook to $previousBookNewStatus for this club only
    try {
      $sqlR = "UPDATE books
      SET readingStatus = ?
      WHERE readingStatus = ? AND clubId = ?";
      $stmtR = $conn->prepare($sqlR);
      $stmtR->execute([$previousBookNewStatus, $previousBook, $clubId]);

      $sql = "UPDATE books
      SET readingStatus = ?
      WHERE bookId = ? AND clubId = ?";
      $stmt = $conn->prepare($sql);
      $stmt->execute([$readingStatus, $idbook, $clubId]);

      //Add Bookworm here

      header("Location: ../index.php?success=startbook&booktitle=$booktitle");
    } catch (PDOException $e) {
      header("Location: ../library.php?startbook&error=sqlerror");
      exit();
    }

    $stmt = null;
    $conn = null;
  }
