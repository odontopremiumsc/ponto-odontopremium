<?php
// Gestão de administradores — somente o administrador PRINCIPAL acessa.
//  Principal: acesso total, inclusive criar/remover administradores.
//  Gerente:   aprova funcionários, vê marcações, banco de horas, faz ajustes — mas não mexe em administradores.
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_principal();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $principais = (int)q("SELECT COUNT(*) FROM admins WHERE papel = 'principal'")->fetchColumn();
    $alvo = $id ? q('SELECT * FROM admins WHERE id = ?', [$id])->fetch() : null;

    if (isset($_POST['novo'])) {
        $nome = trim($_POST['nome'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
        $senha = $_POST['senha'] ?? ''; $papel = ($_POST['papel'] ?? '') === 'principal' ? 'principal' : 'gerente';
        $cpf = so_digitos($_POST['cpf'] ?? '');
        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) flash('Preencha nome e um e-mail válido.', 'erro');
        elseif ($cpf !== '' && !cpf_valido($cpf)) flash('CPF inválido (ou deixe em branco).', 'erro');
        elseif ($cpf !== '' && q('SELECT id FROM admins WHERE cpf = ?', [$cpf])->fetch()) flash('Este CPF já é de outro administrador.', 'erro');
        elseif (strlen($senha) < 8) flash('A senha precisa ter pelo menos 8 caracteres.', 'erro');
        elseif (q('SELECT id FROM admins WHERE email = ?', [$email])->fetch()) flash('Este e-mail já é administrador.', 'erro');
        else {
            q('INSERT INTO admins (nome, email, cpf, senha_hash, papel, criado_em) VALUES (?,?,?,?,?,?)',
                [$nome, $email, $cpf ?: null, password_hash($senha, PASSWORD_DEFAULT), $papel, agora()]);
            flash($nome . ' agora é administrador (' . nome_papel($papel) . '). Ele entra pela tela de login do site com o e-mail' . ($cpf ? ' ou o CPF' : '') . ' e a senha que você definiu.');
        }
    } elseif ($alvo && isset($_POST['papel_novo'])) {
        $p = $_POST['papel_novo'] === 'principal' ? 'principal' : 'gerente';
        if ($alvo['papel'] === 'principal' && $p === 'gerente' && $principais <= 1) flash('É preciso ter pelo menos um administrador principal.', 'erro');
        else { q('UPDATE admins SET papel = ? WHERE id = ?', [$p, $id]); flash('Perfil de ' . $alvo['nome'] . ' alterado para ' . nome_papel($p) . '.'); }
    } elseif ($alvo && isset($_POST['redefinir'])) {
        $s = $_POST['nova_senha'] ?? '';
        if (strlen($s) < 8) flash('A nova senha precisa ter pelo menos 8 caracteres.', 'erro');
        else { q('UPDATE admins SET senha_hash = ? WHERE id = ?', [password_hash($s, PASSWORD_DEFAULT), $id]); flash('Senha de ' . $alvo['nome'] . ' redefinida.'); }
    } elseif ($alvo && isset($_POST['remover'])) {
        if ((int)$alvo['id'] === (int)$admin['id']) flash('Você não pode remover a si mesmo.', 'erro');
        elseif ($alvo['papel'] === 'principal' && $principais <= 1) flash('É preciso ter pelo menos um administrador principal.', 'erro');
        else { q('DELETE FROM admins WHERE id = ?', [$id]); flash($alvo['nome'] . ' não é mais administrador.'); }
    }
    redirecionar('administradores.php');
}

$lista = q("SELECT * FROM admins ORDER BY CASE WHEN papel = 'principal' THEN 0 ELSE 1 END, nome")->fetchAll();
admin_topo('Administradores', 'administradores.php');
?>
<div class="duas-colunas">
<section>
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Administrador</th><th>Perfil</th><th>Ações</th></tr></thead><tbody>
    <?php foreach ($lista as $a): $eu = (int)$a['id'] === (int)$admin['id']; ?>
      <tr>
        <td><b><?= e($a['nome']) ?></b><?= $eu ? ' <span class="tag">você</span>' : '' ?><br><small><?= e($a['email']) ?><?= !empty($a['cpf']) ? ' · CPF ' . e(fmt_cpf($a['cpf'])) : '' ?></small></td>
        <td><span class="tag <?= $a['papel'] === 'principal' ? 'pos' : '' ?>"><?= nome_papel($a['papel']) ?></span></td>
        <td>
          <?php if (!$eu): ?>
          <details><summary class="btn peq sec">Gerenciar</summary>
            <form method="post" class="form" style="margin-top:.6rem"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <label>Perfil<select name="papel_novo">
                <option value="gerente" <?= $a['papel'] === 'gerente' ? 'selected' : '' ?>>Gerente</option>
                <option value="principal" <?= $a['papel'] === 'principal' ? 'selected' : '' ?>>Principal</option></select></label>
              <button class="btn peq">Salvar perfil</button>
            </form>
            <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <label>Nova senha<input type="password" name="nova_senha" minlength="8"></label>
              <button class="btn peq sec" name="redefinir" value="1">Redefinir senha</button>
            </form>
            <form method="post" onsubmit="return confirm('Remover o acesso de administrador de <?= e($a['nome']) ?>?')"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <button class="btn peq perigo" name="remover" value="1">Remover acesso</button>
            </form>
          </details>
          <?php else: ?><a class="btn peq sec" href="conta.php">Trocar minha senha</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <div class="painel">
    <h3>O que cada perfil pode fazer</h3>
    <p><span class="tag pos">Principal</span> Tudo, inclusive criar, alterar e remover administradores. É o seu perfil.</p>
    <p><span class="tag">Gerente</span> Aprova cadastros de funcionários, acompanha o ponto, vê fotos, banco de horas e horas extras, cadastra clínicas, feriados e faz ajustes. <b>Não</b> consegue mexer em administradores.</p>
  </div>
</section>
<section>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Adicionar administrador</h2>
    <label>Nome<input name="nome" required placeholder="Ex.: nome do gerente"></label>
    <label>E-mail (será o login)<input type="email" name="email" required></label>
    <label>CPF (opcional — também serve de login)<input name="cpf" inputmode="numeric" placeholder="000.000.000-00"></label>
    <label>Senha inicial (8+ caracteres)<input type="password" name="senha" minlength="8" required></label>
    <label>Perfil<select name="papel"><option value="gerente">Gerente</option><option value="principal">Principal (acesso total)</option></select></label>
    <button class="btn" name="novo" value="1">Adicionar</button>
    <p class="legenda">Passe o login e a senha para a pessoa. Ela entra pela <b>mesma tela de login</b> do site e o sistema já abre o painel. Se o gerente também bate ponto, cadastre o mesmo CPF e use a mesma senha da conta de funcionário dele: assim ele entra uma vez só e tem as duas coisas.</p>
  </form>
</section>
</div>
<?php admin_rodape();
