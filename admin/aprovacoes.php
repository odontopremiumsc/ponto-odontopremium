<?php
// Cadastros feitos pelos próprios funcionários, aguardando aprovação.
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $f = q("SELECT * FROM funcionarios WHERE id = ? AND situacao = 'pendente'", [$id])->fetch();
    if (!$f) { flash('Cadastro não encontrado ou já analisado.', 'erro'); redirecionar('aprovacoes.php'); }

    if (isset($_POST['recusar'])) {
        q("UPDATE funcionarios SET situacao = 'recusado', ativo = 0, motivo_recusa = ?, aprovado_por = ?, aprovado_em = ? WHERE id = ?",
            [trim($_POST['motivo'] ?? '') ?: null, $admin['id'], agora(), $id]);
        flash('Cadastro de ' . $f['nome'] . ' recusado. Se foi engano, a pessoa pode se cadastrar de novo.');
        redirecionar('aprovacoes.php');
    }

    // Aprovar: o administrador confirma clínica, cargo e jornada
    $carga = [];
    for ($i = 0; $i < 7; $i++) $carga[] = max(0, hhmm_para_min($_POST['carga'][$i] ?? '0'));
    $valor = trim(str_replace(['R$', ' '], '', $_POST['valor_hora'] ?? ''));
    if (strpos($valor, ',') !== false) $valor = str_replace(['.', ','], ['', '.'], $valor);
    $valor = $valor === '' ? null : (float)$valor;
    $inicio = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['inicio_ponto'] ?? '') ? $_POST['inicio_ponto'] : hoje();
    if (array_sum($carga) === 0) { flash('Defina as horas de trabalho de pelo menos um dia.', 'erro'); redirecionar('aprovacoes.php'); }
    q("UPDATE funcionarios SET situacao = 'ativo', ativo = 1, clinica_id = ?, cargo = ?, carga = ?, valor_hora = ?, inicio_ponto = ?,
       aprovado_por = ?, aprovado_em = ? WHERE id = ?",
        [(int)($_POST['clinica_id'] ?? 0) ?: null, trim($_POST['cargo'] ?? $f['cargo']), implode(',', $carga), $valor, $inicio,
         $admin['id'], agora(), $id]);
    flash('✅ ' . $f['nome'] . ' aprovado(a). Já pode bater o ponto com o CPF e a senha que criou.');
    redirecionar('aprovacoes.php');
}

$pendentes = q("SELECT f.*, c.nome AS clinica_nome FROM funcionarios f LEFT JOIN clinicas c ON c.id = f.clinica_id
                WHERE f.situacao = 'pendente' ORDER BY f.criado_em")->fetchAll();
$recentes = q("SELECT f.*, a.nome AS admin_nome FROM funcionarios f LEFT JOIN admins a ON a.id = f.aprovado_por
               WHERE f.origem_cadastro = 'auto' AND f.situacao <> 'pendente' AND f.aprovado_em IS NOT NULL
               ORDER BY f.aprovado_em DESC LIMIT 10")->fetchAll();
$clinicas = q('SELECT id, nome FROM clinicas WHERE ativa = 1 ORDER BY nome')->fetchAll();
$base = (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'seusite') . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');

admin_topo('Aprovação de cadastros', 'aprovacoes.php');
?>
<div class="painel">
  <b>Link para o funcionário se cadastrar:</b> <code><?= e($base) ?>/cadastro.php</code>
  <p class="legenda">Envie este link para o funcionário novo. Ele preenche os dados, tira a selfie e cria a senha. O cadastro aparece aqui para você aprovar.</p>
</div>

<?php if (!$pendentes): ?>
  <div class="alerta ok">Nenhum cadastro aguardando aprovação.</div>
<?php endif; ?>

<?php foreach ($pendentes as $f): $carga = carga_array($f['carga']); ?>
<section class="painel aprovacao">
  <div>
    <?php if ($f['foto_ref']): ?><a href="foto.php?func=<?= (int)$f['id'] ?>" target="_blank"><img class="avatar g" src="foto.php?func=<?= (int)$f['id'] ?>" alt="Selfie de <?= e($f['nome']) ?>"></a><?php endif; ?>
  </div>
  <div>
    <h2><?= e($f['nome']) ?></h2>
    <dl>
      <dt>CPF</dt><dd><?= e(fmt_cpf($f['cpf'])) ?></dd>
      <dt>Nascimento</dt><dd><?= fmt_data($f['nascimento']) ?> <small>(<?= $f['nascimento'] ? (int)((time() - strtotime($f['nascimento'])) / 31557600) . ' anos' : '' ?>)</small></dd>
      <dt>Celular</dt><dd><?= e(fmt_tel($f['telefone'])) ?> <?php if ($f['telefone']): ?><a href="https://wa.me/55<?= e(so_digitos($f['telefone'])) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></dd>
      <dt>E-mail</dt><dd><?= e($f['email'] ?: '—') ?></dd>
      <dt>Cargo</dt><dd><?= e($f['cargo']) ?></dd>
      <dt>Clínica</dt><dd><?= e($f['clinica_nome'] ?? '—') ?></dd>
      <dt>Enviado em</dt><dd><?= date('d/m/Y H:i', strtotime($f['criado_em'])) ?></dd>
    </dl>
  </div>
  <div>
    <form method="post" class="form">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
      <label>Clínica<select name="clinica_id"><?php foreach ($clinicas as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$f['clinica_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?></select></label>
      <label>Cargo<input name="cargo" value="<?= e($f['cargo']) ?>"></label>
      <fieldset><legend>Horas de trabalho por dia (sem o almoço)</legend>
        <div class="grade-carga">
        <?php foreach (dias_semana() as $i => $d): ?><label><?= $d ?><input name="carga[<?= $i ?>]" value="<?= fmt_min($carga[$i]) ?>" pattern="\d{1,2}:\d{2}"></label><?php endforeach; ?>
        </div></fieldset>
      <label>Começa a contar o ponto em<input type="date" name="inicio_ponto" value="<?= hoje() ?>"></label>
      <label>Valor da hora (opcional)<input name="valor_hora" inputmode="decimal" placeholder="Ex.: 9,50"></label>
      <div class="botoes">
        <button class="btn" name="aprovar" value="1">✅ Aprovar</button>
        <button class="btn perigo" name="recusar" value="1" formnovalidate>Recusar</button>
        <input name="motivo" placeholder="Motivo da recusa (opcional)" class="cresce">
      </div>
    </form>
  </div>
</section>
<?php endforeach; ?>

<?php if ($recentes): ?>
<h2>Analisados recentemente</h2>
<div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Funcionário</th><th>Resultado</th><th>Por</th><th>Quando</th></tr></thead><tbody>
  <?php foreach ($recentes as $r): ?>
    <tr><td class="pessoa"><?php if ($r['foto_ref']): ?><img class="avatar" src="foto.php?func=<?= (int)$r['id'] ?>" alt=""><?php endif; ?><b><?= e($r['nome']) ?></b></td>
      <td><?= $r['situacao'] === 'recusado' ? '<span class="tag neg">Recusado</span> ' . e($r['motivo_recusa'] ?? '') : '<span class="tag pos">Aprovado</span>' ?></td>
      <td><?= e($r['admin_nome'] ?? '') ?></td><td><?= date('d/m/Y H:i', strtotime($r['aprovado_em'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
<?php admin_rodape();
