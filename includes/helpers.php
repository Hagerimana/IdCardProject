<?php

function project_root(): string
{
    return dirname(__DIR__);
}

function app_config(?string $key = null, mixed $default = null): mixed
{
    $config = $GLOBALS['app_config'] ?? [];

    if ($key === null) {
        return $config;
    }

    return $config[$key] ?? $default;
}

function public_url(string $path = ''): string
{
    $base = rtrim((string) app_config('base_url', ''), '/');
    $path = ltrim($path, '/');

    return $path === '' ? $base : $base . '/' . $path;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

function consume_flashes(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);

    return $messages;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';

    return is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function require_valid_csrf(?string $token): void
{
    if (!verify_csrf_token($token)) {
        http_response_code(419);
        throw new RuntimeException('Your session expired or the security token is invalid. Please refresh the page and try again.');
    }
}

function is_valid_card_number(string $value): bool
{
    return (bool) preg_match('/^\d{3}-\d{3}-\d{8}$/', $value);
}

function full_name(array $person): string
{
    return trim(($person['first_name'] ?? '') . ' ' . ($person['surname'] ?? ''));
}

function ensure_directories(): void
{
    foreach ([app_config('upload_dir'), app_config('card_dir')] as $directory) {
        if ($directory && !is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
    }
}

function load_locations(): array
{
    return require project_root() . '/data/locations.php';
}

function build_district_dataset(array $locations): array
{
    $path = project_root() . '/data/districts.php';
    if (is_file($path)) {
        $dataset = require $path;
        if (is_array($dataset)) {
            return $dataset;
        }
    }

    $fallback = [];
    foreach ($locations as $province => $communes) {
        foreach ($communes as $commune) {
            $fallback[$province][$commune] = [
                $commune . ' Centre',
                $commune . ' Nord',
                $commune . ' Sud',
                $commune . ' Est',
                $commune . ' Ouest',
            ];
        }
    }

    return $fallback;
}

function district_options(array $districtDataset, string $province, string $commune): array
{
    if ($province === '' || $commune === '') {
        return [];
    }

    return $districtDataset[$province][$commune] ?? [];
}

function build_location_index(array $locations): array
{
    $provinceNames = array_keys($locations);
    sort($provinceNames, SORT_NATURAL | SORT_FLAG_CASE);

    $provinceCodes = [];
    foreach ($provinceNames as $index => $provinceName) {
        $provinceCodes[$provinceName] = str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
    }

    $allCommunes = [];
    foreach ($locations as $communes) {
        foreach ($communes as $commune) {
            $allCommunes[] = $commune;
        }
    }

    $allCommunes = array_values(array_unique($allCommunes));
    sort($allCommunes, SORT_NATURAL | SORT_FLAG_CASE);

    $communeCodes = [];
    foreach ($allCommunes as $index => $commune) {
        $communeCodes[$commune] = str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
    }

    return [
        'province_codes' => $provinceCodes,
        'commune_codes' => $communeCodes,
    ];
}

function find_parent_record(PDO $pdo, string $cardNumber): ?array
{
    $statement = $pdo->prepare('SELECT id, id_number, first_name, surname, gender FROM citizens WHERE id_number = :id_number LIMIT 1');
    $statement->execute(['id_number' => $cardNumber]);
    $result = $statement->fetch();

    return $result ?: null;
}

function save_uploaded_photo(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed. Please choose an image and try again.');
    }

    $allowedMimeTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMimeTypes[$mimeType])) {
        throw new RuntimeException('The selected photo must be a JPG, PNG, GIF, or WEBP image.');
    }

    $filename = sprintf('%s.%s', bin2hex(random_bytes(16)), $allowedMimeTypes[$mimeType]);
    $relativePath = 'storage/uploads/' . $filename;
    $destination = project_root() . '/' . $relativePath;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Unable to save the uploaded photo.');
    }

    return [
        'relative_path' => $relativePath,
        'mime_type' => $mimeType,
    ];
}

