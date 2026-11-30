<?php
// ini_set('display_errors', 'On');
// error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocalhost = in_array($host, ['localhost', '127.0.0.1'], true)
  || str_starts_with($host, 'localhost:')
  || str_starts_with($host, '127.0.0.1:');

if (isset($_POST['signup-submit'])) {
  require 'dbh.inc.php';

  $username = $_POST['uid'];
  $firstName = "";
  $lastName = "";
  $email = $_POST['mail'];
  $altEmail = "";
  $password = $_POST['pwd'];
  $passwordRepeat = $_POST['pwd-repeat'];
  $hash = md5( rand(0,1000) );
  $admin = 0;
  $active = 0;
  $profilepic = "https://www.spinelessbound.com/img/pic.png";
  $about = "";
  $program = "";
  $website = "";
  $goodreads = "";
  $bkgColor = "inherit";
  $textColor = "inherit";
  $coverPhotoURL = "https://www.spinelessbound.com/img/colors.jpg";
  $coverPhotoPosition = "center";
  $emailp = isset($_POST['mail']) ? trim($_POST['mail']) : null;
  $endpoint = "";
  $notiEmail = 1;

  if (empty($username) || empty($email) || empty($password) || empty($passwordRepeat)) {
    header("Location: ../index.php?error=emptyfields&uid=".$username."&mail=".$email);
    exit();
  }
  else if (!filter_var($email, FILTER_VALIDATE_EMAIL) && !preg_match("/^[a-zA-Z0-9]*$/", $username)) {
    header("Location: ../index.php?error=invalidmailuid#createAccount");
    exit();
  }
  else if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header("Location: ../index.php?error=invalidmail&uid=".$username."#createAccount");
    exit();
  }
  else if (!preg_match("/^[a-zA-Z0-9]*$/", $username)) {
    header("Location: ../index.php?error=invaliduid&mail=".$email."#createAccount");
    exit();
  }
  else if ($password !== $passwordRepeat) {
    header("Location: ../index.php?error=passwordcheck&uid=".$username."&mail=".$email."#createAccount");
    exit();
  }
  else {
    try {
      $sql = "SELECT uidUsers FROM users WHERE uidUsers=?";
      $stmt = $conn->prepare($sql);
      $stmt->execute([$username]);
      if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        header("Location: ../index.php?error=usertaken&mail=".$email."#createAccount");
        exit();
      } else {
        $sql = "SELECT emailUsers FROM users WHERE emailUsers=?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$email]);
        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
          header("Location: ../index.php?error=existingaccount&uid=".$username."#createAccount");
          exit();
        } else {
          $sql = "INSERT INTO users (uidUsers, firstName, lastName, emailUsers, altEmail, pwdUsers, profilepic, about, program, website, goodreads, hash, active, admin, bkgColor, textColor, coverPhotoURL, coverPhotoPosition, endpoint, notiEmail) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
          $stmt = $conn->prepare($sql);
          $hashedPwd = password_hash($password, PASSWORD_DEFAULT);
          $stmt->execute([$username, $firstName, $lastName, $email, $altEmail, $hashedPwd, $profilepic, $about, $program, $website, $goodreads, $hash, $active, $admin, $bkgColor, $textColor, $coverPhotoURL, $coverPhotoPosition, $endpoint, $notiEmail]);

          // Return Success - Valid Email
          $msg = 'Your account has been made, <br /> please verify it by clicking the activation link that has been send to your email.';
          // Send verification link by email
          $to = $email;
          $subject = 'Signup Verification | Spineless Bound Book Clubs';
          $message = '

          Thanks for signing up for Spineless Bound Book Clubs!
          Your account has been created. You can login with your credentials after activating your account by clicking the link below.

          --------------------------------------
          Username: '.$username.'
          Email: '.$email.'
          --------------------------------------

          Please click this link to activate your account:
          https://www.spinelessbound.com/verify.php?email='.$email.'&hash='.$hash.'

          Spineless Bound Book Clubs
          '; // End message
          $headers = 'From:noreply@spinelessbound.com' . "\r\n"; // Set from headers
          if ($isLocalhost) {
            $_SESSION['dev_verify_link'] = 'verify.php?email=' . urlencode($email) . '&hash=' . urlencode($hash);
          } else {
            mail($to, $subject, $message, $headers); // Send our email
          }
          // End email
          header("Location: ../index.php?success=signup&mail=" . urlencode($to));
        }
      }
    } catch (PDOException $e) {
      header("Location: ../index.php?error=sqlerror#createAccount");
      exit();
    }
  }
  $stmt = null;
  $conn = null;

} else if (isset($_POST['forgotpassword'])) {
  require 'dbh.inc.php';

  $email = $_POST['email'];
  $hash = md5( rand(0,1000) );

  $sql = "SELECT * FROM users WHERE emailUsers=? OR altEmail=?;";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$email, $email]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      if ($email !== $row['emailUsers'] && $email !== $row['altEmail'] ) {
        header("Location: ../passwordreset.php?error=usernotfound");
        exit();
      } else {
        $username = $row['uidUsers'];
        $uid = $row['idUsers'];
        $sqlreset = "UPDATE users
        SET hash = ?
        WHERE idUsers = ?";
        try {
          $stmt2 = $conn->prepare($sqlreset);
          $stmt2->execute([$hash, $uid]);
          $msg = 'An email has been sent to: '. $email .', <br /> click the link you recieve to create a new password.';
          // Send verification link by email
          $to = $email;
          $subject = 'Password Reset | Spineless Bound';
          $message = '

          Hi '.$username.',. You are recieveing this email because you have requested a password reset.

          Please click this link to reset your passwoord:
          https://www.spinelessbound.com/passwordreset.php?passwordreset='.$email.'&idUsers='.$username.'&hash='.$hash.'&uid='.$uid.'

          Spineless Bound
          Sullivan University
          2222 Wendell Ave
          Louisville, KY 40205
          '; // End message
          $headers = 'From:noreply@spinelessbound.com' . "\r\n"; // Set from headers
          if ($isLocalhost) {
            $_SESSION['dev_reset_link'] = 'passwordreset.php?passwordreset=' . urlencode($email) . '&idUsers=' . urlencode($username) . '&hash=' . urlencode($hash) . '&uid=' . urlencode($uid);
          } else {
            mail($to, $subject, $message, $headers); // Send our email
          }
          // End email
          header("Location: ../index.php?success=pwdmessagesent&email=" . urlencode($email));
        } catch (PDOException $e) {
          header("Location: ../index.php?error=sqlerror");
          exit();
        }
      }
    }
  } catch (PDOException $e) {
    header("Location: ../index.php?error=sqlerror");
    exit();
  }
  $stmt = null;
  $stmt2 = null;
  $conn = null;
} else if (isset($_POST['updatepassword'])) {
  require 'dbh.inc.php';

  $email = $_POST['email'];
  $username = $_POST['username'];
  $password = $_POST['pwd'];
  $passwordRepeat = $_POST['pwd-repeat'];
  $hash = $_POST['hash'];
  $empty = "";
  if (empty($username) || empty($password) || empty($passwordRepeat)) {
    header("Location: ../passwordreset.php?passwordreset=$email&uidUsers=$username&hash=$hash&error=emptyfields");
    exit();
  }
  else if ($password !== $passwordRepeat) {
    header("Location: ../passwordreset.php?passwordreset=$email&uidUsers=$username&hash=$hash&error=pwdnomatch");
    exit();
  }
  else {
    //Finish this make sure hash is required to match to reset password
    $hashedPwd = password_hash($password, PASSWORD_DEFAULT);
    $sqlresetpwd = "UPDATE users
    SET pwdUsers = ?, hash = ?
    WHERE uidUsers = ? AND hash = ?";
    try {
      $stmtresetpwd = $conn->prepare($sqlresetpwd);
      $stmtresetpwd->execute([$hashedPwd, $empty, $username, $hash]);
      header("Location: ../index.php?success=passwordreset");
    } catch (PDOException $e) {
      header("Location: ../index.php?passwordreset=fail&error=sqlerror");
      exit();
    }
  }
  $stmtresetpwd = null;
  $conn = null;
} else {
  header("Location: ../index.php");
  exit();
}
