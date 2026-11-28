<?php
declare(strict_types=1);

/**
 * Shared page frame for the tab pages.
 * Needs config.php and hire_store.php.
 */

function app_icon(string $d): string
{
    return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** $active: home | search | post | apply | interview | profile. */
function app_page_start(string $title, string $active, string $role): void
{
    $items = $role === 'employer' ? [
        ['home', 'home.php', 'Home',
            '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>'],

        ['search', 'search.php', 'Search',
            '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>'],

        ['post', 'jobs.php', 'Post Job',
            '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 8v8M8 12h8"/>'],

        ['interview', 'interviews.php', 'Interview',
            '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>'],

        ['profile', 'home.php#profile', 'Profile',
            '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>'],
    ] : [
        ['home', 'home.php', 'Home',
            '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>'],

        ['search', 'home.php#search', 'Search',
            '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>'],

        ['apply', 'apply.php', 'Apply',
            '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>'],

        ['interview', 'interviews.php', 'Interview',
            '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>'],

        ['profile', 'home.php#profile', 'Profile',
            '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>'],
    ];
    ?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <title><?= e($title) ?> · HireSwipe</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=DM+Sans:wght@400;500;600&display=swap">

  <link rel="stylesheet" href="assets/style.css">

  <link rel="stylesheet" href="assets/home.css?v=<?= filemtime(__DIR__ . '/assets/home.css') ?>">

  <link rel="stylesheet" href="assets/jobs.css?v=<?= filemtime(__DIR__ . '/assets/jobs.css') ?>">

  <link rel="stylesheet" href="assets/search.css?v=<?= filemtime(__DIR__ . '/assets/search.css') ?>">
</head>

<body class="home">

<div class="app">

  <header class="top">

    <a class="brand" href="home.php">
      Hire<b>Swipe</b>
    </a>

    <nav class="topnav" aria-label="Main">

      <?php foreach ($items as [$key, $href, $label, $icon]): ?>

        <a
          class="nl<?= $key === $active ? ' on' : '' ?>"
          href="<?= e($href) ?>"
          <?= $key === $active ? 'aria-current="page"' : '' ?>
        >
          <?= app_icon($icon) . $label ?>
        </a>

      <?php endforeach; ?>

    </nav>

  </header>

  <main class="jobs">

<?php
}

function app_page_end(): void
{
    ?>

  </main>

</div>

<script src="assets/search.js?v=<?= filemtime(__DIR__ . '/assets/search.js') ?>"></script>

</body>
</html>

<?php
}

/** Round photo, or coloured initials when there is no photo. */
function avatar(string $name, ?string $photo, string $seed): string
{
    if ($photo) {
        return '<div class="tile sm av"><img src="' . e($photo) . '" alt=""></div>';
    }

    return '<div class="tile sm av" style="background:' . hire_color($seed) . '">' . e(hire_initials($name)) . '</div>';
}

/** Prev / Next links that keep the other query values. */
function pager(int $page, int $pages, array $params): string
{
    if ($pages <= 1) {
        return '';
    }

    $link = fn(int $p, string $label, bool $on) => $on
        ? '<a class="pg" href="?' . e(http_build_query($params + ['page' => $p])) . '">' . $label . '</a>'
        : '<span class="pg off">' . $label . '</span>';

    return '<nav class="pager" aria-label="Pages">'
        . $link($page - 1, '← Previous', $page > 1)
        . '<span class="pg-info">Page ' . $page . ' of ' . $pages . '</span>'
        . $link($page + 1, 'Next →', $page < $pages)
        . '</nav>';
}

/** One-time message set by the last action. */
function flash_html(): string
{
    $f = $_SESSION['job_flash'] ?? null;
    unset($_SESSION['job_flash']);

    return $f
        ? '<div class="alert ' . e($f[0]) . '" role="status">' . e($f[1]) . '</div>'
        : '';
}