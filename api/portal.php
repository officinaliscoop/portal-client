<?php
// ============================================================
//  api/portal.php
//  Endpoints del portal client:
//    portal_login    → autenticació amb clients.id + password
//    portal_me       → comprova sessió (client o admin/tecnic)
//    portal_logout   → tanca sessió client
//    portal_data     → dades del client: nom, tasques, enllaços
//    portal_tasques  → GET/PUT/PATCH temes (semàfor + títol + descripció + cos ric)
//                      PUT   = llista sencera (afegir, eliminar, reordenar)
//                      PATCH = camps d'UN sol tema, fusionats al servidor
//    portal_enllacos → GET/PUT enllaços (botons; escriptura només admin/tecnic)
//
//    portal_bossa    → GET/PUT bossa d'hores (configuració només admin)
//    portal_projectes→ llista de projectes per al selector de la bossa (admin)
//
//  DOBLE ACCÉS:
//    - El client accedeix amb sessió 'portal_client' (només el seu).
//    - Un membre de l'equip (sessió 'user', rol admin/tecnic; vegeu
//      api/admin.php) pot llegir/editar qualsevol client passant ?client=ID.
//
//  El login limita els intents fallits (api/login_limit.php) i comprova
//  sempre un hash, encara que el client no existeixi.
// ============================================================

require_once __DIR__ . '/login_limit.php';

// Responsables assignables als temes: els membres actius de l'equip.
function portal_responsables(): array {
    static $r = null;
    if ($r === null) {
        $r = db_query(
            "SELECT id, nom, color FROM usuaris
             WHERE actiu = 1 AND rol IN ('admin','tecnic') ORDER BY nom"
        );
    }
    return $r;
}

// ── Sessió client ─────────────────────────────────────────────
function session_client(): ?array {
    session_start_secure();
    return $_SESSION['portal_client'] ?? null;
}

// Sessió de l'equip (admin/tecnic) si n'hi ha
function session_equip(): ?array {
    session_start_secure();
    return $_SESSION['user'] ?? null;
}

// Retorna ['client_id'=>..., 'es_admin'=>bool] o talla amb 401/403.
// - Client loguejat: opera sobre el seu propi id.
// - Admin/tecnic de l'equip: pot operar sobre ?client=ID.
function resolve_portal_actor(): array {
    $c = session_client();
    if ($c) {
        return ['client_id' => $c['id'], 'es_admin' => false, 'nom' => $c['nom'] ?? $c['id']];
    }
    $u = session_equip();
    if ($u && in_array($u['rol'], ['admin', 'tecnic'], true)) {
        $cid = trim($_GET['client'] ?? '');
        if (!$cid) {
            http_response_code(400);
            die(json_encode(['error' => 'Falta paràmetre client']));
        }
        $exists = db_row('SELECT id, nom FROM clients WHERE id = ?', [$cid]);
        if (!$exists) {
            http_response_code(404);
            die(json_encode(['error' => 'Client no trobat']));
        }
        return ['client_id' => $cid, 'es_admin' => true, 'nom' => $exists['nom']];
    }
    http_response_code(401);
    die(json_encode(['error' => 'No autenticat']));
}

// ── Login portal ──────────────────────────────────────────────
function handle_portal_login(): void {
    $data = json_decode(file_get_contents('php://input'), true);
    $id   = trim($data['user'] ?? '');
    $pass = $data['pass'] ?? '';

    if (!$id || !$pass) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Camps obligatoris']);
        return;
    }

    // Massa intents fallits recents → 429 sense mirar la contrasenya
    if (login_limit_bloquejat('portal', $id)) {
        login_limit_respon_429();
    }

    $client = db_row('SELECT id, nom, municipi, password_hash FROM clients WHERE id = ?', [$id]);

    // Es comprova sempre un hash (el fictici si el client no existeix)
    // perquè el temps de resposta no reveli quins identificadors hi ha.
    $hash = $client ? (string) $client['password_hash'] : login_hash_fictici();
    $ok   = password_verify($pass, $hash) && $client;

    if (!$ok) {
        login_limit_fallit('portal', $id);
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Usuari o contrasenya incorrectes']);
        return;
    }

    login_limit_correcte('portal', $id);

    session_start_secure();
    session_regenerate_id(true);
    $_SESSION['portal_client'] = [
        'id'       => $client['id'],
        'nom'      => $client['nom'],
        'municipi' => $client['municipi'] ?? '',
        'rol'      => 'client',
    ];

    echo json_encode(['ok' => true, 'client' => $_SESSION['portal_client']]);
}

