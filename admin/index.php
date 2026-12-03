<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

$clinicas = (int)q('SELECT COUNT(*) FROM clinicas WHERE ativa = 1')->fetchColumn();
$funcs = q('SELECT f.*, c.nome AS clinica_nome FROM funcionarios f LEFT JOIN clinicas c ON c.id = f.clinica_id
            WHERE f.ativo = 1 ORDER BY c.nome, f.nome')->fetchAll();
$hoje = hoje();
$marc = [];
foreach (q('SELECT m.*, c.nome AS clinica_nome FROM marcacoes m LEFT JOIN clinicas c ON c.id = m.clinica_id
            WHERE m.invalidada = 0 AND m.data_hora >= ? AND m.data_hora <= ? ORDER BY m.data_hora',
           [$hoje . ' 00:00:00', $hoje . ' 23:59:59']) as $m) {
    $marc[$m['funcionario_id']][] = $m;
}
$dow = (int)date('N') - 1;

admin_topo('Hoje — ' . date('d/m/Y'), 'index.php');

$pend = pendentes_aprovacao();
if ($pend) echo '<div class="alerta aviso"><b>' . $pend . ' cadastro(s) novo(s)</b> aguardando sua aprovação. <a href="aprovacoes.php">Aprovar agora</a></div>';
if (!$clinicas) echo '<div class="alerta aviso">Primeiro passo: <a href="clinicas.php">cadastre suas clínicas</a> com a localização de cada uma.</div>';
elseif (!$funcs) echo '<div class="alerta aviso">Agora <a href="funcionarios.php">cadastre os funcionários</a>.</div>';

$presentes = 0;
foreach ($funcs as $f) if (count($marc[$f['id']] ?? []) % 2 === 1) $presentes++;
echo '<div class="cards"><div class="card"><span>Trabalhando agora</span><b>' . $presentes . '</b></div>'
   . '<div class="card"><span>Funcionários ativos</span><b>' . count($funcs) . '</b></div>'
   . '<div class="card"><span>Marcações hoje</span><b>' . array_sum(array_map('count', $marc)) . '</b></div></div>';
?>
<div class="tabela-wrap"><table class="tabela">
<thead><tr><th>Funcionário</th><th>Situação</th><th>Marcações de hoje</th><th>Trabalhado</th></tr></thead><tbody>
<?php foreach ($funcs as $f):
    $l = $marc[$f['id']] ?? [];
    $n = count($l);
    $trab = 0;
    for ($i = 0; $i + 1 < $n; $i += 2) $trab += intdiv(strtotime($l[$i + 1]['data_hora']) - strtotime($l[$i]['data_hora']), 60);
    if ($n % 2 === 1) $trab += intdiv(time() - strtotime($l[$n - 1]['data_hora']), 60);
    $esperado = carga_array($f['carga'])[$dow];
    if ($n % 2 === 1) $sit = '<span class="tag pos">Trabalhando</span>';
    elseif ($n > 0) $sit = '<span class="tag">Saiu</span>';
    elseif ($esperado > 0) $sit = '<span class="tag aviso">Não chegou</span>';
    else $sit = '<span class="tag">Folga</span>';
?>
<tr>
  <td class="pessoa"><?php if ($f['foto_ref']): ?><img class="avatar" src="foto.php?func=<?= (int)$f['id'] ?>" alt="" title="Selfie do cadastro"><?php endif; ?>
    <span><b><?= e($f['nome']) ?></b><br><small><?= e($f['clinica_nome'] ?? '') ?></small></span></td>
  <td><?= $sit ?></td>
  <td class="fotos-linha">
    <?php foreach ($l as $m): ?>
      <a href="foto.php?id=<?= (int)$m['id'] ?>" target="_blank" class="mini" title="<?= e($m['tipo'] . ' · ' . ($m['clinica_nome'] ?? '') . ' · ' . fmt_dist($m['distancia_m'])) ?>">
        <?php if ($m['foto']): ?><img src="foto.php?id=<?= (int)$m['id'] ?>" loading="lazy" alt=""><?php endif; ?>
        <span class="hora<?= $m['origem'] === 'manual' ? ' manual' : '' ?><?= $m['dentro_raio'] ? '' : ' fora' ?>"><?= substr($m['data_hora'], 11, 5) ?></span>
      </a>
    <?php endforeach; ?>
  </td>
  <td><?= fmt_min($trab) ?> <small>/ <?= fmt_min($esperado) ?></small></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<div id="alerta-seguranca"></div>
<script>
// Verifica se a pasta "data" (banco e selfies) está protegida contra acesso pela internet
fetch('../data/instalado.lock', {cache: 'no-store'}).then(function (r) {
  if (r.ok) document.getElementById('alerta-seguranca').innerHTML = '<div class="alerta erro"><b>Atenção:</b> a pasta "data" (banco de dados e selfies) está acessível pela internet. Veja a seção "Segurança" do LEIA-ME.</div>';
});
</script>
<?php admin_rodape();
