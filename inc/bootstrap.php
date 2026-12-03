<?php
// Carregado por todas as páginas.
$GLOBALS['CFG'] = require __DIR__ . '/../config.php';
date_default_timezone_set($GLOBALS['CFG']['timezone']);
mb_internal_encoding('UTF-8');

function cfg($k) { return $GLOBALS['CFG'][$k] ?? null; }

function is_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
}

function instalado() { return file_exists(__DIR__ . '/../data/instalado.lock'); }

// ---------------- Sessão ----------------
if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
    $dur = (int)cfg('sessao_dias') * 86400;
    // Sessões numa pasta própria (protegida em data/). Muitas hospedagens apagam a pasta
    // de sessões padrão a cada ~24 min, o que derrubava o login do funcionário durante o dia.
    $dirSessoes = __DIR__ . '/../data/sessoes';
    if (!is_dir($dirSessoes)) @mkdir($dirSessoes, 0700, true);
    if (is_dir($dirSessoes) && is_writable($dirSessoes)) {
        session_save_path($dirSessoes);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '1000');
    }
    ini_set('session.gc_maxlifetime', (string)$dur);
    ini_set('session.use_strict_mode', '1');
    session_name('pontoop');
    session_set_cookie_params([
        'lifetime' => $dur, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => is_https(),
    ]);
    session_start();
}

// ---------------- Banco ----------------
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = cfg('db');
    if ($c['driver'] === 'mysql') {
        $pdo = new PDO("mysql:host={$c['mysql_host']};dbname={$c['mysql_db']};charset=utf8mb4",
            $c['mysql_user'], $c['mysql_pass']);
    } else {
        $pdo = new PDO('sqlite:' . $c['sqlite_path']);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}
function q($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; }

// ---------------- Utilidades ----------------
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function agora() { return date('Y-m-d H:i:s'); }
function hoje() { return date('Y-m-d'); }
function redirecionar($url) { header('Location: ' . $url); exit; }

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_ok($t) { return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t); }
function exigir_csrf() {
    if (!csrf_ok($_POST['csrf'] ?? null)) { http_response_code(400); exit('Sessão expirada. Volte e tente novamente.'); }
}

function flash($msg = null, $tipo = 'ok') {
    if ($msg !== null) { $_SESSION['flash'][] = [$tipo, $msg]; return null; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}

function so_digitos($s) { return preg_replace('/\D+/', '', (string)$s); }
function fmt_cpf($c) {
    $c = so_digitos($c);
    return strlen($c) === 11 ? substr($c,0,3).'.'.substr($c,3,3).'.'.substr($c,6,3).'-'.substr($c,9,2) : $c;
}
function fmt_tel($t) {
    $t = so_digitos($t);
    if (strlen($t) === 11) return '(' . substr($t, 0, 2) . ') ' . substr($t, 2, 5) . '-' . substr($t, 7);
    if (strlen($t) === 10) return '(' . substr($t, 0, 2) . ') ' . substr($t, 2, 4) . '-' . substr($t, 6);
    return $t;
}
function cpf_valido($c) {
    $c = so_digitos($c);
    if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) return false;
    for ($t = 9; $t < 11; $t++) {
        $s = 0;
        for ($i = 0; $i < $t; $i++) $s += (int)$c[$i] * (($t + 1) - $i);
        $d = ((10 * $s) % 11) % 10;
        if ((int)$c[$t] !== $d) return false;
    }
    return true;
}

// minutos -> "08:30" / "-01:15" / "+00:40"
function fmt_min($m, $sinal = false) {
    if ($m === null) return '—';
    $m = (int)$m; $neg = $m < 0; $a = abs($m);
    $s = sprintf('%02d:%02d', intdiv($a, 60), $a % 60);
    if ($neg) return '-' . $s;
    return ($sinal && $m > 0) ? '+' . $s : $s;
}
// "08:30" ou "8,5" -> minutos
function hhmm_para_min($s) {
    $s = trim((string)$s);
    if ($s === '') return 0;
    $neg = false;
    if ($s[0] === '-') { $neg = true; $s = substr($s, 1); }
    if (preg_match('/^(\d{1,3}):(\d{1,2})$/', $s, $m)) $v = (int)$m[1] * 60 + (int)$m[2];
    else $v = (int)round((float)str_replace(',', '.', $s) * 60);
    return $neg ? -$v : $v;
}
function fmt_data($d) { return $d ? date('d/m/Y', strtotime($d)) : ''; }
function fmt_hora($d) { return $d ? date('H:i:s', strtotime($d)) : ''; }
function fmt_dist($m) {
    if ($m === null) return '—';
    return $m >= 1000 ? number_format($m / 1000, 1, ',', '.') . ' km' : round($m) . ' m';
}
function fmt_reais($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }

function distancia_m($lat1, $lng1, $lat2, $lng2) {
    $R = 6371000;
    $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat/2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng/2) ** 2;
    return 2 * $R * asin(min(1, sqrt($a)));
}

