<?php
/**
 * East West Logistics — quotation / contact form handler.
 * Emails the request to the sales mailbox, keeps a private backup copy, and
 * (optionally) forwards it to an automation webhook such as n8n.
 */
declare(strict_types=1);
ini_set('display_errors', '0');
error_reporting(E_ALL);

const MAIL_TO       = 'salesmarketing@eastwestlogbd.com';
const MAIL_FROM     = 'website@eastwestlogbd.com';   // sender shown to the mailbox; replies go to the customer
const SITE_NAME     = 'East West Logistics';
const WEBHOOK_URL   = '';                            // e.g. an n8n webhook; leave empty to disable
const MAX_PER_HOUR  = 6;                             // per visitor IP
const MIN_FILL_MS   = 2500;                          // forms filled faster than this are bots

$lang = (($_POST['lang'] ?? 'en') === 'bn') ? 'bn' : 'en';
$wantsJson = (($_SERVER['HTTP_ACCEPT'] ?? '') !== '' && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
    || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');

function respond(bool $ok, string $message, int $code, bool $json): void
{
    global $lang;
    http_response_code($code);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } elseif ($ok) {
        header('Location: ' . ($lang === 'bn' ? 'bn/' : '') . 'thank-you.html', true, 303);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>Request not sent</title><body style="font-family:system-ui;max-width:560px;margin:12vh auto;padding:0 20px">'
           . '<h1>Sorry</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
           . '<p><a href="' . ($lang === 'bn' ? 'bn/' : '') . 'quote.html">' . ($lang === 'bn' ? 'ফিরে যান' : 'Go back') . '</a></p></body>';
    }
    exit;
}

function clean(mixed $v, int $max): string
{
    $v = is_scalar($v) ? (string) $v : '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    $v = trim($v);
    return mb_substr($v, 0, $max, 'UTF-8');
}

function oneLine(string $v): string
{
    return trim(preg_replace('/[\r\n]+/', ' ', $v) ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(false, $lang === 'bn' ? 'অনুগ্রহ করে আমাদের ওয়েবসাইটের ফর্মটি ব্যবহার করুন।' : 'Please use the form on our website.', 405, $wantsJson);
}

// Honeypot: real visitors never see or fill this field.
if (clean($_POST['website'] ?? '', 200) !== '') {
    respond(true, 'Thank you.', 200, $wantsJson);
}
// Forms submitted implausibly fast are bots. Pretend it worked, send nothing.
$elapsed = (int) ($_POST['elapsed'] ?? 99999);
if ($elapsed > 0 && $elapsed < MIN_FILL_MS) {
    respond(true, 'Thank you.', 200, $wantsJson);
}

// Simple per-IP rate limit.
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$bucket = sys_get_temp_dir() . '/ew_rl_' . hash('sha256', $ip);
$hits = [];
if (is_file($bucket)) {
    $hits = array_filter(array_map('intval', (array) @file($bucket, FILE_IGNORE_NEW_LINES)), static fn ($t) => $t > time() - 3600);
}
if (count($hits) >= MAX_PER_HOUR) {
    respond(false, $lang === 'bn' ? 'আপনার সংযোগ থেকে অনেক বেশি অনুরোধ এসেছে। অনুগ্রহ করে ফোন করুন বা হোয়াটসঅ্যাপে লিখুন।' : 'Too many requests from your connection. Please call or WhatsApp us.', 429, $wantsJson);
}

$type        = ($_POST['type'] ?? 'quote') === 'contact' ? 'contact' : 'quote';
$name        = oneLine(clean($_POST['name'] ?? '', 100));
$company     = oneLine(clean($_POST['company'] ?? '', 120));
$email       = oneLine(clean($_POST['email'] ?? '', 150));
$phone       = oneLine(clean($_POST['phone'] ?? '', 40));
$service     = oneLine(clean($_POST['service'] ?? '', 60));
$direction   = oneLine(clean($_POST['direction'] ?? '', 30));
$pickup      = oneLine(clean($_POST['pickup'] ?? '', 120));
$destination = oneLine(clean($_POST['destination'] ?? '', 120));
$cargo       = clean($_POST['cargo'] ?? '', 400);
$weight      = oneLine(clean($_POST['weight'] ?? '', 40));
$volume      = oneLine(clean($_POST['volume'] ?? '', 40));
$readyDate   = oneLine(clean($_POST['ready_date'] ?? '', 20));
$message     = clean($_POST['message'] ?? '', 4000);
$consent     = isset($_POST['consent']);

$errors = [];
if (mb_strlen($name, 'UTF-8') < 2) { $errors[] = 'your name'; }
if (!filter_var($email, FILTER_VALIDATE_EMAIL) && $phone === '') { $errors[] = 'a valid email or phone number'; }
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $errors[] = 'a valid email address'; }
if ($type === 'quote') {
    if ($phone === '') { $errors[] = 'your phone or WhatsApp number'; }
    if ($pickup === '' || $destination === '') { $errors[] = 'the pickup place and destination'; }
    if ($cargo === '') { $errors[] = 'a short description of the cargo'; }
} elseif ($message === '') {
    $errors[] = 'your message';
}
if (!$consent) { $errors[] = 'your agreement to the privacy notice'; }
if (substr_count(strtolower($message . $cargo), 'http') > 2) { $errors[] = 'fewer links in your message'; }
if ($errors) {
    respond(false, $lang === 'bn' ? 'অনুগ্রহ করে ফর্মের আবশ্যক ঘরগুলো (নাম, যোগাযোগ, রুট ও পণ্যের বিবরণ, সম্মতি) ঠিকমতো পূরণ করুন।' : 'Please check ' . implode(', ', $errors) . '.', 422, $wantsJson);
}

