<?php
// ============================================================
//  api/login_limit.php  —  Límit d'intents fallits de login
//
//  Fa servir la taula login_intents (sql/schema.sql).
//
//  Regles (finestra de 15 minuts):
//    · màx. 5 intents fallits per usuari i àmbit
//    · màx. 20 intents fallits per IP, sumant tots els usuaris
//  Quan se superen, el login respon 429 sense comprovar la
//  contrasenya. Un login correcte esborra els intents d'aquell
//  usuari.
//
//  Àmbits: 'portal' (clients) i 'admin' (equip, api/admin.php).
// ============================================================

const LL_FINESTRA    = 900;   // segons (15 min)
const LL_MAX_USUARI  = 5;
const LL_MAX_IP      = 20;

function ll_ip(): string {
    // Només REMOTE_ADDR: X-Forwarded-For el pot falsejar qualsevol.
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

// true = bloquejat (massa intents recents)
function login_limit_bloquejat(string $ambit, string $usuari): bool {
    $desde = time() - LL_FINESTRA;
    $u = db_row(
        'SELECT COUNT(*) AS n FROM login_intents WHERE ambit = ? AND usuari = ? AND ts > ?',
        [$ambit, mb_substr($usuari, 0, 64), $desde]
    );
    $i = db_row(
        'SELECT COUNT(*) AS n FROM login_intents WHERE ip = ? AND ts > ?',
        [ll_ip(), $desde]
    );
    return ((int)$u['n'] >= LL_MAX_USUARI) || ((int)$i['n'] >= LL_MAX_IP);
}

// Respon 429 i talla l'execució
function login_limit_respon_429(): void {
    http_response_code(429);
    header('Retry-After: ' . LL_FINESTRA);
    die(json_encode([
        'ok'    => false,
        'error' => "Massa intents fallits. Torna-ho a provar d'aquí a uns minuts.",
    ]));
}

function login_limit_fallit(string $ambit, string $usuari): void {
    db_exec(
        'INSERT INTO login_intents (ambit, usuari, ip, ts) VALUES (?, ?, ?, ?)',
        [$ambit, mb_substr($usuari, 0, 64), ll_ip(), time()]
    );
    // Neteja ocasional de files velles (1 de cada 50 intents fallits)
    if (random_int(1, 50) === 1) {
        db_exec('DELETE FROM login_intents WHERE ts < ?', [time() - 86400]);
    }
}

function login_limit_correcte(string $ambit, string $usuari): void {
    db_exec(
        'DELETE FROM login_intents WHERE ambit = ? AND usuari = ?',
        [$ambit, mb_substr($usuari, 0, 64)]
    );
}

// Hash fictici per comprovar la contrasenya encara que l'usuari no
// existeixi: així el temps de resposta no revela quins usuaris hi ha.
function login_hash_fictici(): string {
    static $h = null;
    if ($h === null) $h = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 12]);
    return $h;
}
