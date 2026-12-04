<?php
// GET /api/incidents/list.php
// Optional: ?status=reported  ?type=Flood  ?limit=100

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function jsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed. Use GET.']);
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';

    $pdo = getDatabaseConnection();

    $sql = '
        SELECT incident_id, emergency_type, description, persons_affected,
               latitude, longitude, gps_accuracy, status, reported_at
        FROM public.emergency_incidents
        WHERE 1 = 1
    ';

    $params = [];

    $status = trim((string) ($_GET['status'] ?? ''));
    if ($status !== '') {
        $sql .= ' AND LOWER(status) = LOWER(:status)';
        $params['status'] = $status;
    }

    $type = trim((string) ($_GET['type'] ?? ''));
    if ($type !== '') {
        $sql .= ' AND LOWER(emergency_type) = LOWER(:type)';
        $params['type'] = $type;
    }

    $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
    if ($limit === false || $limit === null) {
        $limit = 100;
    }
    $limit = max(1, min(500, $limit));

    $sql .= ' ORDER BY reported_at DESC NULLS LAST, incident_id DESC LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($incidents as &$incident) {
        foreach (['incident_id', 'persons_affected'] as $field) {
            if (isset($incident[$field]) && is_numeric($incident[$field])) {
                $incident[$field] = (int) $incident[$field];
            }
        }
        foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
            if (isset($incident[$field]) && is_numeric($incident[$field])) {
                $incident[$field] = (float) $incident[$field];
            }
        }
    }
    unset($incident);

    jsonResponse(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents
    ]);

} catch (Throwable $e) {
    error_log('MDRRMO incident list API error: ' . $e->getMessage());
    jsonResponse(500, [
        'success' => false,
        'message' => 'Unable to retrieve incident reports. Check the Render server logs.'
    ]);
}