function save_cropped_photo_data(string $dataUrl): array
{
    $allowedMimeTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    if (!preg_match('/^data:(image\/(?:jpeg|png|webp|gif));base64,([A-Za-z0-9+\/=\r\n]+)$/', $dataUrl, $matches)) {
        throw new RuntimeException('The edited photo format is invalid.');
    }

    $mimeType = $matches[1];
    if (!isset($allowedMimeTypes[$mimeType])) {
        throw new RuntimeException('The selected photo must be a JPG, PNG, GIF, or WEBP image.');
    }

    $binary = base64_decode($matches[2], true);
    if ($binary === false || $binary === '') {
        throw new RuntimeException('Unable to decode the edited photo.');
    }

    $filename = sprintf('%s.%s', bin2hex(random_bytes(16)), $allowedMimeTypes[$mimeType]);
    $relativePath = 'storage/uploads/' . $filename;
    $destination = project_root() . '/' . $relativePath;

    if (file_put_contents($destination, $binary) === false) {
        throw new RuntimeException('Unable to save the edited photo.');
    }

    return [
        'relative_path' => $relativePath,
        'mime_type' => $mimeType,
    ];
}

function photo_data_uri(?string $relativePath): ?string
{
    if (!$relativePath) {
        return null;
    }

    $absolutePath = project_root() . '/' . ltrim($relativePath, '/');
    if (!is_file($absolutePath)) {
        return null;
    }

    $contents = file_get_contents($absolutePath);
    if ($contents === false) {
        return null;
    }

    $mimeType = mime_content_type($absolutePath) ?: 'image/jpeg';

    return 'data:' . $mimeType . ';base64,' . base64_encode($contents);
}

function generate_card_svg(array $citizen, string $outputPath): string
{
    $photo = photo_data_uri($citizen['photo_path'] ?? null);
    $photoX = 56;
    $photoY = 92;
    $photoWidth = 188;
    $photoHeight = 278;

    $svgPhoto = $photo
        ? '<image href="' . e($photo) . '" x="' . $photoX . '" y="' . $photoY . '" width="' . $photoWidth . '" height="' . $photoHeight . '" preserveAspectRatio="xMidYMid slice" clip-path="url(#photo-clip)" />'
        : '<rect x="' . $photoX . '" y="' . $photoY . '" width="' . $photoWidth . '" height="' . $photoHeight . '" rx="28" fill="#d9e2ec" />'
            . '<text x="150" y="246" text-anchor="middle" font-size="22" fill="#52606d">No Photo</text>';

    $fullName = strtoupper(full_name($citizen));
    $gender = ucfirst((string) ($citizen['gender'] ?? ''));
    $occupation = (string) ($citizen['occupation'] ?? '');
    $birthDate = date('d M Y', strtotime((string) ($citizen['birth_date'] ?? 'now')));
    $province = (string) ($citizen['province_name'] ?? '');
    $commune = (string) ($citizen['commune_name'] ?? '');
    $district = (string) ($citizen['district_name'] ?? '');
    $father = (string) ($citizen['father_name'] ?? '');
    $mother = (string) ($citizen['mother_name'] ?? '');
    $cardNumber = (string) ($citizen['id_number'] ?? '');

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="980" height="620" viewBox="0 0 980 620">
  <defs>
    <linearGradient id="card-bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#0f172a" />
      <stop offset="55%" stop-color="#134e4a" />
      <stop offset="100%" stop-color="#1d4d4f" />
    </linearGradient>
    <linearGradient id="accent" x1="0%" y1="0%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#f6ad55" />
      <stop offset="100%" stop-color="#fbd38d" />
    </linearGradient>
    <clipPath id="photo-clip">
      <rect x="56" y="92" width="188" height="278" rx="28" />
    </clipPath>
  </defs>
  <rect width="980" height="620" rx="34" fill="url(#card-bg)" />
  <circle cx="838" cy="112" r="172" fill="rgba(255,255,255,0.07)" />
  <circle cx="900" cy="500" r="120" fill="rgba(246,173,85,0.14)" />
  <rect x="40" y="40" width="900" height="540" rx="28" fill="rgba(255,255,255,0.07)" stroke="rgba(255,255,255,0.18)" />
  <rect x="56" y="92" width="188" height="278" rx="28" fill="#f8fafc" />
  {$svgPhoto}
  <text x="280" y="108" font-size="20" fill="#fbd38d" letter-spacing="2">REPUBLIC OF BURUNDI</text>
  <text x="280" y="148" font-size="36" font-weight="700" fill="#f8fafc">National Identity Card</text>
  <rect x="280" y="170" width="300" height="6" rx="3" fill="url(#accent)" />
  <text x="280" y="224" font-size="18" fill="#cbd5e1">Card Number</text>
  <text x="280" y="256" font-size="34" font-weight="700" fill="#f8fafc">{$cardNumber}</text>
  <text x="280" y="308" font-size="18" fill="#cbd5e1">Full Name</text>
  <text x="280" y="340" font-size="30" font-weight="700" fill="#f8fafc">{$fullName}</text>
  <text x="280" y="384" font-size="18" fill="#cbd5e1">Birth Date</text>
  <text x="280" y="412" font-size="26" fill="#f8fafc">{$birthDate}</text>
  <text x="590" y="384" font-size="18" fill="#cbd5e1">Gender</text>
  <text x="590" y="412" font-size="26" fill="#f8fafc">{$gender}</text>
  <text x="280" y="458" font-size="18" fill="#cbd5e1">Function</text>
  <text x="280" y="486" font-size="26" fill="#f8fafc">{$occupation}</text>
  <text x="280" y="530" font-size="18" fill="#cbd5e1">Province / Commune / District</text>
  <text x="280" y="560" font-size="22" fill="#f8fafc">{$province} / {$commune} / {$district}</text>
  <text x="56" y="428" font-size="18" fill="#fbd38d">Father</text>
  <text x="56" y="456" font-size="20" fill="#0f172a">{$father}</text>
  <text x="56" y="504" font-size="18" fill="#fbd38d">Mother</text>
  <text x="56" y="532" font-size="20" fill="#0f172a">{$mother}</text>
</svg>
SVG;

    file_put_contents($outputPath, $svg);

    return $svg;
}

