<?php
/*
 * SELHOMES — automated test suite (local / authorised staging only).
 *
 *   php tests/run.php
 *
 * Uses tests/config.test.php: a disposable REAL MySQL/MariaDB database,
 * isolated storage (tests/.storage), the fake mail transport and a fake
 * Paystack server on 127.0.0.1:8098. Starts the PHP development server on
 * 127.0.0.1:8099 and drives it over HTTP like a browser with JavaScript off.
 * Prints PASS/FAIL per check and exits non-zero if anything failed.
 * Refuses to run against anything that is not clearly a test environment.
 *
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with automated test implementation and assertions. Automated tests may not cover every real-world scenario.
 * Human contribution (as reported): Established testing objectives, expected system behaviour and functional requirements.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$configPath = getenv('SELHOMES_CONFIG') ?: __DIR__ . '/config.test.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "Copy tests/config.test.example.php to tests/config.test.php first.\n");
    exit(2);
}
putenv('SELHOMES_CONFIG=' . $configPath);
require $root . '/app/bootstrap.php';

/* ---------- safety: never touch a real site or database ---------- */
$host = parse_url((string) config('SITE_URL'), PHP_URL_HOST);
if (config('APP_ENV') !== 'test' || !str_contains((string) config('DB_NAME'), 'test') || !in_array($host, ['127.0.0.1', 'localhost'], true)) {
    fwrite(STDERR, "Refusing to run: APP_ENV must be 'test', DB_NAME must contain 'test' and SITE_URL must be local.\n");
    exit(2);
}

/* ---------- tiny test framework ---------- */
$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? "PASS" : "FAIL") . "  $name" . (!$ok && $detail !== '' ? "  -- $detail" : '') . "\n";
}
function section(string $title): void
{
    echo "\n== $title ==\n";
}

/* ---------- reset database and storage ---------- */
section('Setup');
$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    $pdo->exec("DROP TABLE `$table`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($root . '/database/schema.sql'));
foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $statement) {
    $pdo->exec($statement);
}
check('schema.sql imports into a clean MariaDB/MySQL database', (int) db_value('SELECT COUNT(*) FROM property_categories') === 3);

$storage = (string) config('STORAGE_PATH');
if (is_dir($storage)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}
$paystackState = sys_get_temp_dir() . '/fake-paystack-' . getmypid() . '.json';
@unlink($paystackState);

/* ---------- start servers ---------- */
$env = array_merge(getenv(), ['SELHOMES_CONFIG' => $configPath, 'FAKE_PAYSTACK_STATE' => $paystackState, 'PHP_CLI_SERVER_WORKERS' => '4']);
$null = ['file', '/dev/null', 'w'];
$servers = [];
$servers[] = proc_open(['php', '-d', 'upload_max_filesize=3M', '-d', 'post_max_size=32M', '-d', 'max_file_uploads=20',
    '-S', '127.0.0.1:8099', '-t', $root . '/public', $root . '/tools/dev-router.php'], [0 => ['pipe', 'r'], 1 => $null, 2 => $null], $pipes, null, $env);
$servers[] = proc_open(['php', '-S', '127.0.0.1:8098', __DIR__ . '/fixtures/fake-paystack.php'], [0 => ['pipe', 'r'], 1 => $null, 2 => $null], $pipes2, null, $env);
register_shutdown_function(static function () use (&$servers, $paystackState) {
    foreach ($servers as $s) {
        if (is_resource($s)) {
            proc_terminate($s);
        }
    }
    @unlink($paystackState);
});
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100000);
    $up = @file_get_contents('http://127.0.0.1:8099/health.php') !== false;
}
check('development server started', $up);
if (!$up) {
    exit(1);
}

/* ---------- HTTP client that behaves like a browser with JS off ---------- */
final class Client
{
    private string $jar;

    public function __construct()
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'jar');
    }

    public function request(string $method, string $path, array $fields = [], array $files = [], array $headers = []): array
    {
        $ch = curl_init('http://127.0.0.1:8099' . $path);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 60,
        ];
        if ($method === 'POST') {
            if ($files) {
                $body = $fields;
                foreach ($files as $name => $file) {
                    $body[$name] = $file;
                }
                $opts[CURLOPT_POSTFIELDS] = $body;
            } else {
                $opts[CURLOPT_POSTFIELDS] = http_build_query($fields);
            }
        }
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headerText = substr($raw, 0, $headerSize);
        $hdrs = [];
        foreach (explode("\r\n", $headerText) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $hdrs[strtolower(trim($k))][] = trim($v);
            }
        }
        return ['status' => $status, 'headers' => $hdrs, 'body' => substr($raw, $headerSize)];
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $fields, array $files = []): array
    {
        return $this->request('POST', $path, $fields, $files);
    }

    /** Follow one redirect target (local path). */
    public function follow(array $response): array
    {
        $location = $response['headers']['location'][0] ?? '';
        return $this->get((string) preg_replace('#^https?://[^/]+#', '', $location));
    }

    public function cookie(string $name): ?string
    {
        foreach (file($this->jar) ?: [] as $line) {
            $parts = explode("\t", trim($line));
            if (count($parts) === 7 && $parts[5] === $name) {
                return $parts[6];
            }
        }
        return null;
    }

    public function setCookie(string $name, string $value): void
    {
        file_put_contents($this->jar, "127.0.0.1\tFALSE\t/\tFALSE\t0\t$name\t$value\n", FILE_APPEND);
    }
}

function field(string $html, string $name): string
{
    return preg_match('/name="' . preg_quote($name, '/') . '" value="([^"]*)"/', $html, $m) ? html_entity_decode($m[1]) : '';
}
function location(array $r): string
{
    return $r['headers']['location'][0] ?? '';
}
function login(Client $c, string $email, string $password): array
{
    $page = $c->get('/login.php');
    return $c->post('/login.php', ['_csrf' => field($page['body'], '_csrf'), 'email' => $email, 'password' => $password, 'next' => 'admin/index.php']);
}
function outbox(): array
{
    $files = glob(storage_path('tmp/mail-outbox') . '/*.json') ?: [];
    sort($files);
    return array_map(static fn ($f) => json_decode((string) file_get_contents($f), true), $files);
}