$lines = [
    'New ' . ($type === 'quote' ? 'quotation request' : 'message') . ' from the ' . SITE_NAME . ' website',
    str_repeat('-', 52),
    'Name:         ' . $name,
    'Company:      ' . ($company ?: '-'),
    'Email:        ' . ($email ?: '-'),
    'Phone/WA:     ' . ($phone ?: '-'),
];
if ($type === 'quote') {
    $lines = array_merge($lines, [
        'Service:      ' . ($service ?: '-'),
        'Import/Export:' . ' ' . ($direction ?: '-'),
        'Pickup:       ' . $pickup,
        'Destination:  ' . $destination,
        'Cargo:        ' . $cargo,
        'Weight:       ' . ($weight ?: '-'),
        'Volume/size:  ' . ($volume ?: '-'),
        'Ready date:   ' . ($readyDate ?: '-'),
    ]);
}
if ($message !== '') {
    $lines[] = '';
    $lines[] = 'Message:';
    $lines[] = $message;
}
$lines[] = '';
$lines[] = str_repeat('-', 52);
$lines[] = 'Received: ' . gmdate('Y-m-d H:i') . ' UTC   IP: ' . $ip;
$lines[] = 'Reply to this email to answer the customer.';
$body = implode("\r\n", $lines);

$subject = ($type === 'quote' ? 'Quotation request: ' : 'Website message: ')
    . ($type === 'quote' ? $pickup . ' to ' . $destination : $name);
$encodedSubject = function_exists('mb_encode_mimeheader')
    ? mb_encode_mimeheader(mb_substr($subject, 0, 150, 'UTF-8'), 'UTF-8', 'B', "\r\n")
    : $subject;

$headers = [
    'From: ' . SITE_NAME . ' website <' . MAIL_FROM . '>',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    'X-Mailer: ew-website',
];
if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $headers[] = 'Reply-To: ' . $email;
}

// Keep a private backup first, so a request is never lost if mail fails.
$backupDir = dirname(__DIR__) . '/ew-submissions';
if (!is_dir($backupDir)) { @mkdir($backupDir, 0700, true); }
@file_put_contents(
    $backupDir . '/' . gmdate('Y-m') . '.log',
    json_encode(['at' => gmdate('c'), 'type' => $type, 'name' => $name, 'company' => $company, 'email' => $email,
        'phone' => $phone, 'service' => $service, 'direction' => $direction, 'pickup' => $pickup,
        'destination' => $destination, 'cargo' => $cargo, 'weight' => $weight, 'volume' => $volume,
        'ready_date' => $readyDate, 'message' => $message], JSON_UNESCAPED_UNICODE) . PHP_EOL,
    FILE_APPEND | LOCK_EX
);

$sent = @mail(MAIL_TO, $encodedSubject, $body, implode("\r\n", $headers), '-f' . MAIL_FROM);
if (!$sent) {
    $sent = @mail(MAIL_TO, $encodedSubject, $body, implode("\r\n", $headers));
}

// Optional: pass the request to an automation (n8n, etc.). Failures never block the visitor.
if (WEBHOOK_URL !== '') {
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'timeout' => 4,
        'header' => "Content-Type: application/json\r\n",
        'content' => json_encode(['type' => $type, 'name' => $name, 'company' => $company, 'email' => $email,
            'phone' => $phone, 'service' => $service, 'direction' => $direction, 'pickup' => $pickup,
            'destination' => $destination, 'cargo' => $cargo, 'weight' => $weight, 'volume' => $volume,
            'ready_date' => $readyDate, 'message' => $message], JSON_UNESCAPED_UNICODE),
    ]]);
    @file_get_contents(WEBHOOK_URL, false, $ctx);
}

if (!$sent) {
    respond(false, $lang === 'bn' ? 'আপনার অনুরোধ সংরক্ষিত হয়েছে, কিন্তু ইমেইল নোটিস পাঠানো যায়নি। দ্রুত দেখার জন্য অনুগ্রহ করে ফোন করুন বা হোয়াটসঅ্যাপে লিখুন।' : 'We saved your request but could not send the email notice. Please also call or WhatsApp us so we see it quickly.', 500, $wantsJson);
}

$hits[] = time();
@file_put_contents($bucket, implode("\n", $hits), LOCK_EX);
respond(true, $lang === 'bn' ? 'ধন্যবাদ। আমরা ইমেইল বা হোয়াটসঅ্যাপে উত্তর দেব।' : 'Thank you. We will reply by email or WhatsApp.', 200, $wantsJson);