function handle_portal_logout(): void {
    session_start_secure();
    unset($_SESSION['portal_client']);
    echo json_encode(['ok' => true]);
}

// Retorna l'estat de sessió. Distingeix client loguejat d'admin que
// navega un portal concret (mode edició).
function handle_portal_me(): void {
    $c = session_client();
    if ($c) {
        echo json_encode(['ok' => true, 'mode' => 'client', 'client' => $c]);
        return;
    }
    $u = session_equip();
    if ($u && in_array($u['rol'], ['admin', 'tecnic'], true)) {
        $cid = trim($_GET['client'] ?? '');
        $info = $cid ? db_row('SELECT id, nom, municipi FROM clients WHERE id = ?', [$cid]) : null;
        echo json_encode([
            'ok'     => true,
            'mode'   => 'admin',
            'user'   => ['id' => $u['id'], 'nom' => $u['nom'], 'rol' => $u['rol']],
            'client' => $info ?: null,
        ]);
        return;
    }
    echo json_encode(['ok' => false]);
}

// ── Dades del portal ──────────────────────────────────────────
function handle_portal_data(): void {
    $actor = resolve_portal_actor();

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(['error' => 'Mètode no permès']);
        return;
    }

    $c = db_row('SELECT id, nom, municipi, tasques, enllacos, logos, hores_bossa FROM clients WHERE id = ?', [$actor['client_id']]);
    if (!$c) {
        http_response_code(404);
        echo json_encode(['error' => 'Client no trobat']);
        return;
    }

    $bossaCfg = $c['hores_bossa'] ? json_decode($c['hores_bossa'], true) : null;

    echo json_encode([
        'mode'     => $actor['es_admin'] ? 'admin' : 'client',
        'client'   => ['id' => $c['id'], 'nom' => $c['nom'], 'municipi' => $c['municipi']],
        'tasques'  => $c['tasques']  ? json_decode($c['tasques'],  true) : [],
        'enllacos' => $c['enllacos'] ? json_decode($c['enllacos'], true) : [],
        'logos'    => $c['logos']    ? json_decode($c['logos'],    true) : [],
        'bossa'    => compute_bossa($bossaCfg),
        'responsables' => portal_responsables(),
    ]);
}

