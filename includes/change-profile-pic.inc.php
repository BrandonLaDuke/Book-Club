<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
if (isset($_POST['change-profile-pic-submit'])) {
  require 'dbh.inc.php';

  $sql = "SELECT * FROM users;";
  $stmt = $conn->query($sql);
  $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($users) > 0) {
  foreach ($users as $row) {
    if ($row['uidUsers'] == $_POST['username']) {
      $match = true;
      $idU = $row['idUsers'];
      $username = $row['uidUsers'];
      $profilepic = $_FILES['imagenew'];
      $profilepicName = $profilepic['name'];
      $profilepicTmpName = $profilepic['tmp_name'];
      $profilepicSize = $profilepic['size'];
      $profilepicError = $profilepic['error'];
      $profilepicType = $profilepic['type'];

      $fileExt = explode('.', $profilepicName);
      $profilepicActualExt = strtolower(end($fileExt));

      $allowed = array('jpg', 'jpeg', 'png');

      if (in_array($profilepicActualExt, $allowed)) {
        if ($profilepicError === 0) {
          if ($profilepicSize < 1000000) {
            $fileNameNew = uniqid('', true).".".$profilepicActualExt;
            $fileDestination = '../uploads/'.$fileNameNew;
            move_uploaded_file($profilepicTmpName, $fileDestination);
            $profilepicUrl = 'https://www.spinelessbound.com/uploads/'.$fileNameNew;
            // $profilepicUrl = 'http://localhost/sullivan/Book-Club/uploads/'.$fileNameNew;
            $sql3 = "UPDATE users
            SET profilepic = ?
            WHERE idUsers = ?";
            try {
              $stmt2 = $conn->prepare($sql3);
              $stmt2->execute([$profilepicUrl, $idU]);
              header("Location: ../profile.php?user=$username&success=update");
            } catch (PDOException $e) {
              header("Location: ../editprofile.php?user=$username&error=sqlerror");
              exit();
            }
          } else {
            header("Location: ../editprofile.php?user=$username&error=filetobig");
            exit();
          }
        } else {
          header("Location: ../editprofile.php?user=$username&error=upload");
          exit();
        }
      } else {
        header("Location: ../editprofile.php?user=$username&error=invalidformat");
        exit();
      }


    }
    }
  }
  $stmt2 = null;
  $conn = null;

} else if (isset($_POST['change-cover-photo'])) {
  require 'dbh.inc.php';

  $sql = "SELECT * FROM users;";
  $stmt = $conn->query($sql);
  $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($users) > 0) {
  foreach ($users as $row) {
    if ($row['uidUsers'] == $_POST['username']) {
      $match = true;
      $idU = $row['idUsers'];
      $username = $row['uidUsers'];
      $coverpic = $_FILES['imagenew'];
      $coverpicName = $coverpic['name'];
      $coverpicTmpName = $coverpic['tmp_name'];
      $coverpicSize = $coverpic['size'];
      $coverpicError = $coverpic['error'];
      $coverpicType = $coverpic['type'];

      $fileExt = explode('.', $coverpicName);
      $coverpicActualExt = strtolower(end($fileExt));

      $allowed = array('jpg', 'jpeg', 'png');

      if (in_array($coverpicActualExt, $allowed)) {
        if ($coverpicError === 0) {
          if ($coverpicSize < 1000000) {
            $fileNameNew = uniqid('', true).".".$coverpicActualExt;
            $fileDestination = '../uploads/'.$fileNameNew;
            move_uploaded_file($coverpicTmpName, $fileDestination);
            $coverpicUrl = 'https://www.spinelessbound.com/uploads/'.$fileNameNew;
            // $profilepicUrl = 'http://localhost/sullivan/Book-Club/uploads/'.$fileNameNew;
            $sql3 = "UPDATE users
            SET coverPhotoURL = ?
            WHERE idUsers = ?";
            try {
              $stmt2 = $conn->prepare($sql3);
              $stmt2->execute([$coverpicUrl, $idU]);
              header("Location: ../profile.php?user=$username&success=update");
              exit();
            } catch (PDOException $e) {
              header("Location: ../editprofile.php?user=$username&error=sqlerror");
              exit();
            }
          } else {
            header("Location: ../editprofile.php?user=$username&error=filetobig");
            exit();
          }
        } else {
          header("Location: ../editprofile.php?user=$username&error=upload");
          exit();
        }
      } else {
        header("Location: ../editprofile.php?user=$username&error=invalidformat");
        exit();
      }


    }
    }
  }
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['change-cover-position'])) {
  require 'dbh.inc.php';

  $sql = "SELECT * FROM users;";
  $stmt = $conn->query($sql);
  $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $match = false;
  if (count($users) > 0) {
  foreach ($users as $row) {
    if ($row['uidUsers'] == $_POST['username']) {
      $match = true;
      $idU = $row['idUsers'];
      $username = $row['uidUsers'];
      $coverPhotoPosition = $_POST['coverpic-position'];




      $sql3 = "UPDATE users
      SET coverPhotoPosition = ?
      WHERE idUsers = ?";
      try {
        $stmt2 = $conn->prepare($sql3);
        $stmt2->execute([$coverPhotoPosition, $idU]);
        header("Location: ../profile.php?user=$username&success=update&coverreposition");
        exit();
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