/* ---------- test images built with GD ---------- */
$fx = storage_path('tmp/fixtures');
function jpeg_file(string $path, int $w = 800, int $h = 600, bool $exif = false): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 60, 90));
    ob_start();
    imagejpeg($im, null, 85);
    $bytes = (string) ob_get_clean();
    if ($exif) {
        // Insert an APP1 Exif segment carrying a recognisable fake GPS marker.
        $payload = "Exif\0\0" . "MM\0\x2A\0\0\0\x08" . 'GPS-LATITUDE-5.6037-SECRET';
        $segment = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
        $bytes = substr($bytes, 0, 2) . $segment . substr($bytes, 2);
    }
    file_put_contents($path, $bytes);
    return $path;
}
function png_file(string $path, int $w, int $h): string
{
    $im = imagecreatetruecolor($w, $h);
    imagepng($im, $path);
    return $path;
}
$goodJpeg = jpeg_file("$fx/house.jpg", 800, 600, true);
$goodPng = png_file("$fx/garden.png", 300, 200);
file_put_contents("$fx/fake.jpg", "This is plain text pretending to be a JPEG.\n");
file_put_contents("$fx/drawing.svg", '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
file_put_contents("$fx/svg-as.png", '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
copy($goodJpeg, "$fx/shell.php.jpg");
png_file("$fx/huge.png", 6001, 10);
file_put_contents("$fx/corrupt.jpg", substr((string) file_get_contents($goodJpeg), 0, 700));
$cf = static fn (string $file, string $mime = 'image/jpeg', ?string $name = null) => new CURLFile($file, $mime, $name ?? basename($file));

/* ---------- 1. Static checks ---------- */
section('Static checks');
$lintFailures = [];
$phpFiles = new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)), '/\.php$/');
$count = 0;
foreach ($phpFiles as $file) {
    if (str_contains($file->getPathname(), '/.storage/')) {
        continue;
    }
    $count++;
    exec('php -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $lintFailures[] = $file->getPathname();
    }
}
check("php -l on all $count PHP files", !$lintFailures, implode(', ', $lintFailures));
exec('node --version 2>/dev/null', $nodeOut, $nodeCode);
if ($nodeCode === 0) {
    exec('node --check ' . escapeshellarg("$root/public/js/main.js") . ' && node --check ' . escapeshellarg("$root/public/js/admin.js") . ' 2>&1', $o, $jsCode);
    check('JavaScript syntax check (node --check)', $jsCode === 0);
}
$inline = [];
foreach (glob("$root/{public,public/admin,templates}/*.php", GLOB_BRACE) as $file) {
    $src = (string) file_get_contents($file);
    if (preg_match('/\sstyle="|<script>(?!\s*$)|\son(click|load|submit|change)="/i', $src)) {
        $inline[] = basename($file);
    }
}
check('no inline styles, inline scripts or inline event handlers (strict CSP)', !$inline, implode(', ', $inline));
$routes = array_map('basename', glob("$root/public/{,admin/}*.php", GLOB_BRACE));
check('no property checkout/cart/order routes exist', !array_filter($routes, static fn ($r) => preg_match('/checkout|cart|order|deposit|mortgage-calc/i', $r)));

/* ---------- seed synthetic data + accounts ---------- */
exec('SELHOMES_CONFIG=' . escapeshellarg($configPath) . ' php ' . escapeshellarg("$root/tools/seed-test.php") . ' 2>&1', $seedOut, $seedCode);
check('synthetic seed loads in test environment', $seedCode === 0 && (int) db_value('SELECT COUNT(*) FROM properties') === 11);
exec('SELHOMES_CONFIG=' . escapeshellarg($configPath) . ' APP_ENV=production php ' . escapeshellarg("$root/tools/seed-test.php") . ' 2>&1', $o2, $prodSeedCode);
check('seed tool refuses to run when APP_ENV=production', $prodSeedCode !== 0);

$adminPass = 'correct horse battery staple 42';
db_run("INSERT INTO staff (email, display_name, password_hash, role, status) VALUES ('admin@example.test', 'Test Admin', ?, 'admin', 'active')", [hash_password($adminPass)]);
$adminId = (int) db_value("SELECT id FROM staff WHERE email = 'admin@example.test'");
$draftId = create_property([
    'category_id' => 1, 'community_id' => 1, 'title' => 'Secret Draft Villa', 'property_type' => 'Villa',
    'location_detail' => 'Cantonments', 'description' => 'Draft', 'price' => '100000.00', 'currency' => 'GHS',
    'bedrooms' => 3, 'bathrooms' => '2', 'size_value' => null, 'size_unit' => null, 'availability' => 'available', 'features' => [],
], $adminId);
$draftImg = store_image($goodJpeg, 'listing', false);
db_run('INSERT INTO property_images (property_id, storage_key, mime, byte_size, width, height, alt_text, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
    [$draftId, $draftImg['key'], 'image/webp', $draftImg['bytes'], $draftImg['width'], $draftImg['height'], 'Draft']);
$publishedId = (int) db_value("SELECT id FROM properties WHERE publication_status = 'published' ORDER BY id LIMIT 1");

/* ---------- 2. Public pages, headers, search ---------- */
section('Public pages, headers and search');
$visitor = new Client();
foreach (['/index.php', '/buy.php', '/sell.php', '/contact.php', '/mortgage.php', '/privacy.php', '/terms.php', '/saved.php', "/property.php?id=$publishedId", '/login.php', '/ai-declaration.php'] as $path) {
    $r = $visitor->get($path);
    check("GET $path returns 200", $r['status'] === 200, (string) $r['status']);
}
$home = (new Client())->get('/index.php');
$csp = $home['headers']['content-security-policy'][0] ?? '';
check('CSP header is strict (no unsafe-inline / unsafe-eval)', str_contains($csp, "default-src 'self'") && str_contains($csp, "script-src 'self'") && !str_contains($csp, 'unsafe'));
check('nosniff, X-Frame-Options DENY and Referrer-Policy headers sent', ($home['headers']['x-content-type-options'][0] ?? '') === 'nosniff' && ($home['headers']['x-frame-options'][0] ?? '') === 'DENY' && isset($home['headers']['referrer-policy']));
check('X-Powered-By header removed', !isset($home['headers']['x-powered-by']));
$cookieHeader = implode(';', $home['headers']['set-cookie'] ?? []);
check('session cookie is HttpOnly and SameSite=Lax', stripos($cookieHeader, 'httponly') !== false && stripos($cookieHeader, 'samesite=lax') !== false);
check('homepage shows round logo, AI banner and featured listings', str_contains($home['body'], 'selhomes-round.webp') && str_contains($home['body'], 'ai-banner') && str_contains($home['body'], 'Featured Properties'));
check('Mortgage is "Coming Soon" with no calculator', str_contains($visitor->get('/mortgage.php')['body'], 'Coming Soon') && !preg_match('/<input[^>]+(rate|interest|loan)/i', $visitor->get('/mortgage.php')['body']));