// ── Bossa d'hores ─────────────────────────────────────────────
// Calcula el balance a partir de la config i els fitxatges reals.
// config: { actiu, projectes:[ids], hores_mensuals, reset_data }
//
// Saldo acumulat = hores_mensuals * mesos_transcorreguts - hores_imputades
//   (des de reset_data fins avui, comptant els projectes triats)
// Mes actual = hores imputades dins el mes en curs.
function compute_bossa(?array $cfg): ?array {
    if (!$cfg || empty($cfg['actiu'])) return null;

    $projs = array_values(array_filter((array)($cfg['projectes'] ?? [])));
    $hpm   = (float)($cfg['hores_mensuals'] ?? 0);
    $reset = $cfg['reset_data'] ?? null;
    $ini   = (float)($cfg['saldo_inicial'] ?? 0);

    $base = [
        'actiu'          => true,
        'hores_mensuals' => $hpm,
        'reset_data'     => $reset,
        'saldo_inicial'  => $ini,
        'projectes'      => $projs,
        'hores_mes'      => 0.0,   // imputades aquest mes
        'hores_total'    => 0.0,   // imputades des del reset
        'saldo'          => $ini,  // + a favor / - excedit
        'mesos'          => 0,
        'mesos_detall'   => [],    // desglossament mes a mes
    ];

    if (!$projs || $hpm <= 0 || !$reset) return $base;

    $allIds = array_values(array_unique($projs));

    $ph = implode(',', array_fill(0, count($allIds), '?'));

    // Total des del reset
    $rowTot = db_row(
        "SELECT COALESCE(SUM(h_productives + h_reproductives),0) AS h
         FROM fitxatges WHERE projecte_id IN ($ph) AND data >= ?",
        array_merge($allIds, [$reset])
    );
    $base['hores_total'] = round((float)$rowTot['h'], 2);

    // Mes en curs
    $iniMes = date('Y-m-01');
    $rowMes = db_row(
        "SELECT COALESCE(SUM(h_productives + h_reproductives),0) AS h
         FROM fitxatges WHERE projecte_id IN ($ph) AND data >= ?",
        array_merge($allIds, [$iniMes])
    );
    $base['hores_mes'] = round((float)$rowMes['h'], 2);

    // Mesos transcorreguts des del reset (inclou el mes en curs)
    $d0 = new DateTime($reset);
    $d1 = new DateTime(date('Y-m-d'));
    $mesos = ($d1->format('Y') - $d0->format('Y')) * 12 + ($d1->format('n') - $d0->format('n')) + 1;
    if ($mesos < 1) $mesos = 1;
    $base['mesos'] = $mesos;

    $base['saldo'] = round($ini + $hpm * $mesos - $base['hores_total'], 2);

    // ── Desglossament mes a mes ───────────────────────────────
    // Hores imputades agrupades per mes (YYYY-MM) des del reset.
    $rowsMes = db_query(
        "SELECT DATE_FORMAT(data,'%Y-%m') AS ym,
                COALESCE(SUM(h_productives + h_reproductives),0) AS h
         FROM fitxatges
         WHERE projecte_id IN ($ph) AND data >= ?
         GROUP BY ym",
        array_merge($allIds, [$reset])
    );
    $perMes = [];
    foreach ($rowsMes as $r) $perMes[$r['ym']] = round((float)$r['h'], 2);

    // Fitxatges individuals (per al desplegable del resum per mes).
    $rowsFitx = db_query(
        "SELECT DATE_FORMAT(f.data,'%Y-%m') AS ym, f.data,
                (f.h_productives + f.h_reproductives) AS h,
                f.comentari, COALESCE(u.nom, f.usuari_id) AS persona,
                f.projecte_id, COALESCE(p.nom, f.projecte_id) AS projecte_nom
         FROM fitxatges f
         LEFT JOIN usuaris u ON u.id = f.usuari_id
         LEFT JOIN projectes p ON p.id = f.projecte_id
         WHERE f.projecte_id IN ($ph) AND f.data >= ?
           AND (f.h_productives + f.h_reproductives) > 0
         ORDER BY f.data ASC, f.id ASC",
        array_merge($allIds, [$reset])
    );
    $fitxMes = [];
    foreach ($rowsFitx as $r) {
        $fitxMes[$r['ym']][] = [
            'data'      => $r['data'],
            'hores'     => round((float)$r['h'], 2),
            'comentari' => $r['comentari'] ?? '',
            'persona'   => $r['persona'] ?? '',
            'projecte'  => $r['projecte_nom'] ?? '',
            'projecte_id' => $r['projecte_id'] ?? '',
        ];
    }

    // Recorre tots els mesos del període (reset → mes actual) en ordre.
    $detall = [];
    $acum   = $ini;                       // saldo acumulat arrossegat
    $cur    = new DateTime($d0->format('Y-m-01'));
    $fi     = new DateTime($d1->format('Y-m-01'));
    while ($cur <= $fi) {
        $ym     = $cur->format('Y-m');
        $fetes  = $perMes[$ym] ?? 0.0;
        $balanc = round($hpm - $fetes, 2);  // + estalvi / - excés del mes
        $acum   = round($acum + $balanc, 2);
        $detall[] = [
            'ym'        => $ym,
            'fetes'     => $fetes,
            'balanc'    => $balanc,
            'bossa'     => $acum,
            'fitxatges' => $fitxMes[$ym] ?? [],
        ];
        $cur->modify('+1 month');
    }
    $base['mesos_detall'] = $detall;

    return $base;
}