function card_relative_path(int $citizenId): string
{
    return 'storage/cards/card-' . $citizenId . '.svg';
}

function send_card_email(string $recipient, array $citizen): bool
{
    $cardPath = project_root() . '/' . card_relative_path((int) $citizen['id']);
    if (!is_file($cardPath)) {
        generate_card_svg($citizen, $cardPath);
    }

    $svgContents = file_get_contents($cardPath);
    if ($svgContents === false) {
        return false;
    }

    $boundary = 'boundary_' . bin2hex(random_bytes(8));
    $subject = 'National ID Card - ' . ($citizen['id_number'] ?? '');
    $filename = 'national-id-card-' . ($citizen['id_number'] ?? 'card') . '.svg';

    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'From: no-reply@localhost';
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $body = "--{$boundary}\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
    $body .= "Your identity card is attached as an SVG file.\r\n\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: image/svg+xml; name=\"{$filename}\"\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n";
    $body .= "Content-Disposition: attachment; filename=\"{$filename}\"\r\n\r\n";
    $body .= chunk_split(base64_encode($svgContents));
    $body .= "\r\n--{$boundary}--";

    return mail($recipient, $subject, $body, implode("\r\n", $headers));
}

function page_start(string $title, string $bodyClass = ''): void
{
    $flashes = consume_flashes();
    $appName = app_config('app_name', 'Application');
    $bodyClass = trim($bodyClass);

    echo '<!DOCTYPE html>';
    echo '<html lang="en">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . e($title) . ' | ' . e($appName) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="' . e(public_url('assets/css/style.css')) . '">';
    echo '</head>';
    echo '<body class="' . e($bodyClass) . '">';
    echo '<div class="page-shell">';
    echo '<header class="topbar">';
    echo '<a class="brand" href="' . e(public_url('index.php')) . '">';
    echo '<span class="brand-mark">BI</span>';
    echo '<span><strong>' . e($appName) . '</strong><small>Citizen inscription platform</small></span>';
    echo '</a>';
    echo '<nav class="topnav">';
    echo '<a href="' . e(public_url('index.php')) . '">Registration</a>';
    echo '<a href="' . e(public_url('admin/login.php')) . '">Admin</a>';
    echo '</nav>';
    echo '</header>';

    if ($flashes) {
        echo '<section class="flash-stack">';
        foreach ($flashes as $flash) {
            $type = $flash['type'] ?? 'info';
            echo '<div class="flash flash-' . e($type) . '">' . e($flash['message'] ?? '') . '</div>';
        }
        echo '</section>';
    }
}

function page_end(array $scripts = []): void
{
    foreach ($scripts as $script) {
        echo '<script src="' . e($script) . '"></script>';
    }

    echo '</div>';
    echo '</body>';
    echo '</html>';
}

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) {
        set_flash('error', 'Please log in as an administrator first.');
        redirect(public_url('admin/login.php'));
    }
}

function grant_card_access(int $citizenId): void
{
    $_SESSION['allowed_card_ids'] ??= [];
    $_SESSION['allowed_card_ids'][(string) $citizenId] = true;
}

function has_card_access(int $citizenId): bool
{
    if (!empty($_SESSION['admin_id'])) {
        return true;
    }

    return !empty($_SESSION['allowed_card_ids'][(string) $citizenId]);
}





