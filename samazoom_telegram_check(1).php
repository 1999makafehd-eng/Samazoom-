<?php
/*
 * Samazoom - Telegram channel membership check
 * Upload this file to a PHP hosting account with HTTPS.
 *
 * IMPORTANT:
 * 1) Replace BOT_TOKEN and CHANNEL_USERNAME below.
 * 2) The app must send the REAL Telegram user ID, not its Firebase UID.
 * 3) Do not treat a user-supplied telegram_id as secure proof of identity.
 *    For production, first link the Telegram account to the Samazoom account
 *    through a bot-generated one-time code / verified Telegram login flow.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const BOT_TOKEN = 'PUT_YOUR_BOT_TOKEN_HERE';
const CHANNEL_USERNAME = '@YOUR_PUBLIC_CHANNEL';
const APP_SECRET = 'CHANGE_THIS_TO_A_LONG_RANDOM_SECRET';

function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function telegramRequest(string $method, array $params = []): array {
    $url = 'https://api.telegram.org/bot' . BOT_TOKEN . '/' . $method;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $raw = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        throw new RuntimeException('Telegram connection failed: ' . $curlError);
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || $httpCode !== 200 || empty($decoded['ok'])) {
        throw new RuntimeException('Telegram API request failed');
    }

    return $decoded;
}

if (BOT_TOKEN === 'PUT_YOUR_BOT_TOKEN_HERE' ||
    CHANNEL_USERNAME === '@YOUR_PUBLIC_CHANNEL' ||
    APP_SECRET === 'CHANGE_THIS_TO_A_LONG_RANDOM_SECRET') {
    respond(500, ['ok' => false, 'error' => 'Set the configuration values in the PHP file first.']);
}

$action = $_GET['action'] ?? '';

if ($action !== 'check') {
    respond(404, ['ok' => false, 'error' => 'Unknown action. Use ?action=check']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'POST required.']);
}

/* Basic shared-secret gate. Do not rely on this alone for user identity:
   secrets embedded in an APK can be extracted. */
$providedSecret = $_SERVER['HTTP_X_APP_SECRET'] ?? '';
if (!hash_equals(APP_SECRET, $providedSecret)) {
    respond(401, ['ok' => false, 'error' => 'Unauthorized']);
}

$input = json_decode(file_get_contents('php://input'), true);
$telegramId = $input['telegram_id'] ?? null;

if (!is_scalar($telegramId) || !preg_match('/^[0-9]{1,20}$/', (string)$telegramId)) {
    respond(400, ['ok' => false, 'error' => 'A valid telegram_id is required.']);
}

try {
    $result = telegramRequest('getChatMember', [
        'chat_id' => CHANNEL_USERNAME,
        'user_id' => (string)$telegramId
    ]);

    $status = $result['result']['status'] ?? 'left';
    $isMember = in_array($status, ['creator', 'administrator', 'member'], true);

    /* A restricted member may still be a channel member unless Telegram says otherwise. */
    if ($status === 'restricted') {
        $isMember = !empty($result['result']['is_member']);
    }

    respond(200, [
        'ok' => true,
        'subscribed' => $isMember,
        'status' => $status
    ]);
} catch (Throwable $e) {
    respond(502, [
        'ok' => false,
        'error' => 'Could not verify membership. Check bot admin access and channel username.'
    ]);
}
?>
