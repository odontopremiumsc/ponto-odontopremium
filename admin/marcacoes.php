<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $volta = 'marcacoes.php?' . http_build_query(array_intersect_key($_POST, array_flip(['funcionario_id', 'de', 'ate'])));
    if (isset($_POST['invalidar'])) {
        $motivo = trim($_POST['motivo'] ?? '');
        if ($motivo === '') flash('Informe o motivo para desconsiderar a marcação.', 'erro');
        else {
            q('UPDATE marcacoes SET invalidada = 1, motivo_invalidacao = ?, admin_id = ? WHERE id = ?',
                [$motivo . ' (por ' . $admin['nome'] . ' em ' . date('d/m/Y H:i') . ')', $admin['id'], (int)$_POST['invalidar']]);
            flash('Marcação desconsiderada. Ela continua guardada no histórico.');
        }
        redirecionar($volta);
    }
    if (isset($_POST['manual'])) {
        $fid = (int)$_POST['m_funcionario_id'];
        $dt = ($_POST['m_data'] ?? '') . ' ' . ($_POST['m_hora'] ?? '') . ':00';
        $just = trim($_POST['m_justificativa'] ?? '');
        if (!$fid || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:00$/', $dt) || $just === '') {
            flash('Preencha funcionário, data, hora e justificativa.', 'erro');
        } elseif ($dt > agora()) {
            flash('Não é possível lançar marcação no futuro.', 'erro');
        } else {
            $pdo = db(); $pdo->beginTransaction();
            $ant = (string)q('SELECT hash FROM marcacoes ORDER BY id DESC LIMIT 1')->fetchColumn();
            $hash = hash('sha256', $ant . '|' . $fid . '|' . $dt . '|manual|' . $just);
            q("INSERT INTO marcacoes (funcionario_id, data_hora, tipo, origem, justificativa, admin_id, dentro_raio, invalidada, hash, criado_em, ip)
               VALUES (?,?,?,'manual',?,?,1,0,?,?,?)",
                [$fid, $dt, 'Lançamento manual', $just . ' (por ' . $admin['nome'] . ')', $admin['id'], $hash, agora(), $_SERVER['REMOTE_ADDR'] ?? '']);
            $pdo->commit();
            flash('Marcação manual lançada.');
        }
        redirecionar($volta);
    }
}

$funcs = q('SELECT id, nome FROM funcionarios ORDER BY ativo DESC, nome')->fetchAll();
$fid = (int)($_GET['funcionario_id'] ?? 0);
$de  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['de'] ?? '') ? $_GET['de'] : date('Y-m-01');
$ate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['ate'] ?? '') ? $_GET['ate'] : hoje();
$todas = !empty($_GET['todas']);

$sql = 'SELECT m.*, f.nome AS func_nome, f.cpf, f.foto_ref, c.nome AS clinica_nome FROM marcacoes m
        JOIN funcionarios f ON f.id = m.funcionario_id LEFT JOIN clinicas c ON c.id = m.clinica_id
        WHERE m.data_hora >= ? AND m.data_hora <= ?';
$p = [$de . ' 00:00:00', $ate . ' 23:59:59'];
if ($fid) { $sql .= ' AND m.funcionario_id = ?'; $p[] = $fid; }
if (!$todas) $sql .= ' AND m.invalidada = 0';
$sql .= ' ORDER BY m.data_hora DESC';
$lista = q($sql, $p)->fetchAll();

// Exportar CSV (abre no Excel)
if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="marcacoes_' . $de . '_a_' . $ate . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['NSR', 'Funcionário', 'CPF', 'Data', 'Hora', 'Tipo', 'Clínica', 'Distância (m)', 'Precisão GPS (m)', 'Latitude', 'Longitude', 'Origem', 'Justificativa', 'Desconsiderada', 'Motivo', 'Código'], ';');
    foreach (array_reverse($lista) as $m) {
        fputcsv($o, [$m['id'], $m['func_nome'], fmt_cpf($m['cpf']), fmt_data($m['data_hora']), fmt_hora($m['data_hora']), $m['tipo'],
            $m['clinica_nome'], $m['distancia_m'] !== null ? round($m['distancia_m']) : '', $m['precisao_m'] !== null ? round($m['precisao_m']) : '',
            $m['lat'], $m['lng'], $m['origem'], $m['justificativa'], $m['invalidada'] ? 'sim' : 'não', $m['motivo_invalidacao'], substr((string)$m['hash'], 0, 16)], ';');
    }
    exit;
}