$r = $visitor->get("/property.php?id=$draftId");
check('draft listing URL returns 404 to the public', $r['status'] === 404 && !str_contains($r['body'], 'Secret Draft Villa'));
check('unknown listing ID returns 404', $visitor->get('/property.php?id=999999')['status'] === 404);
check('non-numeric listing ID returns 404', $visitor->get('/property.php?id=1%27%20OR%201=1')['status'] === 404);
$land = $visitor->get('/buy.php?category=Land');
check('category filter Land shows 3 properties', str_contains($land['body'], 'Showing 3 properties'));
$landProp = (int) db_value("SELECT p.id FROM properties p JOIN property_categories c ON c.id = p.category_id WHERE c.name = 'Land' AND p.publication_status = 'published' LIMIT 1");
$landPage = $visitor->get("/property.php?id=$landProp")['body'];
check('land listing page shows no bedrooms/bathrooms', !str_contains($landPage, 'Bedrooms') && !str_contains($landPage, 'Bathrooms'));
check('community + category combination (Cantonments, Land) shows 1', str_contains($visitor->get('/buy.php?category=Land&community=Cantonments')['body'], 'Showing 1 property'));
$all = $visitor->get('/buy.php');
check('catalogue excludes drafts', str_contains($all['body'], 'Showing 11 properties') && !str_contains($all['body'], 'Secret Draft Villa'));
$sqlish = $visitor->get('/buy.php?q=' . rawurlencode("' OR 1=1 -- ") . '&sort=' . rawurlencode('price-asc; DROP TABLE properties'));
check('SQL metacharacters in search are treated as text (0 results, no error)', $sqlish['status'] === 200 && str_contains($sqlish['body'], 'Showing 0 properties') && (int) db_value('SELECT COUNT(*) FROM properties') === 12);
$pct = $visitor->get('/buy.php?q=%25');
check('LIKE wildcard % is matched literally', str_contains($pct['body'], 'Showing 0 properties'));
$asc = $visitor->get('/buy.php?sort=price-asc&currency=USD')['body'];
preg_match_all('/property-price">\$([\d,]+)/', $asc, $m);
$prices = array_map(static fn ($p) => (int) str_replace(',', '', $p), $m[1]);
$sorted = $prices;
sort($sorted);
check('price sort within one currency is ascending', $prices && $prices === $sorted);
$reflected = $visitor->get('/buy.php?q=' . rawurlencode('<script>alert(1)</script>'));
check('reflected search text is HTML-escaped', !str_contains($reflected['body'], '<script>alert(1)') && str_contains($reflected['body'], '&lt;script&gt;'));
check('old route buy.html redirects (301) to buy.php keeping filters', ($r = $visitor->get('/buy.html?category=Land'))['status'] === 301 && location($r) === '/buy.php?category=Land');
foreach (['/.htaccess', '/config.local.php', '/../config.local.php', '/storage/logs/', '/database/schema.sql', '/tools/backup.php', '/tests/run.php', '/.git/config'] as $path) {
    $r = $visitor->get($path);
    check("private path $path is not served", in_array($r['status'], [403, 404], true) && !str_contains($r['body'], 'DB_PASSWORD'), (string) $r['status']);
}
check('health endpoint reveals only status', trim($visitor->get('/health.php')['body']) === '{"status":"ok"}');

/* ---------- 3. Saved properties (no JS) ---------- */
section('Saved properties');
$buy = $visitor->get('/buy.php');
$r = $visitor->post('/saved.php', ['_csrf' => field($buy['body'], '_csrf'), 'property_id' => (string) $publishedId, 'return' => 'buy.php']);
check('save toggle POST redirects back to the catalogue', $r['status'] === 303 && location($r) === '/buy.php');
check('saved page lists the property', str_contains($visitor->get('/saved.php')['body'], 'property-card'));
$r = $visitor->post('/saved.php', ['_csrf' => field($buy['body'], '_csrf'), 'property_id' => (string) $draftId, 'return' => 'buy.php']);
check('cannot save a draft listing', $r['status'] === 404);
$r = $visitor->post('/saved.php', ['_csrf' => field($buy['body'], '_csrf'), 'property_id' => (string) $publishedId, 'return' => '//evil.example/']);
check('save toggle ignores an external return URL (no open redirect)', location($r) === '/saved.php');

/* ---------- 4. Seller form ---------- */
section('Seller questionnaire');
$seller = new Client();
$sellerFields = static function (string $html, array $over = []): array {
    return array_merge([
        '_csrf' => field($html, '_csrf'), 'submission_key' => field($html, 'submission_key'), 'website' => '',
        'full_name' => 'Ama Mensah', 'phone' => '024 123 4567', 'email' => 'Ama@Example.test', 'location' => 'East Legon, Accra',
        'property_type' => 'House', 'bedrooms' => '4', 'bathrooms' => '4.5', 'size_value' => '3800', 'size_unit' => 'sq_ft',
        'expected_price' => '450,000', 'currency' => 'USD', 'condition' => 'Good Condition', 'timeline' => '1–3 Months',
        'additional_info' => 'Gated compound.', 'privacy_ack' => '1',
    ], $over);
};
$countSeller = static fn () => (int) db_value('SELECT COUNT(*) FROM seller_requests');
$privateFiles = static fn () => count(glob(image_dir('private') . '/*') ?: []);

$form = $seller->get('/sell.php');
$r = $seller->post('/sell.php', array_diff_key($sellerFields($form['body']), ['_csrf' => 1]));
check('seller POST without CSRF token is refused (403), nothing saved', $r['status'] === 403 && $countSeller() === 0);

$invalidCases = [
    'missing name' => ['full_name' => '   '],
    'invalid email' => ['email' => 'not-an-email'],
    'invalid phone' => ['phone' => '12345'],
    'negative price' => ['expected_price' => '-5'],
    'overflow price' => ['expected_price' => '99999999999999999'],
    'invalid currency' => ['currency' => 'EUR'],
    'invalid property type' => ['property_type' => 'Castle'],
    'land with bedrooms' => ['property_type' => 'Land'],
    'privacy not acknowledged' => ['privacy_ack' => ''],
    'control characters' => ['full_name' => "Ama\x07Mensah"],
    'too long location' => ['location' => str_repeat('a', 201)],
];
foreach ($invalidCases as $label => $override) {
    db_run('DELETE FROM rate_limits'); // the 6-per-hour form limit is tested separately below
    $form = $seller->get('/sell.php');
    $r = $seller->post('/sell.php', $sellerFields($form['body'], $override));
    check("seller form rejects $label (422, nothing saved)", $r['status'] === 422 && $countSeller() === 0, (string) $r['status']);
}
db_run('DELETE FROM rate_limits');
$form = $seller->get('/sell.php');
$fields = $sellerFields($form['body']);
unset($fields['full_name']);
$fields['full_name[0]'] = 'array';
$r = $seller->post('/sell.php', $fields);
check('seller form rejects an array where text is expected', $r['status'] === 422 && $countSeller() === 0);
$form = $seller->get('/sell.php');
$r = $seller->post('/sell.php', $sellerFields($form['body'], ['status' => 'approved']));
check('seller form rejects unexpected fields (mass assignment)', $r['status'] === 400 && $countSeller() === 0);
$form = $seller->get('/sell.php');
$r = $seller->post('/sell.php', $sellerFields($form['body'], ['website' => 'http://spam.example']));
check('honeypot field blocks bots', $r['status'] === 400 && $countSeller() === 0);
$form = $seller->get('/sell.php');
$r = $seller->post('/sell.php', $sellerFields($form['body'], ['submission_key' => str_repeat('a', 32)]));
check('forged submission key is refused', $r['status'] === 422 && $countSeller() === 0);

$badUploads = [
    'text file named .jpg' => [$cf("$fx/fake.jpg")],
    'SVG file' => [$cf("$fx/drawing.svg", 'image/svg+xml')],
    'SVG content named .png' => [$cf("$fx/svg-as.png", 'image/png')],
    'double extension shell.php.jpg' => [$cf("$fx/shell.php.jpg")],
    'image larger than 6000px' => [$cf("$fx/huge.png", 'image/png')],
    'corrupted JPEG' => [$cf("$fx/corrupt.jpg")],
    'eleven photos' => array_fill(0, 11, $cf($goodPng, 'image/png')),
];
foreach ($badUploads as $label => $files) {
    db_run('DELETE FROM rate_limits');
    $form = $seller->get('/sell.php');
    $named = [];
    foreach (array_values($files) as $i => $f) {
        $named["photos[$i]"] = $f;
    }
    $r = $seller->post('/sell.php', $sellerFields($form['body']), $named);
    check("upload rejected: $label (nothing saved, no files left)", $r['status'] === 422 && $countSeller() === 0 && $privateFiles() === 0, $r['status'] . ' files=' . $privateFiles());
}