function dias_semana() { return ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom']; }
function nome_mes($m) {
    return ['', 'Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'][(int)$m];
}

// ---------------- Autenticação ----------------
function funcionario_logado() {
    if (empty($_SESSION['func_id'])) return null;
    $f = q('SELECT * FROM funcionarios WHERE id = ? AND ativo = 1', [$_SESSION['func_id']])->fetch();
    return $f ?: null;
}
function admin_logado() {
    static $cache = null;
    if (empty($_SESSION['admin_id'])) return null;
    if ($cache && (int)$cache['id'] === (int)$_SESSION['admin_id']) return $cache;
    $a = q('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin_id']])->fetch();
    return $cache = ($a ?: null);
}
function exigir_admin() {
    if (!instalado()) redirecionar('../instalar.php');
    $a = admin_logado();
    if (!$a) redirecionar('../index.php');
    return $a;
}
// Somente o administrador principal (dono) pode gerenciar outros administradores
function e_principal($a) { return ($a['papel'] ?? 'principal') === 'principal'; }
function exigir_principal() {
    $a = exigir_admin();
    if (!e_principal($a)) { flash('Somente o administrador principal pode acessar essa página.', 'erro'); redirecionar('index.php'); }
    return $a;
}
function nome_papel($p) { return $p === 'gerente' ? 'Gerente' : 'Principal'; }
function pendentes_aprovacao() {
    return (int)q("SELECT COUNT(*) FROM funcionarios WHERE situacao = 'pendente'")->fetchColumn();
}

// Salva uma foto (data URL JPEG) redimensionada, sem metadados. Retorna o caminho relativo ou null.
function salvar_foto_dataurl($dataUrl, $subpasta, $prefixo, $lado = 480) {
    if (!is_string($dataUrl) || strpos($dataUrl, 'data:image/jpeg;base64,') !== 0) return null;
    $bin = base64_decode(substr($dataUrl, 23), true);
    if ($bin === false || strlen($bin) < 2000 || strlen($bin) > 6000000) return null;
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) return null;
    if (function_exists('imagecreatefromstring') && ($img = @imagecreatefromstring($bin))) {
        $w = imagesx($img); $h = imagesy($img); $l = min($w, $h); $t = min($lado, $l);
        $nova = imagecreatetruecolor($t, $t);
        imagecopyresampled($nova, $img, 0, 0, (int)(($w - $l) / 2), (int)(($h - $l) / 2), $t, $t, $l, $l);
        ob_start(); imagejpeg($nova, null, 82); $bin = ob_get_clean();
        imagedestroy($img); imagedestroy($nova);
    }
    $dir = cfg('pasta_fotos') . '/' . $subpasta;
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) return null;
    $rel = $subpasta . '/' . $prefixo . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    return file_put_contents(cfg('pasta_fotos') . '/' . $rel, $bin) !== false ? $rel : null;
}

// Atualiza o banco de versões anteriores (adiciona colunas novas). Roda uma vez só.
function atualizar_banco() {
    $lock = __DIR__ . '/../data/banco_v3.lock';
    if (file_exists($lock)) return;
    $colunas = [
        'funcionarios' => ["situacao VARCHAR(12) NOT NULL DEFAULT 'ativo'", 'telefone VARCHAR(20) NULL', 'email VARCHAR(160) NULL',
            'nascimento DATE NULL', 'foto_ref VARCHAR(255) NULL', "origem_cadastro VARCHAR(10) NOT NULL DEFAULT 'admin'",
            'aprovado_em DATETIME NULL', 'aprovado_por INT NULL', 'motivo_recusa VARCHAR(255) NULL'],
        'admins' => ["papel VARCHAR(12) NOT NULL DEFAULT 'principal'", 'cpf VARCHAR(11) NULL'],
    ];
    foreach ($colunas as $tabela => $lista) {
        foreach ($lista as $def) {
            $col = strtok($def, ' ');
            try { db()->query("SELECT $col FROM $tabela LIMIT 1"); }
            catch (PDOException $ex) { db()->exec("ALTER TABLE $tabela ADD COLUMN $def"); }
        }
    }
    q("UPDATE funcionarios SET situacao = 'desligado' WHERE ativo = 0 AND situacao = 'ativo'");
    @file_put_contents($lock, agora());
}
// Proteção simples contra tentativa de senha por força bruta
function login_bloqueado($chave) {
    $t = $_SESSION['falhas'][$chave] ?? [];
    $t = array_filter($t, function ($x) { return $x > time() - 900; });
    $_SESSION['falhas'][$chave] = $t;
    return count($t) >= 5;
}
function registrar_falha_login($chave) { $_SESSION['falhas'][$chave][] = time(); sleep(1); }

// Próximo tipo de marcação, conforme quantas já foram feitas no dia
function rotulo_marcacao($n) {
    if ($n === 0) return 'Entrada';
    if ($n === 1) return 'Saída';
    if ($n === 2) return 'Volta do intervalo';
    if ($n === 3) return 'Saída';
    return $n % 2 === 0 ? 'Entrada (extra)' : 'Saída';
}

require __DIR__ . '/calc.php';
require __DIR__ . '/layout.php';

if (instalado()) atualizar_banco();
