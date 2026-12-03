<?php
/**
 * Demo 2 timing test (9.2, NFR5): how fast the main pages are with the sample issues.
 * Added by Pichponleur Pen for Version.2 (#30).
 *
 *     php tests/demo2/sample_issues.php                  once, on a copy of the data
 *     php -S localhost:8000 -t app/public                 in a second terminal, or use XAMPP
 *     php tests/demo2/timing.php [http://localhost:8000] [20]
 *
 * Each page is requested once to warm up and then 20 times (the second argument). The script
 * prints the median, the 95th percentile and the slowest time until the whole page has arrived,
 * the size of the page and of its style sheets and script, and an estimate for a phone on 3G
 * (NFR5 asks for under 3 seconds): the 95th percentile, plus 5 round trips of 100 ms (the
 * connection, TLS on a real server, the page, then the style sheets and script together), plus
 * all the bytes at 750 kbit/s, the "Regular 3G" speed of the browser developer tools.
 * tests/demo2/phone_check.py measures the same pages in a real browser on an emulated 3G line.
 */
require_once __DIR__ . '/common.php';

const ROUND_TRIPS      = 5;
const ROUND_TRIP_S     = 0.100;
const BYTES_PER_SECOND = 750000 / 8;
const NFR5_SECONDS     = 3.0;

$base     = demo2_base_url($argv);
$requests = demo2_number_arg($argv, 20);
$pdo      = db();
$password = demo2_password();
$people   = demo2_accounts($pdo, $password);

$issues  = (int)$pdo->query('SELECT COUNT(*) FROM issues')->fetchColumn();
$samples = (int)$pdo->query("SELECT COUNT(*) FROM issues WHERE description LIKE '" . DEMO2_MARK . "%'")->fetchColumn();
if ($samples === 0) {
    echo "No sample issues yet: run php tests/demo2/sample_issues.php first.\n";
    exit(1);
}
// The tracking page of the sample issue with the longest history (a closed one).
$ref = (string)$pdo->query(
    "SELECT i.tracking_ref FROM issues i JOIN status_history h ON h.issue_id = i.id
      WHERE i.description LIKE '" . DEMO2_MARK . "%'
      GROUP BY i.id ORDER BY COUNT(*) DESC, i.id DESC LIMIT 1"
)->fetchColumn();

$browsers = ['public' => new Demo2Browser($base), 'worker' => new Demo2Browser($base), 'supervisor' => new Demo2Browser($base)];
if ($browsers['worker']->logIn($people['workers'][0]['email'], $password) !== '/staff/issues.php'
    || $browsers['supervisor']->logIn($people['supervisor']['email'], $password) !== '/supervisor/triage.php') {
    echo "Could not log in as the Demo 2 accounts at $base.\n";
    exit(1);
}

$pages = [
    ['Home',                     '/index.php',                    'public'],
    ['Report form (UC1)',        '/submit.php',                   'public'],
    ['Tracking (UC2)',           '/track.php?ref=' . urlencode($ref), 'public'],
    ['Log in (UC6)',             '/login.php',                    'public'],
    ['Field worker queue (UC4)', '/staff/issues.php',             'worker'],
    ['Triage (UC3)',             '/supervisor/triage.php',        'supervisor'],
    ['Dashboard (UC5)',          '/supervisor/dashboard.php',     'supervisor'],
];

printf("Timing %d pages at %s with %d issues (%d of them samples), %d requests each.\n\n",
    count($pages), $base, $issues, $samples, $requests);
printf("%-26s %8s %8s %8s %9s %10s %9s  %s\n", 'Page', 'median', 'p95', 'max', 'page KB', 'all KB', '3G est.', 'NFR5');

$assetBytes = [];
$allMet = true;
foreach ($pages as [$name, $path, $who]) {
    $browser = $browsers[$who];
    $html = $browser->get($path);   // warm up
    $problem = $browser->status >= 400 ? "HTTP $browser->status" : demo2_page_problem($html);
    if ($problem !== null || $browser->where() !== $path) {
        printf("%-26s %s\n", $name, $problem ?? 'redirected to ' . $browser->where());
        $allMet = false;
        continue;
    }
    // The style sheets and scripts the page loads, each fetched once.
    preg_match_all('#<link rel="stylesheet" href="([^"]+)"|<script[^>]+src="([^"]+)"#', $html, $m);
    $assets = array_filter(array_merge($m[1], $m[2]));
    foreach ($assets as $asset) {
        if (!isset($assetBytes[$asset])) {
            $browsers['public']->get($asset);
            $assetBytes[$asset] = $browsers['public']->bytes;
        }
    }
    $times = [];
    for ($i = 0; $i < $requests; $i++) {
        $browser->get($path);
        $times[] = $browser->seconds;
    }
    $pageBytes = $browser->bytes;
    $allBytes  = $pageBytes + array_sum(array_map(fn($a) => $assetBytes[$a], $assets));
    $p95       = demo2_percentile($times, 95);
    $estimate  = $p95 + ROUND_TRIPS * ROUND_TRIP_S + $allBytes / BYTES_PER_SECOND;
    $met       = $estimate < NFR5_SECONDS;
    $allMet    = $allMet && $met;
    printf("%-26s %6.1f ms %5.1f ms %5.1f ms %9.1f %10.1f %7.2f s  %s\n", $name,
        demo2_percentile($times, 50) * 1000, $p95 * 1000, max($times) * 1000,
        $pageBytes / 1024, $allBytes / 1024, $estimate, $met ? 'met' : 'NOT met');
}

echo "\n3G estimate = p95 + " . ROUND_TRIPS . ' round trips of ' . (ROUND_TRIP_S * 1000)
   . " ms + all bytes at 750 kbit/s. NFR5: under " . NFR5_SECONDS . " s.\n";
echo $allMet ? "Every page meets NFR5.\n" : "At least one page does not meet NFR5.\n";
exit($allMet ? 0 : 1);
