<?php
// ============================================================
//  api/index.php  —  Router de l'API del portal
//  Totes les crides: api/index.php?r=<ruta>
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/portal.php';
require_once __DIR__ . '/admin.php';

$r = $_GET['r'] ?? '';

// Cada ruta controla el seu propi accés:
//  · portal_*  → resolve_portal_actor() (sessió de client o de l'equip)
//  · admin_*   → admin_session_user()
const RUTES = [
    'portal_login'     => 'handle_portal_login',
    'portal_logout'    => 'handle_portal_logout',
    'portal_me'        => 'handle_portal_me',
    'portal_data'      => 'handle_portal_data',
    'portal_tasques'   => 'handle_portal_tasques',
    'portal_enllacos'  => 'handle_portal_enllacos',
    'portal_bossa'     => 'handle_portal_bossa',
    'portal_projectes' => 'handle_portal_projectes',
    'admin_login'      => 'handle_admin_login',
    'admin_logout'     => 'handle_admin_logout',
    'admin_me'         => 'handle_admin_me',
    'admin_clients'    => 'handle_admin_clients',
];

try {
    if (!isset(RUTES[$r])) {
        http_response_code(404);
        echo json_encode(['error' => 'Ruta no trobada']);
        exit;
    }
    (RUTES[$r])();
} catch (Throwable $e) {
    error_log('[portal] ' . $e->getMessage());
    http_response_code(500);
    $msg = (defined('APP_ENV') && APP_ENV === 'dev') ? $e->getMessage() : 'Error intern del servidor';
    echo json_encode(['error' => $msg]);
}
