<?php
declare(strict_types=1);

/** Helper dùng chung cho các runner kiểm thử local (core + extra). */

const BASE = 'http://127.0.0.1:8000';
const AI_BASE = 'http://127.0.0.1:8001';
const ROOT = __DIR__ . '/..';

function env_file(string $path): array
{
    $out = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        [$k, $v] = explode('=', $line, 2);
        $out[trim($k)] = trim($v, " \t\"'");
    }
    return $out;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $env = env_file(ROOT . '/.env');
    $pdo = new PDO(
        "pgsql:host={$env['DB_HOST']};port={$env['DB_PORT']};dbname={$env['DB_NAME']};sslmode={$env['DB_SSLMODE']}",
        $env['DB_USER'], $env['DB_PASS'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
    );
    return $pdo;
}

function req(string $method, string $path, ?array $data = null, ?string $jar = null, ?string $csrf = null, bool $asForm = false): array
{
    $ch = curl_init(BASE . $path);
    $headers = ['Accept: application/json, text/html'];
    if ($jar) {
        curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
    }
    if ($csrf) $headers[] = 'X-CSRF-Token: ' . $csrf;
    if ($data !== null) {
        if ($asForm) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $payload = http_build_query($data, '', '&');
        } else {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($data, JSON_UNESCAPED_UNICODE);
        }
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [
        'code' => (int) $code,
        'json' => json_decode((string) $body, true),
        'raw' => (string) $body,
    ];
}

function login(string $email, string $password): array
{
    $jar = tempnam(sys_get_temp_dir(), 'jar');
    $login = req('POST', '/api/auth/login', ['email' => $email, 'password' => $password], $jar);
    $csrf = req('GET', '/api/auth/csrf', null, $jar)['json']['csrf_token'] ?? null;
    $me = req('GET', '/api/auth/me', null, $jar)['json']['data'] ?? null;
    return ['jar' => $jar, 'csrf' => (string) $csrf, 'login' => $login, 'me' => $me];
}

function ai(string $message, int $party, float $budget, string $dietary = '', ?array $menu = null): array
{
    $env = env_file(ROOT . '/.env');
    $base = rtrim($env['AI_BASE_URL'] ?? AI_BASE, '/');
    if ($base === '') $base = AI_BASE;
    $ch = curl_init($base . '/api/ai/recommend');
    $payload = [
        'message' => $message,
        'party_size' => $party,
        'budget' => $budget,
        'dietary' => $dietary,
    ];
    if ($menu !== null) {
        $payload['menu'] = $menu;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Internal-Token: ' . ($env['AI_INTERNAL_TOKEN'] ?? ''),
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['code' => (int) $code, 'json' => json_decode((string) $raw, true), 'raw' => (string) $raw];
}

function csrf_from_html(string $html): string
{
    if (preg_match('/name="csrf_token"[^>]*value="([^"]+)"/i', $html, $m)) return $m[1];
    if (preg_match('/value="([^"]+)"[^>]*name="csrf_token"/i', $html, $m)) return $m[1];
    if (preg_match('/name="csrf-token"[^>]*content="([^"]+)"/i', $html, $m)) return $m[1];
    return '';
}

function ensure_hidden_item(array $admin): int
{
    $name = 'TC Hidden Test ' . date('His');
    $search = req('GET', '/api/menu?q=' . urlencode($name));
    $id = (int) ($search['json']['data'][0]['id'] ?? 0);
    if ($id === 0) {
        $page = req('GET', '/admin/menu/create', null, $admin['jar'], null, true);
        $csrf = csrf_from_html($page['raw']);
        req('POST', '/admin/menu', [
            'csrf_token' => $csrf,
            'category_id' => 1,
            'name' => $name,
            'description' => 'Món test cho TC-04',
            'price' => '50000',
            'prep_time' => '5',
            'is_active' => '1',
        ], $admin['jar'], null, true);
        $search = req('GET', '/api/menu?q=' . urlencode($name));
        $id = (int) ($search['json']['data'][0]['id'] ?? 0);
    }
    if ($id === 0) return 0;
    $current = req('GET', '/api/menu/' . $id);
    if ($current['code'] === 200) {
        req('POST', '/admin/menu/' . $id . '/toggle', [], $admin['jar'], $admin['csrf'], true);
    }
    return $id;
}

$result = [];
function check(string $id, string $module, string $scenario, string $expected, bool $pass, string $evidence, ?string $status = null): void
{
    global $result;
    $status ??= $pass ? 'PASS' : 'FAIL';
    $result[] = [
        'id' => $id,
        'module' => $module,
        'scenario' => $scenario,
        'expected' => $expected,
        'status' => $status,
        'evidence' => $evidence,
    ];
    echo str_pad($id, 7) . str_pad($status, 8) . $module . ' | ' . $scenario . "\n";
    if (!$pass) echo '  EXPECT: ' . $expected . "\n  EVIDENCE: " . $evidence . "\n";
}


function finish_summary(): int
{
    global $result;
    $counts = array_count_values(array_column($result, 'status'));
    echo "\nTOTAL " . count($result) . ' PASS=' . ($counts['PASS'] ?? 0) . ' FAIL=' . ($counts['FAIL'] ?? 0) . ' PARTIAL=' . ($counts['PARTIAL'] ?? 0) . "\n";
    foreach ($result as $r) if ($r['status'] !== 'PASS') echo 'NONPASS ' . $r['id'] . ' ' . $r['status'] . ' — ' . $r['evidence'] . "\n";
    return ($counts['FAIL'] ?? 0) + ($counts['PARTIAL'] ?? 0) > 0 ? 1 : 0;
}

/** GET một trang HTML như trình duyệt (Accept: text/html), không theo redirect. */
function page(string $path, ?string $jar = null): array
{
    $ch = curl_init(BASE . $path);
    if ($jar) {
        curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['code' => $code, 'raw' => $body, 'location' => $location];
}
