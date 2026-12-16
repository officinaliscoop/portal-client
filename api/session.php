<?php
// ============================================================
//  api/session.php  —  Sessió PHP guardada a la base de dades
//
//  Molts allotjaments compartits (cPanel) esborren els fitxers de
//  sessió pel seu compte, i la sessió es perd abans d'hora. Per
//  evitar-ho, les sessions es guarden a la taula `sessions`.
// ============================================================

require_once __DIR__ . '/db.php';

const SESSION_LIFETIME = 86400; // 24 h d'inactivitat

function session_start_secure(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $pdo = db();

    session_set_save_handler(
        fn($path, $name) => true,   // open
        fn() => true,               // close
        function (string $id) use ($pdo): string {   // read
            $st = $pdo->prepare('SELECT data FROM sessions WHERE id = ? AND updated_at > ?');
            $st->execute([$id, time() - SESSION_LIFETIME]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return $row ? $row['data'] : '';
        },
        function (string $id, string $data) use ($pdo): bool {   // write
            $st = $pdo->prepare('REPLACE INTO sessions (id, data, updated_at) VALUES (?, ?, ?)');
            return $st->execute([$id, $data, time()]);
        },
        function (string $id) use ($pdo): bool {   // destroy
            $pdo->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
            return true;
        },
        function (int $max) use ($pdo): int {   // gc
            $st = $pdo->prepare('DELETE FROM sessions WHERE updated_at < ?');
            $st->execute([time() - SESSION_LIFETIME]);
            return $st->rowCount();
        }
    );

    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}
