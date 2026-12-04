<?php
declare(strict_types=1);

/**
 * Sogod MDRRMO Emergency Reporting API
 * POST /api/incidents/create.php
 */

$allowedOrigin = getenv('MDRRMO_ALLOWED_ORIGIN') ?: 'https://mdrrmo-emergency-uyf0.hatchable.site';
header('Access-Control-Allow-Origin: ' . $allowedOrigin);
header('Vary: Origin');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function invalid(string $message): void
{
    respond(422, ['success' => false, 'message' => $message]);
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, ['success' => false, 'message' => 'Use POST to submit an emergency report.']);
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';

    $emergencyType = trim((string) ($_POST['emergency_type'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $personsRaw = $_POST['persons_affected'] ?? null;
    $latitudeRaw = $_POST['latitude'] ?? null;
    $longitudeRaw = $_POST['longitude'] ?? null;
    $accuracyRaw = $_POST['gps_accuracy'] ?? null;

    $allowedTypes = [
        'Flood', 'Fire', 'Landslide', 'Road Accident',
        'Medical Emergency', 'Storm/Typhoon', 'Earthquake', 'Other'
    ];

    if (!in_array($emergencyType, $allowedTypes, true)) {
        invalid('Please select a valid emergency type.');
    }

    if ($description === '') {
        invalid('Please describe the emergency.');
    }

    if (strlen($description) > 5000) {
        invalid('The description must not exceed 5000 characters.');
    }

    if (filter_var($personsRaw, FILTER_VALIDATE_INT) === false || (int) $personsRaw < 0) {
        invalid('Enter a valid number of persons affected.');
    }

    if (!is_numeric($latitudeRaw) || !is_numeric($longitudeRaw)) {
        invalid('Valid GPS latitude and longitude are required.');
    }

    $latitude = (float) $latitudeRaw;
    $longitude = (float) $longitudeRaw;

    if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
        invalid('GPS coordinates are outside the valid range.');
    }

    $accuracy = null;

    if ($accuracyRaw !== null && $accuracyRaw !== '') {
        if (!is_numeric($accuracyRaw) || (float) $accuracyRaw < 0) {
            invalid('GPS accuracy must be a non-negative number.');
        }
        $accuracy = (float) $accuracyRaw;
    }

    // Optional photo: checked only, NOT saved yet.
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            invalid('The photo upload failed. Please try a smaller photo.');
        }

        if ((int) $_FILES['photo']['size'] > 5 * 1024 * 1024) {
            invalid('The photo must not exceed 5 MB.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['photo']['tmp_name']);

        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            invalid('Upload a JPEG, PNG, WEBP, or GIF image.');
        }
    }

    $pdo = getDatabaseConnection();

    // PostGIS points take longitude first, then latitude.
    $stmt = $pdo->prepare("
        INSERT INTO public.emergency_incidents (
            emergency_type, latitude, longitude, gps_accuracy, geom,
            description, persons_affected, status, reported_at, updated_at
        )
        VALUES (
            :emergency_type, :latitude, :longitude, :gps_accuracy,
            ST_SetSRID(ST_MakePoint(:geom_longitude, :geom_latitude), 4326),
            :description, :persons_affected, 'reported',
            CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
        RETURNING incident_id, reported_at
    ");

    $stmt->execute([
        ':emergency_type' => $emergencyType,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':gps_accuracy' => $accuracy,
        ':geom_longitude' => $longitude,
        ':geom_latitude' => $latitude,
        ':description' => $description,
        ':persons_affected' => (int) $personsRaw
    ]);

    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        throw new RuntimeException('The database did not return the new incident.');
    }

    respond(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'incident_id' => (int) $incident['incident_id'],
        'reported_at' => $incident['reported_at']
    ]);

} catch (Throwable $e) {
    error_log('MDRRMO create incident API error: ' . get_class($e) . ': ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => 'Unable to save the emergency report. Check the Render server logs.'
    ]);
}