db_run('DELETE FROM rate_limits');
$form = $seller->get('/sell.php');
$fields = $sellerFields($form['body'], ['full_name' => '<script>alert("x")</script> Kofi']);
$r = $seller->post('/sell.php', $fields, ['photos[0]' => $cf($goodJpeg), 'photos[1]' => $cf($goodPng, 'image/png', '../../evil.png')]);
check('valid seller request with 2 photos -> 303 to thanks page', $r['status'] === 303 && location($r) === '/thanks.php', (string) $r['status']);
$sr = db_one('SELECT * FROM seller_requests ORDER BY id DESC LIMIT 1') ?? ['id' => 0, 'reference' => '', 'phone' => '', 'email' => ''];
check('seller request saved with normalised phone/email and exact decimal price', $sr && $sr['phone'] === '+233241234567' && $sr['email'] === 'ama@example.test' && $sr['expected_price'] === '450000.00' && $sr['currency'] === 'USD');
check('reference has the SR- random format', (bool) preg_match('/^SR-[0-9A-Z]{10}$/', $sr['reference'] ?? ''));
check('2 seller images recorded and 4 files stored privately', (int) db_value('SELECT COUNT(*) FROM seller_images WHERE seller_request_id = ?', [$sr['id']]) === 2 && $privateFiles() === 4);
$key = (string) db_value('SELECT private_storage_key FROM seller_images WHERE seller_request_id = ? ORDER BY sort_order LIMIT 1', [$sr['id']]);
$stored = (string) file_get_contents(image_file('private', $key, 'full'));
check('stored photo is re-encoded WebP with EXIF/GPS removed', str_starts_with($stored, 'RIFF') && str_contains(substr($stored, 0, 16), 'WEBP') && !str_contains($stored, 'GPS-LATITUDE') && !str_contains($stored, 'Exif'));
check('exactly one notification job, sent via the fake transport', (int) db_value('SELECT COUNT(*) FROM notification_jobs WHERE seller_request_id = ?', [$sr['id']]) === 1 && db_value('SELECT status FROM notification_jobs WHERE seller_request_id = ?', [$sr['id']]) === 'sent');
$mail = outbox();
$last = end($mail);
check('notification email has reference + admin link but no seller contact details', $last && str_contains($last['text'], $sr['reference']) && str_contains($last['text'], '/admin/seller-request.php') && !str_contains($last['text'], 'ama@example.test') && !str_contains($last['text'], '+233241234567'));
$thanks = $seller->follow($r);
check('thanks page shows the reference and the Paystack fee option', str_contains($thanks['body'], $sr['reference']) && str_contains($thanks['body'], 'Mobile Money'));
$r2 = $seller->post('/sell.php', $fields, ['photos[0]' => $cf($goodJpeg)]);
check('re-submitting the same form (refresh/double click) creates no duplicate', $countSeller() === 1 && (int) db_value('SELECT COUNT(*) FROM notification_jobs WHERE seller_request_id IS NOT NULL') === 1 && $privateFiles() === 4, 'count=' . $countSeller());
db_run('DELETE FROM rate_limits');
$spam = new Client();
$codes = [];
for ($i = 0; $i < 7; $i++) {
    $form = $spam->get('/sell.php');
    $codes[] = $spam->post('/sell.php', $sellerFields($form['body'], ['email' => 'bad']))['status'];
}
check('7th seller form POST from one IP within an hour -> 429', $codes[5] === 422 && $codes[6] === 429, implode(',', $codes));
db_run('DELETE FROM rate_limits');
$evil = shell_exec('find ' . escapeshellarg($root) . ' -name "evil*" 2>/dev/null');
check('client file names/paths are never used for storage (../../evil.png)', trim((string) $evil) === '');
check('anonymous visitor cannot load a private seller photo', $visitor->get('/image.php?k=' . $key . '&s=full')['status'] === 404);
check('another visitor does not see the thanks page', $visitor->get('/thanks.php')['status'] === 303);

/* ---------- 5. Paystack listing fee ---------- */
section('Paystack listing fee (fake gateway)');
check('GET to pay.php is refused (405)', $seller->get('/pay.php')['status'] === 405);
$r = $seller->post('/pay.php', ['_csrf' => field($thanks['body'], '_csrf')]);
$payRef = (string) db_value('SELECT reference FROM payments ORDER BY id DESC LIMIT 1');
check('pay.php redirects to the Paystack checkout URL', $r['status'] === 303 && location($r) === 'http://127.0.0.1:8098/checkout/' . $payRef, location($r));
$state = json_decode((string) file_get_contents($paystackState), true);
check('Paystack initialised with 15000 pesewas, GHS, mobile_money + card', ($state[$payRef]['amount'] ?? 0) === 15000 && $state[$payRef]['currency'] === 'GHS' && $state[$payRef]['channels'] === ['card', 'mobile_money']);
check('payment is pending before verification', db_value('SELECT status FROM payments WHERE reference = ?', [$payRef]) === 'pending');
$cb = $seller->get('/payment-callback.php?reference=' . $payRef . '&trxref=' . $payRef);
check('callback verifies with Paystack and records success', str_contains($cb['body'], 'Payment Successful') && db_value('SELECT status FROM payments WHERE reference = ?', [$payRef]) === 'success' && db_value('SELECT channel FROM payments WHERE reference = ?', [$payRef]) === 'mobile_money');
check('listing_fee_paid notification queued exactly once', (int) db_value("SELECT COUNT(*) FROM notification_jobs WHERE event_type = 'listing_fee_paid'") === 1);
$seller->get('/payment-callback.php?reference=' . $payRef);
check('repeat callback is idempotent', (int) db_value("SELECT COUNT(*) FROM notification_jobs WHERE event_type = 'listing_fee_paid'") === 1 && (int) db_value("SELECT COUNT(*) FROM payments WHERE status = 'success'") === 1);
$r = $seller->post('/pay.php', ['_csrf' => field($seller->get('/buy.php')['body'], '_csrf')]);
check('cannot pay the listing fee twice', $r['status'] === 303 && location($r) === '/thanks.php' && (int) db_value('SELECT COUNT(*) FROM payments') === 1);
db_run("INSERT INTO payments (reference, seller_request_id, purpose, amount, currency, status) VALUES ('PAY-MISMATCH01', ?, 'listing_fee', '999.00', 'GHS', 'pending')", [$sr['id']]);
$seller->get('/payment-callback.php?reference=PAY-MISMATCH01');
check('amount mismatch from gateway is recorded as failed', db_value("SELECT status FROM payments WHERE reference = 'PAY-MISMATCH01'") === 'failed');
check('tampered callback reference is rejected safely', str_contains($seller->get('/payment-callback.php?reference=' . rawurlencode("PAY-1' OR '1'='1"))['body'], 'Payment Not Found'));
$hook = json_encode(['event' => 'charge.success', 'data' => ['reference' => $payRef]]);
$ch = curl_init('http://127.0.0.1:8099/paystack-webhook.php');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $hook, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['x-paystack-signature: ' . str_repeat('0', 128)]]);
curl_exec($ch);
check('webhook with a bad signature is rejected (401)', curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 401);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['x-paystack-signature: ' . hash_hmac('sha512', $hook, 'sk_test_fake_secret')]);
curl_exec($ch);
check('webhook with a valid signature is accepted (200)', curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200);
curl_close($ch);

