<?php
// Entrega fotos somente para administradores logados:
//   foto.php?id=123   -> selfie da marcação 123
//   foto.php?func=45  -> selfie de referência (cadastro) do funcionário 45
require __DIR__ . '/../inc/bootstrap.php';
if (!admin_logado()) { http_response_code(403); exit; }
if (isset($_GET['func'])) {
    $rel = q('SELECT foto_ref FROM funcionarios WHERE id = ?', [(int)$_GET['func']])->fetchColumn();
} else {
    $rel = q('SELECT foto FROM marcacoes WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetchColumn();
}
if (!$rel) { http_response_code(404); exit; }
$base = realpath(cfg('pasta_fotos'));
$arq = realpath(cfg('pasta_fotos') . '/' . $rel);
if (!$arq || !$base || strpos($arq, $base) !== 0) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
header('Content-Length: ' . filesize($arq));
readfile($arq);
