<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
session_start();
if (isset($_POST['post'])) {
  require 'dbh.inc.php';
  require_once 'club-context.inc.php';

  $activeClub = isset($_SESSION['userId']) ? getActiveClub($conn, (int) $_SESSION['userId']) : null;
  if (!$activeClub) {
    header("Location: ../clubs.php");
    exit();
  }
  $clubId = (int) $activeClub['clubId'];

  // GET Variables
  $username = $_POST['userUid'];

  $posttext = $_POST['posttext'];
  $postimage = $_POST['postimage'] ?? '';
  $youtube = $_POST['YouTube'] ?? '';
  $vimeo = $_POST['Vimeo'] ?? '';
  $fbvideo = $_POST['FBVideo'] ?? '';

// Remove as support grows

  $youtube = "";
  $vimeo = "";
  $fbvideo = "";
  $likenum = 0;


  $sql = "INSERT INTO posts (clubId, uidUsers, postText, postImg, yTVideo, likeNumPost) VALUES (?, ?, ?, ?, ?, ?)";
  try {
    $stmt = $conn->prepare($sql);
    $postimage = $_FILES['postimage'];
    if ($postimage['name'] != "") {
      $postimage = $_FILES['postimage'];
      $postimageName = $postimage['name'];
      $postimageTmpName = $postimage['tmp_name'];
      $postimageSize = $postimage['size'];
      $postimageError = $postimage['error'];
      $postimageType = $postimage['type'];

      $fileExt = explode('.', $postimageName);
      $postimageActualExt = strtolower(end($fileExt));

      $allowed = array('jpg', 'jpeg', 'png');

      if (in_array($postimageActualExt, $allowed)) {
        if ($postimageError === 0) {
          if ($postimageSize < 1000000) {
            $fileNameNew = uniqid('', true).".".$postimageActualExt;
            $fileDestination = '../uploads/'.$fileNameNew;
            move_uploaded_file($postimageTmpName, $fileDestination);
            $postimageUrl = 'https://www.spinelessbound.com/uploads/'.$fileNameNew;
            // $postimageUrl = 'http://localhost/sullivan/Book-Club/uploads/'.$fileNameNew;

            } else {
            header("Location: ../index.php?user=$username&error=filetobig");
            exit();
          }
        } else {
          header("Location: ../index.php?user=$username&error=upload");
          exit();
        }
      } else {
        header("Location: ../index.php?user=$username&error=invalidformat");
        exit();
      }
    } else {
      $postimageUrl = "";
    }

    $stmt->execute([$clubId, $username, $posttext, $postimageUrl, $youtube, $likenum]);



    header("Location: ../index.php?success=post&image=$postimageUrl");
    exit();
  } catch (PDOException $e) {
    header("Location: ../index.php?error=sqlerror");
    exit();
  }

    $stmt = null;
    $conn = null;
} else if (isset($_POST['save'])) {
  require 'dbh.inc.php';
  // GET Variables
  $username = $_POST['userUid'];
  $postID = $_POST['postId'];
  $posttext = $_POST['posttext'];

  $sql = "UPDATE posts SET postText = ? WHERE postId = ?";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$posttext, $postID]);
    header("Location: ../index.php?success=postupdated");
    exit();
  } catch (PDOException $e) {
    header("Location: ../index.php?error=sqlerror");
    exit();
  }
  $stmt = null;
  $conn = null;
} else if (isset($_POST['delete'])) {
  require 'dbh.inc.php';
  // GET Variables
  $username = $_POST['userUid'];
  $postID = $_POST['postId'];

  $sql = "DELETE FROM posts WHERE uidUsers = ? AND postId = ?";
  $stmt = $conn->prepare($sql);
  $stmt->execute([$username, $postID]);

  header("Location: ../index.php?success=postdeleted");

  $conn = null;
} else {
  header("Location: ../index.php");
  exit();
}