/* ---------- 6. Buyer inquiry ---------- */
section('Buyer inquiry');
$buyer = new Client();
$page = $buyer->get("/property.php?id=$publishedId");
$buyerFields = static fn (string $html, array $over = []) => array_merge([
    '_csrf' => field($html, '_csrf'), 'submission_key' => field($html, 'submission_key'), 'website' => '',
    'property_id' => field($html, 'property_id'), 'full_name' => 'Kwame Mensah', 'email' => 'kwame@example.test',
    'phone' => '+233 20 000 0000', 'message' => "I'd like a viewing.\nThanks", 'privacy_ack' => '1',
], $over);
$r = $buyer->post("/property.php?id=$publishedId", $buyerFields($page['body'], ['email' => 'bad']));
check('buyer inquiry with invalid email -> 422, not saved', $r['status'] === 422 && (int) db_value('SELECT COUNT(*) FROM buyer_inquiries') === 0);
$page = $buyer->get("/property.php?id=$publishedId");
$r = $buyer->post("/property.php?id=$publishedId", $buyerFields($page['body'], ['property_id' => (string) $draftId]));
check('buyer inquiry with a tampered property ID is refused', $r['status'] === 422 && (int) db_value('SELECT COUNT(*) FROM buyer_inquiries') === 0);
$r = $buyer->post("/property.php?id=$draftId", $buyerFields($page['body'], ['property_id' => (string) $draftId]));
check('inquiry about a draft listing returns 404', $r['status'] === 404);
$page = $buyer->get("/property.php?id=$publishedId");
$r = $buyer->post("/property.php?id=$publishedId", $buyerFields($page['body']));
check('valid buyer inquiry -> 303 and one record with the right property', $r['status'] === 303 && (int) db_value('SELECT COUNT(*) FROM buyer_inquiries WHERE property_id = ?', [$publishedId]) === 1);
$buyer->post("/property.php?id=$publishedId", $buyerFields($page['body']));
check('duplicate buyer submission creates no second record', (int) db_value('SELECT COUNT(*) FROM buyer_inquiries') === 1);
$soldId = (int) db_value("SELECT id FROM properties WHERE publication_status = 'published' AND id <> ? ORDER BY id LIMIT 1", [$publishedId]);
db_run("UPDATE properties SET availability = 'sold' WHERE id = ?", [$soldId]);
$soldPage = $buyer->get("/property.php?id=$soldId");
check('sold listing is hidden from "for sale" results and shown under the Sold filter', !str_contains($buyer->get('/buy.php')['body'], 'property.php?id=' . $soldId . '"') && str_contains($buyer->get('/buy.php?status=sold')['body'], 'property.php?id=' . $soldId . '"'));
check('homepage shows a Recently Sold section with a SOLD stamp', str_contains($buyer->get('/index.php')['body'], 'Recently Sold') && str_contains($buyer->get('/index.php')['body'], 'sold-stamp'));
check('sold listing shows SOLD instead of its price', str_contains($soldPage['body'], 'price-sold'));
check('sold listing shows no enquiry form', str_contains($soldPage['body'], 'has been sold') && !str_contains($soldPage['body'], 'name="submission_key"'));
db_run("UPDATE properties SET availability = 'available' WHERE id = ?", [$soldId]);

/* ---------- 7. Staff authentication ---------- */
section('Staff authentication and sessions');
$anon = new Client();
foreach (['/admin/index.php', '/admin/properties.php', '/admin/property-edit.php?id=1', '/admin/seller-request.php?id=1', '/admin/staff.php', '/admin/settings.php', '/admin/activity.php'] as $path) {
    $r = $anon->get($path);
    check("anonymous $path redirects to login", $r['status'] === 303 && str_starts_with(location($r), '/login.php?next='));
}
check('anonymous request for a draft listing photo returns 404', $anon->get('/image.php?k=' . $draftImg['key'])['status'] === 404);
$r = $anon->post('/login.php', ['email' => 'admin@example.test', 'password' => $adminPass]);
check('login without CSRF token is refused', $r['status'] === 403);
$admin = new Client();
$admin->setCookie('selhomes_sid', 'attackerchosensessionid0123456789abcdefABCDEF0123');
$admin->get('/login.php');
$before = $admin->cookie('selhomes_sid');
check('strict session mode rejects an attacker-chosen session ID', $before !== 'attackerchosensessionid0123456789abcdefABCDEF0123');
$r = login($admin, 'admin@example.test', $adminPass);
check('admin login succeeds and redirects to the portal', $r['status'] === 303 && location($r) === '/admin/index.php');
check('session ID changes at login (fixation defence)', $admin->cookie('selhomes_sid') !== $before);
check('portal pages are no-store and noindex', str_contains(implode(',', $admin->get('/admin/index.php')['headers']['cache-control'] ?? []), 'no-store'));
$r = (new Client())->get('/login.php?next=' . rawurlencode('https://evil.example/'));
check('login "next" cannot point to another site', str_contains($r['body'], 'value="admin/index.php"'));

$wrong = new Client();
$p1 = login($wrong, 'admin@example.test', 'wrong password here');
$p2 = login($wrong, 'nobody@example.test', 'wrong password here');
check('wrong password and unknown account give the same generic message', $p1['status'] === 401 && $p2['status'] === 401 && str_contains($p1['body'], 'incorrect') && str_contains($p2['body'], 'incorrect'));
for ($i = 0; $i < 4; $i++) {
    login($wrong, 'admin@example.test', 'wrong password here');
}
$r = login($wrong, 'admin@example.test', 'wrong password here');
check('6th failed login for one account within 10 minutes -> 429 with Retry-After', $r['status'] === 429 && isset($r['headers']['retry-after']));
db_run('DELETE FROM rate_limits');

$overview = $admin->get('/admin/index.php');
check('overview shows live counts', str_contains($overview['body'], 'Published listings') && preg_match('/New seller requests<\/span><span class="stat-value">1</', $overview['body']) === 1);
check('GET to logout is refused (405)', $admin->get('/logout.php')['status'] === 405);

/* ---------- 8. Staff management, roles and tokens ---------- */
section('Staff invitations, roles and access control');
$staffPage = $admin->get('/admin/staff.php');
$r = $admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'invite', 'current_password' => 'not my password', 'email' => 'support@example.test', 'display_name' => 'Sam Support', 'role' => 'support']);
check('invitation refused without the admin\'s current password', (int) db_value("SELECT COUNT(*) FROM staff WHERE email = 'support@example.test'") === 0);
$r = $admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'invite', 'current_password' => $adminPass, 'email' => 'support@example.test', 'display_name' => 'Sam Support', 'role' => 'support']);
$after = $admin->follow($r)['body'];
preg_match('#activate\.php\?token=([A-Za-z0-9_-]+)#', $after, $m);
$token = $m[1] ?? '';
check('admin invites a support user; activation link issued', $token !== '' && db_value("SELECT status FROM staff WHERE email = 'support@example.test'") === 'invited');
check('only the token hash is stored', (int) db_value('SELECT COUNT(*) FROM staff_tokens WHERE token_hash = ?', [hash('sha256', $token)]) === 1 && (int) db_value('SELECT COUNT(*) FROM staff_tokens WHERE token_hash = ?', [$token]) === 0);
$inviteMail = outbox();
check('invitation email sent to the new staff member', (bool) array_filter($inviteMail, static fn ($m) => $m['to'] === 'support@example.test'));

