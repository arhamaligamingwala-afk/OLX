<?php
require_once 'config.php';
require_once 'functions.php';
if (!is_logged_in()) { header('Location: login.php'); exit; }
$me = current_user_id();

// If sending a new message (from view_ad or messages form)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['message'])) {
    $listing_id = intval($_POST['listing_id'] ?? 0);
    $to_user = intval($_POST['to_user'] ?? 0);
    $msg = trim($_POST['message'] ?? '');
    if ($msg && $to_user) {
        $stmt = $pdo->prepare("INSERT INTO messages (listing_id, from_user, to_user, message) VALUES (?,?,?,?)");
        $stmt->execute([$listing_id, $me, $to_user, $msg]);
    }
    header('Location: messages.php');
    exit;
}

// Show inbox: recent conversations (group by listing & other user)
$stmt = $pdo->prepare("SELECT m.*, l.title, 
    (CASE WHEN m.from_user = ? THEN m.to_user ELSE m.from_user END) as other_user
    FROM messages m
    LEFT JOIN listings l ON l.id = m.listing_id
    WHERE m.from_user = ? OR m.to_user = ?
    ORDER BY m.created_at DESC
    LIMIT 200");
$stmt->execute([$me,$me,$me]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group latest message per (listing, other_user)
$threads = [];
foreach($rows as $r){
    $key = $r['listing_id'] . '_' . $r['other_user'];
    if (!isset($threads[$key])) $threads[$key] = $r;
}

// If viewing a thread
$view_listing = intval($_GET['listing_id'] ?? 0);
$view_other = intval($_GET['other_user'] ?? 0);
$threadMessages = [];
if ($view_listing && $view_other) {
    $stmt = $pdo->prepare("SELECT m.*, u.name as from_name FROM messages m LEFT JOIN users u ON u.id = m.from_user
        WHERE m.listing_id = ? AND ((m.from_user = ? AND m.to_user = ?) OR (m.from_user = ? AND m.to_user = ?))
        ORDER BY m.created_at ASC");
    $stmt->execute([$view_listing, $me, $view_other, $view_other, $me]);
    $threadMessages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $otherUser = getUserById($view_other);
}

include 'templates/header.php';
?>
<h2>Messages</h2>

<div style="display:flex;gap:16px;flex-wrap:wrap">
  <div style="flex:1;min-width:260px">
    <h3>Conversations</h3>
    <?php foreach($threads as $t): 
        $other = getUserById($t['other_user']);
        $listing_title = $t['title'] ?: 'Listing';
    ?>
      <div style="padding:8px;border-bottom:1px solid #eee">
        <a href="messages.php?listing_id=<?= $t['listing_id'] ?>&other_user=<?= $t['other_user'] ?>">
          <strong><?= e($listing_title) ?></strong><br/>
          with <?= e($other['name']) ?> • <span class="muted"><?= date('M d, Y H:i', strtotime($t['created_at'])) ?></span>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

  <div style="flex:2;min-width:320px">
    <?php if ($view_listing && $view_other): ?>
      <h3>Thread for <?= e($threadMessages[0]['title'] ?? 'Listing') ?> with <?= e($otherUser['name']) ?></h3>
      <div style="border:1px solid #ddd;padding:8px;height:400px;overflow:auto;background:#fafafa">
        <?php foreach($threadMessages as $m): ?>
          <div style="margin:6px 0;<?= $m['from_user']==$me ? 'text-align:right' : '' ?>">
            <div style="display:inline-block;background:<?= $m['from_user']==$me ? '#0073e6' : '#eee' ?>;color:<?= $m['from_user']==$me ? '#fff' : '#000' ?>;padding:8px;border-radius:6px;max-width:70%">
              <?= nl2br(e($m['message'])) ?>
            </div><br/>
            <small class="muted"><?= e($m['from_name']) ?> • <?= date('M d H:i', strtotime($m['created_at'])) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
      <form method="post" style="margin-top:8px">
        <input type="hidden" name="listing_id" value="<?= e($view_listing) ?>" />
        <input type="hidden" name="to_user" value="<?= e($view_other) ?>" />
        <textarea name="message" rows="3" required></textarea>
        <button type="submit">Send</button>
      </form>
    <?php else: ?>
      <div>Select a conversation to view details, or open an ad and send a message to the seller.</div>
    <?php endif; ?>
  </div>
</div>

<?php include 'templates/footer.php'; ?>
