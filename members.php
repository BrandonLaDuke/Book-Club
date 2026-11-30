<?php require "header.php"; ?>

<main>
  <?php if (isset($_SESSION['userId'])) { ?>

    <div class="member-list sb-container">
      <?php if (!$activeClub) { ?>
        <h2>Members</h2>
        <p>Join or create a book club to view its members. <a href="clubs.php" class="library-btn">Go to Clubs</a></p>
      <?php } else { ?>
      <h2><?php echo htmlspecialchars($activeClub['clubName']); ?> — Members</h2>
      <div>
      <?php

      $sql = "SELECT u.*, cm.role
              FROM users u
              INNER JOIN clubMembers cm ON u.idUsers = cm.userId
              WHERE cm.clubId = ? AND u.active = 1
              ORDER BY (cm.role = 'admin') DESC, u.uidUsers ASC;";
      $stmt = $conn->prepare($sql);
      $stmt->execute([(int) $activeClub['clubId']]);
      while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) { ?>

          <div class="usercard">
            <img src="<?php echo $row['profilepic']; ?>" alt="Person" class="card__image">
            <?php if (!empty($row['firstName']) || !empty($row['lastName'])) { ?>
              <p class="card__name"><span><?php echo $row['firstName']; ?></span> <span><?php echo $row['lastName'] ?></span></p>
          <?php  } else { ?>
            <p class="card__name"><?php echo $row['uidUsers'] ?></p>
          <?php } ?>
            <?php if ($row['role'] === 'admin') { ?>
              <span class="club-badge club-badge--admin">Club Admin</span>
            <?php } ?>
            <p class="lastLogin">Active: <?php echo timeElapsed($row['lastLogin']) ?></p>
            <a href="profile.php?user=<?php echo $row['uidUsers'] ?>" class="library-btn">View Profile</a>
            <br>
          </div>



      <?php }

      ?>
      </div>
      <?php } ?>
    </div>
  <?php } else {
    header("Location: index.php");
          exit();
   } ?>
    </div>


</main>
<?php require "footer.php"; ?>
