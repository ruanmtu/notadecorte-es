<?php
/* Radar da Nota de Corte — página 1: dados, acertos e resultado individual. */
require __DIR__ . '/inc/radar.php';
$db = radar_db();

if (isset($_GET['sair'])) {
    unset($_SESSION['radar_pid']);
    setcookie('radar_tk', '', ['expires' => time() - 3600, 'path' => '/']);
    header('Location: index.php');
    exit;
}

$erros = [];
$v = ['nome' => '', 'whatsapp' => '', 'disciplina' => '', 'ppp' => 0, 'pcd' => 0, 'lp' => '', 'eb' => '', 'ap' => '', 'ie' => '', 'ce' => '', 'consentimento' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['nome', 'whatsapp', 'disciplina'] as $k) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $v['nome'] = preg_replace('/\s+/u', ' ', mb_substr($v['nome'], 0, 120));
    $v['ppp'] = empty($_POST['ppp']) ? 0 : 1;
    $v['pcd'] = empty($_POST['pcd']) ? 0 : 1;
    $v['consentimento'] = empty($_POST['consentimento']) ? 0 : 1;
    foreach (RADAR_MATERIAS as $k => $m) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $zap = radar_whatsapp($v['whatsapp']);

    if (!radar_csrf_ok()) $erros[] = 'A página ficou aberta muito tempo. Confira os dados e toque em analisar de novo.';
    if (($_POST['site'] ?? '') !== '') $erros[] = 'Não foi possível registrar.'; // robôs preenchem o campo escondido
    if (mb_strlen($v['nome']) < 3 || !preg_match('/\p{L}/u', $v['nome'])) $erros[] = 'Escreva seu nome.';
    if (!radar_whatsapp_valido($zap)) $erros[] = 'Informe um WhatsApp válido com DDD, por exemplo (85) 99999-9999.';
    if (!radar_disciplina_valida($v['disciplina'])) $erros[] = 'Escolha a disciplina em que você concorre.';
    foreach (RADAR_MATERIAS as $k => [$nome, $max]) {
        if ($v[$k] === '' || !ctype_digit($v[$k]) || (int)$v[$k] > $max) $erros[] = "Informe seus acertos em $nome (de 0 a $max).";
    }
    if (!$v['consentimento']) $erros[] = 'Para calcular seu resultado, marque que concorda com o uso dos seus dados.';
    if (!$erros) {
        $st = $db->prepare("SELECT COUNT(*) FROM radar_historico WHERE ip = ? AND acao IN ('cadastro','atualizacao') AND criado_em > ?");
        $st->execute([radar_ip(), date('Y-m-d H:i:s', time() - 3600)]);
        if ((int)$st->fetchColumn() >= 30) $erros[] = 'Muitos envios seguidos deste aparelho. Tente de novo daqui a uma hora.';
    }

    if (!$erros) {
        $p = radar_pontuar($v);
        $cfg = radar_cfg($db);
        $agora = radar_agora();
        $st = $db->prepare('SELECT * FROM radar_participantes WHERE whatsapp = ?');
        $st->execute([$zap]);
        $existente = $st->fetch();
        $token = $existente['token'] ?? null ?: bin2hex(random_bytes(20));
        $campos = [$v['nome'], $v['disciplina'], $v['ppp'], $v['pcd'], $p['lp'], $p['eb'], $p['ap'], $p['ie'], $p['ce'], $p['p1'], $p['p2'], $p['total'], $p['aproveitamento'], $p['apto'], $cfg['gabarito_ref'], 1, radar_ip()];
        if ($existente) {
            $db->prepare('UPDATE radar_participantes SET nome=?, disciplina=?, ppp=?, pcd=?, lp=?, eb=?, ap=?, ie=?, ce=?, p1=?, p2=?, total=?, aproveitamento=?, apto=?, gabarito_ref=?, consentimento=?, ip=?, token=?, atualizado_em=? WHERE id=?')
               ->execute(array_merge($campos, [$token, $agora, $existente['id']]));
            $pid = (int)$existente['id'];
            $acao = 'atualizacao';
        } else {
            $db->prepare('INSERT INTO radar_participantes (nome, disciplina, ppp, pcd, lp, eb, ap, ie, ce, p1, p2, total, aproveitamento, apto, gabarito_ref, consentimento, ip, token, whatsapp, criado_em, atualizado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
               ->execute(array_merge($campos, [$token, $zap, $agora, $agora]));
            $pid = (int)$db->lastInsertId();
            $acao = 'cadastro';
        }
        $db->prepare('INSERT INTO radar_historico (participante_id, acao, disciplina, ppp, pcd, lp, eb, ap, ie, ce, total, apto, ip, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$pid, $acao, $v['disciplina'], $v['ppp'], $v['pcd'], $p['lp'], $p['eb'], $p['ap'], $p['ie'], $p['ce'], $p['total'], $p['apto'], radar_ip(), $agora]);
        $_SESSION['radar_pid'] = $pid;
        setcookie('radar_tk', $token, ['expires' => time() + 86400 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        header('Location: index.php#resultado');
        exit;
    }
}

$eu = radar_participante_atual();
$editar = isset($_GET['editar']) || $erros || !$eu;
if ($eu && !$erros) {
    foreach (array_keys($v) as $k) $v[$k] = (string)($eu[$k] ?? $v[$k]);
    $v['whatsapp'] = radar_whatsapp_formatado($eu['whatsapp']);
}

radar_topo('Meu resultado', 'notas');
radar_capa('Radar da nota de corte', 'Descubra seu desempenho e acompanhe a concorrência.');
?>
<div class="container rd-pagina">

<?php if ($editar): ?>
<form method="post" action="index.php" class="rd-form" id="dados" data-radar-form novalidate>
  <input type="hidden" name="csrf" value="<?= e(radar_csrf()) ?>">
  <div class="rd-mel" aria-hidden="true"><label>Site <input type="text" name="site" tabindex="-1" autocomplete="off"></label></div>

  <?php if ($erros): ?>
    <div class="alerta alerta-erro" role="alert"><strong>Confira antes de continuar:</strong><ul><?php foreach ($erros as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <section class="rd-bloco" aria-labelledby="t-dados">
    <h2 id="t-dados">Informe seus dados</h2>
    <div class="rd-grade-2">
      <div class="campo">
        <label for="f-nome">Nome</label>
        <input type="text" id="f-nome" name="nome" value="<?= e($v['nome']) ?>" autocomplete="name" maxlength="120" required>
      </div>
      <div class="campo">
        <label for="f-zap">WhatsApp</label>
        <input type="tel" id="f-zap" name="whatsapp" value="<?= e($v['whatsapp']) ?>" autocomplete="tel-national" inputmode="tel" placeholder="(85) 99999-9999" maxlength="20" required data-mascara-zap>
      </div>
    </div>
    <p class="rd-nota">Seu WhatsApp guarda sua nota para você atualizar depois. Nome e WhatsApp nunca aparecem no ranking.</p>

    <div class="campo">
      <label for="f-disc">Disciplina em que você concorre</label>
      <select id="f-disc" name="disciplina" required>
        <option value="">Escolha a disciplina</option>
        <?php foreach (RADAR_DISCIPLINAS as $d): ?><option value="<?= e($d) ?>" <?= $v['disciplina'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
      </select>
    </div>

    <fieldset class="rd-modalidade">
      <legend>Modalidade de concorrência</legend>
      <p>Todos participam da listagem geral. Marque as reservas de vagas para as quais se inscreveu.</p>
      <label class="rd-check"><input type="checkbox" name="ppp" value="1" <?= $v['ppp'] ? 'checked' : '' ?>><span>Pessoa preta ou parda (PPP)</span></label>
      <label class="rd-check"><input type="checkbox" name="pcd" value="1" <?= $v['pcd'] ? 'checked' : '' ?>><span>Pessoa com deficiência (PcD)</span></label>
    </fieldset>
  </section>

  <section class="rd-bloco" id="acertos" aria-labelledby="t-acertos">
    <h2 id="t-acertos">Informe seus acertos</h2>
    <p class="rd-nota">Arraste cada barra até a quantidade de questões que você acertou.</p>
    <div class="rd-sliders">
      <?php foreach (RADAR_MATERIAS as $k => [$nome, $max, $min]): $val = $v[$k]; $tem = $val !== ''; ?>
        <div class="rd-slider <?= $tem ? ((int)$val >= $min ? 'ok' : 'baixo') : 'vazio' ?>" data-slider data-min="<?= $min ?>" data-max="<?= $max ?>">
          <div class="rd-slider-cab">
            <label for="s-<?= $k ?>"><?= e($nome) ?></label>
            <output for="s-<?= $k ?>" aria-live="polite"><strong data-valor><?= $tem ? (int)$val : '–' ?></strong><span>/<?= $max ?></span></output>
          </div>
          <input type="range" id="s-<?= $k ?>" min="0" max="<?= $max ?>" step="1" value="<?= $tem ? (int)$val : 0 ?>" style="--p:<?= $tem ? round((int)$val / $max * 100, 2) : 0 ?>%" aria-describedby="m-<?= $k ?>">
          <input type="hidden" name="<?= $k ?>" value="<?= e($val) ?>" data-campo>
          <p class="rd-slider-min" id="m-<?= $k ?>">Mínimo exigido: <?= $min ?></p>
        </div>
      <?php endforeach; ?>
    </div>

    <label class="rd-check rd-consentimento"><input type="checkbox" name="consentimento" value="1" <?= $v['consentimento'] ? 'checked' : '' ?> required>
      <span>Concordo que o ES Concursos guarde meu nome, WhatsApp, acertos e modalidade para calcular o ranking e entrar em contato comigo. As reservas de vagas (PPP e PcD) só entram nos cálculos e nunca são exibidas individualmente.</span></label>

    <p class="rd-falta" data-falta hidden>Informe os acertos de todas as matérias para continuar.</p>
    <button type="submit" class="btn btn-laranja btn-grande btn-bloco">Analisar meu desempenho</button>
    <?php if ($eu): ?><p class="rd-outro"><a href="index.php#resultado">Voltar ao meu resultado</a> · <a href="index.php?sair=1">Informar outro candidato</a></p><?php endif; ?>
  </section>
</form>
<?php endif; ?>

<?php
if ($eu && !$erros && !isset($_GET['editar'])):
    $cfg = radar_cfg($db);
    $listas = array_values(array_filter(['geral', 'ppp', 'pcd'], fn($l) => $l === 'geral' || (int)$eu[$l] === 1));
    $lista = in_array($_GET['lista'] ?? '', $listas, true) ? $_GET['lista'] : 'geral';
    $res = radar_resumo($db, $eu['disciplina'], $lista, $cfg);
    $p = radar_pontuar($eu);
    $pos = $p['apto'] && $eu['status'] === 'ativo' ? radar_posicao($res['aptos_lista'], $eu) : null;
    $proj = $res['projecao'];
    $sit = radar_situacao($p, $proj);
    [$msgT, $msgX] = RADAR_MENSAGENS[$sit];
    radar_registrar_consulta($eu);
    $pct = fn($x) => round($x / 80 * 100, 3) . '%';
?>
<section class="rd-bloco rd-resultado" id="resultado" aria-labelledby="t-res">
  <div class="rd-res-cab">
    <h2 id="t-res">Resultado individual <span><?= e($eu['disciplina']) ?></span></h2>
    <p class="rd-res-quem"><?= e($eu['nome']) ?></p>
  </div>

  <?php if (count($listas) > 1): ?>
    <nav class="rd-abas" aria-label="Listagem analisada">
      <?php foreach ($listas as $l): ?><a href="?lista=<?= $l ?>#resultado" class="<?= $l === $lista ? 'ativo' : '' ?>" <?= $l === $lista ? 'aria-current="true"' : '' ?>><?= e(RADAR_LISTAS[$l]) ?></a><?php endforeach; ?>
    </nav>
  <?php endif; ?>

  <div class="rd-numeros">
    <div class="rd-num rd-num-forte"><span class="rd-num-rot">Pontuação total</span><strong><?= $p['total'] ?><small>/80</small></strong></div>
    <div class="rd-num rd-num-forte"><span class="rd-num-rot">Aproveitamento</span><strong><?= radar_num($p['aproveitamento']) ?><small>%</small></strong></div>
    <div class="rd-num"><span class="rd-num-rot">Posição no ranking colaborativo</span><strong><?= $pos ? e(radar_posicao_texto($pos)) : '—' ?></strong><?php if (!$pos): ?><small class="rd-num-obs">Só quem atinge o perfil mínimo entra no ranking</small><?php elseif ($pos[0] !== $pos[1]): ?><small class="rd-num-obs">Empate: a idade decide e não é coletada</small><?php endif; ?></div>
    <div class="rd-num"><span class="rd-num-rot">Participantes aptos cadastrados</span><strong><?= radar_num($res['aptos']) ?></strong></div>
  </div>

  <dl class="rd-info">
    <div><dt>Perfil mínimo</dt><dd class="<?= $p['apto'] ? 'rd-ok' : 'rd-erro' ?>"><?= $p['apto'] ? 'Atingido' : 'Não atingido' ?></dd></div>
    <div><dt>Nota de corte estimada</dt><dd><?= $proj ? e(radar_pts($proj['central'])) . ' pontos' : 'Aguardando dados' ?><?php if ($proj): ?><small class="rd-janela">faixa de <?= e(radar_janela_texto($proj)) ?></small><?php endif; ?></dd></div>
    <div><dt>Limite da <?= $lista === 'geral' ? 'listagem geral' : 'listagem ' . e(RADAR_LISTAS_CURTO[$lista]) ?></dt><dd><?= $res['limite'] ? radar_num($res['limite']) . ' candidatos' : 'Aguardando vagas oficiais' ?></dd></div>
  </dl>

  <?= $proj ? radar_barra_convergencia($proj, $res['aptos'], $res['limite']) : radar_sem_projecao($res['motivo']) ?>
  <?= radar_aviso_projecao() ?>

  <?php
  // edital 13.4: habilitado para a prova prática quem estiver dentro do limite em pelo menos uma listagem
  $conv = [];
  if ($p['apto'] && $eu['status'] === 'ativo') {
      foreach ($listas as $l) {
          $rl = $l === $lista ? $res : radar_resumo($db, $eu['disciplina'], $l, $cfg);
          $po = $rl['limite'] ? radar_posicao($rl['aptos_lista'], $eu) : null;
          if ($po) $conv[$l] = [$po, $rl['limite']];
      }
  }
  if ($conv): $dentro = array_filter($conv, fn($c) => $c[0][1] <= $c[1]); ?>
  <div class="rd-conv <?= $dentro ? 'rd-conv-ok' : '' ?>">
    <p><strong>Convocação para a prova prática</strong> Pelo edital (item 13.4), basta ficar dentro do limite em pelo menos uma listagem. No ranking colaborativo de hoje:</p>
    <ul>
      <?php foreach ($conv as $l => [$po, $lim]): $ok = $po[1] <= $lim; ?>
        <li class="<?= $ok ? 'rd-ok' : '' ?>"><?= e(RADAR_LISTAS[$l]) ?>: <b><?= e(radar_posicao_texto($po)) ?></b> de <?= radar_num($lim) ?> convocados · <?= $ok ? 'dentro do limite' : ($po[0] <= $lim ? 'no limite, depende do desempate' : 'fora do limite') ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="rd-barra-caixa">
    <div class="rd-barra <?= $proj ? '' : 'rd-barra-neutra' ?>" role="img" aria-label="Sua nota <?= $p['total'] ?> numa escala de 0 a 80<?= $proj ? ', nota de corte ' . radar_pts($proj['central']) . ($proj['tipo'] === 'estimada' ? ', faixa de ' . radar_janela_texto($proj) : '') : '' ?>">
      <span class="rd-zona rd-z-vermelho" style="left:0;width:<?= $pct(40) ?>"></span>
      <?php if ($proj): ?>
        <span class="rd-zona rd-z-amarelo" style="left:<?= $pct(40) ?>;width:<?= $pct(max(0, $proj['min'] - 40)) ?>"></span>
        <?php $j0 = min($proj['min'], $proj['central'] - 0.4); $j1 = max($proj['max'], $proj['central'] + 0.4); ?><span class="rd-zona rd-z-faixa" style="left:<?= $pct($j0) ?>;width:<?= $pct($j1 - $j0) ?>"></span>
        <span class="rd-central" style="left:<?= $pct($proj['central']) ?>"></span>
        <span class="rd-zona rd-z-verde" style="left:<?= $pct($proj['max']) ?>;width:<?= $pct(80 - $proj['max']) ?>"></span>
      <?php else: ?>
        <span class="rd-zona rd-z-neutro" style="left:<?= $pct(40) ?>;width:<?= $pct(40) ?>"></span>
      <?php endif; ?>
      <span class="rd-marcador" style="left:<?= $pct($p['total']) ?>"><span>Você <?= $p['total'] ?></span></span>
    </div>
    <div class="rd-escala" aria-hidden="true">
      <span style="left:0">0</span><span style="left:<?= $pct(40) ?>">40</span>
      <?php if ($proj): ?><span class="rd-escala-faixa" style="left:<?= $pct($proj['central']) ?>"><?= e(radar_faixa_texto($proj, false)) ?></span><?php endif; ?>
      <span style="left:100%">80</span>
    </div>
    <?php if ($proj): ?>
    <ul class="rd-legenda">
      <li><i class="rd-z-vermelho"></i>Abaixo de 40</li><li><i class="rd-z-amarelo"></i>Abaixo da faixa</li><li><i class="rd-z-faixa"></i>Faixa da nota de corte</li><li><i class="rd-z-verde"></i>Acima da faixa</li>
    </ul>
    <?php endif; ?>
  </div>

  <div class="rd-msg rd-msg-<?= $sit ?>" role="status">
    <strong><?= e($msgT) ?></strong>
    <p><?= e($msgX) ?></p>
    <?php if ($p['falhas']): ?><ul><?php foreach ($p['falhas'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul><?php endif; ?>
  </div>

  <div class="rd-acoes">
    <a class="btn btn-contorno btn-grande" href="index.php?editar=1#acertos"><?= radar_icone('lapis', 18) ?>Atualizar meus acertos</a>
    <a class="btn btn-azul btn-grande" href="ranking.php?disciplina=<?= rawurlencode($eu['disciplina']) ?>&amp;lista=<?= $lista ?>"><?= radar_icone('grafico', 18) ?>Consultar ranking da minha disciplina</a>
  </div>
  <p class="rd-outro">Não é <?= e(strtok($eu['nome'], ' ')) ?>? <a href="index.php?sair=1">Informar outro candidato</a></p>
</section>
<?php endif; ?>

</div>
<?php radar_rodape(); ?>
