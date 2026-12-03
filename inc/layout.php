<?php
// Cabeçalhos, menus e o "espelho de ponto" (tabela do mês), usados pelo
// funcionário e pelo administrador.

function topo($titulo, $base = '', $extraHead = '') {
    $app = e(cfg('app_nome'));
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
       . '<meta name="theme-color" content="#23272e">'
       . '<link rel="manifest" href="' . $base . 'manifest.json">'
       . '<link rel="icon" href="' . $base . 'assets/icone.svg" type="image/svg+xml">'
       . '<link rel="apple-touch-icon" href="' . $base . 'assets/icone.svg">'
       . '<link rel="stylesheet" href="' . $base . 'assets/estilo.css?v=1">'
       . '<title>' . e($titulo) . ' · ' . $app . '</title>' . $extraHead . '</head><body>';
}

function rodape() { echo '</body></html>'; }

function mostrar_flash() {
    foreach (flash() as [$tipo, $msg]) {
        echo '<div class="alerta ' . e($tipo) . '">' . e($msg) . '</div>';
    }
}

function admin_topo($titulo, $ativo = '') {
    topo($titulo, '../');
    $adm = admin_logado();
    $pend = pendentes_aprovacao();
    $itens = [
        'index.php' => 'Hoje',
        'aprovacoes.php' => 'Aprovações' . ($pend ? '<span class="selo">' . $pend . '</span>' : ''),
        'marcacoes.php' => 'Marcações', 'relatorio.php' => 'Banco de horas',
        'funcionarios.php' => 'Funcionários', 'clinicas.php' => 'Clínicas', 'abonos.php' => 'Feriados e abonos',
    ];
    if ($adm && e_principal($adm)) $itens['administradores.php'] = 'Administradores';
    $itens['conta.php'] = 'Minha conta';
    echo '<header class="barra admin"><div class="marca"><img src="../assets/icone.svg" alt=""><span>Odonto Premium <small>'
       . ($adm ? e(explode(' ', $adm['nome'])[0]) . ' · ' . nome_papel($adm['papel'] ?? 'principal') : 'Administração') . '</small></span></div>'
       . '<nav>';
    foreach ($itens as $url => $rot) {
        echo '<a href="' . $url . '"' . ($ativo === $url ? ' class="ativo"' : '') . '>' . $rot . '</a>';
    }
    if (!empty($_SESSION['func_id'])) echo '<a href="../index.php">Bater ponto</a>';
    echo '<a href="../index.php?sair=1" class="sair">Sair</a></nav></header><main class="conteudo largo">';
    echo '<h1>' . e($titulo) . '</h1>';
    mostrar_flash();
}
function admin_rodape() { echo '</main>'; rodape(); }

// Tabela de espelho de ponto do mês
function render_espelho($func, $rel, $admin = false) {
    $ds = dias_semana();
    $t = $rel['tot'];
    echo '<div class="cards">';
    echo '<div class="card"><span>Trabalhado no mês</span><b>' . fmt_min($t['trabalhado']) . '</b></div>';
    echo '<div class="card"><span>Previsto no mês</span><b>' . fmt_min($t['esperado']) . '</b></div>';
    echo '<div class="card ' . ($t['saldo'] >= 0 ? 'pos' : 'neg') . '"><span>Saldo do mês</span><b>' . fmt_min($t['saldo'], true) . '</b></div>';
    echo '<div class="card ' . ($rel['banco_final'] >= 0 ? 'pos' : 'neg') . '"><span>Banco de horas total</span><b>' . fmt_min($rel['banco_final'], true) . '</b></div>';
    echo '</div>';
    if ($t['incompletos'] > 0) {
        echo '<div class="alerta aviso">' . $t['incompletos'] . ' dia(s) com marcação ímpar (faltou bater entrada ou saída). '
           . ($admin ? 'Corrija em <a href="marcacoes.php?funcionario_id=' . (int)$func['id'] . '">Marcações</a>.' : 'Avise o administrador.')
           . '</div>';
    }
    echo '<div class="tabela-wrap"><table class="tabela espelho"><thead><tr><th>Dia</th><th>Marcações</th><th>Trabalhado</th><th>Previsto</th><th>Saldo</th></tr></thead><tbody>';
    foreach ($rel['dias'] as $d) {
        if (!$d['ativo']) continue;
        $cls = [];
        if ($d['dow'] >= 5) $cls[] = 'fds';
        if ($d['hoje']) $cls[] = 'hoje';
        if ($d['incompleto']) $cls[] = 'incompleto';
        echo '<tr class="' . implode(' ', $cls) . '"><td><b>' . date('d/m', strtotime($d['data'])) . '</b> <small>' . $ds[$d['dow']] . '</small></td><td>';
        if ($d['abono']) echo '<span class="tag">' . e($d['abono']) . '</span> ';
        foreach ($d['marcacoes'] as $m) {
            $tit = e($m['tipo'] . ($m['clinica_nome'] ? ' · ' . $m['clinica_nome'] : '') . ($m['origem'] === 'manual' ? ' · lançada manualmente' : ''));
            echo '<span class="hora' . ($m['origem'] === 'manual' ? ' manual' : '') . '" title="' . $tit . '">' . substr($m['data_hora'], 11, 5) . '</span>';
        }
        if (!$d['marcacoes'] && !$d['abono'] && $d['fechado'] && $d['esperado'] > 0) echo '<span class="tag neg">Falta</span>';
        if ($d['incompleto']) echo ' <span class="tag aviso">incompleto</span>';
        echo '</td><td>' . ($d['trabalhado'] ? fmt_min($d['trabalhado']) : '—') . '</td>';
        echo '<td>' . ($d['esperado'] ? fmt_min($d['esperado']) : '—') . '</td>';
        $s = $d['saldo'];
        echo '<td class="' . ($s > 0 ? 'pos' : ($s < 0 ? 'neg' : '')) . '">' . ($s === null ? ($d['hoje'] ? '<small>em andamento</small>' : '—') : (($d['esperado'] == 0 && $d['trabalhado'] == 0) ? '—' : fmt_min($s, true))) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<p class="legenda">Horários com borda tracejada foram lançados manualmente pelo administrador. '
       . 'Diferenças de até ' . (int)cfg('tolerancia_diaria_min') . ' min no dia não são contadas (CLT art. 58 §1º).</p>';
}