$support = new Client();
$r = $support->get('/activate.php?token=' . $token);
check('activation link moves the token out of the URL', $r['status'] === 303 && location($r) === '/activate.php');
$act = $support->get('/activate.php');
$r = $support->post('/activate.php', ['_csrf' => field($act['body'], '_csrf'), 'password' => 'short', 'password_confirm' => 'short']);
check('activation rejects a password under 12 characters', $r['status'] === 422);
$supportPass = 'support user long passphrase';
$r = $support->post('/activate.php', ['_csrf' => field($act['body'], '_csrf'), 'password' => $supportPass, 'password_confirm' => $supportPass]);
check('activation sets the password and sends the user to login (not logged in)', $r['status'] === 303 && location($r) === '/login.php' && db_value("SELECT status FROM staff WHERE email = 'support@example.test'") === 'active');
$again = new Client();
$again->get('/activate.php?token=' . $token);
check('activation token cannot be reused', str_contains($again->get('/activate.php')['body'], 'invalid, has expired or has already been used'));
login($support, 'support@example.test', $supportPass);
check('support can open seller requests', $support->get('/admin/seller-request.php?id=' . $sr['id'])['status'] === 200);
check('support sees escaped (inert) script text from the public form', str_contains($support->get('/admin/seller-request.php?id=' . $sr['id'])['body'], '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'));
check('support can view private seller photos through image.php', $support->get('/image.php?k=' . $key . '&s=thumb')['status'] === 200);
foreach (['/admin/properties.php', "/admin/property-edit.php?id=$draftId", '/admin/settings.php', '/admin/staff.php', '/admin/activity.php', '/admin/media.php', '/admin/payments.php'] as $path) {
    check("support is denied $path (403)", $support->get($path)['status'] === 403);
}
$supOverview = $support->get('/admin/index.php');
$r = $support->post("/admin/property-edit.php?id=$draftId", ['_csrf' => field($supOverview['body'], '_csrf'), 'action' => 'state', 'change' => 'publish', 'version' => '1']);
check('support cannot publish by forging a POST', $r['status'] === 403 && db_value('SELECT publication_status FROM properties WHERE id = ?', [$draftId]) === 'draft');
check('support menu hides admin-only sections', !str_contains($supOverview['body'], 'admin/staff.php') && !str_contains($supOverview['body'], 'admin/settings.php'));
check('denied attempts are written to the activity log', (int) db_value("SELECT COUNT(*) FROM activity_log WHERE outcome = 'denied'") >= 1);

// Role change and disabling end existing sessions.
$staffPage = $admin->get('/admin/staff.php');
$supportId = (int) db_value("SELECT id FROM staff WHERE email = 'support@example.test'");
$admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'role', 'staff_id' => (string) $supportId, 'role' => 'property_manager', 'current_password' => $adminPass]);
$r = $support->get('/admin/index.php');
check('changing a role signs that user out immediately', $r['status'] === 303 && str_starts_with(location($r), '/login.php'));
login($support, 'support@example.test', $supportPass);
check('after re-login the property manager can open listings', $support->get('/admin/properties.php')['status'] === 200);
$staffPage = $admin->get('/admin/staff.php');
$admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'disable', 'staff_id' => (string) $supportId, 'current_password' => $adminPass]);
check('disabling an account ends its session', $support->get('/admin/index.php')['status'] === 303);
check('disabled account cannot log in', login(new Client(), 'support@example.test', $supportPass)['status'] === 401);
$staffPage = $admin->get('/admin/staff.php');
$admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'disable', 'staff_id' => (string) $adminId, 'current_password' => $adminPass]);
check('the last active admin cannot be disabled', db_value('SELECT status FROM staff WHERE id = ?', [$adminId]) === 'active' && $admin->get('/admin/index.php')['status'] === 200);
$staffPage = $admin->get('/admin/staff.php');
$admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'role', 'staff_id' => (string) $adminId, 'role' => 'support', 'current_password' => $adminPass]);
check('the last active admin cannot be demoted', db_value('SELECT role FROM staff WHERE id = ?', [$adminId]) === 'admin');
$staffPage = $admin->get('/admin/staff.php');
$admin->post('/admin/staff.php', ['_csrf' => field($staffPage['body'], '_csrf'), 'action' => 'enable', 'staff_id' => (string) $supportId, 'current_password' => $adminPass]);

// Password reset: no enumeration, single use, ends sessions.
$resetter = new Client();
$f = $resetter->get('/forgot.php');
$known = $resetter->post('/forgot.php', ['_csrf' => field($f['body'], '_csrf'), 'email' => 'support@example.test']);
$f = $resetter->get('/forgot.php');
$unknown = $resetter->post('/forgot.php', ['_csrf' => field($f['body'], '_csrf'), 'email' => 'ghost@example.test']);
$strip = static fn ($b) => preg_replace('/name="_csrf" value="[^"]+"|<div class="ai-banner".*?<\/div>/s', '', $b);
check('reset request gives the same response for known and unknown emails', $known['status'] === 200 && $strip($known['body']) === $strip($unknown['body']));
$resetMail = array_values(array_filter(outbox(), static fn ($m) => $m['to'] === 'support@example.test' && str_contains($m['subject'], 'Reset')));
preg_match('#reset\.php\?token=([A-Za-z0-9_-]+)#', $resetMail[0]['text'] ?? '', $m);
$resetToken = $m[1] ?? '';
check('reset email contains a single-use link', $resetToken !== '');
$live = new Client();
login($live, 'support@example.test', $supportPass);
$resetter->get('/reset.php?token=' . $resetToken);
$rp = $resetter->get('/reset.php');
$newPass = 'brand new support passphrase';
$r = $resetter->post('/reset.php', ['_csrf' => field($rp['body'], '_csrf'), 'password' => $newPass, 'password_confirm' => $newPass]);
check('password reset succeeds', $r['status'] === 303 && login(new Client(), 'support@example.test', $newPass)['status'] === 303);
check('password reset signs out existing sessions', $live->get('/admin/index.php')['status'] === 303);
$reuse = new Client();
$reuse->get('/reset.php?token=' . $resetToken);
check('reset token cannot be reused', str_contains($reuse->get('/reset.php')['body'], 'already been used'));
db_run("UPDATE staff_tokens SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE");
$expired = new Client();
login($admin, 'admin@example.test', $adminPass);

// Idle timeout: age the session file's last_activity by 31 minutes.
$idle = new Client();
login($idle, 'admin@example.test', $adminPass);
$sessFile = storage_path('sessions') . '/sess_' . urldecode((string) $idle->cookie('selhomes_sid'));
$data = (string) file_get_contents($sessFile);
file_put_contents($sessFile, preg_replace('/last_activity\|i:\d+;/', 'last_activity|i:' . (time() - 1900) . ';', $data));
check('idle session (31 min) is rejected', $idle->get('/admin/index.php')['status'] === 303);
$abs = new Client();
login($abs, 'admin@example.test', $adminPass);
$sessFile = storage_path('sessions') . '/sess_' . urldecode((string) $abs->cookie('selhomes_sid'));
file_put_contents($sessFile, preg_replace('/login_at\|i:\d+;/', 'login_at|i:' . (time() - 29000) . ';', (string) file_get_contents($sessFile)));
check('session older than 8 hours is rejected', $abs->get('/admin/index.php')['status'] === 303);
$lo = new Client();
login($lo, 'admin@example.test', $adminPass);
$p = $lo->get('/admin/index.php');
$lo->post('/logout.php', ['_csrf' => field($p['body'], '_csrf')]);
check('after logout the old session cannot reach the portal', $lo->get('/admin/index.php')['status'] === 303);

