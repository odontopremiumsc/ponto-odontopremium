<?php
// =====================================================================
//  CONFIGURAÇÕES DO PONTO ELETRÔNICO — Odonto Premium
//  Edite os valores abaixo se precisar. Depois de instalado, normalmente
//  não é preciso mexer aqui.
// =====================================================================
return [
    'app_nome' => 'Odonto Premium · Ponto',

    // Fuso horário oficial usado em TODAS as marcações (horário do servidor,
    // não o do celular do funcionário — assim ninguém consegue "adiantar" o relógio).
    'timezone' => 'America/Fortaleza',

    // Banco de dados. 'sqlite' funciona sem configurar nada.
    // Para usar MySQL, troque driver para 'mysql' e preencha os dados.
    'db' => [
        'driver'      => 'sqlite',
        'sqlite_path' => __DIR__ . '/data/ponto.sqlite',
        'mysql_host'  => 'localhost',
        'mysql_db'    => '',
        'mysql_user'  => '',
        'mysql_pass'  => '',
    ],

    // Onde as selfies ficam guardadas (pasta protegida, não acessível pela internet).
    'pasta_fotos' => __DIR__ . '/data/fotos',

    // GPS
    'bloquear_fora_do_raio' => true,  // true = não deixa bater ponto fora da clínica
    'folga_precisao_gps_m'  => 50,    // tolerância extra por imprecisão do GPS (metros)
    'precisao_maxima_m'     => 300,   // acima disso o GPS é considerado ruim e pede para tentar de novo

    // Regras de jornada
    // CLT art. 58 §1º: variações de até 5 min por marcação, limitadas a 10 min no dia,
    // não contam como extra nem como atraso.
    'tolerancia_diaria_min' => 10,
    'adicional_hora_extra'  => 0.50,  // 50%
    'intervalo_minimo_entre_marcacoes_min' => 1, // evita toque duplo no botão

    // Por quantos dias o funcionário fica logado no celular dele
    'sessao_dias' => 30,
];
