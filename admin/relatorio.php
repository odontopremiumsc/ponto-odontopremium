<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

$fid = (int)($_GET['funcionario_id'] ?? $_POST['funcionario_id'] ?? 0);
$mesStr = preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? $_POST['mes'] ?? '') ? ($_GET['mes'] ?? $_POST['mes']) : date('Y-m');
[$ano, $mes] = array_map('intval', explode('-', $mesStr));
$volta = 'relatorio.php?funcionario_id=' . $fid . '&mes=' . $mesStr;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (isset($_POST['excluir_mov'])) {
        q('DELETE FROM movimentos_banco WHERE id = ? AND funcionario_id = ?', [(int)$_POST['excluir_mov'], $fid]);
        flash('Lançamento removido.');
        redirecionar($volta);
    }
    $tipo = $_POST['tipo'] ?? '';
    $min = abs(hhmm_para_min($_POST['horas'] ?? ''));
    $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['data'] ?? '') ? $_POST['data'] : hoje();
    $desc = trim($_POST['descricao'] ?? '');
    $sinal = ['pago' => -1, 'credito' => 1, 'debito' => -1][$tipo] ?? 0;
    $rotulo = ['pago' => 'Horas extras pagas', 'credito' => 'Crédito', 'debito' => 'Débito'][$tipo] ?? '';
    if (!$fid || !$sinal || $min <= 0) flash('Informe o tipo e a quantidade de horas.', 'erro');
    else {
        q('INSERT INTO movimentos_banco (funcionario_id, data, minutos, descricao, admin_id, criado_em) VALUES (?,?,?,?,?,?)',
            [$fid, $data, $sinal * $min, $rotulo . ($desc ? ' — ' . $desc : ''), $admin['id'], agora()]);
        flash('Lançado no banco de horas.');
    }
    redirecionar($volta);
}

$funcs = q('SELECT f.*, c.nome AS clinica_nome FROM funcionarios f LEFT JOIN clinicas c ON c.id = f.clinica_id ORDER BY f.ativo DESC, f.nome')->fetchAll();
$func = null;
foreach ($funcs as $f) if ((int)$f['id'] === $fid) $func = $f;
$prev = date('Y-m', strtotime(sprintf('%04d-%02d-01 -1 month', $ano, $mes)));
$prox = date('Y-m', strtotime(sprintf('%04d-%02d-01 +1 month', $ano, $mes)));
$adic = (float)cfg('adicional_hora_extra');

// CSV do espelho
if ($func && isset($_GET['csv'])) {
    $rel = relatorio_mes($func, $ano, $mes);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="espelho_' . preg_replace('/\W+/', '_', $func['nome']) . '_' . $mesStr . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Funcionário', $func['nome'], 'CPF', fmt_cpf($func['cpf']), 'Mês', nome_mes($mes) . '/' . $ano], ';');
    fputcsv($o, ['Data', 'Dia', 'Marcações', 'Trabalhado', 'Previsto', 'Saldo', 'Observação'], ';');
    foreach ($rel['dias'] as $d) {
        if (!$d['ativo']) continue;
        fputcsv($o, [fmt_data($d['data']), dias_semana()[$d['dow']],
            implode(' ', array_map(function ($m) { return substr($m['data_hora'], 11, 5) . ($m['origem'] === 'manual' ? '*' : ''); }, $d['marcacoes'])),
            fmt_min($d['trabalhado']), fmt_min($d['esperado']), $d['saldo'] === null ? '' : fmt_min($d['saldo'], true),
            trim(($d['abono'] ?? '') . ($d['incompleto'] ? ' marcação incompleta' : ''))], ';');
    }
    fputcsv($o, [], ';');
    fputcsv($o, ['Total trabalhado', fmt_min($rel['tot']['trabalhado']), 'Previsto', fmt_min($rel['tot']['esperado']), 'Saldo do mês', fmt_min($rel['tot']['saldo'], true)], ';');
    fputcsv($o, ['Banco anterior', fmt_min($rel['banco_anterior'], true), 'Lançamentos', fmt_min($rel['soma_movimentos'], true), 'Banco final', fmt_min($rel['banco_final'], true)], ';');
    fputcsv($o, ['* lançada manualmente'], ';');
    exit;
}

