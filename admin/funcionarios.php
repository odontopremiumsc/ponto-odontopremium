<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $id = (int)($_POST['id'] ?? 0);
    if (isset($_POST['alternar'])) {
        // (situacao antes de ativo: no MySQL o SET é avaliado da esquerda para a direita)
        q("UPDATE funcionarios SET situacao = CASE WHEN ativo = 1 THEN 'desligado' ELSE 'ativo' END, ativo = 1 - ativo WHERE id = ?", [$id]);
        flash('Situação do funcionário alterada.');
        redirecionar('funcionarios.php');
    }
    $nome = trim($_POST['nome'] ?? '');
    $cpf = so_digitos($_POST['cpf'] ?? '');
    $senha = trim($_POST['senha'] ?? '');
    $carga = [];
    for ($i = 0; $i < 7; $i++) $carga[] = max(0, hhmm_para_min($_POST['carga'][$i] ?? '0'));
    $valor = trim(str_replace(['R$', ' '], '', $_POST['valor_hora'] ?? ''));
    if (strpos($valor, ',') !== false) $valor = str_replace(['.', ','], ['', '.'], $valor);
    $valor = $valor === '' ? null : (float)$valor;
    $inicio = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['inicio_ponto'] ?? '') ? $_POST['inicio_ponto'] : hoje();
    $clin = (int)($_POST['clinica_id'] ?? 0) ?: null;
    $tel = so_digitos($_POST['telefone'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $nasc = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['nascimento'] ?? '') ? $_POST['nascimento'] : null;

    $existe = q('SELECT id FROM funcionarios WHERE cpf = ? AND id <> ?', [$cpf, $id])->fetchColumn();
    if ($nome === '' || !cpf_valido($cpf)) flash('Preencha o nome e um CPF válido.', 'erro');
    elseif ($existe) flash('Já existe um funcionário com este CPF.', 'erro');
    elseif (!$id && strlen($senha) < 4) flash('Defina uma senha de pelo menos 4 dígitos para o funcionário.', 'erro');
    elseif ($senha !== '' && strlen($senha) < 4) flash('A senha precisa ter pelo menos 4 dígitos.', 'erro');
    else {
        $dados = [$nome, $cpf, trim($_POST['cargo'] ?? ''), $clin, implode(',', $carga), $valor, $inicio, $tel ?: null, $email ?: null, $nasc];
        if ($id) {
            q('UPDATE funcionarios SET nome=?, cpf=?, cargo=?, clinica_id=?, carga=?, valor_hora=?, inicio_ponto=?, telefone=?, email=?, nascimento=? WHERE id=?', array_merge($dados, [$id]));
            if ($senha !== '') q('UPDATE funcionarios SET senha_hash = ? WHERE id = ?', [password_hash($senha, PASSWORD_DEFAULT), $id]);
            flash('Funcionário atualizado.' . ($senha !== '' ? ' Senha alterada.' : ''));
        } else {
            q("INSERT INTO funcionarios (nome, cpf, cargo, clinica_id, carga, valor_hora, inicio_ponto, telefone, email, nascimento,
                 senha_hash, ativo, situacao, origem_cadastro, aprovado_por, aprovado_em, criado_em)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,1,'ativo','admin',?,?,?)", array_merge($dados, [password_hash($senha, PASSWORD_DEFAULT), $admin['id'], agora(), agora()]));
            flash("Funcionário cadastrado. Ele entra no site com o CPF e a senha que você definiu.");
        }
        redirecionar('funcionarios.php');
    }
}

