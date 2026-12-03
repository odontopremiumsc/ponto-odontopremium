<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $nome = trim($_POST['nome'] ?? '');
    if (isset($_POST['salvar_nome'])) {
        $cpf = so_digitos($_POST['cpf'] ?? '');
        if ($nome === '') flash('Informe seu nome.', 'erro');
        elseif ($cpf !== '' && !cpf_valido($cpf)) flash('CPF inválido (ou deixe em branco).', 'erro');
        elseif ($cpf !== '' && q('SELECT id FROM admins WHERE cpf = ? AND id <> ?', [$cpf, $admin['id']])->fetch()) flash('Este CPF já é de outro administrador.', 'erro');
        else { q('UPDATE admins SET nome = ?, cpf = ? WHERE id = ?', [$nome, $cpf ?: null, $admin['id']]); flash('Dados atualizados.'); }
    } else {
        if (!password_verify($_POST['atual'] ?? '', $admin['senha_hash'])) flash('Senha atual incorreta.', 'erro');
        elseif (strlen($_POST['nova'] ?? '') < 8) flash('A nova senha precisa ter 8+ caracteres.', 'erro');
        elseif (($_POST['nova'] ?? '') !== ($_POST['nova2'] ?? '')) flash('As senhas não conferem.', 'erro');
        else { q('UPDATE admins SET senha_hash = ? WHERE id = ?', [password_hash($_POST['nova'], PASSWORD_DEFAULT), $admin['id']]); flash('Senha alterada.'); }
    }
    redirecionar('conta.php');
}
admin_topo('Minha conta', 'conta.php');
?>
<div class="duas-colunas">
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Meus dados</h2>
    <p>Perfil: <span class="tag <?= e_principal($admin) ? 'pos' : '' ?>"><?= nome_papel($admin['papel'] ?? 'principal') ?></span> · login: <b><?= e($admin['email']) ?></b></p>
    <label>Nome<input name="nome" value="<?= e($admin['nome']) ?>" required></label>
    <label>CPF (opcional — para entrar também com o CPF)<input name="cpf" inputmode="numeric" value="<?= e(fmt_cpf($admin['cpf'] ?? '')) ?>"></label>
    <button class="btn" name="salvar_nome" value="1">Salvar</button>
    <?php if (e_principal($admin)): ?>
      <p class="legenda">Para adicionar um gerente ou outro administrador, vá em <a href="administradores.php">Administradores</a>.</p>
    <?php endif; ?>
  </form>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Trocar minha senha</h2>
    <label>Senha atual<input type="password" name="atual" required></label>
    <label>Nova senha (8+ caracteres)<input type="password" name="nova" minlength="8" required></label>
    <label>Repita a nova senha<input type="password" name="nova2" minlength="8" required></label>
    <button class="btn">Trocar senha</button>
  </form>
</div>
<?php admin_rodape();
