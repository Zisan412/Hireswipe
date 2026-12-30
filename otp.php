<?php
require __DIR__ . '/config.php';
require __DIR__ . '/layout.php';

$user = require_login();
$uid  = (int)$user['id'];
$error = null;
$notice = null;

if (!empty($user['mobile_verified_at'])) {
    redirect(next_screen($user));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'skip') {
        redirect(next_screen($user));
    }

    if ($action === 'resend') {
        $code = otp_issue($uid, (string)$user['country_code'], (string)$user['mobile'], 'signup');
        $_SESSION['phase1_test_otp'] = $code;
        $notice = 'A new test OTP has been generated.';
    } else {
        $entered = trim((string)($_POST['otp'] ?? ''));
        if ($entered === '' || !otp_verify($uid, (string)$user['mobile'], 'signup', $entered)) {
            $error = 'Enter a valid OTP.';
        } else {
            user_update($uid, ['mobile_verified_at' => date('Y-m-d H:i:s')]);
            unset($_SESSION['phase1_test_otp']);
            redirect(next_screen(user_by_id($uid) ?? $user));
        }
    }
} elseif (empty($_SESSION['phase1_test_otp'])) {
    $_SESSION['phase1_test_otp'] = otp_issue($uid, (string)$user['country_code'], (string)$user['mobile'], 'signup');
}

$testOtp = (string)($_SESSION['phase1_test_otp'] ?? '');
page_start('Verify phone number', 1);
?>
  <h1>Verify your phone</h1>
  <p class="sub">Enter the 6-digit code sent to <?= e(($user['country_code'] ?? '') . ' ' . ($user['mobile'] ?? '')) ?>.</p>

  <div class="alert ok" role="status">
    <b>Phase 1 Test OTP:</b> <code style="font-size:1.05rem;letter-spacing:0.15em;"><?= e($testOtp) ?></code>
    <br><small>Real SMS gateway integration is scheduled for a later phase.</small>
  </div>

  <?php if ($notice): ?><div class="alert ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

  <form method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="verify">
    <label>One-time password (OTP)
      <input type="text" name="otp" inputmode="numeric" maxlength="6" placeholder="000000" required autofocus>
    </label>
    <button class="btn" type="submit">Verify OTP</button>
  </form>

  <form method="post" style="margin-top:10px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="resend">
    <button class="btn ghost" type="submit">Resend test OTP</button>
  </form>

  <form method="post" style="margin-top:10px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="skip">
    <button class="link" type="submit">Skip for now</button>
  </form>
<?php page_end(); ?>
