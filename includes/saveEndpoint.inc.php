<?php
require 'dbh.inc.php';

// Getting data from user table
$stmt = $conn->query("SELECT uidUsers, endpoint FROM users");


// Storing in array
$data = array();
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
  $data[] = $row;
}

// Return responce in JSON format
echo json_encode($data);
