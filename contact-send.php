<?php
declare(strict_types=1);

const CONTACT_EMAIL = 'info@visualsphere.eu';
const RECAPTCHA_MIN_SCORE = 0.5;

function respond(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function formText($value, int $maxLength): string
{
    if (!is_string($value) || strlen($value) > $maxLength || !preg_match('//u', $value)) {
        respond(422, ['error' => 'invalid']);
    }

    return trim($value);
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    respond(405, ['error' => 'method']);
}

if ($method === 'POST' && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 98304) {
    respond(413, ['error' => 'invalid']);
}

$configPath = dirname(__DIR__) . '/visualsphere-recaptcha.ini';
$config = is_readable($configPath) ? @parse_ini_file($configPath, false, INI_SCANNER_RAW) : [];
$siteKey = $config['site_key'] ?? '';
$secretKey = $config['secret_key'] ?? '';
if ($siteKey === '' || $secretKey === '' || !function_exists('curl_init') || !function_exists('mail')) {
    respond(503, ['error' => 'unavailable']);
}

if ($method === 'GET') {
    respond(200, ['siteKey' => $siteKey]);
}

$type = $_POST['type'] ?? '';
$email = formText($_POST['email'] ?? '', 254);
$message = formText($_POST['idea'] ?? '', 16000);
if (!in_array($type, ['contact', 'brief'], true) || $message === '' ||
    preg_match('/[\r\n]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, ['error' => 'invalid']);
}

$english = ($_POST['lang'] ?? '') === 'en';
$subject = $english ? 'Project enquiry' : 'Zapytanie o projekt';
$lines = [
    ($english ? 'Email: ' : 'E-mail: ') . $email,
    '',
    $message,
];

if ($type === 'brief') {
    $subject = $english ? 'Project brief' : 'Brief projektowy';
    $scopes = $_POST['scope'] ?? [];
    if (!is_array($scopes) || count($scopes) > 9) {
        respond(422, ['error' => 'invalid']);
    }

    $fields = [
        [$english ? 'Scope' : 'Zakres', implode(', ', array_map(
            static function ($scope): string { return formText($scope, 160); },
            $scopes
        ))],
        [$english ? 'Budget' : 'Budżet', formText($_POST['budget'] ?? '', 160)],
        [$english ? 'Brand' : 'Marka', formText($_POST['brand'] ?? '', 400)],
        [$english ? 'Timeframe' : 'Termin', formText($_POST['deadline'] ?? '', 400)],
    ];

    foreach ($fields as [$label, $value]) {
        if ($value !== '') {
            $lines[] = $label . ': ' . $value;
        }
    }
}

$token = formText($_POST['g-recaptcha-response'] ?? '', 8192);
if ($token === '') {
    respond(422, ['error' => 'captcha']);
}

$verification = curl_init('https://www.google.com/recaptcha/api/siteverify');
curl_setopt_array($verification, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['secret' => $secretKey, 'response' => $token]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 8,
]);
$result = curl_exec($verification);
$status = curl_getinfo($verification, CURLINFO_RESPONSE_CODE);
if (!is_string($result) || $status !== 200) {
    respond(503, ['error' => 'unavailable']);
}

$captcha = json_decode($result, true);
if (!is_array($captcha)) {
    respond(503, ['error' => 'unavailable']);
}
$score = $captcha['score'] ?? null;
if (($captcha['success'] ?? false) !== true || !empty($captcha['error-codes']) ||
    !in_array($captcha['hostname'] ?? '', ['visualsphere.eu', 'www.visualsphere.eu'], true) ||
    ($captcha['action'] ?? '') !== 'visualsphere_' . $type ||
    (!is_float($score) && !is_int($score)) || $score < RECAPTCHA_MIN_SCORE || $score > 1) {
    respond(422, ['error' => 'captcha']);
}

$headers = [
    'From' => 'visualSphere <' . CONTACT_EMAIL . '>',
    'Reply-To' => $email,
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
    'Content-Transfer-Encoding' => 'base64',
];
$body = chunk_split(base64_encode(implode("\r\n", $lines)));
if (!mail(CONTACT_EMAIL, 'visualSphere - ' . $subject, $body, $headers)) {
    respond(503, ['error' => 'unavailable']);
}

respond(200, ['ok' => true]);
