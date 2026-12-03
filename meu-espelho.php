<?php
require __DIR__ . '/inc/bootstrap.php';
$func = funcionario_logado();
if (!$func) redirecionar('index.php');

[$ano, $mes] = array_map('intval', explode('-', preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? '') ? $_GET['mes'] : date('Y-m')));
$rel = relatorio_mes($func, $ano, $mes);
$prev = date('Y-m', strtotime(sprintf('%04d-%02d-01 -1 month', $ano, $mes)));
$prox = date('Y-m', strtotime(sprintf('%04d-%02d-01 +1 month', $ano, $mes)));

topo('Meu espelho de ponto');
?>
<header class="barra">
  <div class="marca"><img src="assets/icone.svg" alt=""><span>Odonto Premium <small>Ponto</small></span></div>
  <nav><?php if (admin_logado()): ?><a href="admin/index.php">Painel</a><?php endif; ?><a href="index.php">Bater ponto</a><a href="index.php?sair=1" class="sair">Sair</a></nav>
</header>
<main class="conteudo">
  <h1>Meu espelho de ponto</h1>
  <div class="navmes">
    <a class="btn sec" href="?mes=<?= $prev ?>">‹</a>
    <b><?= nome_mes($mes) ?> de <?= $ano ?></b>
    <a class="btn sec" href="?mes=<?= $prox ?>">›</a>
  </div>
  <?php render_espelho($func, $rel); ?>
</main>
<?php rodape();
