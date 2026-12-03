<?php
// Autocadastro do funcionário: dados básicos + selfie de referência.
// O cadastro fica "aguardando aprovação" até um administrador aprovar.
require __DIR__ . '/inc/bootstrap.php';
if (!instalado()) redirecionar('instalar.php');

$clinicas = q('SELECT id, nome FROM clinicas WHERE ativa = 1 ORDER BY nome')->fetchAll();
$erro = '';
$ok = false;
$v = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $nome  = trim(preg_replace('/\s+/', ' ', $v['nome'] ?? ''));
    $cpf   = so_digitos($v['cpf'] ?? '');
    $nasc  = $v['nascimento'] ?? '';
    $tel   = so_digitos($v['telefone'] ?? '');
    $email = strtolower(trim($v['email'] ?? ''));
    $cargo = trim($v['cargo'] ?? '');
    $clin  = (int)($v['clinica_id'] ?? 0);
    $senha = (string)($v['senha'] ?? '');

    // Limite simples contra cadastros em massa
    $recentes = array_filter($_SESSION['cadastros'] ?? [], function ($t) { return $t > time() - 3600; });

    if (!empty($v['site'])) {                       // campo-isca invisível (robôs preenchem)
        $ok = true;
    } elseif (count($recentes) >= 3) {
        $erro = 'Muitos cadastros feitos deste aparelho. Tente novamente mais tarde.';
    } elseif (mb_strlen($nome) < 5 || strpos($nome, ' ') === false) {
        $erro = 'Informe seu nome completo.';
    } elseif (!cpf_valido($cpf)) {
        $erro = 'CPF inválido. Confira os números.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nasc) || $nasc > date('Y-m-d', strtotime('-14 years')) || $nasc < '1930-01-01') {
        $erro = 'Informe sua data de nascimento.';
    } elseif (strlen($tel) < 10 || strlen($tel) > 11) {
        $erro = 'Informe seu celular com DDD.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'E-mail inválido (ou deixe em branco).';
    } elseif ($cargo === '') {
        $erro = 'Informe seu cargo/função.';
    } elseif ($clinicas && !in_array($clin, array_map('intval', array_column($clinicas, 'id')), true)) {
        $erro = 'Escolha a clínica onde você trabalha.';
    } elseif (!preg_match('/^\d{4,8}$/', $senha)) {
        $erro = 'A senha deve ter de 4 a 8 números.';
    } elseif ($senha !== ($v['senha2'] ?? '')) {
        $erro = 'As senhas não conferem.';
    } elseif (empty($v['aceite'])) {
        $erro = 'É preciso concordar com o uso da foto e da localização para o controle de ponto.';
    } else {
        $existe = q('SELECT id, situacao FROM funcionarios WHERE cpf = ?', [$cpf])->fetch();
        if ($existe && $existe['situacao'] === 'pendente') {
            $erro = 'Já existe um cadastro com este CPF aguardando aprovação.';
        } elseif ($existe && $existe['situacao'] !== 'recusado') {
            $erro = 'Este CPF já está cadastrado. Entre com seu CPF e senha na tela inicial.';
        } else {
            $foto = salvar_foto_dataurl($v['foto'] ?? '', 'cadastro', 'ref_' . $cpf);
            if (!$foto) {
                $erro = 'Tire a selfie antes de enviar o cadastro.';
            } else {
                $dados = [$nome, password_hash($senha, PASSWORD_DEFAULT), $cargo, $clin ?: null, $nasc, $tel, $email ?: null, $foto];
                if ($existe) { // cadastro recusado antes: permite tentar de novo
                    q("UPDATE funcionarios SET nome=?, senha_hash=?, cargo=?, clinica_id=?, nascimento=?, telefone=?, email=?, foto_ref=?,
                       situacao='pendente', ativo=0, motivo_recusa=NULL, origem_cadastro='auto', criado_em=? WHERE id=?",
                        array_merge($dados, [agora(), $existe['id']]));
                } else {
                    q("INSERT INTO funcionarios (nome, senha_hash, cargo, clinica_id, nascimento, telefone, email, foto_ref, cpf,
                         carga, inicio_ponto, ativo, situacao, origem_cadastro, criado_em)
                       VALUES (?,?,?,?,?,?,?,?,?, '480,480,480,480,480,240,0', ?, 0, 'pendente', 'auto', ?)",
                        array_merge($dados, [$cpf, hoje(), agora()]));
                }
                $_SESSION['cadastros'][] = time();
                $ok = true;
            }
        }
    }
}