admin_topo('Marcações', 'marcacoes.php');
?>
<form class="filtros" method="get">
  <label>Funcionário<select name="funcionario_id"><option value="">Todos</option>
    <?php foreach ($funcs as $f): ?><option value="<?= (int)$f['id'] ?>" <?= $fid == $f['id'] ? 'selected' : '' ?>><?= e($f['nome']) ?></option><?php endforeach; ?>
  </select></label>
  <label>De<input type="date" name="de" value="<?= e($de) ?>"></label>
  <label>Até<input type="date" name="ate" value="<?= e($ate) ?>"></label>
  <label class="check"><input type="checkbox" name="todas" value="1" <?= $todas ? 'checked' : '' ?>> Mostrar desconsideradas</label>
  <button class="btn">Filtrar</button>
  <button class="btn sec" name="csv" value="1">Exportar para Excel</button>
</form>

<details class="painel">
  <summary><b>+ Lançar marcação manual</b> (esqueceu de bater, celular sem bateria…)</summary>
  <form method="post" class="form linha">
    <?= csrf_field() ?>
    <input type="hidden" name="funcionario_id" value="<?= $fid ?: '' ?>"><input type="hidden" name="de" value="<?= e($de) ?>"><input type="hidden" name="ate" value="<?= e($ate) ?>">
    <label>Funcionário<select name="m_funcionario_id" required><option value="">—</option>
      <?php foreach ($funcs as $f): ?><option value="<?= (int)$f['id'] ?>" <?= $fid == $f['id'] ? 'selected' : '' ?>><?= e($f['nome']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Data<input type="date" name="m_data" required max="<?= hoje() ?>"></label>
    <label>Hora<input type="time" name="m_hora" required></label>
    <label class="cresce">Justificativa<input name="m_justificativa" required placeholder="Ex.: esqueceu de registrar a saída; confirmado pela gerente"></label>
    <button class="btn" name="manual" value="1">Lançar</button>
  </form>
</details>

<div class="tabela-wrap"><table class="tabela">
<thead><tr><th>Foto</th><th>Funcionário</th><th>Data e hora</th><th>Local</th><th>Detalhes</th><th></th></tr></thead><tbody>
<?php foreach ($lista as $m): ?>
<tr class="<?= $m['invalidada'] ? 'inativo' : '' ?>">
  <td><?php if ($m['foto']): ?><span class="comparar"><a href="foto.php?id=<?= (int)$m['id'] ?>" target="_blank"><img class="thumb" src="foto.php?id=<?= (int)$m['id'] ?>" loading="lazy" alt="" title="Foto do ponto"></a><?php if ($m['foto_ref']): ?><img class="ref" src="foto.php?func=<?= (int)$m['funcionario_id'] ?>" loading="lazy" alt="" title="Selfie do cadastro (para comparar)"><?php endif; ?></span><?php else: ?><span class="tag">sem foto</span><?php endif; ?></td>
  <td><b><?= e($m['func_nome']) ?></b><br><small><?= e($m['tipo']) ?></small></td>
  <td><?= fmt_data($m['data_hora']) ?><br><b><?= fmt_hora($m['data_hora']) ?></b></td>
  <td><?php if ($m['lat'] !== null): ?>
      <?= e($m['clinica_nome'] ?? '') ?><br>
      <small class="<?= $m['dentro_raio'] ? '' : 'neg' ?>"><?= fmt_dist($m['distancia_m']) ?> · GPS ±<?= round((float)$m['precisao_m']) ?> m</small><br>
      <a href="https://www.google.com/maps?q=<?= $m['lat'] ?>,<?= $m['lng'] ?>" target="_blank" rel="noopener">mapa</a>
    <?php else: ?>—<?php endif; ?></td>
  <td><small>
    <?php if ($m['origem'] === 'manual'): ?><span class="tag aviso">Manual</span> <?= e($m['justificativa']) ?><br><?php endif; ?>
    <?php if ($m['invalidada']): ?><span class="tag neg">Desconsiderada</span> <?= e($m['motivo_invalidacao']) ?><br><?php endif; ?>
    Nº <?= str_pad((string)$m['id'], 9, '0', STR_PAD_LEFT) ?>
  </small></td>
  <td><?php if (!$m['invalidada']): ?>
    <form method="post" class="inline" onsubmit="var r=prompt('Motivo para desconsiderar esta marcação:'); if(!r) return false; this.motivo.value=r;">
      <?= csrf_field() ?><input type="hidden" name="motivo">
      <input type="hidden" name="funcionario_id" value="<?= $fid ?: '' ?>"><input type="hidden" name="de" value="<?= e($de) ?>"><input type="hidden" name="ate" value="<?= e($ate) ?>">
      <button class="btn peq sec" name="invalidar" value="<?= (int)$m['id'] ?>">Desconsiderar</button>
    </form><?php endif; ?></td>
</tr>
<?php endforeach; if (!$lista): ?><tr><td colspan="6" class="legenda">Nenhuma marcação no período.</td></tr><?php endif; ?>
</tbody></table></div>
<?php admin_rodape();