// GET → config + càlcul; PUT (admin) → desa config
function handle_portal_bossa(): void {
    $actor  = resolve_portal_actor();
    $method = $_SERVER['REQUEST_METHOD'];
    $cid    = $actor['client_id'];

    if ($method === 'GET') {
        $row = db_row('SELECT hores_bossa FROM clients WHERE id = ?', [$cid]);
        $cfg = $row && $row['hores_bossa'] ? json_decode($row['hores_bossa'], true) : null;
        echo json_encode([
            'config' => $cfg,
            'bossa'  => compute_bossa($cfg),
        ]);
        return;
    }

    if ($method === 'PUT') {
        if (!$actor['es_admin']) {
            http_response_code(403);
            echo json_encode(['error' => 'Només administradors']);
            return;
        }
        $d = json_decode(file_get_contents('php://input'), true);
        $cfg = [
            'actiu'          => !empty($d['actiu']),
            'projectes'      => array_values(array_filter(array_map('strval', (array)($d['projectes'] ?? [])))),
            'hores_mensuals' => (float)($d['hores_mensuals'] ?? 0),
            'saldo_inicial'  => (float)($d['saldo_inicial'] ?? 0),
            'reset_data'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['reset_data'] ?? '') ? $d['reset_data'] : null,
        ];
        db_exec('UPDATE clients SET hores_bossa = ? WHERE id = ?',
            [json_encode($cfg, JSON_UNESCAPED_UNICODE), $cid]);
        echo json_encode(['ok' => true, 'config' => $cfg, 'bossa' => compute_bossa($cfg)]);
        return;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Mètode no permès']);
}

// Llista de projectes disponibles (només admin) per al selector de la bossa
function handle_portal_projectes(): void {
    $actor = resolve_portal_actor();
    if (!$actor['es_admin']) {
        http_response_code(403);
        echo json_encode(['error' => 'Només administradors']);
        return;
    }
    $rows = db_query(
        "SELECT id, nom, estat FROM projectes ORDER BY id DESC"
    );
    echo json_encode($rows);
}

// ── Sanejament del cos ric (contenteditable) ──────────────────
// Whitelist: ul ol li b strong i em br p span div font(→span)
// Conserva només 'color' (style o atribut font color). Elimina la resta.
function sanitize_rich_html(string $html): string {
    if (trim($html) === '') return '';
    if (strlen($html) > 60000) $html = substr($html, 0, 60000);

    $allowed = ['ul','ol','li','b','strong','i','em','br','p','span','div','font'];

    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $root = $dom->getElementById('__root');
    if (!$root) return '';

    $safeColor = function(string $v): ?string {
        if (preg_match('/(#[0-9a-fA-F]{3,6}|rgba?\([0-9,\s\.]+\)|[a-zA-Z]{3,20})/', $v, $m)) return $m[1];
        return null;
    };

    $walker = function(DOMNode $node) use (&$walker, $allowed, $dom, $safeColor) {
        $children = iterator_to_array($node->childNodes);
        foreach ($children as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->nodeName);
                if (!in_array($tag, $allowed, true)) {
                    $text = $dom->createTextNode($child->textContent);
                    $node->replaceChild($text, $child);
                    continue;
                }
                // <font color="x"> → <span style="color:x">
                if ($tag === 'font') {
                    $col = $child->getAttribute('color') ?: null;
                    $span = $dom->createElement('span');
                    while ($child->firstChild) $span->appendChild($child->firstChild);
                    if ($col && ($c = $safeColor($col))) $span->setAttribute('style', 'color:' . $c);
                    $node->replaceChild($span, $child);
                    $walker($span);
                    continue;
                }
                // Neteja atributs: conserva només color (via style) en qualsevol tag
                if ($child->hasAttributes()) {
                    $attrs = iterator_to_array($child->attributes);
                    foreach ($attrs as $attr) {
                        $an = strtolower($attr->name);
                        if ($an === 'style' && preg_match('/color\s*:\s*([^;]+)/i', $attr->value, $mm) && ($c = $safeColor($mm[1]))) {
                            $child->setAttribute('style', 'color:' . $c);
                        } else {
                            $child->removeAttribute($attr->name);
                        }
                    }
                }
                $walker($child);
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
            }
        }
    };
    $walker($root);

    $out = '';
    foreach (iterator_to_array($root->childNodes) as $child) {
        $out .= $dom->saveHTML($child);
    }
    return trim($out);
}

