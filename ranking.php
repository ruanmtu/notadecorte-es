<?php
/* Radar da Nota de Corte — página 2: ranking colaborativo por disciplina (sem nomes). */
require __DIR__ . '/inc/radar.php';
$db = radar_db();
$cfg = radar_cfg($db);
$eu = radar_participante_atual();

$disc = (string)($_GET['disciplina'] ?? '');
if (!radar_disciplina_valida($disc)) $disc = $eu['disciplina'] ?? RADAR_DISCIPLINAS[0];
$lista = array_key_exists($_GET['lista'] ?? '', RADAR_LISTAS) ? $_GET['lista'] : 'geral';
$r = radar_resumo($db, $disc, $lista, $cfg);
if ($eu) radar_registrar_consulta($eu);

$maxFaixa = max(1, ...array_values($r['faixas']));
$minhaFaixa = null;
if ($eu && $eu['disciplina'] === $disc && (int)$eu['apto'] === 1 && ($lista === 'geral' || (int)$eu[$lista] === 1)) {
    foreach (RADAR_FAIXAS as [$a, $b]) if ($eu['total'] >= $a && $eu['total'] <= $b) $minhaFaixa = "{$a}–{$b}";
}

radar_topo('Ranking', 'ranking');
radar_capa('Radar da nota de corte', 'Acompanhe o desempenho dos candidatos e as projeções de classificação.');
?>
<div class="container rd-pagina">
  <form class="rd-bloco rd-filtros" method="get" action="ranking.php" data-auto-envio>
    <div class="campo">
      <label for="r-disc">Disciplina</label>
      <select id="r-disc" name="disciplina">
        <?php foreach (RADAR_DISCIPLINAS as $d): ?><option value="<?= e($d) ?>" <?= $d === $disc ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="campo">
      <label for="r-lista">Listagem de concorrência</label>
      <select id="r-lista" name="lista">
        <?php foreach (RADAR_LISTAS as $k => $rot): ?><option value="<?= $k ?>" <?= $k === $lista ? 'selected' : '' ?>><?= e($rot) ?></option><?php endforeach; ?>
      </select>
    </div>
    <noscript><button class="btn btn-azul" type="submit">Ver ranking</button></noscript>
  </form>

  <section class="rd-bloco" aria-labelledby="t-rank">
    <div class="rd-res-cab">
      <h2 id="t-rank">Ranking colaborativo <span><?= e($disc) ?></span></h2>
      <?php if ($lista !== 'geral'): ?><p class="rd-res-quem"><?= e(RADAR_LISTAS[$lista]) ?></p><?php endif; ?>
    </div>

    <div class="rd-numeros">
      <div class="rd-num rd-num-forte"><span class="rd-num-rot">Participantes cadastrados</span><strong><?= radar_num($r['participantes']) ?></strong></div>
      <div class="rd-num rd-num-forte"><span class="rd-num-rot">Participantes com perfil</span><strong><?= radar_num($r['aptos']) ?></strong></div>
      <div class="rd-num"><span class="rd-num-rot">Média dos aptos</span><strong><?= radar_num($r['media'], 1) ?></strong></div>
      <div class="rd-num"><span class="rd-num-rot">Maior nota cadastrada</span><strong><?= radar_num($r['maior']) ?></strong></div>
    </div>

    <dl class="rd-info rd-info-3">
      <div><dt>Inscritos no concurso</dt><dd><?= $r['inscritos'] ? radar_num($r['inscritos']) : 'Aguardando dado oficial' ?></dd></div>
      <div><dt>Vagas imediatas</dt><dd><?= $r['vagas'] ? radar_num($r['vagas']) : 'Aguardando dado oficial' ?></dd></div>
      <div><dt>Limite de convocação utilizado</dt><dd><?= $r['limite'] ? radar_num($r['limite']) : '—' ?></dd></div>
      <div><dt>Aptos que faltam para o limite</dt><dd><?= !$r['limite'] ? '—' : ($r['aptos'] >= $r['limite'] ? 'Limite completo' : radar_num($r['limite'] - $r['aptos'])) ?></dd></div>
      <div><dt>Nota de corte <?= $r['projecao'] && $r['projecao']['tipo'] === 'observada' ? 'observada' : 'estimada' ?></dt><dd class="rd-destaque"><?= e(radar_faixa_texto($r['projecao'])) ?><?php if ($r['projecao'] && $r['projecao']['tipo'] === 'estimada'): ?><small class="rd-janela">faixa de <?= e(radar_janela_texto($r['projecao'])) ?></small><?php endif; ?></dd></div>
      <div><dt>Última atualização</dt><dd><?= e(radar_data($r['atualizado'])) ?></dd></div>
    </dl>
    <?php $min = (int)$cfg['amostra_minima']; $pj = $r['projecao']; if ($r['limite']): ?>
      <p class="rd-nota"><?php if ($r['aptos'] < $min): ?>A estimativa da nota de corte começa quando houver <?= $min ?> candidatos aptos cadastrados nesta listagem (faltam <?= $min - $r['aptos'] ?>).
      <?php elseif ($pj && $pj['tipo'] === 'estimada'): ?>Estimativa com os <?= radar_num($r['aptos']) ?> aptos cadastrados: a nota central é a do <?= radar_num($pj['posicao']) ?>º colocado (aptos ÷ 4). A faixa fica mais estreita conforme mais aptos se cadastram. Ao chegar a <?= radar_num($r['limite']) ?> aptos, vale a nota de quem está na posição <?= radar_num($r['limite']) ?>º.
      <?php elseif ($pj): ?>Já há <?= radar_num($r['aptos']) ?> aptos cadastrados: a nota de corte é a de quem ocupa a posição <?= radar_num($r['limite']) ?>º.<?php endif; ?></p>
    <?php endif; ?>
  </section>

  <section class="rd-bloco" aria-labelledby="t-dist">
    <h2 id="t-dist">Distribuição das notas dos aptos</h2>
    <?php if ($r['aptos'] === 0): ?>
      <p class="rd-vazio">Ainda não há candidatos aptos cadastrados nesta listagem. <a href="index.php">Informe seus acertos</a> e ajude a montar o ranking.</p>
    <?php else: ?>
    <div class="rd-grafico" role="img" aria-label="Candidatos aptos por faixa de pontuação: <?= e(implode('; ', array_map(fn($k, $n) => "$k pontos: $n", array_keys($r['faixas']), $r['faixas']))) ?>">
      <?php foreach ($r['faixas'] as $faixa => $n): $minha = $faixa === $minhaFaixa; ?>
        <div class="rd-col <?= $minha ? 'rd-col-minha' : '' ?>">
          <span class="rd-col-n"><?= $n ?></span>
          <span class="rd-col-barra" style="height:<?= $n ? max(2, round($n / $maxFaixa * 100, 1)) : 0 ?>%"></span>
          <span class="rd-col-rot"><?= e($faixa) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="rd-nota">Número de candidatos aptos em cada faixa de pontos.<?= $minhaFaixa ? ' Em laranja, a faixa da sua nota.' : '' ?></p>
    <?php endif; ?>
  </section>

  <?php if (!$eu): ?>
    <div class="rd-chamada">
      <p><strong>Ainda não informou sua nota?</strong> Leva menos de um minuto e mostra sua posição no ranking.</p>
      <a class="btn btn-laranja btn-grande" href="index.php">Informar meus acertos</a>
    </div>
  <?php endif; ?>
</div>
<?php radar_rodape(); ?>
