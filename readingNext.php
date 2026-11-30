<?php
$nextClubId = $activeClub ? (int) $activeClub['clubId'] : 0;
$sqlUp = "SELECT * FROM books WHERE readingStatus = 2 AND clubId = ? ORDER BY bookId ASC;";
$stmtUp = $conn->prepare($sqlUp);
$stmtUp->execute([$nextClubId]);
if ($rowUp = $stmtUp->fetch(PDO::FETCH_ASSOC)) { ?>
  <?php
  $profilesql1 = "SELECT *
  FROM users
  WHERE uidUsers = ?";
  $profilestmt1 = $conn->prepare($profilesql1);
  $profilestmt1->execute([$rowUp['chosenBy']]);
  $ProfileRow1 = $profilestmt1->fetch(PDO::FETCH_ASSOC);
  ?>
  <h4>Reading Next</h4>
<div class="currenty-reading">

  <div class="cur-text">

    <h1><?php echo $rowUp['bookTitle']; ?></h1>
    <h3>by <?php echo $rowUp['bookAuthor']; ?></h3>
    <?php if ($ProfileRow1['firstName'] != "" || $ProfileRow1['lastName'] != "") {
      echo "<h3>Selected by " . $ProfileRow1['firstName'] . " " . $ProfileRow1['lastName'] . "</h3>";
    } else {
      echo "<h3>Selected by " . $rowUp['chosenBy'] . "</h3>";
    }?>
  </div>
  <img class="book-cover-cur" src="<?php echo $rowUp['coverArtURL']; ?>" width="300px" alt="">
</div>
<?php } ?>
