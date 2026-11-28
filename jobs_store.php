<?php
declare(strict_types=1);

/**
 * Posted jobs - requirements 6.7 (G1-G8).
 * Prototype storage: data/store.json under the "jobs" key (same idea as the other store functions in config.php).
 * Needs config.php to be loaded first. When the real database arrives, only the job_* functions change.
 */

// Job type list (requirements 9.4) and workplace type list (9.5 / G3)
const JOB_TYPES = [
    'full_time' => 'Full time', 'part_time' => 'Part time', 'casual' => 'Casual', 'contract' => 'Contract',
    'temporary' => 'Temporary', 'internship' => 'Internship', 'volunteer' => 'Volunteer', 'other' => 'Other',
];
const WORKPLACE_TYPES = ['remote' => 'Remote', 'hybrid' => 'Hybrid', 'onsite' => 'On-site'];

/** "INR 30,000" - salary is always shown with thousand separators (G4). */
function job_money(string $currency, int|float|string $amount): string
{
    return $currency . ' ' . number_format((float)$amount);
}

/** All live (not deleted) jobs of one employer, newest first (G8: one employer can post many jobs). */
function jobs_of(int $employerUid): array
{
    $mine = array_filter(store_load()['jobs'] ?? [],
        fn($j) => (int)$j['employer_uid'] === $employerUid && empty($j['deleted_at']));
    usort($mine, fn($a, $b) => strcmp((string)$b['created_at'], (string)$a['created_at']) ?: ((int)$b['id'] <=> (int)$a['id']));
    return $mine;
}

/** One job, only if it belongs to this employer and is not deleted (so nobody can edit someone else's job). */
function job_find(int $id, int $employerUid): ?array
{
    $j = store_load()['jobs'][$id] ?? null;
    return ($j && (int)$j['employer_uid'] === $employerUid && empty($j['deleted_at'])) ? $j : null;
}

/** Validates the Post Job / Edit Job form. @return array{0:array,1:array} [clean values, errors by field] */
function job_validate(array $in): array
{
    $v = $e = [];

    $v['title'] = trim((string)($in['title'] ?? ''));
    if (mb_strlen($v['title']) < 2 || mb_strlen($v['title']) > 150) $e['title'] = 'Enter a valid job title.';

    $v['employment_type'] = (string)($in['employment_type'] ?? '');
    if (!isset(EMPLOYER_EMPLOYMENT_TYPES[$v['employment_type']])) $e['employment_type'] = 'Choose an employment type.';

    $exp = trim((string)($in['experience_years'] ?? ''));
    if (!ctype_digit($exp) || (int)$exp > 60) $e['experience_years'] = 'Enter a valid experience (whole years, 0 to 60).';
    $v['experience_years'] = ctype_digit($exp) ? (int)$exp : 0;

    $salary = str_replace([',', ' '], '', trim((string)($in['salary'] ?? '')));   // "30,000" -> "30000"
    if (!ctype_digit($salary) || (int)$salary < 1 || (int)$salary > 999999999) $e['salary'] = 'Enter a valid salary (numbers only).';
    $v['salary'] = ctype_digit($salary) ? (int)$salary : 0;

    $v['salary_currency'] = (string)($in['salary_currency'] ?? 'INR');
    if (!isset(CURRENCIES[$v['salary_currency']])) $e['salary'] = 'Choose a currency.';

    $v['location'] = trim((string)($in['location'] ?? ''));
    if (mb_strlen($v['location']) < 2 || mb_strlen($v['location']) > 255) $e['location'] = 'Enter a valid job location.';

    $lat = trim((string)($in['lat'] ?? '')); $lng = trim((string)($in['lng'] ?? ''));
    if (!is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180) {
        $e['lat'] = 'Pin the job location on the map.';
        $v['lat'] = $v['lng'] = null;
    } else {
        $v['lat'] = round((float)$lat, 7); $v['lng'] = round((float)$lng, 7);
    }

    $v['job_type'] = (string)($in['job_type'] ?? '');
    if (!isset(JOB_TYPES[$v['job_type']])) $e['job_type'] = 'Choose a job type.';

    $v['workplace_type'] = (string)($in['workplace_type'] ?? '');
    if (!isset(WORKPLACE_TYPES[$v['workplace_type']])) $e['workplace_type'] = 'Choose a workplace type.';

    $v['description'] = trim((string)($in['description'] ?? ''));
    if (mb_strlen($v['description']) > 3000) $e['description'] = 'Character limit reached (max 3000 characters).';

    return [$v, $e];
}

/** Creates a job, or updates it when $id is given. Returns the job id. */
function job_save(int $employerUid, array $v, ?int $id = null): int
{
    $s = store_load();
    $now = date('Y-m-d H:i:s');
    if ($id !== null && isset($s['jobs'][$id]) && (int)$s['jobs'][$id]['employer_uid'] === $employerUid) {
        $s['jobs'][$id] = array_merge($s['jobs'][$id], $v, ['updated_at' => $now]);
    } else {
        $id = $s['next_id']++;
        $s['jobs'][$id] = $v + ['id' => $id, 'employer_uid' => $employerUid, 'created_at' => $now, 'updated_at' => $now, 'deleted_at' => null];
    }
    store_save($s);
    return (int)$id;
}

/** Soft delete (G7): the job is flagged, never removed, so old applications and interviews keep their history. */
function job_delete(int $id, int $employerUid): bool
{
    $s = store_load();
    $j = $s['jobs'][$id] ?? null;
    if (!$j || (int)$j['employer_uid'] !== $employerUid || !empty($j['deleted_at'])) return false;
    $s['jobs'][$id]['deleted_at'] = date('Y-m-d H:i:s');
    store_save($s);
    return true;
}

/** Posted jobs as Home cards for job seekers. Deleted jobs are skipped, so they are hidden everywhere. */
function job_cards(): array
{
    $s = store_load();
    $cards = [];
    foreach (array_reverse($s['jobs'] ?? [], true) as $j) {
        if (!empty($j['deleted_at'])) continue;
        $user = $s['users'][$j['employer_uid']] ?? null;
        $co   = $s['employer'][$j['employer_uid']] ?? null;
        if (!$user || $user['status'] !== 'active' || !$co) continue;
        $words = preg_split('/\s+/', trim((string)$co['company'])) ?: [];
        $tile  = '';
        foreach (array_slice($words, 0, 2) as $w) $tile .= mb_strtoupper(mb_substr($w, 0, 1));
        $cards[] = [
            'id' => 'pj' . $j['id'], 'tile' => $tile ?: '?', 'color' => '#2F5BFF',
            'photo' => !empty($co['logo_path']) ? 'uploads/' . $co['logo_path'] : null,
            'kicker' => $co['company'], 'title' => $j['title'],
            'loc' => mb_strimwidth($j['location'], 0, 60, '…'), 'ind' => INDUSTRIES[$co['industry'] ?? ''] ?? '',
            'facts' => [
                ['Type', EMPLOYER_EMPLOYMENT_TYPES[$j['employment_type']] ?? ''],
                ['Experience', $j['experience_years'] . ($j['experience_years'] == 1 ? ' year' : ' years')],
                ['Salary', job_money($j['salary_currency'], $j['salary']) . ' / year'],
            ],
            'details' => array_values(array_filter([
                $j['description'] !== '' ? ['Description', $j['description']] : null,
                ['Address', $j['location']],
                ['Workplace', WORKPLACE_TYPES[$j['workplace_type']] ?? ''],
                ['Job type', JOB_TYPES[$j['job_type']] ?? ''],
            ])),
        ];
    }
    return $cards;
}