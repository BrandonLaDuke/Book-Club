<?php
require "includes/dbh.inc.php";
require 'includes/bookworm.inc.php';
require "header.php";

if(isset($_GET['email']) && !empty($_GET['email']) AND isset($_GET['hash']) && !empty($_GET['hash'])) {
  $email = $_GET['email']; // Set email variable
  $hash = $_GET['hash']; // Set hash variable
  $unactivev = 0;
  $activev = 1;

  if (empty($email) || empty($hash)) {
    header("Location: index.php?error=emptyfields");
    exit();
  } else {
    $sql = "SELECT emailUsers, hash, active, uidUsers
            FROM users
            WHERE emailUsers=? AND hash=? AND active=?;";
    try {
      $stmt = $conn->prepare($sql);
      $stmt->execute([$email, $hash, $unactivev]);
      if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
          echo $row['emailUsers'];
          echo $row['hash'];
          echo $row['active'];
          $username = $row['uidUsers'];

          // Verify User
          $sqlupdate = "UPDATE users
                  SET active=1, hash=''
                  WHERE emailUsers=? AND hash=? AND active=?;";
          try {
            $stmtupdate = $conn->prepare($sqlupdate);
            $stmtupdate->execute([$email, $hash, $unactivev]);

            //Have Book Worm Bot notify members of new member
            $rand = rand(1,5);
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

            // $msg = "Hi everyone, my name is **Book Worm**. It is great to meet you! I am a bot created by Brandon LaDuke to bring you updates from the SpinelessBound website right into Discord!";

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

            $stmtupdate = null;
            $conn = null;



            header("Location: verify.php?success");
            exit();
          } catch (PDOException $e) {
            header("Location: verify.php?error=sqlerror");
            exit();
          }

      }
    } catch (PDOException $e) {
      header("Location: index.php?error=sqlerror");
      exit();
    }
  }
} elseif (isset($_GET['success'])) {
  echo "<h1>User Verified, please log in</h1>";
} elseif (isset($_GET['error'])) {
  echo "<h1>An error has occured</h1>";
} else {
  echo "<h1>Tell Brandon what happened please</h1>";
}
?>



</main>
<?php require "footer.php"; ?>
