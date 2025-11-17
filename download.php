<?php
declare(strict_types=1);

require_once __DIR__ . '/secure_bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    handle_verification_request();
    exit;
}

if ($method === 'GET') {
    deliver_pdf();
    exit;
}

header('Allow: POST, GET');
http_response_code(405);
exit;

function handle_verification_request(): void
{
    $rawBody = file_get_contents('php://input');
    $data = json_decode($rawBody ?: '', true);

    if (!is_array($data)) {
        respond_json(['message' => 'Payload tidak valid.'], 400);
    }

    $schoolId = filter_var($data['school_id'] ?? null, FILTER_VALIDATE_INT);
    $pendampingId = filter_var($data['pendamping_id'] ?? null, FILTER_VALIDATE_INT);
    $verificationCode = (string)($data['verification_code'] ?? '');

    if ($schoolId === false || $schoolId < 0 || $pendampingId === false || $pendampingId < 0) {
        respond_json(['message' => 'Permintaan tidak valid.'], 422);
    }

    if (!preg_match('/^\d{4}$/', $verificationCode)) {
        respond_json(['message' => 'Kode verifikasi harus 4 digit.'], 422);
    }

    try {
        $schools = load_school_directory();
    } catch (Throwable $e) {
        respond_json(['message' => 'Data peserta tidak tersedia.'], 500);
    }

    if (!isset($schools[$schoolId])) {
        respond_json(['message' => 'Sekolah tidak ditemukan.'], 404);
    }

    $school = $schools[$schoolId];
    $pendampingList = $school['pendamping_list'] ?? [];

    if (!isset($pendampingList[$pendampingId])) {
        respond_json(['message' => 'Pendamping tidak ditemukan.'], 404);
    }

    $expectedCode = (string)$pendampingList[$pendampingId]['code'];

    if (!hash_equals($expectedCode, $verificationCode)) {
        respond_json(['message' => 'Kode verifikasi salah.'], 401);
    }

    $tokenPayload = [
        'pdf' => $school['pdf_file'],
        'exp' => time() + 120,
    ];

    $token = base64_encode(json_encode($tokenPayload, JSON_UNESCAPED_SLASHES));
    $signature = hash_hmac('sha256', $token, APP_SECRET_KEY);

    respond_json([
        'message' => 'Verifikasi berhasil.',
        'download_token' => $token,
        'signature' => $signature,
    ]);
}

function deliver_pdf(): void
{
    $token = $_GET['token'] ?? '';
    $signature = $_GET['sig'] ?? '';

    if ($token === '' || $signature === '') {
        http_response_code(400);
        echo 'Token unduhan tidak ditemukan.';
        return;
    }

    $expectedSignature = hash_hmac('sha256', $token, APP_SECRET_KEY);
    if (!hash_equals($expectedSignature, $signature)) {
        http_response_code(403);
        echo 'Token unduhan tidak valid.';
        return;
    }

    $payloadJson = base64_decode($token, true);
    if ($payloadJson === false) {
        http_response_code(400);
        echo 'Token rusak.';
        return;
    }

    $payload = json_decode($payloadJson, true);
    if (!is_array($payload) || !isset($payload['pdf'], $payload['exp'])) {
        http_response_code(400);
        echo 'Token tidak lengkap.';
        return;
    }

    if ((int)$payload['exp'] < time()) {
        http_response_code(410);
        echo 'Token telah kedaluwarsa.';
        return;
    }

    try {
        $pdfDir = ensure_pdf_directory();
    } catch (Throwable $e) {
        http_response_code(500);
        echo 'Direktori file tidak tersedia.';
        return;
    }

    $requestedFile = basename((string)$payload['pdf']);
    if ($requestedFile === '') {
        http_response_code(400);
        echo 'Nama file tidak valid.';
        return;
    }

    $absolutePath = realpath($pdfDir . DIRECTORY_SEPARATOR . $requestedFile);
    if ($absolutePath === false || strpos($absolutePath, $pdfDir) !== 0 || !is_file($absolutePath)) {
        http_response_code(404);
        echo 'File tidak ditemukan.';
        return;
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . rawurlencode($requestedFile) . '"');
    header('Content-Length: ' . (string)filesize($absolutePath));
    readfile($absolutePath);
}

function respond_json(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($payload);
}

