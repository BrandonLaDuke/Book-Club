<?php require "header.php"; ?>

<main class="sb-container clubs-page">
<?php if (!isset($_SESSION['userId'])) {
    header("Location: index.php");
    exit();
}

$currentUserId = (int) $_SESSION['userId'];
$activeClubId = $activeClub ? (int) $activeClub['clubId'] : 0;

// Feedback banners
if (isset($_GET['error'])) {
    $errorMessages = [
        'emptyclubname'     => 'Please enter a name for your book club.',
        'clubnametoolong'   => 'Club name must be 100 characters or fewer.',
        'clubnametaken'     => 'A book club with that name already exists. Please choose a unique name.',
        'clubnotfound'      => 'That book club could not be found.',
        'clubisprivate'     => 'That club is private. Use an invite code or send a join request.',
        'emptyinvitecode'   => 'Please enter an invite code.',
        'invalidinvitecode' => 'Invalid invite code. Double-check the code and try again.',
        'notauthorized'     => 'You do not have permission to perform that action.',
        'soleadmin'         => 'You are the only admin of this club while other members remain.',
        'requestnotfound'   => 'Join request not found.',
        'sqlerror'          => 'There was a database error. Please try again.',
    ];
    $errKey = $_GET['error'];
    if (isset($errorMessages[$errKey])) {
        echo '<p class="bookworm-msg error">' . htmlspecialchars($errorMessages[$errKey]) . '</p>';
    }
} elseif (isset($_GET['success'])) {
    $successMessages = [
        'clubcreated'       => 'Your new book club has been created and set as your active club!',
        'joinedclub'        => 'Welcome! You have joined the book club.',
        'alreadymember'     => 'You are already a member of that club.',
        'requestsent'       => 'Your request to join has been sent to the club admin.',
        'requestapproved'   => 'Join request approved! The user has been added to the club.',
        'requestrejected'   => 'Join request rejected.',
        'leftclub'          => 'You have left the book club.',
        'inviteregenerated' => 'A new invite code has been generated.',
        'privacyupdated'    => 'Club privacy setting updated.',
    ];
    $okKey = $_GET['success'];
    if (isset($successMessages[$okKey])) {
        echo '<p class="bookworm-msg success">' . htmlspecialchars($successMessages[$okKey]) . '</p>';
    }
}

// Fetch user's clubs (already loaded in header.php as $userClubs, refresh just in case)
$myClubs = getUserClubs($conn, $currentUserId);
$myClubIds = array_map(fn($c) => (int) $c['clubId'], $myClubs);

// Fetch user's pending join requests
$myReqStmt = $conn->prepare("SELECT clubId, status FROM clubJoinRequests WHERE userId = ?");
$myReqStmt->execute([$currentUserId]);
$myRequests = [];
foreach ($myReqStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $myRequests[(int) $r['clubId']] = $r['status'];
}

