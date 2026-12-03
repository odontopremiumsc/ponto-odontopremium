<?php
require __DIR__ . '/../inc/bootstrap.php';
if (!instalado()) redirecionar('../instalar.php');
if (admin_logado()) redirecionar('index.php');

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (login_bloqueado('admin')) {
        $erro = 'Muitas tentativas. Aguarde 15 minutos.';
    } else {
        $a = q('SELECT * FROM admins WHERE email = ?', [strtolower(trim($_POST['email'] ?? ''))])->fetch();
        if ($a && password_verify($_POST['senha'] ?? '', $a['senha_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$a['id'];
            redirecionar('index.php');
        }
        registrar_falha_login('admin');
        $erro = 'E-mail ou senha incorretos.';
    }
}
topo('Administração', '../');
?>
<main class="conteudo estreito">
  <div class="logo-grande"><img src="../assets/icone.svg" alt=""><h1>Administração</h1><p>Ponto · Odonto Premium</p></div>
  <?php mostrar_flash(); if ($erro): ?><div class="alerta erro"><?= e($erro) ?></div><?php endif; ?>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <label>E-mail<input name="email" type="email" autocomplete="username" required></label>
    <label>Senha<input name="senha" type="password" autocomplete="current-password" required></label>
    <button class="btn grande">Entrar</button>
  </form>
</main>
<?php rodape();
