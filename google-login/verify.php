<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

function fail(string $message, int $status = 401): never{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Method Not Allowed', 405);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
$idToken = is_array($data) ? ($data['credential'] ?? '') : '';

if (!is_string($idToken) || $idToken === '') {
    fail('IDトークンが空です', 400);
}

// Google API Client で署名・iss・exp を検証（第2引数で aud = Client ID を厳密照合）
$client = new Google\Client(['client_id' => GOOGLE_CLIENT_ID]);
$payload = $client->verifyIdToken($idToken); // 検証失敗時は false を返す

if ($payload === false || !is_array($payload)) {
    fail('IDトークンの検証に失敗しました');
}

// aud と email_verified を念のため追加確認
if (($payload['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
    fail('対象（aud）が一致しません');
}
if (empty($payload['email_verified'])) {
    fail('メールアドレスが未検証です');
}

// 必要に応じてここで MySQL/MariaDB の users テーブルと sub を照合・登録

session_regenerate_id(true);
$_SESSION['user'] = [
    'sub'     => (string)$payload['sub'],
    'email'   => (string)($payload['email'] ?? ''),
    'name'    => (string)($payload['name'] ?? ''),
    'picture' => (string)($payload['picture'] ?? ''),
];

echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);