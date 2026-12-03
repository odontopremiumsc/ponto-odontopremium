<?php
require __DIR__ . '/inc/bootstrap.php';
if (!instalado()) redirecionar('instalar.php');

// Sair
if (isset($_GET['sair'])) { unset($_SESSION['func_id']); redirecionar('index.php'); }

// Login
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cpf'])) {
    exigir_csrf();
    $cpf = so_digitos($_POST['cpf']);
    if (login_bloqueado('func')) {
        $erro = 'Muitas tentativas. Aguarde 15 minutos.';
    } else {
        $f = q('SELECT * FROM funcionarios WHERE cpf = ? AND ativo = 1', [$cpf])->fetch();
        if ($f && password_verify($_POST['senha'] ?? '', $f['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION['func_id'] = (int)$f['id'];
            redirecionar('index.php');
        }
        registrar_falha_login('func');
        $erro = 'CPF ou senha incorretos.';
    }
}

$func = funcionario_logado();
if (!$func) {
    topo('Entrar');
    ?>
    <main class="conteudo estreito centro">
      <div class="logo-grande"><img src="assets/icone.svg" alt=""><h1>Odonto Premium</h1><p>Registro de ponto</p></div>
      <?php if ($erro): ?><div class="alerta erro"><?= e($erro) ?></div><?php endif; ?>
      <form method="post" class="painel form">
        <?= csrf_field() ?>
        <label>CPF<input name="cpf" inputmode="numeric" autocomplete="username" placeholder="000.000.000-00" required></label>
        <label>Senha<input name="senha" type="password" inputmode="numeric" autocomplete="current-password" required></label>
        <button class="btn grande">Entrar</button>
      </form>
      <p class="legenda centro">Esqueceu a senha? Fale com a administração.</p>
    </main>
    <?php
    rodape(); exit;
}

// ----- Funcionário logado -----
$hojeLista = marcacoes_validas($func['id'], hoje(), hoje());
$proximo = rotulo_marcacao(count($hojeLista));
$clinicas = q('SELECT id, nome, lat, lng, raio_m FROM clinicas WHERE ativa = 1')->fetchAll();
$banco = banco_ate($func, date('Y-m-d', strtotime('-1 day')));

topo('Bater ponto');
?>
<header class="barra">
  <div class="marca"><img src="assets/icone.svg" alt=""><span>Odonto Premium <small>Ponto</small></span></div>
  <nav><a href="meu-espelho.php">Meu espelho</a><a href="?sair=1" class="sair">Sair</a></nav>
</header>
<main class="conteudo estreito">
  <p class="ola">Olá, <b><?= e(explode(' ', $func['nome'])[0]) ?></b></p>
  <div class="relogio"><div id="hora">--:--:--</div><div id="data"></div></div>

  <div class="painel camera">
    <video id="video" autoplay playsinline muted></video>
    <canvas id="canvas" hidden></canvas>
    <div id="cam-msg" class="cam-msg">Abrindo a câmera…</div>
  </div>

  <div id="gps" class="gps carregando">Obtendo sua localização…</div>

  <button id="bater" class="btn grande" disabled>Registrar <?= e($proximo) ?></button>
  <div id="resultado"></div>

  <section class="painel">
    <h2>Hoje</h2>
    <?php if (!$hojeLista): ?>
      <p class="legenda">Nenhuma marcação ainda.</p>
    <?php else: ?>
      <ul class="lista-hoje">
      <?php foreach ($hojeLista as $m): ?>
        <li><span class="hora"><?= substr($m['data_hora'], 11, 5) ?></span> <?= e($m['tipo']) ?> <small><?= e($m['clinica_nome'] ?? '') ?></small></li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p class="banco">Banco de horas até ontem: <b class="<?= $banco >= 0 ? 'pos' : 'neg' ?>"><?= fmt_min($banco, true) ?></b></p>
  </section>
</main>
<script>
window.PONTO = {
  servidorMs: <?= (int)round(microtime(true) * 1000) ?>,
  csrf: <?= json_encode(csrf_token()) ?>,
  clinicas: <?= json_encode(array_map(function ($c) {
      return ['nome' => $c['nome'], 'lat' => (float)$c['lat'], 'lng' => (float)$c['lng'], 'raio' => (int)$c['raio_m']];
  }, $clinicas), JSON_UNESCAPED_UNICODE) ?>,
  folga: <?= (int)cfg('folga_precisao_gps_m') ?>,
  bloquear: <?= cfg('bloquear_fora_do_raio') ? 'true' : 'false' ?>
};
</script>
<script src="assets/app.js?v=1"></script>
<?php rodape();
