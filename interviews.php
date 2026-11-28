<?php
require __DIR__ . '/config.php';
require __DIR__ . '/jobs_store.php';
require __DIR__ . '/hire_store.php';
require __DIR__ . '/nav.php';

$user = require_login();

if ($user['onboarding_status'] !== 'completed') {
    redirect(next_screen($user));
}

if (!in_array($user['role'], ['employee', 'employer'], true)) {
    redirect('home.php');
}

$role = $user['role'];

$rows = interviews_for_user(
    (int)$user['id'],
    $role
);

app_page_start('Interview', 'interview', $role);

echo flash_html();
?>

<section class="jcard">

    <h1>Interview</h1>

    <h2 class="interview-heading">Schedule</h2>

    <?php if (empty($rows)): ?>

        <div class="empty">
            <b>No data found</b>
        </div>

    <?php else: ?>

        <?php foreach ($rows as $r): ?>

            <article class="jrow interview-row">

                <div class="who2">

                    <?= avatar(
                        $r['other_name'],
                        $r['other_photo'],
                        (string)$r['id']
                    ) ?>

                    <div class="jinfo">

                        <b>
                            <?= e($r['other_name']) ?>
                        </b>

                        <small>
                            <?= e($r['job']) ?>
                        </small>

                        <small>
                            Created
                            <?= e(date(
                                'j M Y',
                                strtotime($r['when'])
                            )) ?>
                        </small>

                    </div>

                </div>

                <div class="jacts">

                    <a
                        class="mini primary"
                        href="<?= e($r['meeting_url']) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Join / Open
                    </a>

                </div>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</section>

<?php app_page_end(); ?>
```