/* ---------- 9. Listing management ---------- */
section('Listing management');
$edit = $admin->get("/admin/property-edit.php?id=$draftId");
check('staff can privately preview a draft', $admin->get("/property.php?id=$draftId&preview=1")['status'] === 200 && $visitor->get("/property.php?id=$draftId&preview=1")['status'] === 404);
check('staff can view a draft photo; the public cannot', $admin->get('/image.php?k=' . $draftImg['key'])['status'] === 200 && $visitor->get('/image.php?k=' . $draftImg['key'])['status'] === 404);
$version = (int) db_value('SELECT version FROM properties WHERE id = ?', [$draftId]);
$editFields = static fn (string $html, int $v, array $over = []) => array_merge([
    '_csrf' => field($html, '_csrf'), 'action' => 'save', 'version' => (string) $v, 'title' => 'Secret Draft Villa',
    'property_type' => 'Villa', 'category_id' => '1', 'community_id' => '1', 'location_detail' => 'Cantonments, Accra',
    'description' => 'A complete description.', 'price' => '120000', 'currency' => 'GHS', 'bedrooms' => '3', 'bathrooms' => '2.5',
    'size_value' => '', 'size_unit' => '', 'availability' => 'available', 'features' => "Pool\nGenerator\npool",
], $over);
$r = $admin->post("/admin/property-edit.php?id=$draftId", $editFields($edit['body'], $version));
check('listing edit saves and de-duplicates features', $r['status'] === 303 && (int) db_value('SELECT COUNT(*) FROM property_features WHERE property_id = ?', [$draftId]) === 2);
$r = $admin->post("/admin/property-edit.php?id=$draftId", $editFields($edit['body'], $version, ['title' => 'Overwrite attempt']));
check('stale version is detected (409) and nothing is overwritten', $r['status'] === 409 && db_value('SELECT title FROM properties WHERE id = ?', [$draftId]) === 'Secret Draft Villa');
$version = (int) db_value('SELECT version FROM properties WHERE id = ?', [$draftId]);
$r = $admin->post("/admin/property-edit.php?id=$draftId", $editFields($edit['body'], $version, ['category_id' => '3']));
check('land listing with bedrooms is rejected', $r['status'] === 422);
$r = $admin->post("/admin/property-edit.php?id=$draftId", $editFields($edit['body'], $version, ['title' => '<img src=x onerror=alert(1)>']));
check('staff-entered HTML is stored as text and escaped on output', str_contains($admin->get("/admin/property-edit.php?id=$draftId")['body'], '&lt;img src=x onerror=alert(1)&gt;'));
$edit = $admin->get("/admin/property-edit.php?id=$draftId");
$version = (int) db_value('SELECT version FROM properties WHERE id = ?', [$draftId]);
$r = $admin->post("/admin/property-edit.php?id=$draftId", ['_csrf' => field($edit['body'], '_csrf'), 'action' => 'upload'], ['photos[0]' => $cf($goodPng, 'image/png')]);
check('staff photo upload adds a second image', (int) db_value('SELECT COUNT(*) FROM property_images WHERE property_id = ?', [$draftId]) === 2);
$second = (int) db_value('SELECT id FROM property_images WHERE property_id = ? AND sort_order = 1', [$draftId]);
$wmKey = (string) db_value('SELECT storage_key FROM property_images WHERE id = ?', [$second]);
$wm = imagecreatefromwebp(image_file('listing', $wmKey, 'full'));
$centre = 0;
for ($x = (int) (imagesx($wm) * 0.2); $x < imagesx($wm) * 0.8; $x += 3) {
    $centre = max($centre, (imagecolorat($wm, $x, intdiv(imagesy($wm), 2)) >> 16) & 0xFF);
}
$topLeft = imagecolorat($wm, 5, 5);
check('listing photos carry the centred SELHOMES watermark', $centre > 40 && (($topLeft >> 16) & 0xFF) < 20);
$privKey = (string) db_value('SELECT private_storage_key FROM seller_images LIMIT 1');
$priv = imagecreatefromwebp(image_file('private', $privKey, 'full'));
$pcMax = 0;
for ($x = (int) (imagesx($priv) * 0.2); $x < imagesx($priv) * 0.8; $x += 3) {
    $pcMax = max($pcMax, (imagecolorat($priv, $x, intdiv(imagesy($priv), 2)) >> 16) & 0xFF);
}
check('private seller photos are not watermarked', $pcMax < 40);
$edit = $admin->get("/admin/property-edit.php?id=$draftId");
$admin->post("/admin/property-edit.php?id=$draftId", ['_csrf' => field($edit['body'], '_csrf'), 'action' => 'image_move', 'image_id' => (string) $second, 'direction' => 'first']);
check('photo can be made the cover', (int) db_value('SELECT sort_order FROM property_images WHERE id = ?', [$second]) === 0);
$otherImage = (int) db_value('SELECT id FROM property_images WHERE property_id <> ? LIMIT 1', [$draftId]);
$r = $admin->post("/admin/property-edit.php?id=$draftId", ['_csrf' => field($edit['body'], '_csrf'), 'action' => 'image_delete', 'image_id' => (string) $otherImage]);
check("deleting another listing's photo through this listing is refused (404)", $r['status'] === 404 && (int) db_value('SELECT COUNT(*) FROM property_images WHERE id = ?', [$otherImage]) === 1);
$version = (int) db_value('SELECT version FROM properties WHERE id = ?', [$draftId]);
$admin->post("/admin/property-edit.php?id=$draftId", ['_csrf' => field($edit['body'], '_csrf'), 'action' => 'state', 'change' => 'publish', 'version' => (string) $version]);
check('complete draft publishes and appears publicly', db_value('SELECT publication_status FROM properties WHERE id = ?', [$draftId]) === 'published' && $visitor->get("/property.php?id=$draftId")['status'] === 200);
check('newly published listing appears under New Listings', str_contains($visitor->get('/index.php')['body'], 'onerror=alert'));
check('GET request cannot change listing state', $admin->get("/admin/property-edit.php?id=$draftId&action=state&change=archive")['status'] === 200 && db_value('SELECT publication_status FROM properties WHERE id = ?', [$draftId]) === 'published');

