<?php
require __DIR__ . '/config.php';
require __DIR__ . '/jobs_store.php';
require __DIR__ . '/hire_store.php';
require __DIR__ . '/nav.php';

$user = require_login();
if ($user['onboarding_status'] !== 'completed') redirect(next_screen($user));

$uid  = (int)$user['id'];
$role = (string)$user['role'];

const PLANS = [
    'monthly' => [
        'name' => 'Monthly',
        'days' => 30,
        'price' => 'Price TBC',
        'desc' => 'Flexible month-to-month access to swipes, job posts, invitations, and interviews.',
    ],
    'quarterly' => [
        'name' => 'Quarterly',
        'days' => 90,
        'price' => 'Price TBC',
        'desc' => 'Designed for active hiring sprints across three full months.',
    ],
    'yearly' => [
        'name' => 'Yearly',
        'days' => 365,
        'price' => 'Price TBC',
        'desc' => 'Year-round recruitment access with plan renewal reminders.',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $planKey = (string)($_POST['plan'] ?? '');
    if (isset(PLANS[$planKey])) {
        subscription_set($uid, $planKey, PLANS[$planKey]['days']);
        $_SESSION['job_flash'] = ['ok', PLANS[$planKey]['name'] . ' plan activated (Phase 1: no real payment taken).'];
    } else {
        $_SESSION['job_flash'] = ['bad', 'Something went wrong please try again later.'];
    }
    redirect('plans.php');
}

$sub = subscription_get($uid);
$expired = strtotime((string)$sub['end_date']) < time();
$daysLeft = max(0, (int)ceil((strtotime((string)$sub['end_date']) - time()) / 86400));

app_page_start('Update Plan', 'profile', $role);
echo flash_html();
?>
<section class="jcard">
  <h1>Update Plan</h1>
  <p class="sub">
    Current plan: <b><?= e(ucfirst((string)$sub['plan'])) ?></b>
    · Ends <?= e(date('j M Y', strtotime((string)$sub['end_date']))) ?>
    (<?= $expired ? 'Expired' : $daysLeft . ' days remaining' ?>).
    No real payment is taken in Phase 1.
  </p>

  <?php if ($expired && $sub['plan'] === 'trial'): ?>
    <div class="alert bad" role="alert">
      Your free 14 days trial has expired. Please choose a paid plan to continue.
    </div>
  <?php endif; ?>

  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-top:20px;">
    <?php foreach (PLANS as $key => $plan): $isCurrent = $sub['plan'] === $key; ?>
      <article style="border:1.5px solid <?= $isCurrent ? '#ea580c' : '#e5e7eb' ?>;border-radius:16px;padding:20px;display:flex;flex-direction:column;justify-content:space-between;background:#fff;">
        <div>
          <h2 style="margin:0;font-size:1.15rem;"><?= e($plan['name']) ?></h2>
          <p style="margin:8px 0 4px;font-size:1.35rem;font-weight:700;"><?= e($plan['price']) ?></p>
          <p style="margin:0 0 12px;color:#6b7280;font-size:0.85rem;"><?= (int)$plan['days'] ?> days access</p>
          <p style="margin:0;color:#4b5563;font-size:0.9rem;line-height:1.45;"><?= e($plan['desc']) ?></p>
        </div>
        <form method="post" action="plans.php" style="margin-top:18px;">
          <?= csrf_field() ?>
          <input type="hidden" name="plan" value="<?= e($key) ?>">
          <button type="submit" class="btn<?= $isCurrent ? ' ghost' : '' ?>" style="width:100%;">
            <?= $isCurrent ? 'Current plan' : 'Get Started' ?>
          </button>
        </form>
      </article>
    <?php endforeach; ?>
  </div>

  <p style="margin-top:20px;">
    <a class="link" href="profile.php">← Back to Profile</a>
  </p>
</section>
<?php app_page_end(); ?>
