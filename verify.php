<?php
require_once "includes/dbh.inc.php";
if (file_exists('includes/bookworm.inc.php')) {
  require 'includes/bookworm.inc.php';
}

if (isset($_GET['email']) && !empty($_GET['email']) && isset($_GET['hash']) && !empty($_GET['hash'])) {
  $email = $_GET['email'];
  $hash = $_GET['hash'];
  $unactivev = 0;

  $sql = "SELECT emailUsers, hash, active, uidUsers
          FROM users
          WHERE emailUsers=? AND hash=? AND active=?;";
  try {
    $stmt = $conn->prepare($sql);
    $stmt->execute([$email, $hash, $unactivev]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $username = $row['uidUsers'];

      // Verify User
      $sqlupdate = "UPDATE users
                    SET active=1, hash=''
                    WHERE emailUsers=? AND hash=? AND active=?;";
      try {
        $stmtupdate = $conn->prepare($sqlupdate);
        $stmtupdate->execute([$email, $hash, $unactivev]);

        // Notify Discord via Bookworm webhook if configured
        if (!empty($bookworm_webhook)) {
          $rand = rand(1, 5);
          if ($rand == 1) {
            $msg = "Guys look! A new member, **$username** has signed up with SpinelessBound.com! Their email is: *$email*";
          } else if ($rand == 2) {
            $msg = "Just letting you all know that a new person just joined us on Spinelessbound.com, lets make **$username** feel welcome! Oh by the way, their email is: *$email*";
          } else if ($rand == 3) {
            $msg = "Join me in welcoming our new member, **$username** (*$email*) on Spinelessbound.com!";
          } else if ($rand == 4) {
            $msg = "Howdy partners! **$username** (*$email*) just joined as a new member on Spinelessbound.com!";
          } else if ($rand == 5) {
            $msg = "AHOY! **$username** (*$email*) just joined as a new member on Spinelessbound.com!";
          } else {
            $msg = "A new member, **$username** (*$email*) has signed up with SpinelessBound.com!";
          }

          $json_data = array('content' => "$msg", "username" => "Bookworm");
          $make_json = json_encode($json_data);
          $ch = curl_init($bookworm_webhook);
          curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-type: application/json'));
          curl_setopt($ch, CURLOPT_POST, 1);
          curl_setopt($ch, CURLOPT_POSTFIELDS, $make_json);
          curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
          curl_setopt($ch, CURLOPT_HEADER, 0);
          curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
          curl_exec($ch);
        }

        header("Location: verify.php?success");
        exit();
      } catch (PDOException $e) {
        header("Location: verify.php?error=sqlerror");
        exit();
      }
    } else {
      header("Location: verify.php?error=invalidlink");
      exit();
    }
  } catch (PDOException $e) {
    header("Location: index.php?error=sqlerror");
    exit();
  }
}

require "header.php";
?>
<main class="sb-container">
<?php
if (isset($_GET['success'])) {
  echo "<h1>User Verified! You can now log in.</h1>";
} elseif (isset($_GET['error'])) {
  if ($_GET['error'] === 'invalidlink') {
    echo "<h1>This verification link is invalid or has already been used.</h1>";
  } else {
    echo "<h1>An error has occurred.</h1>";
  }
} else {
  echo "<h1>Missing verification details.</h1>";
}
?>
</main>
<?php require "footer.php"; ?>