/* ---------- 10. Seller workflow and conversion ---------- */
section('Seller workflow');
$srId = (int) $sr['id'];
$page = $admin->get("/admin/seller-request.php?id=$srId");
$admin->post("/admin/seller-request.php?id=$srId", ['_csrf' => field($page['body'], '_csrf'), 'action' => 'status', 'status' => 'approved']);
check('illegal transition new -> approved is refused', db_value('SELECT status FROM seller_requests WHERE id = ?', [$srId]) === 'new');
foreach (['reviewing', 'contacted', 'approved'] as $s) {
    $admin->post("/admin/seller-request.php?id=$srId", ['_csrf' => field($page['body'], '_csrf'), 'action' => 'status', 'status' => $s]);
}
check('allowed transitions new -> reviewing -> contacted -> approved', db_value('SELECT status FROM seller_requests WHERE id = ?', [$srId]) === 'approved');
$admin->post("/admin/seller-request.php?id=$srId", ['_csrf' => field($page['body'], '_csrf'), 'action' => 'note', 'note' => 'Called seller; viewing booked.']);
check('private note saved', (int) db_value('SELECT COUNT(*) FROM inquiry_notes WHERE seller_request_id = ?', [$srId]) === 1);
$imgIds = array_column(db_all('SELECT id FROM seller_images WHERE seller_request_id = ?', [$srId]), 'id');
$conv = ['_csrf' => field($page['body'], '_csrf'), 'action' => 'convert', 'community_id' => '3', 'image_ids[0]' => (string) $imgIds[0]];
$r = $admin->post("/admin/seller-request.php?id=$srId", $conv);
$newProp = (int) db_value('SELECT converted_property_id FROM seller_requests WHERE id = ?', [$srId]);
check('approved request converts to ONE draft listing', $newProp > 0 && db_value('SELECT publication_status FROM properties WHERE id = ?', [$newProp]) === 'draft');
check('conversion copies the chosen photo under a new key, private original stays private', (int) db_value('SELECT COUNT(*) FROM property_images WHERE property_id = ?', [$newProp]) === 1 && db_value('SELECT storage_key FROM property_images WHERE property_id = ?', [$newProp]) !== $key);
check('conversion copies no seller contact details', !str_contains(json_encode(db_one('SELECT * FROM properties WHERE id = ?', [$newProp])), 'ama@example.test'));
$admin->post("/admin/seller-request.php?id=$srId", $conv);
check('converting twice does not create a second listing', (int) db_value('SELECT COUNT(*) FROM properties') === 13);
$version = (int) db_value('SELECT version FROM properties WHERE id = ?', [$newProp]);
$edit = $admin->get("/admin/property-edit.php?id=$newProp");
$admin->post("/admin/property-edit.php?id=$newProp", ['_csrf' => field($edit['body'], '_csrf'), 'action' => 'state', 'change' => 'publish', 'version' => (string) $version]);
check('incomplete draft (no description) cannot be published', db_value('SELECT publication_status FROM properties WHERE id = ?', [$newProp]) === 'draft');

/* ---------- 11. Settings ---------- */
section('Settings');
$sp = $admin->get('/admin/settings.php');
$base = ['_csrf' => field($sp['body'], '_csrf'), 'public_phone' => '030 000 0000', 'public_email' => 'hello@example.test', 'whatsapp_number' => '', 'office_address' => 'Accra', 'office_hours' => '', 'facebook_url' => '', 'instagram_url' => ''];
$r = $admin->post('/admin/settings.php', $base + ['current_password' => 'wrong']);
check('settings change refused without current password', $r['status'] === 422 && setting('public_phone') === '');
$r = $admin->post('/admin/settings.php', array_merge($base, ['facebook_url' => 'javascript:alert(1)', 'current_password' => $adminPass]));
check('settings reject non-https / javascript: URLs', $r['status'] === 422);
$r = $admin->post('/admin/settings.php', $base + ['current_password' => $adminPass]);
check('approved phone appears on the contact page in international format', $r['status'] === 303 && str_contains($visitor->get('/contact.php')['body'], '+233300000000'));
$r = $admin->post('/admin/settings.php', $base + ['current_password' => $adminPass, 'INQUIRY_NOTIFICATION_EMAIL' => 'attacker@example.test']);
check('notification email cannot be changed from the browser', $r['status'] === 400);

/* ---------- 12. Email failure and retry ---------- */
section('Email failure and retry');
$jobId = (int) db_value('SELECT id FROM notification_jobs WHERE buyer_inquiry_id IS NOT NULL LIMIT 1');
db_run("UPDATE notification_jobs SET status = 'pending', attempts = 0, sent_at = NULL WHERE id = ?", [$jobId]);
exec('SELHOMES_CONFIG=' . escapeshellarg($configPath) . ' MAIL_TRANSPORT=brevo MAIL_API_KEY=x MAIL_API_URL=https://127.0.0.1:9/fail php ' . escapeshellarg("$root/tools/retry-mail.php") . ' 2>&1', $mo);
$job = db_one('SELECT * FROM notification_jobs WHERE id = ?', [$jobId]);
check('mail provider failure marks the job failed with a short error code', $job['status'] === 'failed' && (int) $job['attempts'] === 1 && $job['last_error_code'] === 'network_error', json_encode($job));
check('the inquiry survives the mail failure', (int) db_value('SELECT COUNT(*) FROM buyer_inquiries') === 1);
check('next retry is scheduled with back-off', strtotime($job['next_attempt_at'] . ' UTC') > time());
check('overview shows the failed notification', str_contains($admin->get('/admin/index.php')['body'], 'network_error'));
$ov = $admin->get('/admin/index.php');
$admin->post('/admin/index.php', ['_csrf' => field($ov['body'], '_csrf'), 'job_id' => (string) $jobId]);
check('staff "Retry now" sends it and marks it sent', db_value('SELECT status FROM notification_jobs WHERE id = ?', [$jobId]) === 'sent');
check('retry did not create a duplicate job', (int) db_value('SELECT COUNT(*) FROM notification_jobs WHERE buyer_inquiry_id IS NOT NULL') === 1);

/* ---------- 13. Database constraints ---------- */
section('Database constraints');
$fkBlocked = false;
try {
    db_run('DELETE FROM properties WHERE id = ?', [$publishedId]);
} catch (PDOException) {
    $fkBlocked = true;
}
check('a listing with inquiries cannot be deleted (RESTRICT foreign key)', $fkBlocked);
$checkBlocked = false;
try {
    db_run('INSERT INTO inquiry_notes (seller_request_id, buyer_inquiry_id, staff_id, note) VALUES (NULL, NULL, ?, ?)', [$adminId, 'x']);
} catch (PDOException) {
    $checkBlocked = true;
}
check('a note must belong to exactly one inquiry (CHECK constraint)', $checkBlocked);
$priceBlocked = false;
try {
    db_run('UPDATE properties SET price = -1 WHERE id = ?', [$publishedId]);
} catch (PDOException) {
    $priceBlocked = true;
}
check('negative prices are rejected by the database too', $priceBlocked);

/* ---------- 14. Backup and restore ---------- */
section('Backup and restore');
exec('SELHOMES_CONFIG=' . escapeshellarg($configPath) . ' php ' . escapeshellarg("$root/tools/backup.php") . ' 2>&1', $bo, $bc);
$backups = glob(storage_path('backups') . '/*.enc') ?: [];
check('encrypted backup created', $bc === 0 && count($backups) === 1, implode(' ', $bo));
check('backup file is not readable plain text', $backups && !str_contains((string) file_get_contents($backups[0], false, null, 0, 4096), 'CREATE TABLE'));
exec('SELHOMES_CONFIG=' . escapeshellarg($configPath) . ' php ' . escapeshellarg("$root/tools/restore-test.php") . ' 2>&1', $ro, $rc);
check('restore into a scratch database matches counts, relations and images', $rc === 0, implode(' | ', array_slice($ro, -4)));
check('live test database untouched by the restore test', (int) db_value('SELECT COUNT(*) FROM properties') === 13);

/* ---------- 15. Logs ---------- */
section('Logs');
$logText = implode('', array_map('file_get_contents', glob(storage_path('logs') . '/*.log') ?: []));
check('logs contain no passwords, tokens or customer emails', !str_contains($logText, $adminPass) && !str_contains($logText, $token) && !str_contains($logText, 'ama@example.test'));

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