// Fetch all clubs for discovery
$allClubsStmt = $conn->query("
    SELECT c.*,
           (SELECT COUNT(*) FROM clubMembers cm WHERE cm.clubId = c.clubId) AS memberCount
    FROM clubs c
    ORDER BY c.clubName ASC
");
$allClubs = $allClubsStmt->fetchAll(PDO::FETCH_ASSOC);
?>

  <h2 class="head-txt">Book Clubs</h2>

  <!-- My Clubs Section -->
  <section class="clubs-section">
    <h3>My Clubs</h3>
    <?php if (empty($myClubs)) { ?>
      <p class="clubs-empty">You haven't joined any book clubs yet. Create one below, enter an invite code, or join a public club!</p>
    <?php } else { ?>
      <div class="clubs-grid">
        <?php foreach ($myClubs as $club) {
            $cid = (int) $club['clubId'];
            $isActive = ($cid === $activeClubId);
            $isAdmin = ($club['role'] === 'admin' || !empty($_SESSION['admin']));
            ?>
          <div class="club-card <?php echo $isActive ? 'club-card--active' : ''; ?>">
            <div class="club-card__header">
              <h4><?php echo htmlspecialchars($club['clubName']); ?></h4>
              <div class="club-badges">
                <?php if ($isActive) { ?><span class="club-badge club-badge--active">Active</span><?php } ?>
                <span class="club-badge <?php echo $club['isPrivate'] ? 'club-badge--private' : 'club-badge--public'; ?>">
                  <?php echo $club['isPrivate'] ? 'Private' : 'Public'; ?>
                </span>
                <?php if ($club['role'] === 'admin') { ?><span class="club-badge club-badge--admin">Admin</span><?php } ?>
              </div>
            </div>
            <?php if (!empty($club['clubDescription'])) { ?>
              <p class="club-card__desc"><?php echo nl2br(htmlspecialchars($club['clubDescription'])); ?></p>
            <?php } ?>
            <p class="club-card__meta"><?php echo (int) $club['memberCount']; ?> <?php echo ((int) $club['memberCount'] === 1) ? 'member' : 'members'; ?></p>

            <div class="club-card__actions">
              <?php if (!$isActive) { ?>
                <form action="includes/club-action.inc.php" method="post">
                  <input type="hidden" name="clubId" value="<?php echo $cid; ?>">
                  <input type="hidden" name="returnTo" value="../index.php">
                  <button type="submit" name="switch-club" class="library-btn">Switch to Club</button>
                </form>
              <?php } else { ?>
                <a href="index.php" class="library-btn">Go to Club Home</a>
              <?php } ?>
              <form action="includes/club-action.inc.php" method="post" onsubmit="return confirm('Leave this book club?');">
                <input type="hidden" name="clubId" value="<?php echo $cid; ?>">
                <button type="submit" name="leave-club" class="club-btn-secondary">Leave</button>
              </form>
            </div>

            <?php if ($isAdmin) {
                $reqStmt = $conn->prepare("
                    SELECT r.requestId, u.uidUsers, u.firstName, u.lastName, u.emailUsers
                    FROM clubJoinRequests r
                    INNER JOIN users u ON r.userId = u.idUsers
                    WHERE r.clubId = ? AND r.status = 'pending'
                    ORDER BY r.createdAt ASC
                ");
                $reqStmt->execute([$cid]);
                $pendingReqs = $reqStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>
              <div class="club-admin-box">
                <div class="club-invite-row">
                  <span>Invite Code: <code><?php echo htmlspecialchars($club['inviteCode']); ?></code></span>
                  <form action="includes/club-action.inc.php" method="post">
                    <input type="hidden" name="clubId" value="<?php echo $cid; ?>">
                    <button type="submit" name="regenerate-invite" class="club-btn-small">Regenerate</button>
                  </form>
                  <form action="includes/club-action.inc.php" method="post">
                    <input type="hidden" name="clubId" value="<?php echo $cid; ?>">
                    <button type="submit" name="toggle-privacy" class="club-btn-small">
                      Make <?php echo $club['isPrivate'] ? 'Public' : 'Private'; ?>
                    </button>
                  </form>
                </div>

                <?php if (!empty($pendingReqs)) { ?>
                  <div class="club-requests">
                    <strong>Pending Join Requests (<?php echo count($pendingReqs); ?>)</strong>
                    <?php foreach ($pendingReqs as $req) {
                        $displayName = trim($req['firstName'] . ' ' . $req['lastName']);
                        if ($displayName === '') {
                            $displayName = $req['uidUsers'];
                        }
                        ?>
                      <div class="club-request-item">
                        <span><?php echo htmlspecialchars($displayName); ?> (<?php echo htmlspecialchars($req['uidUsers']); ?>)</span>
                        <div class="club-request-buttons">
                          <form action="includes/club-action.inc.php" method="post">
                            <input type="hidden" name="requestId" value="<?php echo (int) $req['requestId']; ?>">
                            <button type="submit" name="approve-request" class="club-btn-approve">Approve</button>
                          </form>
                          <form action="includes/club-action.inc.php" method="post">
                            <input type="hidden" name="requestId" value="<?php echo (int) $req['requestId']; ?>">
                            <button type="submit" name="reject-request" class="club-btn-reject">Reject</button>
                          </form>
                        </div>
                      </div>
                    <?php } ?>
                  </div>
                <?php } ?>
              </div>
            <?php } ?>
          </div>
        <?php } ?>
      </div>
    <?php } ?>
  </section>

  <!-- Create Club & Join via Invite Code -->
  <section class="clubs-forms-grid">
    <div class="club-form-card">
      <h3>Create a New Book Club</h3>
      <form action="includes/club-action.inc.php" method="post" class="club-form">
        <label for="clubName">Club Name (must be unique)</label>
        <input type="text" id="clubName" name="clubName" placeholder="e.g. Midnight Readers" maxlength="100" required>

        <label for="clubDescription">Description</label>
        <textarea id="clubDescription" name="clubDescription" rows="3" placeholder="What kinds of books does your club read?"></textarea>

        <label for="isPrivate">Privacy</label>
        <select id="isPrivate" name="isPrivate">
          <option value="0">Public — Anyone can join immediately</option>
          <option value="1">Private — Requires an invite code or admin approval</option>
        </select>

        <button type="submit" name="create-club" class="library-btn">Create Club</button>
      </form>
    </div>

    <div class="club-form-card">
      <h3>Join a Private Club with an Invite Code</h3>
      <p>Have an invite code from a club admin? Enter it below to join immediately.</p>
      <form action="includes/club-action.inc.php" method="post" class="club-form">
        <label for="inviteCode">Invite Code</label>
        <input type="text" id="inviteCode" name="inviteCode" placeholder="e.g. AB12CD34" required>
        <button type="submit" name="join-invite-code" class="library-btn">Join with Code</button>
      </form>
    </div>
  </section>

  <!-- Discover Clubs Directory -->
  <section class="clubs-section">
    <h3>Discover Book Clubs</h3>
    <?php
    $discoverable = array_filter($allClubs, fn($c) => !in_array((int) $c['clubId'], $myClubIds, true));
    if (empty($discoverable)) { ?>
      <p class="clubs-empty">You are already a member of every available book club, or no other clubs exist yet.</p>
    <?php } else { ?>
      <div class="clubs-grid">
        <?php foreach ($discoverable as $club) {
            $cid = (int) $club['clubId'];
            $reqStatus = $myRequests[$cid] ?? null;
            ?>
          <div class="club-card">
            <div class="club-card__header">
              <h4><?php echo htmlspecialchars($club['clubName']); ?></h4>
              <span class="club-badge <?php echo $club['isPrivate'] ? 'club-badge--private' : 'club-badge--public'; ?>">
                <?php echo $club['isPrivate'] ? 'Private' : 'Public'; ?>
              </span>
            </div>
            <?php if (!empty($club['clubDescription'])) { ?>
              <p class="club-card__desc"><?php echo nl2br(htmlspecialchars($club['clubDescription'])); ?></p>
            <?php } ?>
            <p class="club-card__meta"><?php echo (int) $club['memberCount']; ?> <?php echo ((int) $club['memberCount'] === 1) ? 'member' : 'members'; ?></p>

            <div class="club-card__actions">
              <?php if ((int) $club['isPrivate'] === 0) { ?>
                <form action="includes/club-action.inc.php" method="post">
                  <input type="hidden" name="clubId" value="<?php echo $cid; ?>">
                  <button type="submit" name="join-public-club" class="library-btn">Join Public Club</button>
                </form>
              <?php } else { ?>
                <?php if ($reqStatus === 'pending') { ?>
                  <span class="club-badge club-badge--pending">Join Request Pending</span>
                <?php } else { ?>
                  <form action="includes/club-action.inc.php" method="post">
                    <input type="hidden" name="clubId" value="<?php echo $cid; ?>">
                    <button type="submit" name="request-join-club" class="library-btn">Request to Join</button>
                  </form>
                <?php } ?>
              <?php } ?>
            </div>
          </div>
        <?php } ?>
      </div>
    <?php } ?>
  </section>
</main>

<?php require "footer.php"; ?>
