<?php

require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'status' => 'method_not_allowed',
        'type' => 'error',
        'message' => 'Use a POST request for parent lookup.',
    ]);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode([
        'status' => 'invalid_csrf',
        'type' => 'error',
        'message' => 'Your session expired. Refresh the page and try again.',
    ]);
    exit;
}

if (!$pdo) {
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'type' => 'error',
        'message' => 'Database connection is not ready yet.',
    ]);
    exit;
}

$cardNumber = trim($_POST['card_number'] ?? '');
$expectedGender = trim($_POST['expected_gender'] ?? '');

if (!is_valid_card_number($cardNumber)) {
    http_response_code(422);
    echo json_encode([
        'status' => 'invalid_format',
        'type' => 'error',
        'message' => 'Invalid format. Use 001-001-00000001.',
    ]);
    exit;
}

$parent = find_parent_record($pdo, $cardNumber);

if (!$parent) {
    echo json_encode([
        'status' => 'not_found',
        'type' => 'warning',
        'message' => 'Card number not found. You can type the parent name manually.',
    ]);
    exit;
}

if ($expectedGender !== '' && $parent['gender'] !== $expectedGender) {
    echo json_encode([
        'status' => 'gender_mismatch',
        'type' => 'error',
        'message' => 'The card exists, but the gender does not match the selected parent role.',
    ]);
    exit;
}

echo json_encode([
    'status' => 'found',
    'type' => 'success',
    'message' => 'Card number found. Parent name filled automatically.',
    'full_name' => full_name($parent),
]);