topo('Cadastro');
?>
<main class="conteudo estreito">
  <div class="logo-grande"><img src="assets/icone.svg" alt=""><h1>Criar conta</h1><p>Odonto Premium · Ponto eletrônico</p></div>

<?php if ($ok): ?>
  <div class="painel centro">
    <h2>✅ Cadastro enviado!</h2>
    <p>Agora a administração vai conferir seus dados e aprovar seu acesso.</p>
    <p>Depois da aprovação, é só entrar com <b>seu CPF</b> e a <b>senha que você criou</b>.</p>
    <a class="btn grande" href="index.php">Ir para a tela de login</a>
  </div>
<?php elseif (!$clinicas): ?>
  <div class="alerta aviso">O cadastro ainda não está disponível. Fale com a administração.</div>
<?php else: ?>
  <?php if ($erro): ?><div class="alerta erro"><?= e($erro) ?></div><?php endif; ?>
  <form method="post" class="painel form" id="form-cadastro" novalidate>
    <?= csrf_field() ?>
    <input type="text" name="site" value="" tabindex="-1" autocomplete="off" class="isca" aria-hidden="true">

    <h2>1. Sua selfie</h2>
    <p class="legenda">Ela será usada pela administração para conferir as fotos do ponto. Fique num lugar claro, olhando para a câmera.</p>
    <div class="selfie-cadastro">
      <div class="painel camera"><video id="video" autoplay playsinline muted></video>
        <img id="previa" alt="Sua selfie" hidden><div id="cam-msg" class="cam-msg">Abrindo a câmera…</div></div>
      <canvas id="canvas" hidden></canvas>
      <button type="button" class="btn" id="tirar" disabled>📸 Tirar selfie</button>
      <button type="button" class="btn sec" id="refazer" hidden>Tirar outra</button>
      <label class="btn sec" id="arquivo-label" hidden>📷 Abrir câmera do celular<input type="file" id="arquivo" accept="image/*" capture="user" hidden></label>
      <input type="hidden" name="foto" id="foto">
    </div>

    <h2>2. Seus dados</h2>
    <label>Nome completo<input name="nome" required autocomplete="name" value="<?= e($v['nome'] ?? '') ?>"></label>
    <label>CPF<input name="cpf" inputmode="numeric" required placeholder="000.000.000-00" value="<?= e($v['cpf'] ?? '') ?>"></label>
    <label>Data de nascimento<input name="nascimento" type="date" required value="<?= e($v['nascimento'] ?? '') ?>"></label>
    <label>Celular com DDD<input name="telefone" inputmode="tel" required placeholder="(84) 99999-9999" autocomplete="tel" value="<?= e($v['telefone'] ?? '') ?>"></label>
    <label>E-mail (opcional)<input name="email" type="email" autocomplete="email" value="<?= e($v['email'] ?? '') ?>"></label>
    <label>Cargo / função<input name="cargo" required placeholder="Recepcionista, ASB, Técnico em radiologia…" value="<?= e($v['cargo'] ?? '') ?>"></label>
    <label>Clínica onde trabalha
      <select name="clinica_id" required><option value="">Escolha…</option>
        <?php foreach ($clinicas as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($v['clinica_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?>
      </select></label>

    <h2>3. Crie sua senha</h2>
    <label>Senha (de 4 a 8 números)<input name="senha" type="password" inputmode="numeric" pattern="\d{4,8}" required autocomplete="new-password"></label>
    <label>Repita a senha<input name="senha2" type="password" inputmode="numeric" pattern="\d{4,8}" required autocomplete="new-password"></label>

    <label class="aceite"><input type="checkbox" name="aceite" value="1" <?= !empty($v['aceite']) ? 'checked' : '' ?>>
      <span>Concordo que a Odonto Premium use minha foto e minha localização <b>apenas no momento de registrar o ponto</b>, para controle da jornada de trabalho (LGPD).</span></label>

    <button class="btn grande" id="enviar">Enviar cadastro</button>
    <p class="legenda centro">Já tem conta? <a href="index.php">Entrar</a></p>
  </form>
  <script src="assets/cadastro.js?v=1"></script>
<?php endif; ?>
</main>
<?php rodape();