admin_topo('Banco de horas e horas extras', 'relatorio.php');
?>
<form class="filtros" method="get">
  <label>Funcionário<select name="funcionario_id" onchange="this.form.submit()"><option value="">Resumo de todos</option>
    <?php foreach ($funcs as $f): ?><option value="<?= (int)$f['id'] ?>" <?= $fid == $f['id'] ? 'selected' : '' ?>><?= e($f['nome']) ?><?= $f['ativo'] ? '' : ' (desligado)' ?></option><?php endforeach; ?>
  </select></label>
  <label>Mês<input type="month" name="mes" value="<?= e($mesStr) ?>" onchange="this.form.submit()"></label>
  <a class="btn sec" href="?funcionario_id=<?= $fid ?>&mes=<?= $prev ?>">‹ Anterior</a>
  <a class="btn sec" href="?funcionario_id=<?= $fid ?>&mes=<?= $prox ?>">Próximo ›</a>
  <?php if ($func): ?>
    <a class="btn sec" href="?funcionario_id=<?= $fid ?>&mes=<?= $mesStr ?>&csv=1">Exportar para Excel</a>
    <button type="button" class="btn sec" onclick="window.print()">Imprimir</button>
  <?php endif; ?>
</form>

<?php if (!$func): ?>
  <h2><?= nome_mes($mes) ?> de <?= $ano ?> — todos os funcionários</h2>
  <div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Funcionário</th><th>Trabalhado</th><th>Previsto</th><th>Saldo do mês</th><th>Banco total</th><th>Hora extra (50%) se pagar o saldo</th><th>Pendências</th></tr></thead><tbody>
  <?php foreach ($funcs as $f): if (!$f['ativo']) continue; $r = relatorio_mes($f, $ano, $mes); $t = $r['tot']; ?>
    <tr>
      <td><a href="?funcionario_id=<?= (int)$f['id'] ?>&mes=<?= $mesStr ?>"><b><?= e($f['nome']) ?></b></a><br><small><?= e($f['clinica_nome'] ?? '') ?></small></td>
      <td><?= fmt_min($t['trabalhado']) ?></td>
      <td><?= fmt_min($t['esperado']) ?></td>
      <td class="<?= $t['saldo'] > 0 ? 'pos' : ($t['saldo'] < 0 ? 'neg' : '') ?>"><?= fmt_min($t['saldo'], true) ?></td>
      <td class="<?= $r['banco_final'] > 0 ? 'pos' : ($r['banco_final'] < 0 ? 'neg' : '') ?>"><b><?= fmt_min($r['banco_final'], true) ?></b></td>
      <td><?= ($f['valor_hora'] && $r['banco_final'] > 0) ? fmt_reais($r['banco_final'] / 60 * $f['valor_hora'] * (1 + $adic)) : '—' ?></td>
      <td><?= $t['incompletos'] ? '<span class="tag aviso">' . $t['incompletos'] . ' incompleto(s)</span> ' : '' ?><?= $t['faltas'] ? '<span class="tag neg">' . $t['faltas'] . ' falta(s)</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <p class="legenda">Clique no nome para ver o espelho do mês, lançar pagamento de horas extras ou folgas compensadas.</p>