$editar = isset($_GET['editar']) ? q('SELECT * FROM funcionarios WHERE id = ?', [(int)$_GET['editar']])->fetch() : null;
$clinicas = q('SELECT id, nome FROM clinicas WHERE ativa = 1 ORDER BY nome')->fetchAll();
$lista = q("SELECT f.*, c.nome AS clinica_nome FROM funcionarios f LEFT JOIN clinicas c ON c.id = f.clinica_id
            WHERE f.situacao NOT IN ('pendente', 'recusado') ORDER BY f.ativo DESC, f.nome")->fetchAll();
$pend = pendentes_aprovacao();
$carga = carga_array($editar['carga'] ?? '480,480,480,480,480,240,0');

admin_topo('Funcionários', 'funcionarios.php');
if ($pend) echo '<div class="alerta aviso">' . $pend . ' funcionário(s) se cadastraram e estão aguardando aprovação. <a href="aprovacoes.php">Ver cadastros</a></div>';
?>
<div class="duas-colunas">
<section>
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Nome</th><th>Clínica</th><th>Jornada semanal</th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $f): $sem = array_sum(carga_array($f['carga'])); ?>
      <tr class="<?= $f['ativo'] ? '' : 'inativo' ?>">
        <td class="pessoa"><?php if ($f['foto_ref']): ?><img class="avatar" src="foto.php?func=<?= (int)$f['id'] ?>" alt="" loading="lazy"><?php endif; ?>
          <span><b><?= e($f['nome']) ?></b><br><small><?= e(fmt_cpf($f['cpf'])) ?><?= $f['cargo'] ? ' · ' . e($f['cargo']) : '' ?></small></span></td>
        <td><?= e($f['clinica_nome'] ?? '—') ?></td>
        <td><?= fmt_min($sem) ?>h</td>
        <td class="acoes">
          <a class="btn peq sec" href="relatorio.php?funcionario_id=<?= (int)$f['id'] ?>">Espelho</a>
          <a class="btn peq sec" href="?editar=<?= (int)$f['id'] ?>">Editar</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
            <button class="btn peq sec" name="alternar" value="1"><?= $f['ativo'] ? 'Desligar' : 'Reativar' ?></button></form>
        </td>
      </tr>
    <?php endforeach; if (!$lista): ?><tr><td colspan="4" class="legenda">Nenhum funcionário cadastrado.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<section>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2><?= $editar ? 'Editar funcionário' : 'Novo funcionário' ?></h2>
    <input type="hidden" name="id" value="<?= (int)($editar['id'] ?? 0) ?>">
    <?php if (!empty($editar['foto_ref'])): ?><p><img class="avatar g" src="foto.php?func=<?= (int)$editar['id'] ?>" alt=""><br><small>Selfie do cadastro</small></p><?php endif; ?>
    <?php if (!$editar): ?><p class="legenda">Dica: o próprio funcionário pode se cadastrar (com selfie) pelo botão "Criar conta" da tela de login. Veja em <a href="aprovacoes.php">Aprovações</a>.</p><?php endif; ?>
    <label>Nome completo<input name="nome" required value="<?= e($editar['nome'] ?? '') ?>"></label>
    <label>CPF (será o login)<input name="cpf" inputmode="numeric" required value="<?= e(fmt_cpf($editar['cpf'] ?? '')) ?>"></label>
    <label><?= $editar ? 'Nova senha (deixe em branco para manter)' : 'Senha (mínimo 4 dígitos)' ?>
      <input name="senha" inputmode="numeric" autocomplete="new-password" <?= $editar ? '' : 'required minlength="4"' ?>></label>
    <label>Data de nascimento<input name="nascimento" type="date" value="<?= e($editar['nascimento'] ?? '') ?>"></label>
    <label>Celular<input name="telefone" inputmode="tel" value="<?= e(fmt_tel($editar['telefone'] ?? '')) ?>"></label>
    <label>E-mail<input name="email" type="email" value="<?= e($editar['email'] ?? '') ?>"></label>
    <label>Cargo<input name="cargo" placeholder="Recepcionista, ASB, Técnico em radiologia…" value="<?= e($editar['cargo'] ?? '') ?>"></label>
    <label>Clínica principal
      <select name="clinica_id"><option value="">—</option>
      <?php foreach ($clinicas as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ($editar['clinica_id'] ?? 0) == $c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
      </select></label>
    <p class="legenda">O funcionário pode bater ponto em qualquer clínica cadastrada; a clínica principal serve só para organizar.</p>
    <fieldset><legend>Horas de trabalho previstas por dia (HH:MM)</legend>
      <div class="grade-carga">
      <?php foreach (dias_semana() as $i => $d): ?>
        <label><?= $d ?><input name="carga[<?= $i ?>]" value="<?= fmt_min($carga[$i]) ?>" pattern="\d{1,2}:\d{2}"></label>
      <?php endforeach; ?>
      </div>
      <p class="legenda">Ex.: 08:00 de segunda a sexta e 04:00 no sábado = 44h semanais. Não inclua o intervalo de almoço.</p>
    </fieldset>
    <label>Início do controle de ponto<input name="inicio_ponto" type="date" value="<?= e($editar['inicio_ponto'] ?? hoje()) ?>"></label>
    <p class="legenda">O banco de horas começa a contar a partir desta data. Saldo de antes pode ser lançado em "Banco de horas".</p>
    <label>Valor da hora normal (opcional, para calcular hora extra)<input name="valor_hora" inputmode="decimal" placeholder="Ex.: 9,50" value="<?= $editar && $editar['valor_hora'] !== null ? e(number_format((float)$editar['valor_hora'], 2, ',', '')) : '' ?>"></label>
    <button class="btn"><?= $editar ? 'Salvar alterações' : 'Cadastrar funcionário' ?></button>
    <?php if ($editar): ?><a href="funcionarios.php" class="btn sec">Cancelar</a><?php endif; ?>
  </form>
</section>
</div>
<?php admin_rodape();
