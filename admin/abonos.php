<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (isset($_POST['excluir'])) {
        q('DELETE FROM abonos WHERE id = ?', [(int)$_POST['excluir']]);
        flash('Removido.');
        redirecionar('abonos.php');
    }
    $fid = (int)($_POST['funcionario_id'] ?? 0) ?: null;
    $de = $_POST['de'] ?? ''; $ate = $_POST['ate'] ?: $de;
    $motivo = trim($_POST['motivo'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) || $ate < $de || $motivo === '') {
        flash('Preencha as datas e o motivo.', 'erro');
    } else {
        $d = new DateTime($de); $n = 0;
        while ($d->format('Y-m-d') <= $ate && $n < 120) {
            q('INSERT INTO abonos (funcionario_id, data, motivo) VALUES (?,?,?)', [$fid, $d->format('Y-m-d'), $motivo]);
            $d->modify('+1 day'); $n++;
        }
        flash($n . ' dia(s) lançado(s). Nesses dias a carga prevista fica zerada (não desconta do banco).');
    }
    redirecionar('abonos.php');
}

$funcs = q('SELECT id, nome FROM funcionarios WHERE ativo = 1 ORDER BY nome')->fetchAll();
$lista = q('SELECT a.*, f.nome AS func_nome FROM abonos a LEFT JOIN funcionarios f ON f.id = a.funcionario_id
            WHERE a.data >= ? ORDER BY a.data DESC', [date('Y-m-d', strtotime('-12 months'))])->fetchAll();

admin_topo('Feriados e abonos', 'abonos.php');
?>
<div class="duas-colunas">
<section>
  <div class="tabela-wrap"><table class="tabela">
  <thead><tr><th>Data</th><th>Para quem</th><th>Motivo</th><th></th></tr></thead><tbody>
  <?php foreach ($lista as $a): ?>
    <tr><td><?= fmt_data($a['data']) ?> <small><?= dias_semana()[(int)date('N', strtotime($a['data'])) - 1] ?></small></td>
      <td><?= $a['funcionario_id'] ? e($a['func_nome']) : '<span class="tag">Todos</span>' ?></td>
      <td><?= e($a['motivo']) ?></td>
      <td><form method="post" onsubmit="return confirm('Remover?')"><?= csrf_field() ?><button class="btn peq sec" name="excluir" value="<?= (int)$a['id'] ?>">Remover</button></form></td></tr>
  <?php endforeach; if (!$lista): ?><tr><td colspan="4" class="legenda">Nada lançado nos últimos 12 meses.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Novo feriado / abono</h2>
    <label>Para quem<select name="funcionario_id"><option value="">Todos os funcionários (feriado)</option>
      <?php foreach ($funcs as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['nome']) ?></option><?php endforeach; ?></select></label>
    <label>De<input type="date" name="de" required></label>
    <label>Até (opcional, para vários dias)<input type="date" name="ate"></label>
    <label>Motivo<input name="motivo" required placeholder="Feriado municipal, atestado médico, férias…"></label>
    <button class="btn">Lançar</button>
    <p class="legenda">Nesses dias as horas previstas ficam zeradas, então não conta falta. Se a pessoa trabalhar num feriado, todas as horas trabalhadas viram crédito no banco.</p>
  </form>
</section>
</div>
<?php admin_rodape();
