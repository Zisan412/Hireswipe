<?php
require __DIR__ . '/config.php';
require __DIR__ . '/notification_store.php';

$user = require_login();
$uid = (int)$user['id'];
$role = $user['role'];

if (!in_array($role, ['employee', 'employer'], true)) {
    redirect('role.php');
}

$table = $role === 'employer' ? 'employer' : 'employee';
$p = profile_get($table, $uid) ?? [];

$message = $_SESSION['profile_flash'] ?? '';
unset($_SESSION['profile_flash']);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    [$uploadError, $mime] = check_upload(
        'picture',
        IMAGE_TYPES,
        2 * 1048576,
        false,
        'Choose a profile picture.'
    );

    if ($uploadError) {
        $error = $uploadError;
    } elseif ($mime) {
        try {
            $folder = $role === 'employer' ? 'logos' : 'pictures';

            $newPicture = store_upload(
                'picture',
                $mime,
                IMAGE_TYPES,
                $folder
            );

            $pictureField = $role === 'employer'
                ? 'logo_path'
                : 'picture_path';

            $oldPicture = $p[$pictureField] ?? null;

            $p[$pictureField] = $newPicture;

            profile_save($table, $uid, $p);

            if ($oldPicture && is_file(UPLOAD_DIR . '/' . $oldPicture)) {
                @unlink(UPLOAD_DIR . '/' . $oldPicture);
            }

            $_SESSION['profile_flash'] =
                'Profile picture updated successfully';

            redirect('profile.php');

        } catch (Throwable $ex) {
            $error = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Unable to update profile picture.';
        }
    }
}

$settings = notification_settings($uid, $role);
$types = notification_types($role);

$name = $role === 'employer'
    ? ($p['company'] ?? 'Company')
    : ($p['name'] ?? $user['name']);

$picture = $role === 'employer'
    ? ($p['logo_path'] ?? '')
    : ($p['picture_path'] ?? '');

$pictureUrl = $picture
    ? 'uploads/' . $picture
    : '';

?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>My Profile · HireSwipe</title>

<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/profile.css">

</head>

<body>

<div class="profile-container">

    <header class="profile-header">
        <a href="home.php">← Back to Dashboard</a>
        <h1>My Profile</h1>
    </header>

    <?php if ($message): ?>
        <div class="success-message">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error-message">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="profile-card">

        <div class="profile-picture">

            <?php if ($pictureUrl): ?>

                <img src="<?= e($pictureUrl) ?>" alt="Profile picture">

            <?php else: ?>

                <div class="profile-placeholder">
                    <?= e(strtoupper(substr($name, 0, 1))) ?>
                </div>

            <?php endif; ?>

        </div>

        <h2><?= e($name) ?></h2>

        <p>
            <?= $role === 'employer'
                ? 'Employer Account'
                : 'Job Seeker Account' ?>
        </p>

        <form method="post" enctype="multipart/form-data">

            <?= csrf_field() ?>

            <label>
                <?= $role === 'employer'
                    ? 'Change Company Logo'
                    : 'Change Profile Picture' ?>

                <input
                    type="file"
                    name="picture"
                    accept="image/jpeg,image/png"
                    required
                >
            </label>

            <button type="submit" class="profile-btn">
                Update Picture
            </button>

        </form>

    </section>

    <section class="profile-menu">

        <a href="profile_edit.php" class="profile-menu-item">
            ✏️ Edit Profile
        </a>

        <a href="profile.php#notifications" class="profile-menu-item">
            🔔 Push Notifications
        </a>

        <a href="profile.php#plan" class="profile-menu-item">
            💳 Update Plan
        </a>

        <a href="switch_user.php" class="profile-menu-item">
            🔄 Switch User
        </a>

        <form method="post" action="logout.php">
            <?= csrf_field() ?>

            <button type="submit" class="profile-menu-item logout">
                🚪 Sign Out
            </button>
        </form>

    </section>

    <section class="notification-card" id="notifications">

        <h2>Notification Center</h2>

        <p>Manage your notification preferences.</p>

        <form method="post" action="home.php">

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="action"
                value="notification_settings"
            >

            <?php foreach ($types as $key => $label): ?>

                <label class="notification-setting">

                    <span><?= e($label) ?></span>

                    <input
                        type="checkbox"
                        name="notifications[<?= e($key) ?>]"
                        value="1"
                        <?= !empty($settings[$key]) ? 'checked' : '' ?>
                    >

                </label>

            <?php endforeach; ?>

            <button type="submit" class="profile-btn">
                Save Notification Settings
            </button>

        </form>

    </section>

    <section class="plan-card" id="plan">

        <h2>My Plan</h2>

        <p>Plan management will be available when subscription plans are integrated.</p>

    </section>

</div>

</body>
</html>