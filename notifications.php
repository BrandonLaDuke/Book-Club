<?php require 'header.php';

$sql = "SELECT *
FROM notifications
WHERE notiRecever = ? AND notiStatus = '1' OR notiStatus = '2'
ORDER BY notificationID DESC;";
$stmt = $conn->prepare($sql);
$stmt->execute([$_SESSION['userUid']]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC); ?>
<div class="" id="notificationPanel">
  <div class="noti-title">
    <span class="notificationPanel__title">Notifications</span>
    <a onclick="clearNotifications()">Mark all as read.</a>
  </div>
  <div class="notification_list">
  <?php
  if (count($notifications) > 0) {
    foreach ($notifications as $row) {
      $sqluser = "SELECT uidUsers, firstName, lastName, profilepic
      FROM users
      WHERE uidUsers = ?;";
      $stmtuser = $conn->prepare($sqluser);
      $stmtuser->execute([$row['notiUser']]);
      $notiUsers = $stmtuser->fetchAll(PDO::FETCH_ASSOC);
      if (count($notiUsers) > 0) {
        foreach ($notiUsers as $rowuser) { ?>

          <a class="notification" href="<?php echo $row['notiAction'] ?>">
            <img class="notification_image" src="<?php echo $rowuser['profilepic'] ?>" alt="" width="50px" height="50px">
            <div class="notification_text">
              <span class="notification_text__title"><?php echo $rowuser['firstName'] ?> <?php echo $rowuser['lastName'] ?></span>
              <span class="notification_text__body"><?php echo $row['notiMessage'] ?></span>
            </div>
          </a>
  <?php
        }
      }
    }
  } else { ?>
    <div class="notification_all_clear">
      <img src="icons/sb-128.png" alt="Bookworm">
      <span>All caught up!</span>
    </div>
  <?php } ?>
</div> <!-- .notification_list -->
  <a onclick="showReadNoti()" class="notification_read_title">Eariler</a>
  <?php
  $sql = "SELECT *
  FROM notifications
  WHERE notiRecever = ? AND notiStatus = '0'
  ORDER BY notificationID DESC;";
  $stmt = $conn->prepare($sql);
  $stmt->execute([$_SESSION['userUid']]);
  $readNotifications = $stmt->fetchAll(PDO::FETCH_ASSOC); ?>
    <div id="readlistnoti" class="notification_list noti-read-list">
    <?php
    if (count($readNotifications) > 0) {
      foreach ($readNotifications as $row) {
        $sqluser = "SELECT uidUsers, firstName, lastName, profilepic
        FROM users
        WHERE uidUsers = ?;";
        $stmtuser = $conn->prepare($sqluser);
        $stmtuser->execute([$row['notiUser']]);
        $notiUsers = $stmtuser->fetchAll(PDO::FETCH_ASSOC);
        if (count($notiUsers) > 0) {
          foreach ($notiUsers as $rowuser) { ?>

            <a class="notification notification_read" href="<?php echo $row['notiAction'] ?>">
              <img class="notification_image" src="<?php echo $rowuser['profilepic'] ?>" alt="" width="50px" height="50px">
              <div class="notification_text">
                <span class="notification_text__title"><?php echo $rowuser['firstName'] ?> <?php echo $rowuser['lastName'] ?></span>
                <span class="notification_text__body"><?php echo $row['notiMessage'] ?></span>
              </div>
            </a>
    <?php
          }
        }
      }
      } ?>
  </div>
</div>
<?php require 'footer.php'; ?>