// ── Tasques (acta viva) ───────────────────────────────────────
//  Estructura: [{ id, estat:'verd'|'ambar'|'roig', titol, descripcio,
//                 cos(html), responsable, fet, autor, ordre, ts }]

// Sanejament d'un tema. Compartit per PUT (llista sencera) i PATCH (un tema),
// perquè totes dues vies desin exactament el mateix format.
function clean_tema(array $t, int $fallbackOrdre): array {
    $estats       = ['verd','ambar','roig'];
    $resps_valids = array_column(portal_responsables(), 'id');

    $id = preg_replace('/[^a-z0-9_\-]/i', '', (string)($t['id'] ?? ''));
    if ($id === '') $id = 't' . bin2hex(random_bytes(5));

    return [
        'id'         => $id,
        'estat'      => in_array($t['estat'] ?? '', $estats, true) ? $t['estat'] : 'ambar',
        'titol'      => trim(mb_substr((string)($t['titol'] ?? ''), 0, 200)),
        'descripcio' => trim(mb_substr((string)($t['descripcio'] ?? ''), 0, 500)),
        'cos'        => sanitize_rich_html((string)($t['cos'] ?? '')),
        'responsable'=> in_array($t['responsable'] ?? '', $resps_valids, true) ? $t['responsable'] : '',
        'fet'        => !empty($t['fet']),
        'autor'      => in_array($t['autor'] ?? '', ['client','admin'], true) ? $t['autor'] : 'admin',
        'ordre'      => (int)($t['ordre'] ?? $fallbackOrdre),
        'ts'         => (string)($t['ts'] ?? date('c')),
    ];
}