<?php else: $rel = relatorio_mes($func, $ano, $mes); ?>
  <div class="cabecalho-impressao">
    <h2><?= e($func['nome']) ?> <small>CPF <?= e(fmt_cpf($func['cpf'])) ?><?= $func['cargo'] ? ' · ' . e($func['cargo']) : '' ?></small></h2>
    <p><?= nome_mes($mes) ?> de <?= $ano ?> · Jornada: <?php foreach (carga_array($func['carga']) as $i => $c) if ($c) echo dias_semana()[$i] . ' ' . fmt_min($c) . ' &nbsp;'; ?></p>
  </div>
  <?php render_espelho($func, $rel, true); ?>

  <div class="duas-colunas">
    <section class="painel">
      <h2>Resumo do banco de horas</h2>
      <table class="tabela resumo">
        <tr><td>Saldo até o fim do mês anterior</td><td class="<?= $rel['banco_anterior'] >= 0 ? 'pos' : 'neg' ?>"><?= fmt_min($rel['banco_anterior'], true) ?></td></tr>
        <tr><td>Saldo das horas deste mês</td><td class="<?= $rel['tot']['saldo'] >= 0 ? 'pos' : 'neg' ?>"><?= fmt_min($rel['tot']['saldo'], true) ?></td></tr>
        <?php foreach ($rel['movimentos'] as $mv): ?>
          <tr><td><?= fmt_data($mv['data']) ?> · <?= e($mv['descricao']) ?>
            <form method="post" class="inline" onsubmit="return confirm('Remover este lançamento?')"><?= csrf_field() ?>
              <input type="hidden" name="funcionario_id" value="<?= $fid ?>"><input type="hidden" name="mes" value="<?= e($mesStr) ?>">
              <button class="link" name="excluir_mov" value="<?= (int)$mv['id'] ?>">remover</button></form></td>
            <td class="<?= $mv['minutos'] >= 0 ? 'pos' : 'neg' ?>"><?= fmt_min((int)$mv['minutos'], true) ?></td></tr>
        <?php endforeach; ?>
        <tr class="total"><td>Banco de horas ao fim do mês</td><td class="<?= $rel['banco_final'] >= 0 ? 'pos' : 'neg' ?>"><?= fmt_min($rel['banco_final'], true) ?></td></tr>
      </table>
      <?php if ($rel['banco_final'] > 0): ?>
        <p>Se pagar todo o saldo como hora extra (<?= round($adic * 100) ?>%):
        <?php if ($func['valor_hora']): ?>
          <b><?= fmt_min($rel['banco_final']) ?>h × <?= fmt_reais($func['valor_hora']) ?> × <?= number_format(1 + $adic, 2, ',', '') ?> = <?= fmt_reais($rel['banco_final'] / 60 * $func['valor_hora'] * (1 + $adic)) ?></b>
        <?php else: ?>
          <small>cadastre o valor da hora do funcionário para ver o valor em reais.</small>
        <?php endif; ?></p>
      <?php endif; ?>
    </section>

    <section class="painel nao-imprimir">
      <h2>Lançar no banco de horas</h2>
      <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="funcionario_id" value="<?= $fid ?>"><input type="hidden" name="mes" value="<?= e($mesStr) ?>">
        <label>O que aconteceu?<select name="tipo" required>
          <option value="pago">Paguei horas extras (desconta do banco)</option>
          <option value="credito">Crédito de horas (ex.: saldo de antes do sistema)</option>
          <option value="debito">Débito de horas (ex.: atraso descontado)</option>
        </select></label>
        <label>Quantidade de horas (HH:MM)<input name="horas" placeholder="05:30" required pattern="\d{1,3}:\d{2}"></label>
        <label>Data<input type="date" name="data" value="<?= e(min(hoje(), $rel['fim'])) ?>"></label>
        <label>Observação<input name="descricao" placeholder="Ex.: pago na folha de <?= nome_mes($mes) ?>"></label>
        <button class="btn">Lançar</button>
      </form>
      <p class="legenda"><b>Folga para compensar banco:</b> não precisa lançar nada — o dia sem marcação já desconta sozinho do banco.<br>
      <b>Atestado, feriado ou folga abonada</b> (que não deve descontar): cadastre em <a href="abonos.php">Feriados e abonos</a>.</p>
    </section>
  </div>
<?php endif; ?>
<?php admin_rodape();
