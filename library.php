<?php require "header.php"; ?>
<?php if (isset($_GET['error'])) {
  if ($_GET['error'] == "sqlerror") {
    echo '<p class="bookworm-msg error">Huh. There was an unexpected SQL error. Please notify Brandon LaDuke in Discord.</p>';
  } else if ($_GET['error'] == "emptyfields") {
    echo '<p class="bookworm-msg error">Looks like you forgot to fill in all fields.</p>';
  } else if ($_GET['error'] == "filetoolarge") {
    echo '<p class="bookworm-msg error">That\'s a huge file! Please select a smaller file. You may <a target="_blank" href="https://www.squoosh.app">Squoosh</a> the file and try again.</p>';
  } else if ($_GET['error'] == "upload") {
    echo '<p class="bookworm-msg error">Huh, There was an error uploading your file.</p>';
  } else if ($_GET['error'] == "invalidFileType") {
    echo '<p class="bookworm-msg error">I\'m sorry, you can not upload files of this type.</p>';
  }
} else if (isset($_GET['success'])) {
  if ($_GET['success'] == "addbook") {
    echo '<p class="bookworm-msg success">'.$_GET['bookTitle'].' has been added to the queue. Can\'t wait to read it!</p>';
  }
} ?>
<main class="sb-container">
<?php if (isset($_SESSION['userId'])) { ?>
  <?php if (!$activeClub) { ?>
    <h2 class="head-txt">Library</h2>
    <p>Join or create a book club to browse and add books. <a href="clubs.php" class="library-btn">Go to Clubs</a></p>
  <?php } else {
    $activeClubId = (int) $activeClub['clubId'];
    $canManageBooks = isClubAdmin($conn, (int) $_SESSION['userId'], $activeClubId);
  ?>
  <h2 class="head-txt"><?php echo htmlspecialchars($activeClub['clubName']); ?> — Library</h2>
  

  <div class="lib-buttons">
    <a class="library-btn" href="library.php?queue">Add a book</a>
    <a class="library-btn" href="library.php?startbook">View Queue</a>
  </div>
  <?php if (isset($_GET['queue'])) { ?>
    <div class="newbook">
      <form class="add-book" action="includes/add-book.inc.php" method="post" enctype="multipart/form-data">
        <label for="coverart" class="fileupload">Upload Cover Art</label>
        <input id="file" type="file" name="coverart" value="">
        <input type="text" name="booktitle" placeholder="Book Title" value="">
        <input type="text" name="author" placeholder="Author" value="">
        <input class="hidden" type="text" name="chosenby" placeholder="Book Selected By (StudentID)" value="<?php echo $_SESSION['userUid']; ?>">

        <button class="library-btn" type="submit" name="add-book-submit">Add Book to Queue</button>
      </form>
    </div>
<?php } else if (isset($_GET['startbook'])) { ?>
  <h2>Queue</h2>
  <div class="selectBookGrid book-grid">
    <!-- Select a book to start -->
    <?php
      $getQueueOfBooks = "SELECT * FROM books WHERE readingStatus = 2 AND clubId = ?";
      $queueStmt = $conn->prepare($getQueueOfBooks);
      $queueStmt->execute([$activeClubId]);
      $queueBooks = $queueStmt->fetchAll(PDO::FETCH_ASSOC);
      $queueMatch = false;
      if (count($queueBooks) > 0) {
      foreach ($queueBooks as $queueBook) { ?>
        <div class="book">
          <a href="book.php?bookid=<?php echo $queueBook['bookId']; ?>">
            <img src="<?php echo $queueBook['coverArtURL']; ?>" />
            <h2><?php echo $queueBook['bookTitle']; ?></h2>
            <h3><?php echo $queueBook['bookAuthor']; ?></h3>

            <?php
            $profilesql = "SELECT *
            FROM users
            WHERE uidUsers = ?";
            $profilestmt = $conn->prepare($profilesql);
            $profilestmt->execute([$queueBook['chosenBy']]);
            $ProfileRow = $profilestmt->fetch(PDO::FETCH_ASSOC);
            ?>
            <?php if ($ProfileRow['firstName'] != "" || $ProfileRow['lastName'] != "") {
              echo "<p>Suggested by " . $ProfileRow['firstName'] . " " . $ProfileRow['lastName'] . "</p>";
            } else {
              echo "<p>Suggested by " . $queueBook['chosenBy'] . "</p>";
            }?>

          </a>
          <?php if ($canManageBooks) { ?>
          <form class="selectBookForm" action="includes/add-book.inc.php" method="post">
            <input type="hidden" name="bookId" value="<?php echo $queueBook['bookId']; ?>">
            <input type="hidden" name="booktitle" value="<?php echo htmlspecialchars($queueBook['bookTitle']); ?>">
            <button type="submit" name="start-reading">Start Reading</button>
          </form>
        <?php } ?>
        </div>
   <?php }
      } ?>
  </div>
  <?php } ?>







    <!-- Logged In View -->
        <?php $sql = "SELECT *
        FROM books
        WHERE readingStatus = 0 AND clubId = ?
        ORDER BY bookId DESC;";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$activeClubId]);
        $books = $stmt->fetchAll(PDO::FETCH_ASSOC); ?>

        <div class="book-grid">
          <?php
          if (count($books) > 0) { ?>

      <?php   foreach ($books as $row) { ?>
              <div class="book">
                <a href="book.php?bookid=<?php echo $row['bookId']; ?>">
                  <img src="<?php echo $row['coverArtURL']; ?>" />
                  <h2><?php echo $row['bookTitle']; ?></h2>
                  <h3><?php echo $row['bookAuthor']; ?></h3>
                  <?php
                  $profilesql = "SELECT *
                  FROM users
                  WHERE uidUsers = ?";
                  $profilestmt = $conn->prepare($profilesql);
                  $profilestmt->execute([$row['chosenBy']]);
                  $ProfileRow = $profilestmt->fetch(PDO::FETCH_ASSOC);
                  ?>
                  <?php if ($ProfileRow['firstName'] != "" || $ProfileRow['lastName'] != "") {
                    echo "<p>Suggested by " . $ProfileRow['firstName'] . " " . $ProfileRow['lastName'] . "</p>";
                  } else {
                    echo "<p>Suggested by " . $row['chosenBy'] . "</p>";
                  }?>
                </a>

              </div>
          <?php }
          }
          ?>
        </div>





















    <!-- End Logged In View -->
  <?php } ?>

  <?php } else {

    header("Location: index.php");
          exit();

   } ?>
 </main>
<?php require "footer.php"; ?>