function handle_portal_tasques(): void {
    $actor  = resolve_portal_actor();
    $method = $_SERVER['REQUEST_METHOD'];
    $cid    = $actor['client_id'];

    if ($method === 'GET') {
        $row = db_row('SELECT tasques FROM clients WHERE id = ?', [$cid]);
        echo json_encode($row && $row['tasques'] ? json_decode($row['tasques'], true) : []);
        return;
    }

    // PUT → substitueix la llista sencera. Només per a operacions
    // estructurals (afegir, eliminar, reordenar).
    if ($method === 'PUT') {
        $data = json_decode(file_get_contents('php://input'), true);
        $list = $data['tasques'] ?? null;
        if (!is_array($list)) {
            http_response_code(400);
            echo json_encode(['error' => 'tasques ha de ser un array']);
            return;
        }

        $clean = [];
        foreach ($list as $i => $t) {
            if (!is_array($t)) continue;
            $clean[] = clean_tema($t, (int)$i);
        }

        db_exec('UPDATE clients SET tasques = ? WHERE id = ?',
            [json_encode($clean, JSON_UNESCAPED_UNICODE), $cid]);
        echo json_encode(['ok' => true, 'tasques' => $clean]);
        return;
    }

    // PATCH → { id, fields:{ titol?, descripcio?, cos?, estat?, responsable?, fet? } }
    // Llegeix la llista ACTUAL de la BD (bloquejada amb FOR UPDATE), modifica
    // només aquest tema i la torna a desar. Així dues persones editant temes
    // diferents alhora no es trepitgen els canvis.
    if ($method === 'PATCH') {
        $data   = json_decode(file_get_contents('php://input'), true);
        $temaId = preg_replace('/[^a-z0-9_\-]/i', '', (string)($data['id'] ?? ''));
        $fields = $data['fields'] ?? null;
        if ($temaId === '' || !is_array($fields)) {
            http_response_code(400);
            echo json_encode(['error' => 'Cal id i fields']);
            return;
        }

        $editables = ['titol','descripcio','cos','estat','responsable','fet'];

        $result = db_transaction(function() use ($cid, $temaId, $fields, $editables) {
            $row  = db_row('SELECT tasques FROM clients WHERE id = ? FOR UPDATE', [$cid]);
            $list = ($row && $row['tasques']) ? json_decode($row['tasques'], true) : [];
            if (!is_array($list)) $list = [];

            $found = false;
            foreach ($list as $i => $t) {
                if (!is_array($t) || ($t['id'] ?? '') !== $temaId) continue;
                foreach ($editables as $k) {
                    if (array_key_exists($k, $fields)) $t[$k] = $fields[$k];
                }
                $t['ts']   = date('c');
                $list[$i]  = clean_tema($t, (int)$i);
                $found     = true;
                break;
            }
            if (!$found) return null;

            $list = array_values($list);
            db_exec('UPDATE clients SET tasques = ? WHERE id = ?',
                [json_encode($list, JSON_UNESCAPED_UNICODE), $cid]);
            return $list;
        });

        if ($result === null) {
            http_response_code(404);
            echo json_encode(['error' => 'Tema no trobat']);
            return;
        }
        echo json_encode(['ok' => true, 'tasques' => $result]);
        return;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Mètode no permès']);
}

// ── Enllaços (botons) ─────────────────────────────────────────
//  Estructura: [{ id, nom, url, tipus:'web'|'arxius'|'mapa'|'iot', ordre }]
//  Escriptura: només admin/tecnic.
function handle_portal_enllacos(): void {
    $actor  = resolve_portal_actor();
    $method = $_SERVER['REQUEST_METHOD'];
    $cid    = $actor['client_id'];

    if ($method === 'GET') {
        $row = db_row('SELECT enllacos FROM clients WHERE id = ?', [$cid]);
        echo json_encode($row && $row['enllacos'] ? json_decode($row['enllacos'], true) : []);
        return;
    }

    if ($method === 'PUT') {
        if (!$actor['es_admin']) {
            http_response_code(403);
            echo json_encode(['error' => 'Només administradors poden editar enllaços']);
            return;
        }
        $data = json_decode(file_get_contents('php://input'), true);
        $list = $data['enllacos'] ?? null;
        if (!is_array($list)) {
            http_response_code(400);
            echo json_encode(['error' => 'enllacos ha de ser un array']);
            return;
        }

        $tipus = ['web','arxius','mapa','iot'];
        $clean = [];
        foreach ($list as $i => $e) {
            $url = trim((string)($e['url'] ?? ''));
            if ($url === '') continue;
            if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
            $clean[] = [
                'id'    => preg_replace('/[^a-z0-9_\-]/i', '', (string)($e['id'] ?? 'e'.bin2hex(random_bytes(4)))),
                'nom'   => trim(mb_substr((string)($e['nom'] ?? ''), 0, 80)) ?: 'Enllaç',
                'url'   => mb_substr($url, 0, 500),
                'tipus' => in_array($e['tipus'] ?? '', $tipus, true) ? $e['tipus'] : 'web',
                'ordre' => (int)($e['ordre'] ?? $i),
            ];
        }

        db_exec('UPDATE clients SET enllacos = ? WHERE id = ?',
            [json_encode($clean, JSON_UNESCAPED_UNICODE), $cid]);
        echo json_encode(['ok' => true, 'enllacos' => $clean]);
        return;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Mètode no permès']);
}
