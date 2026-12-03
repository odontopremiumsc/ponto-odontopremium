<?php
// =====================================================================
//  Cálculo de horas trabalhadas, saldo diário e banco de horas
// =====================================================================

// "480,480,480,480,480,240,0" -> [seg..dom] em minutos
function carga_array($carga) {
    $p = array_map('intval', explode(',', (string)$carga));
    return array_pad(array_slice($p, 0, 7), 7, 0);
}

function marcacoes_validas($fid, $ini, $fim) {
    return q('SELECT m.*, c.nome AS clinica_nome FROM marcacoes m
              LEFT JOIN clinicas c ON c.id = m.clinica_id
              WHERE m.funcionario_id = ? AND m.invalidada = 0 AND m.data_hora >= ? AND m.data_hora <= ?
              ORDER BY m.data_hora',
        [$fid, "$ini 00:00:00", "$fim 23:59:59"])->fetchAll();
}

function abonos_mapa($fid, $ini, $fim) {
    $r = [];
    foreach (q('SELECT data, motivo FROM abonos WHERE (funcionario_id = ? OR funcionario_id IS NULL)
                AND data >= ? AND data <= ?', [$fid, $ini, $fim]) as $a) {
        $r[$a['data']] = $a['motivo'];
    }
    return $r;
}

/**
 * Calcula dia a dia entre $ini e $fim (Y-m-d, inclusive).
 * Regras:
 *  - Marcações são pareadas na ordem: 1ª-2ª, 3ª-4ª... (entrada/saída).
 *  - Dias antes do "início do controle de ponto" do funcionário não contam.
 *  - O dia de hoje e os futuros não entram no saldo (o dia ainda não terminou).
 *  - Feriados/abonos zeram a carga esperada daquele dia.
 *  - Tolerância diária (CLT art. 58 §1º): diferença até X min vira zero.
 */
function calcular_periodo($func, $ini, $fim) {
    $carga  = carga_array($func['carga']);
    $inicio = $func['inicio_ponto'] ?: '0000-00-00';
    $tol    = (int)cfg('tolerancia_diaria_min');
    $hoje   = hoje();

    $porDia = [];
    foreach (marcacoes_validas($func['id'], $ini, $fim) as $m) {
        $porDia[substr($m['data_hora'], 0, 10)][] = $m;
    }
    $abonos = abonos_mapa($func['id'], $ini, $fim);

    $dias = [];
    $tot = ['trabalhado' => 0, 'esperado' => 0, 'saldo' => 0, 'positivo' => 0, 'negativo' => 0,
            'incompletos' => 0, 'faltas' => 0];

    $d = new DateTime($ini); $f = new DateTime($fim);
    while ($d <= $f) {
        $ds  = $d->format('Y-m-d');
        $dow = (int)$d->format('N') - 1;
        $lista = $porDia[$ds] ?? [];
        $n = count($lista);
        $trab = 0;
        for ($i = 0; $i + 1 < $n; $i += 2) {
            $trab += intdiv(strtotime($lista[$i + 1]['data_hora']) - strtotime($lista[$i]['data_hora']), 60);
        }
        $abono    = $abonos[$ds] ?? null;
        $ativo    = $ds >= $inicio;
        $esperado = (!$ativo || $abono !== null) ? 0 : $carga[$dow];
        $fechado  = $ativo && $ds < $hoje;
        $saldo = null;
        if ($fechado) {
            $saldo = $trab - $esperado;
            if (abs($saldo) <= $tol) $saldo = 0;
            $tot['trabalhado'] += $trab;
            $tot['esperado']   += $esperado;
            $tot['saldo']      += $saldo;
            if ($saldo > 0) $tot['positivo'] += $saldo; else $tot['negativo'] += $saldo;
            if ($n % 2 === 1) $tot['incompletos']++;
            if ($n === 0 && $esperado > 0) $tot['faltas']++;
        }
        $dias[] = [
            'data' => $ds, 'dow' => $dow, 'marcacoes' => $lista, 'trabalhado' => $trab,
            'esperado' => $esperado, 'saldo' => $saldo, 'abono' => $abono,
            'incompleto' => $n % 2 === 1, 'ativo' => $ativo, 'fechado' => $fechado,
            'hoje' => $ds === $hoje,
        ];
        $d->modify('+1 day');
    }
    return ['dias' => $dias, 'tot' => $tot];
}

// Saldo do banco de horas acumulado até a data (inclusive)
function banco_ate($func, $data) {
    $inicio = $func['inicio_ponto'] ?: hoje();
    $saldo = 0;
    if ($data >= $inicio) {
        $saldo += calcular_periodo($func, $inicio, $data)['tot']['saldo'];
    }
    $saldo += (int)q('SELECT COALESCE(SUM(minutos), 0) FROM movimentos_banco WHERE funcionario_id = ? AND data <= ?',
        [$func['id'], $data])->fetchColumn();
    return $saldo;
}

// Relatório (espelho) do mês
function relatorio_mes($func, $ano, $mes) {
    $ini = sprintf('%04d-%02d-01', $ano, $mes);
    $fim = date('Y-m-t', strtotime($ini));
    $calc = calcular_periodo($func, $ini, $fim);
    $anterior = banco_ate($func, date('Y-m-d', strtotime("$ini -1 day")));
    $movs = q('SELECT * FROM movimentos_banco WHERE funcionario_id = ? AND data >= ? AND data <= ? ORDER BY data, id',
        [$func['id'], $ini, $fim])->fetchAll();
    $somaMovs = array_sum(array_map(function ($m) { return (int)$m['minutos']; }, $movs));
    $calc['ini'] = $ini; $calc['fim'] = $fim;
    $calc['banco_anterior'] = $anterior;
    $calc['movimentos'] = $movs;
    $calc['soma_movimentos'] = $somaMovs;
    $calc['banco_final'] = $anterior + $calc['tot']['saldo'] + $somaMovs;
    return $calc;
}
