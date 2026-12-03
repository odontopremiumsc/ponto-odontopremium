<?php
// Entrega a selfie de uma marcação (somente para administradores logados).
require __DIR__ . '/../inc/bootstrap.php';
if (!admin_logado()) { http_response_code(403); exit; }
$m = q('SELECT foto FROM marcacoes WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
if (!$m || !$m['foto']) { http_response_code(404); exit; }
$base = realpath(cfg('pasta_fotos'));
$arq = realpath(cfg('pasta_fotos') . '/' . $m['foto']);
if (!$arq || !$base || strpos($arq, $base) !== 0) { http_response_code(404); exit; }
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
header('Content-Length: ' . filesize($arq));
readfile($arq);
