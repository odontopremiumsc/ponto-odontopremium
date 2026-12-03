<?php
require __DIR__ . '/../inc/bootstrap.php';
$admin = exigir_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $id = (int)($_POST['id'] ?? 0);
    if (isset($_POST['alternar'])) {
        q('UPDATE clinicas SET ativa = 1 - ativa WHERE id = ?', [$id]);
        flash('Situação da clínica alterada.');
        redirecionar('clinicas.php');
    }
    $nome = trim($_POST['nome'] ?? '');
    $coord = str_replace(['(', ')', ' '], '', $_POST['coordenadas'] ?? '');
    $partes = explode(',', $coord);
    $lat = isset($partes[0]) ? filter_var($partes[0], FILTER_VALIDATE_FLOAT) : false;
    $lng = isset($partes[1]) ? filter_var($partes[1], FILTER_VALIDATE_FLOAT) : false;
    $raio = max(20, min(2000, (int)($_POST['raio_m'] ?? 100)));
    if ($nome === '' || $lat === false || $lng === false || count($partes) !== 2) {
        flash('Preencha o nome e as coordenadas no formato "-6.2269, -35.8031".', 'erro');
    } else {
        $dados = [$nome, trim($_POST['endereco'] ?? ''), $lat, $lng, $raio];
        if ($id) { q('UPDATE clinicas SET nome=?, endereco=?, lat=?, lng=?, raio_m=? WHERE id=?', array_merge($dados, [$id])); flash('Clínica atualizada.'); }
        else { q('INSERT INTO clinicas (nome, endereco, lat, lng, raio_m, ativa) VALUES (?,?,?,?,?,1)', $dados); flash('Clínica cadastrada.'); }
        redirecionar('clinicas.php');
    }
}

$editar = isset($_GET['editar']) ? q('SELECT * FROM clinicas WHERE id = ?', [(int)$_GET['editar']])->fetch() : null;
$lista = q('SELECT * FROM clinicas ORDER BY ativa DESC, nome')->fetchAll();

admin_topo('Clínicas', 'clinicas.php');
?>
<div class="duas-colunas">
<section>
  <div class="tabela-wrap"><table class="tabela">
    <thead><tr><th>Clínica</th><th>Localização</th><th>Raio</th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $c): ?>
      <tr class="<?= $c['ativa'] ? '' : 'inativo' ?>">
        <td><b><?= e($c['nome']) ?></b><br><small><?= e($c['endereco']) ?></small></td>
        <td><a href="https://www.google.com/maps?q=<?= $c['lat'] ?>,<?= $c['lng'] ?>" target="_blank" rel="noopener">Ver no mapa</a></td>
        <td><?= (int)$c['raio_m'] ?> m</td>
        <td class="acoes">
          <a class="btn peq sec" href="?editar=<?= (int)$c['id'] ?>">Editar</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn peq sec" name="alternar" value="1"><?= $c['ativa'] ? 'Desativar' : 'Reativar' ?></button></form>
        </td>
      </tr>
    <?php endforeach; if (!$lista): ?><tr><td colspan="4" class="legenda">Nenhuma clínica cadastrada.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<section>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2><?= $editar ? 'Editar clínica' : 'Nova clínica' ?></h2>
    <input type="hidden" name="id" value="<?= (int)($editar['id'] ?? 0) ?>">
    <label>Nome<input name="nome" required placeholder="Odonto Premium – Santa Cruz" value="<?= e($editar['nome'] ?? '') ?>"></label>
    <label>Endereço (opcional)<input name="endereco" value="<?= e($editar['endereco'] ?? '') ?>"></label>
    <label>Coordenadas (latitude, longitude)
      <input name="coordenadas" id="coordenadas" required placeholder="-6.2269, -36.0251"
             value="<?= $editar ? e($editar['lat'] . ', ' . $editar['lng']) : '' ?>"></label>
    <button type="button" class="btn sec" id="minha-loc">📍 Usar minha localização atual</button>
    <p class="legenda">Dica: estando dentro da clínica, toque no botão acima. Ou, no Google Maps, clique com o botão direito em cima da clínica e copie os números que aparecem.</p>
    <label>Raio permitido (metros)<input name="raio_m" type="number" min="20" max="2000" value="<?= (int)($editar['raio_m'] ?? 100) ?>"></label>
    <p class="legenda">100 m costuma funcionar bem. Aumente se os funcionários reclamarem que o GPS diz que estão fora estando dentro.</p>
    <button class="btn"><?= $editar ? 'Salvar alterações' : 'Cadastrar clínica' ?></button>
    <?php if ($editar): ?><a href="clinicas.php" class="btn sec">Cancelar</a><?php endif; ?>
  </form>
</section>
</div>
<script>
document.getElementById('minha-loc').onclick = function () {
  var b = this; b.textContent = 'Obtendo localização…';
  navigator.geolocation.getCurrentPosition(function (p) {
    document.getElementById('coordenadas').value = p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6);
    b.textContent = '📍 Localização preenchida (±' + Math.round(p.coords.accuracy) + ' m)';
  }, function () { b.textContent = 'Não foi possível obter a localização (o site precisa estar em https)'; },
  { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
};
</script>
<?php admin_rodape();
