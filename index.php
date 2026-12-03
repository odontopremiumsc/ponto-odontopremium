<?php
// =====================================================================
//  ENTRADA ÚNICA DO SISTEMA
//  Uma só tela de login para funcionários e administradores.
//  - Digitou e-mail  -> procura administrador
//  - Digitou CPF     -> procura funcionário e também administrador com esse CPF
//  O sistema confere a senha e manda cada um para a tela certa.
// =====================================================================
require __DIR__ . '/inc/bootstrap.php';
if (!instalado()) redirecionar('instalar.php');

// Sair (encerra tudo: funcionário e administrador)
if (isset($_GET['sair'])) {
    unset($_SESSION['func_id'], $_SESSION['admin_id']);
    session_regenerate_id(true);
    redirecionar('index.php');
}

$erro = '';
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    exigir_csrf();
    $login = trim($_POST['login']);
    $senha = (string)($_POST['senha'] ?? '');
    if (login_bloqueado('login')) {
        $erro = 'Muitas tentativas. Aguarde 15 minutos.';
    } else {
        $admin = null; $func = null;
        if (strpos($login, '@') !== false) {
            $admin = q('SELECT * FROM admins WHERE email = ?', [strtolower($login)])->fetch() ?: null;
        } else {
            $cpf = so_digitos($login);
            if (strlen($cpf) === 11) {
                $admin = q('SELECT * FROM admins WHERE cpf = ?', [$cpf])->fetch() ?: null;
                $func  = q('SELECT * FROM funcionarios WHERE cpf = ?', [$cpf])->fetch() ?: null;
            }
        }
        $adminOk = $admin && password_verify($senha, $admin['senha_hash']);
        $funcOk  = $func && password_verify($senha, $func['senha_hash']);

        if ($adminOk || ($funcOk && (int)$func['ativo'] === 1)) {
            session_regenerate_id(true);
            unset($_SESSION['func_id'], $_SESSION['admin_id']);
            if ($funcOk && (int)$func['ativo'] === 1) $_SESSION['func_id'] = (int)$func['id'];
            if ($adminOk) $_SESSION['admin_id'] = (int)$admin['id'];
            redirecionar($adminOk ? 'admin/index.php' : 'index.php');
        } elseif ($funcOk) {
            // Senha certa, mas o acesso do funcionário ainda não está liberado
            $erro = [
                'pendente' => 'Seu cadastro foi recebido e está aguardando a aprovação da administração.',
                'recusado' => 'Seu cadastro não foi aprovado. Fale com a administração.',
            ][$func['situacao']] ?? 'Seu acesso está desativado. Fale com a administração.';
        } else {
            registrar_falha_login('login');
            $erro = 'CPF/e-mail ou senha incorretos.';
        }
    }
}

$func = funcionario_logado();
// Administrador que não é funcionário vai direto para o painel
if (!$func && admin_logado()) redirecionar('admin/index.php');

if (!$func) {
    topo('Entrar');
    ?>
    <main class="conteudo estreito centro">
      <div class="logo-grande"><img src="assets/icone.svg" alt=""><h1>Odonto Premium</h1><p>Ponto eletrônico</p></div>
      <?php mostrar_flash(); if ($erro): ?><div class="alerta erro"><?= e($erro) ?></div><?php endif; ?>
      <form method="post" class="painel form">
        <?= csrf_field() ?>
        <h2>Entrar</h2>
        <label>CPF ou e-mail<input name="login" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="000.000.000-00" required value="<?= e($login) ?>"></label>
        <label>Senha<input name="senha" type="password" autocomplete="current-password" required></label>
        <button class="btn grande">Entrar</button>
        <p class="legenda centro">Funcionário: entre com seu CPF. Administração: CPF ou e-mail.</p>
      </form>
      <div class="criar-conta">
        <span>Ainda não tem conta?</span>
        <a class="btn sec grande" href="cadastro.php">Criar conta</a>
      </div>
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
  <nav><?php if (admin_logado()): ?><a href="admin/index.php">Painel</a><?php endif; ?><a href="meu-espelho.php">Meu espelho</a><a href="?sair=1" class="sair">Sair</a></nav>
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
