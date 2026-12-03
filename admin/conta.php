<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (isset($_POST['novo_admin'])) {
        $nome = trim($_POST['nome'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $s = $_POST['senha_admin'] ?? '';
        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($s) < 8) flash('Preencha nome, e-mail e senha com 8+ caracteres.', 'erro');
        elseif (q('SELECT id FROM admins WHERE email = ?', [$email])->fetch()) flash('Este e-mail já é administrador.', 'erro');
        else { q('INSERT INTO admins (nome, email, senha_hash, criado_em) VALUES (?,?,?,?)', [$nome, $email, password_hash($s, PASSWORD_DEFAULT), agora()]); flash('Administrador adicionado.'); }
    } else {
        if (!password_verify($_POST['atual'] ?? '', $admin['senha_hash'])) flash('Senha atual incorreta.', 'erro');
        elseif (strlen($_POST['nova'] ?? '') < 8) flash('A nova senha precisa ter 8+ caracteres.', 'erro');
        else { q('UPDATE admins SET senha_hash = ? WHERE id = ?', [password_hash($_POST['nova'], PASSWORD_DEFAULT), $admin['id']]); flash('Senha alterada.'); }
    }
    redirecionar('conta.php');
}
$admins = q('SELECT nome, email FROM admins ORDER BY nome')->fetchAll();
admin_topo('Minha conta', 'conta.php');
?>
<div class="duas-colunas">
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Trocar minha senha</h2>
    <label>Senha atual<input type="password" name="atual" required></label>
    <label>Nova senha<input type="password" name="nova" minlength="8" required></label>
    <button class="btn">Salvar</button>
  </form>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Administradores</h2>
    <ul><?php foreach ($admins as $a): ?><li><?= e($a['nome']) ?> <small><?= e($a['email']) ?></small></li><?php endforeach; ?></ul>
    <h3>Adicionar (ex.: gerente da clínica)</h3>
    <label>Nome<input name="nome"></label>
    <label>E-mail<input type="email" name="email"></label>
    <label>Senha<input type="password" name="senha_admin" minlength="8"></label>
    <button class="btn" name="novo_admin" value="1">Adicionar administrador</button>
  </form>
</div>
<?php admin_rodape();
