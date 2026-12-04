<?php
// Recebe a marcação do celular: selfie + GPS. O HORÁRIO é sempre o do servidor.
// Avisos do PHP não podem "sujar" a resposta JSON (o celular não entenderia)
ini_set('display_errors', '0');
require __DIR__ . '/../inc/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function falha($msg, $code = 400) {
    if (ob_get_level()) ob_clean();
    http_response_code($code);
    echo json_encode(['ok' => false, 'erro' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
// Qualquer erro inesperado vira uma mensagem clara (e fica registrado no log do servidor)
set_exception_handler(function ($ex) {
    error_log('[ponto] api/marcar.php: ' . $ex->getMessage() . ' em ' . $ex->getFile() . ':' . $ex->getLine());
    falha('Erro no servidor ao registrar. Tente de novo; se continuar, avise a administração.', 500);
});
ob_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') falha('Método inválido.', 405);
$func = funcionario_logado();
if (!$func) falha('Sua sessão expirou. Entre novamente.', 401);
if (!csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) falha('Sessão expirada. Recarregue a página.', 403);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) falha('Dados inválidos.');

// ---- Localização ----
$lat  = filter_var($in['lat'] ?? null, FILTER_VALIDATE_FLOAT);
$lng  = filter_var($in['lng'] ?? null, FILTER_VALIDATE_FLOAT);
$prec = filter_var($in['precisao'] ?? null, FILTER_VALIDATE_FLOAT);
if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180) {
    falha('Não recebemos sua localização. Ative o GPS e permita o acesso à localização.');
}
$prec = ($prec === false || $prec < 0) ? 9999 : $prec;
if ($prec > (float)cfg('precisao_maxima_m')) {
    falha('O sinal do GPS está fraco (±' . round($prec) . ' m). Vá para perto de uma janela ou porta e tente de novo.');
}

$clinicas = q('SELECT * FROM clinicas WHERE ativa = 1')->fetchAll();
if (!$clinicas) falha('Nenhuma clínica cadastrada. Fale com a administração.');
$melhor = null; $dist = INF;
foreach ($clinicas as $c) {
    $d = distancia_m($lat, $lng, (float)$c['lat'], (float)$c['lng']);
    if ($d < $dist) { $dist = $d; $melhor = $c; }
}
$folga  = min($prec, (float)cfg('folga_precisao_gps_m'));
$dentro = $dist <= ((int)$melhor['raio_m'] + $folga);
if (!$dentro && cfg('bloquear_fora_do_raio')) {
    falha('Você está a ' . fmt_dist($dist) . ' da ' . $melhor['nome'] . '. Para registrar o ponto é preciso estar na clínica.');
}

// ---- Foto ----
$foto = $in['foto'] ?? '';
if (!is_string($foto) || strpos($foto, 'data:image/jpeg;base64,') !== 0) falha('A foto não foi recebida. Permita o uso da câmera.');
$bin = base64_decode(substr($foto, 23), true);
if ($bin === false || strlen($bin) < 2000 || strlen($bin) > 4000000) falha('Foto inválida. Tente novamente.');
$info = @getimagesizefromstring($bin);
if (!$info || $info[2] !== IMAGETYPE_JPEG) falha('Foto inválida. Tente novamente.');

// ---- Evita toque duplo ----
$ultima = q('SELECT data_hora FROM marcacoes WHERE funcionario_id = ? AND invalidada = 0 ORDER BY data_hora DESC LIMIT 1',
    [$func['id']])->fetchColumn();
$min = (int)cfg('intervalo_minimo_entre_marcacoes_min');
if ($ultima && time() - strtotime($ultima) < $min * 60) {
    falha('Você acabou de registrar o ponto (' . substr($ultima, 11, 5) . '). Aguarde um minuto.');
}

// ---- Registro ----
$agora = agora();
$n = (int)q('SELECT COUNT(*) FROM marcacoes WHERE funcionario_id = ? AND invalidada = 0 AND data_hora >= ? AND data_hora <= ?',
    [$func['id'], hoje() . ' 00:00:00', hoje() . ' 23:59:59'])->fetchColumn();
$tipo = rotulo_marcacao($n);

// Salva a foto com carimbo de data/hora/local
$sub = date('Y/m');
$dir = cfg('pasta_fotos') . '/' . $sub;
if (!is_dir($dir) && !mkdir($dir, 0750, true)) falha('Erro ao salvar a foto (pasta). Avise a administração.', 500);
$arquivo = $sub . '/f' . $func['id'] . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.jpg';
$bin = carimbar_foto($bin, [
    $func['nome'],
    date('d/m/Y H:i:s') . ' - ' . $tipo,
    $melhor['nome'] . ' - ' . fmt_dist($dist) . ' (GPS +/-' . round($prec) . 'm)',
]);
if (file_put_contents(cfg('pasta_fotos') . '/' . $arquivo, $bin) === false) falha('Erro ao salvar a foto. Avise a administração.', 500);

$pdo = db();
$pdo->beginTransaction();
try {
    $ant = (string)q('SELECT hash FROM marcacoes ORDER BY id DESC LIMIT 1')->fetchColumn();
    $hash = hash('sha256', $ant . '|' . $func['id'] . '|' . $agora . '|' . $lat . '|' . $lng . '|' . sha1($bin));
    q('INSERT INTO marcacoes (funcionario_id, data_hora, tipo, lat, lng, precisao_m, distancia_m, clinica_id, dentro_raio,
        foto, ip, user_agent, origem, invalidada, hash, criado_em)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0,?,?)', [
        $func['id'], $agora, $tipo, $lat, $lng, round($prec, 1), round($dist, 1), $melhor['id'], $dentro ? 1 : 0,
        $arquivo, $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250), 'app', $hash, $agora,
    ]);
    $id = (int)$pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    @unlink(cfg('pasta_fotos') . '/' . $arquivo);
    falha('Erro ao registrar. Tente novamente.', 500);
}

echo json_encode(['ok' => true, 'comprovante' => [
    'nsr'      => str_pad((string)$id, 9, '0', STR_PAD_LEFT),
    'nome'     => $func['nome'],
    'cpf'      => fmt_cpf($func['cpf']),
    'data'     => date('d/m/Y', strtotime($agora)),
    'hora'     => date('H:i:s', strtotime($agora)),
    'tipo'     => $tipo,
    'clinica'  => $melhor['nome'],
    'distancia'=> fmt_dist($dist),
    'hash'     => substr($hash, 0, 16),
]], JSON_UNESCAPED_UNICODE);

// Escreve nome, data/hora e local na parte de baixo da selfie
function carimbar_foto($bin, $linhas) {
    if (!function_exists('imagecreatefromstring')) return $bin;
    $img = @imagecreatefromstring($bin);
    if (!$img) return $bin;
    $w = imagesx($img); $h = imagesy($img);
    $alt = 16 * count($linhas) + 10;
    $fundo = imagecolorallocatealpha($img, 0, 0, 0, 50);
    imagefilledrectangle($img, 0, $h - $alt, $w, $h, $fundo);
    $branco = imagecolorallocate($img, 255, 255, 255);
    foreach ($linhas as $i => $t) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $t) ?: $t;
        imagestring($img, 3, 6, $h - $alt + 5 + $i * 16, $t, $branco);
    }
    ob_start(); imagejpeg($img, null, 80); $out = ob_get_clean();
    imagedestroy($img);
    return $out ?: $bin;
}
