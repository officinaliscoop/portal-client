<?php
// ============================================================
//  api/admin.php  —  Accés de l'equip
//
//  A la instal·lació original, l'equip entra des de l'aplicació de
//  gestió interna, que comparteix la sessió ('user') amb el portal.
//  Aquí hi ha un accés mínim equivalent perquè el portal funcioni
//  sol: login de l'equip i llista de clients (admin.html).
//
//    admin_login   → POST {user, pass} contra la taula usuaris
//    admin_logout  → tanca la sessió de l'equip
//    admin_me      → usuari de la sessió o {ok:false}
//    admin_clients → llista de clients (id, nom, municipi)
// ============================================================

require_once __DIR__ . '/login_limit.php';

function admin_session_user(): ?array {
    session_start_secure();
    $u = $_SESSION['user'] ?? null;
    return ($u && in_array($u['rol'] ?? '', ['admin', 'tecnic'], true)) ? $u : null;
}

function handle_admin_login(): void {
    $data = json_decode(file_get_contents('php://input'), true);
    $id   = trim($data['user'] ?? '');
    $pass = $data['pass'] ?? '';

    if (!$id || !$pass) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Camps obligatoris']);
        return;
    }

    if (login_limit_bloquejat('admin', $id)) {
        login_limit_respon_429();
    }

    $user = db_row(
        "SELECT id, nom, rol, password_hash FROM usuaris
         WHERE id = ? AND actiu = 1 AND rol IN ('admin','tecnic')",
        [$id]
    );

    $hash = $user ? (string) $user['password_hash'] : login_hash_fictici();
    if (!password_verify($pass, $hash) || !$user) {
        login_limit_fallit('admin', $id);
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Usuari o contrasenya incorrectes']);
        return;
    }

    login_limit_correcte('admin', $id);

    session_start_secure();
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => $user['id'], 'nom' => $user['nom'], 'rol' => $user['rol']];

    echo json_encode(['ok' => true, 'user' => $_SESSION['user']]);
}

function handle_admin_logout(): void {
    session_start_secure();
    unset($_SESSION['user']);
    echo json_encode(['ok' => true]);
}

function handle_admin_me(): void {
    $u = admin_session_user();
    echo json_encode($u ? ['ok' => true, 'user' => $u] : ['ok' => false]);
}

function handle_admin_clients(): void {
    if (!admin_session_user()) {
        http_response_code(401);
        echo json_encode(['error' => 'No autenticat']);
        return;
    }
    echo json_encode(db_query('SELECT id, nom, municipi FROM clients ORDER BY nom'));
}
