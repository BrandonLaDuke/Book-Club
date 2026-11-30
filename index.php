<?php require "header.php"; ?>


  <?php
if (isset($_GET['error'])) {
  if ($_GET['error'] == "sqlerror") {
    echo '<p class="bookworm-msg error">Huh. There was an unexpected SQL error. Please notify Brandon LaDuke in discord.</p>';
  } else if ($_GET['error'] == "usernotverified") {
    echo '<p class="bookworm-msg announcement">This user has not yet been verified.<br>Please click the verification link in your email ('. $_GET['mailuid'].') to verify your account.</p>';
  } else if ($_GET['error'] == "emptyfields") {
    echo '<p class="bookworm-msg announcement">Oops, that didn\'t work... Fill in all fields please.';
    $userN = $_GET['uid'];
    $emailN = $_GET['mail'];
  } else if ($_GET['error'] == "invalidmailuid") {
    echo '<p class="bookworm-msg announcement">Uh, oh. Invalid username and e-mail.</p>';
  } else if ($_GET['error'] == "invaliduid") {
    echo '<p class="bookworm-msg announcement">Hmm... invalid username.</p>';
    $emailN = $_GET['mail'];
  } else if ($_GET['error'] == "invalidmail") {
    echo '<p class="bookworm-msg announcement">Oopsie... invalid e-mail.</p>';
    $userN = $_GET['uid'];
  } else if ($_GET['error'] == "invalidmaildomain") {
    echo '<p class="bookworm-msg announcement">Uh oh. You must use a valid Sullivan University email.</p>';
    $userN = $_GET['uid'];
  } else if ($_GET['error'] == "passwordcheck") {
    echo '<p class="bookworm-msg announcement">Looks like your passwords do not match.</p>';
    $userN = $_GET['uid'];
    $emailN = $_GET['mail'];
  } else if ($_GET['error'] == "usertaken") {
    echo '<p class="bookworm-msg announcement">Aww, that username has already been claimed.</p>';
    $emailN = $_GET['mail'];
  } else if ($_GET['error'] == "existingaccount") {
    echo '<p class="bookworm-msg announcement">Looks like you already have an account with that email address.</p>';
    $userN = $_GET['uid'];
  } else if ($_GET['error'] == "usernotverified") {
    echo '<p class="bookworm-msg announcement">This user has not yet been verified.<br>Please click the verification link in your email to verify your account.</p>';
  } else if ($_GET['error'] == "filetoobig") {
    echo '<p class="bookworm-msg error">Oh no! the file you tried to up load is too big! Try <a target="_blank" href="https://www.squoosh.app">Squooshing</a> it.</p>';
  } else if ($_GET['error'] == "upload") {
    echo '<p class="bookworm-msg error">It looks like there was an error uploading your file...</p>';
  } else if ($_GET['error'] == "invalidformat") {
    echo '<p class="bookworm-msg error">I\'m sorry. We do not accept that format. Please try again using another format (.jpeg, .jpg, .png).</p>';
  }
} else if (isset($_GET['success'])) {
  if ($_GET['success'] == "startbook") {
    echo '<p class="bookworm-msg success">Yay! I\'m looking forward to reading '.$_GET['booktitle'].' with you!</p>';
  } else if ($_GET['success'] == "readingGoal") {
    echo '<p class="bookworm-msg success">Reading goal has been successfully updated!</p>';
  } else if ($_GET['success'] == "readingGoal") {
    echo '<p class="bookworm-msg success">You updated the reading goal! I\'ll be sure to let everyone know about it in Discord!</p>';
  } else if ($_GET['success'] == "pwdmessagesent") {
    echo '<p class="bookworm-msg success">I sent a password reset link to '.htmlspecialchars($_GET['email'] ?? '').'. It may take a few minutes to arrive in your inbox.</p>';
    if (!empty($_SESSION['dev_reset_link'])) {
      echo '<p class="bookworm-msg announcement"><strong>Localhost Testing:</strong> Email is disabled locally. <a href="' . htmlspecialchars($_SESSION['dev_reset_link']) . '">Click here to reset your password</a>.</p>';
      unset($_SESSION['dev_reset_link']);
    }
  } else if ($_GET['success'] == "passwordreset") {
    echo '<p class="bookworm-msg success">Yahoo! Your password has been updated.</p>';
  } else if ($_GET['success'] == "signup") {
    echo '<p class="bookworm-msg success">Yay! Your account has been created successfully!<br>Please verify it by clicking the activation link that has been sent to your email.</p>';
    if (!empty($_SESSION['dev_verify_link'])) {
      echo '<p class="bookworm-msg announcement"><strong>Localhost Testing:</strong> Email is disabled locally. <a href="' . htmlspecialchars($_SESSION['dev_verify_link']) . '">Click here to verify your account</a>.</p>';
      unset($_SESSION['dev_verify_link']);
    }
  } else if ($_GET['success'] == "postdeleted") {
    echo '<p class="bookworm-msg success">The post has been deleted.</p>';
  }
} else if (isset($_GET['logout'])) {
  echo '<p class="bookworm-msg success">See you next time!</p>';
}

   ?>
  <?php if (isset($_SESSION['userId'])) { ?>

    <?php if (!$activeClub) { ?>
      <div class="sb-container clubs-onboarding">
        <h2>Welcome! You're not in a book club yet.</h2>
        <p>Create your own book club, browse public clubs, or join a private club with an invite code.</p>
        <div class="clubs-onboarding__actions">
          <a class="library-btn" href="clubs.php">Browse &amp; Create Book Clubs</a>
        </div>
        <form action="includes/club-action.inc.php" method="post" class="club-form clubs-onboarding__invite">
          <label for="quickInviteCode">Have a private club invite code?</label>
          <div class="clubs-onboarding__invite-row">
            <input type="text" id="quickInviteCode" name="inviteCode" placeholder="Enter invite code" required>
            <button type="submit" name="join-invite-code" class="library-btn">Join Club</button>
          </div>
        </form>
      </div>
    <?php } else { ?>
    <div class="sb-container active-club-banner">
      <div>
        <h2><?php echo htmlspecialchars($activeClub['clubName']); ?></h2>
        <?php if (!empty($activeClub['clubDescription'])) { ?>
          <p><?php echo htmlspecialchars($activeClub['clubDescription']); ?></p>
        <?php } ?>
      </div>
      <div class="active-club-banner__meta">
        <span class="club-badge <?php echo $activeClub['isPrivate'] ? 'club-badge--private' : 'club-badge--public'; ?>">
          <?php echo $activeClub['isPrivate'] ? 'Private Club' : 'Public Club'; ?>
        </span>
        <a href="clubs.php" class="club-btn-secondary">Switch / Manage Clubs</a>
      </div>
    </div>
    <section id="bladeUI_grid">

      <div class="currentlyReading">
        <?php require "currentlyReading.php"; ?>
      </div>
      <div class="stream">
        <?php require "stream.php"; ?>
      </div>
      <div class="discord_widget">
        <?php require "discord_widget.php"; ?>
      </div>
      <div class="readingNext">
        <?php require "readingNext.php"; ?>
      </div>

    </section>
    <?php } ?>







  <?php } else { ?>
    <section class="welcome-sb">
      <div class="welcome">
        <div>
          <h1>Spineless Bound</h1>
          <h2>The Sullivan University Book Club - Join the community</h2>
          <a class="cAcct" href="https://discord.gg/PwAkagnxW3"><span>To Join! Find us in the Sullivan Hub!</span></a>
        </div>
      </div>

      <!-- <div class="event">
        <figure class="round">
          <img src="img/SB-BM-p2.jpg" alt="">
          <caption>Vote for your favorite on the post in the Sullivan App!</caption>
        </figure>
        <figure class="bracket">
          <img src="img/SB-Bracket.jpg" alt="">
          <caption>Spineless Bound Book Madness Bracket</caption>
        </figure>
      </div> -->

      <?php
      require_once 'includes/dbh.inc.php';
      $sql = "SELECT *
      FROM books
      ORDER BY bookId DESC
      LIMIT 5";
      $stmt = $conn->query($sql);
      $books = $stmt->fetchAll(PDO::FETCH_ASSOC); ?>

      <div class="books">
        <?php
        if (count($books) > 0) { ?>

    <?php   foreach ($books as $row) { ?>
        <div class="book">
          <img src="<?php echo $row['coverArtURL']; ?>" alt="">
          <h3><?php echo $row['bookTitle']; ?></h3>
          <p><?php echo $row['bookAuthor']; ?></p>
        </div>
      <?php }
    } ?>
      </div>
      <div class="bc-community">
        <div class="text">
          <h3>We're not just a <span>Book Club</span>, we're a <span>Community</span>.</h3>
          <h3>A community built around our love of reading.</h3>
          <h3>Here you can make friends, be yourself, read and discuss books together!</h3>
        </div>
        <figure>
          <img src="https://spinelessbound.com/uploads/book2.jpg" alt="">
          <caption>The founding members of Spineless Bound. From Left to Right: Sarah Hickerson, Brooke Johnson, Thomas Hill, and Brandon LaDuke</caption>
        </figure>
      </div>
      <div class="sb-features">
        <div class="fea">
          <h2>When you join get access to:</h2>
          <ul>
            <li>A Customizable profile.</li>
            <li>Social Stream.</li>
            <li>See what we are reading and our current goals are.</li>
            <li>A exclusive Discord server which is a perfect place to meet the other members.</li>
            <li>Our weekly live meetings to discuss the book and hangout all in one place.</li>
          </ul>
        </div>
        <div class="join">
          <div class="welcome-box__container">
            <div class="welcome-box">
              <h2>Create an account</h2>
              <h3>Sign up to create or join a book club</h3>
              <a name="createAccount"></a>
              <form class="signup" action="includes/signup.inc.php" method="post">
                <input type="text" name="uid" placeholder="Username" value="<?php echo $userN ?? ''; ?>">
                <input type="text" name="mail" placeholder="E-mail" value="<?php echo $emailN ?? ''; ?>">
                <input type="password" name="pwd" placeholder="Password">
                <input type="password" name="pwd-repeat" placeholder="Repeat password">
                <button class="library-btn" type="submit" name="signup-submit">Signup</button>
              </form>
            </div>
          </div>
        </div>


      </div>

    </section>

  <?php } ?>



<?php require "footer.php"; ?>
