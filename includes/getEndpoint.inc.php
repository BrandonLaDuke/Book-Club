<?php
ini_set('display_errors', 'On');
error_reporting(E_ALL);
require 'dbh.inc.php';

// Getting data from user table
$stmt = $conn->query("SELECT uidUsers, endpoint FROM users WHERE uidUsers ='bladuk8617'");
// $notis = $conn->query("SELECT * FROM notifications WHERE notiStatus = 2");
// notiStatus 0 = Read
// notiStatus 1 = Unread Push sent
// notiStatus 2 = New notification push not sent

// Storing in array
$data = array();
// $noti = array();
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
  // $noti = $resultNotis->fetch(PDO::FETCH_ASSOC);

  $data[] = $row;
  // $notis[] = $noti;
}

// Return responce in JSON format
echo json_encode($data);
// echo json_encode($notis);
