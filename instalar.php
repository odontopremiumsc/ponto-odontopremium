<?php
// Instalação: cria o banco de dados e o primeiro administrador.
// Depois de instalado, esta página fica bloqueada automaticamente.
require __DIR__ . '/inc/bootstrap.php';

if (instalado()) { topo('Instalação'); echo '<main class="conteudo estreito"><div class="alerta ok">O sistema já está instalado. <a href="index.php">Ir para a tela de login</a>.</div></main>'; rodape(); exit; }

$problemas = [];
if (version_compare(PHP_VERSION, '7.4', '<')) $problemas[] = 'PHP 7.4 ou superior é necessário (versão atual: ' . PHP_VERSION . ').';
$drv = cfg('db')['driver'];
if (!in_array($drv === 'mysql' ? 'mysql' : 'sqlite', PDO::getAvailableDrivers(), true)) $problemas[] = "Extensão PDO $drv não está ativa na hospedagem.";
if (!function_exists('imagecreatefromstring')) $problemas[] = 'Extensão GD não está ativa (o sistema funciona, mas as fotos ficam sem o carimbo de data/hora).';
$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) @mkdir($dataDir, 0750, true);
if (!is_writable($dataDir)) $problemas[] = 'A pasta "data" precisa ter permissão de escrita (755 ou 775).';

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $nome = trim($_POST['nome'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $senha = $_POST['senha'] ?? '';
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $erro = 'Preencha nome e um e-mail válido.';
    elseif (strlen($senha) < 8) $erro = 'A senha precisa ter pelo menos 8 caracteres.';
    elseif ($senha !== ($_POST['senha2'] ?? '')) $erro = 'As senhas não conferem.';
    elseif (so_digitos($_POST['cpf'] ?? '') !== '' && !cpf_valido($_POST['cpf'])) $erro = 'CPF inválido (ou deixe em branco).';
    else {
        try {
            criar_tabelas($drv);
            atualizar_banco();
            q("INSERT INTO admins (nome, email, cpf, senha_hash, papel, criado_em) VALUES (?,?,?,?,'principal',?)",
                [$nome, $email, so_digitos($_POST['cpf'] ?? '') ?: null, password_hash($senha, PASSWORD_DEFAULT), agora()]);
            if (!is_dir(cfg('pasta_fotos'))) mkdir(cfg('pasta_fotos'), 0750, true);
            file_put_contents($dataDir . '/instalado.lock', agora());
            flash('Instalação concluída! Agora cadastre suas clínicas. Depois os funcionários podem se cadastrar pelo botão "Criar conta" da tela de login.');
            redirecionar('index.php');
        } catch (Throwable $ex) {
            $erro = 'Erro ao criar o banco: ' . $ex->getMessage();
        }
    }
}

function criar_tabelas($drv) {
    $pk  = $drv === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = $drv === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $sql = [
        "CREATE TABLE IF NOT EXISTS admins (id $pk, nome VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL UNIQUE,
            senha_hash VARCHAR(255) NOT NULL, criado_em DATETIME)$eng",
        "CREATE TABLE IF NOT EXISTS clinicas (id $pk, nome VARCHAR(120) NOT NULL, endereco VARCHAR(255),
            lat DOUBLE NOT NULL, lng DOUBLE NOT NULL, raio_m INT NOT NULL DEFAULT 100, ativa INT NOT NULL DEFAULT 1)$eng",
        "CREATE TABLE IF NOT EXISTS funcionarios (id $pk, nome VARCHAR(120) NOT NULL, cpf VARCHAR(11) NOT NULL UNIQUE,
            senha_hash VARCHAR(255) NOT NULL, cargo VARCHAR(80), clinica_id INT NULL, carga VARCHAR(60) NOT NULL,
            valor_hora DECIMAL(10,2) NULL, inicio_ponto DATE NOT NULL, ativo INT NOT NULL DEFAULT 1, criado_em DATETIME)$eng",
        "CREATE TABLE IF NOT EXISTS marcacoes (id $pk, funcionario_id INT NOT NULL, data_hora DATETIME NOT NULL,
            tipo VARCHAR(40), lat DOUBLE NULL, lng DOUBLE NULL, precisao_m DOUBLE NULL, distancia_m DOUBLE NULL,
            clinica_id INT NULL, dentro_raio INT NOT NULL DEFAULT 1, foto VARCHAR(255) NULL, ip VARCHAR(45),
            user_agent VARCHAR(255), origem VARCHAR(10) NOT NULL DEFAULT 'app', justificativa VARCHAR(255) NULL,
            invalidada INT NOT NULL DEFAULT 0, motivo_invalidacao VARCHAR(255) NULL, admin_id INT NULL,
            hash VARCHAR(64), criado_em DATETIME)$eng",
        "CREATE INDEX idx_marc_func_data ON marcacoes (funcionario_id, data_hora)",
        "CREATE TABLE IF NOT EXISTS abonos (id $pk, funcionario_id INT NULL, data DATE NOT NULL, motivo VARCHAR(160) NOT NULL)$eng",
        "CREATE TABLE IF NOT EXISTS movimentos_banco (id $pk, funcionario_id INT NOT NULL, data DATE NOT NULL,
            minutos INT NOT NULL, descricao VARCHAR(200) NOT NULL, admin_id INT NULL, criado_em DATETIME)$eng",
    ];
    foreach ($sql as $s) { try { db()->exec($s); } catch (PDOException $ex) { if (stripos($s, 'CREATE INDEX') === false) throw $ex; } }
}

topo('Instalação');
?>
<main class="conteudo estreito">
  <div class="logo-grande"><img src="assets/icone.svg" alt=""><h1>Instalação do Ponto</h1><p>Odonto Premium</p></div>
  <?php foreach ($problemas as $p): ?><div class="alerta aviso"><?= e($p) ?></div><?php endforeach; ?>
  <?php if (!is_https()): ?><div class="alerta aviso">Atenção: o site não está em <b>https</b>. A câmera e o GPS do celular só funcionam com https (ative o SSL grátis na hospedagem).</div><?php endif; ?>
  <?php if ($erro): ?><div class="alerta erro"><?= e($erro) ?></div><?php endif; ?>
  <form method="post" class="painel form">
    <?= csrf_field() ?>
    <h2>Cadastro do administrador principal</h2>
    <p class="legenda">Esta é a conta do dono do sistema. Ela aprova os cadastros dos funcionários e pode criar outros administradores (ex.: gerentes).</p>
    <label>Seu nome<input name="nome" required value="<?= e($_POST['nome'] ?? '') ?>"></label>
    <label>E-mail (usado para entrar)<input name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
    <label>CPF (opcional — para entrar também com o CPF)<input name="cpf" inputmode="numeric" placeholder="000.000.000-00" value="<?= e($_POST['cpf'] ?? '') ?>"></label>
    <label>Senha (mínimo 8 caracteres)<input name="senha" type="password" minlength="8" required></label>
    <label>Confirme a senha<input name="senha2" type="password" minlength="8" required></label>
    <button class="btn grande">Criar minha conta e instalar</button>
  </form>
</main>
<?php rodape();
