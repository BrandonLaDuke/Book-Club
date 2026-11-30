<?php
if (isset($_POST['like'])) {
  require 'dbh.inc.php';
  $postId = $_POST['postId'];
  $userId = $_POST['userId'];
  $notiUser = $_POST['notiUser'];
  $notiRecever = $_POST['notiRecever'];

// Check to see if post has alredy been liked
$havelikedSql = "SELECT * FROM postsLikes WHERE postId = ? AND userId = ?";
try {
  $stmtIsLiked = $conn->prepare($havelikedSql);
  $stmtIsLiked->execute([$postId, $userId]);
  if ($stmtIsLiked->fetch(PDO::FETCH_ASSOC)) {
    header("Location: ../index.php#$postId");
    exit();
  } else {
    $sql = "INSERT INTO postsLikes (postId, userId) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$postId, $userId]);

    $notiHash = md5( rand(0,1000) );
    $notiMessage = " has liked your post.";
    $notiAction = "/post.php?post=".$postId."&notiStatusChange=read&notiId=".$notiHash;
    $notiStatus = "1";
    // Send Notification to OP
    $sqlNoti = "INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash) VALUES (?, ?, ?, ?, ?, ?)";
    try {
      $stmtNoti = $conn->prepare($sqlNoti);
      $stmtNoti->execute([$notiUser, $notiRecever, $notiMessage, $notiAction, $notiStatus, $notiHash]);
    } catch (PDOException $e) {
      header("Location: ../index.php?error=sqlerror&updateNotificationError");
      exit();
    }

    header("Location: ../index.php#$postId");
  }
  $stmt = null;
  $conn = null;
} catch (PDOException $e) {
  header("Location: ../index.php?error=sqlerror");
  exit();
}
} else if (isset($_POST['unlike'])) {
  require 'dbh.inc.php';
  $postId = $_POST['postId'];
  $userId = $_POST['userId'];

  $sqlRemoveLike = "DELETE FROM postsLikes WHERE userId = ? AND postId = ?";
  $stmt = $conn->prepare($sqlRemoveLike);
  $stmt->execute([$userId, $postId]);

  header("Location: ../index.php?success=postunliked");
  $conn = null;

} else if (isset($_POST['addComment'])) {
  require 'dbh.inc.php';

  $userId = $_POST['uidUsers'];
  $postId = $_POST['postId'];
  $commentText = $_POST['commentText'];
  $notiUser = $_POST['notiUser'];
  $postOwner = $_POST['notiRecever'];
  $notiRecever = $_POST['notiRecever'];

  $sql = "INSERT INTO postComments (postId, uidUsers, commentText) VALUES (?, ?, ?)";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$postId, $userId, $commentText]);

    $sqlOtherComments = "SELECT * FROM postFollowing WHERE postId = ? AND username = ?";
    $otherCommentsStmt = $conn->prepare($sqlOtherComments);
    $otherCommentsStmt->execute([$postId, $notiUser]);
    if ($otherCommentsStmt->fetch(PDO::FETCH_ASSOC)) {
      // Do nothing and just send notiMessage
    } else {
      $sqlPf = "INSERT INTO postFollowing (postId, username) VALUES (?, ?)";
      $stmtPf = $conn->prepare($sqlPf);
      $stmtPf->execute([$postId, $notiUser]);
    }

    $commentor = $notiUser;
    $sqlSN = "SELECT * FROM postFollowing WHERE postId = ? AND NOT username = ?";
    $SNStmt = $conn->prepare($sqlSN);
    $SNStmt->execute([$postId, $commentor]);
    $SNRows = $SNStmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($SNRows) > 0) {
      foreach ($SNRows as $SNRow) {
        $sqlPostOwner = "SELECT uidUsers, firstName, lastName FROM users WHERE uidUsers = ?";
        $postOwnerStmt = $conn->prepare($sqlPostOwner);
        $postOwnerStmt->execute([$postOwner]);
        $postOwnerRows = $postOwnerStmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($postOwnerRows) > 0) {
          foreach ($postOwnerRows as $postOwnerRow) {
            $firstName = $postOwnerRow['firstName'];
            $lastName = $postOwnerRow['lastName'];
            $postOwnerUN = $postOwnerRow['uidUsers'];

            // If the post owner is commenting
            // notify other commentors except commentor with also commented.
            // notiUser is whos logged include
            //

            if ($SNRow['username'] == $postOwnerUN) {

              $notiHash = md5( rand(0,1000) );
              $notiMessage = " has commented on your post. \"".substr($commentText,0,90)."\"";
              $notiAction = "/post.php?post=".$postId."&notiStatusChange=read&notiId=".$notiHash;
              $notiStatus = "1";
              // Send Notification to OP
              $sqlNoti = "INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash) VALUES (?, ?, ?, ?, ?, ?)";
              try {
                $stmtNoti = $conn->prepare($sqlNoti);
                $toUser = $SNRow['username'];
                $stmtNoti->execute([$notiUser, $toUser, $notiMessage, $notiAction, $notiStatus, $notiHash]);
              } catch (PDOException $e) {
                header("Location: ../index.php?error=sqlerror&updateNotificationError");
                exit();
              }

            } else {
              $notiHash = md5( rand(0,1000) );
              if ($postOwnerRow['firstName'] != "") {
                $notiMessage = " also commented on ".$firstName." ".$lastName."'s post. \"".substr($commentText,0,90)."\"";
              } else {
                $notiMessage = " also commented on ".$postOwnerUN."'s post. \"".substr($commentText,0,90)."\"";
              }
              $notiAction = "/post.php?post=".$postId."&notiStatusChange=read&notiId=".$notiHash;
              $notiStatus = "1";
              // Send Notification folowers except OP
              $sqlNoti = "INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash) VALUES (?, ?, ?, ?, ?, ?)";
              try {
                $stmtNoti = $conn->prepare($sqlNoti);
                $toUser = $SNRow['username'];
                $stmtNoti->execute([$notiUser, $toUser, $notiMessage, $notiAction, $notiStatus, $notiHash]);
              } catch (PDOException $e) {
                header("Location: ../index.php?error=sqlerror&updateNotificationError");
                exit();
              }

          }
        }
      } else {

          header("Location: ../index.php#Iamhere");
          exit();

      }
    }
  } else {
    $notiHash = md5( rand(0,1000) );
    $notiMessage = " has commented on your post. \"".substr($commentText,0,90)."\"";
    $notiAction = "/post.php?post=".$postId."&notiStatusChange=read&notiId=".$notiHash;
    $notiStatus = "1";
    // Send Notification to OP
    $sqlNoti = "INSERT INTO notifications (notiUser, notiRecever, notiMessage, notiAction, notiStatus, notiHash) VALUES (?, ?, ?, ?, ?, ?)";
    try {
      $stmtNoti = $conn->prepare($sqlNoti);
      $stmtNoti->execute([$notiUser, $notiRecever, $notiMessage, $notiAction, $notiStatus, $notiHash]);
      header("Location: ../index.php#$postId?new");
      exit();
    } catch (PDOException $e) {
      header("Location: ../index.php?error=sqlerror&updateNotificationError");
      exit();
    }
  }

    //Brooke Johnson also commented on Brandon LaDuke's post: "Lorem ipsum dolor sit amet, consectetur adip"
    //$otheruser also commented on $notiReciver's post: "substr($commentText,0,90)."

    header("Location: ../index.php#$postId");
  } catch (PDOException $e) {
    header("Location: ../index.php?error=sqlerror");
    exit();
  }
  $stmt = null;
  $conn = null;
}  else {
  header("Location: ../index.php");
  exit();
}
