<?php
/*
 * RADAR DA NOTA DE CORTE — regras do edital e cálculos.
 * Este arquivo é IGUAL no site do Radar (notadecorte) e na plataforma principal
 * (painel do professor). Se mudar aqui, copie para o outro repositório.
 *
 * Tudo usa o banco do Radar (u..._notadecorte), aberto por radar_db().
 */
if (defined('RADAR_CALC')) return;
define('RADAR_CALC', 1);

const RADAR_DISCIPLINAS = [
    'Arte-Educação',
    'Atendimento Educacional Especializado — AEE',
    'Biologia',
    'Educação Física',
    'Filosofia',
    'Física',
    'Geografia',
    'História',
    'Língua Espanhola',
    'Língua Inglesa',
    'Língua Portuguesa',
    'Matemática',
    'Química',
    'Sociologia',
];

/** chave => [nome, questões, mínimo] */
const RADAR_MATERIAS = [
    'lp' => ['Língua Portuguesa', 8, 3],
    'eb' => ['Educação Brasileira', 8, 3],
    'ap' => ['Administração Pública', 8, 3],
    'ie' => ['Indicadores Educacionais', 6, 2],
    'ce' => ['Conhecimentos Específicos', 50, 20],
];

/** Vagas imediatas do Edital 014/2026: disciplina => [ampla, PPP, PcD]. Conferidas com os limites × 1,7. */
const RADAR_VAGAS_EDITAL = [
    'Arte-Educação'                               => [65, 17, 4],
    'Atendimento Educacional Especializado — AEE' => [130, 35, 9],
    'Biologia'                                    => [97, 26, 7],
    'Educação Física'                             => [142, 38, 10],
    'Filosofia'                                   => [60, 16, 4],
    'Física'                                      => [99, 26, 7],
    'Geografia'                                   => [70, 19, 5],
    'História'                                    => [73, 20, 5],
    'Língua Espanhola'                            => [72, 19, 5],
    'Língua Inglesa'                              => [75, 20, 5],
    'Língua Portuguesa'                           => [225, 60, 15],
    'Matemática'                                  => [225, 60, 15],
    'Química'                                     => [105, 28, 7],
    'Sociologia'                                  => [60, 16, 4],
];

const RADAR_LISTAS = [
    'geral' => 'Listagem geral',
    'ppp'   => 'Pessoas pretas ou pardas',
    'pcd'   => 'Pessoas com deficiência',
];

const RADAR_LISTAS_CURTO = ['geral' => 'Geral', 'ppp' => 'PPP', 'pcd' => 'PcD'];

const RADAR_FAIXAS = [[40, 44], [45, 49], [50, 54], [55, 59], [60, 64], [65, 69], [70, 74], [75, 80]];

const RADAR_CFG_PADRAO = [
    'multiplicador'  => '1.7',
    'arredondamento' => 'normal',  // edital 13.4.2: decimal >= 0,5 sobe, < 0,5 desce (cima | normal | baixo)
    'base_geral'     => 'total',   // edital 13.4 a: vagas ofertadas por código de opção (total | ampla)
    'amostra_minima' => '30',      // aptos cadastrados para começar a estimar
    'publicar'       => '1',
    'gabarito_ref'   => 'preliminar',
];

function radar_agora(): string
{
    return date('Y-m-d H:i:s');
}

/** Cria as tabelas se ainda não existirem (o mesmo do arquivo .sql). */
function radar_schema(PDO $db): void
{
    static $feito = false;
    if ($feito) return;
    $feito = true;
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    try {
        $db->query('SELECT 1 FROM radar_participantes LIMIT 1');
        $db->query('SELECT 1 FROM radar_log LIMIT 1');
        return;
    } catch (Throwable $e) {
    }
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $sqls = [
        "CREATE TABLE IF NOT EXISTS radar_participantes (
          id $id, nome VARCHAR(120) NOT NULL, whatsapp VARCHAR(20) NOT NULL, disciplina VARCHAR(60) NOT NULL,
          ppp TINYINT NOT NULL DEFAULT 0, pcd TINYINT NOT NULL DEFAULT 0,
          lp TINYINT NOT NULL DEFAULT 0, eb TINYINT NOT NULL DEFAULT 0, ap TINYINT NOT NULL DEFAULT 0,
          ie TINYINT NOT NULL DEFAULT 0, ce TINYINT NOT NULL DEFAULT 0,
          p1 TINYINT NOT NULL DEFAULT 0, p2 TINYINT NOT NULL DEFAULT 0, total TINYINT NOT NULL DEFAULT 0,
          aproveitamento DECIMAL(5,2) NOT NULL DEFAULT 0, apto TINYINT NOT NULL DEFAULT 0,
          status VARCHAR(12) NOT NULL DEFAULT 'ativo', gabarito_ref VARCHAR(40) NULL, consentimento TINYINT NOT NULL DEFAULT 0,
          token CHAR(40) NULL, ip VARCHAR(45) NULL, consultas INT NOT NULL DEFAULT 0, ultima_consulta DATETIME NULL,
          criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$fim",
        "CREATE UNIQUE INDEX uk_radar_whatsapp ON radar_participantes (whatsapp)",
        "CREATE TABLE IF NOT EXISTS radar_historico (
          id $id, participante_id INT NOT NULL, acao VARCHAR(20) NOT NULL, disciplina VARCHAR(60) NULL,
          ppp TINYINT NULL, pcd TINYINT NULL, lp TINYINT NULL, eb TINYINT NULL, ap TINYINT NULL, ie TINYINT NULL, ce TINYINT NULL,
          total TINYINT NULL, apto TINYINT NULL, ip VARCHAR(45) NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$fim",
        "CREATE TABLE IF NOT EXISTS radar_disciplinas (
          disciplina VARCHAR(60) NOT NULL PRIMARY KEY, inscritos_geral INT NULL, inscritos_ppp INT NULL, inscritos_pcd INT NULL,
          vagas_ampla INT NULL, vagas_ppp INT NULL, vagas_pcd INT NULL, corte_ajuste DECIMAL(5,2) NOT NULL DEFAULT 0,
          publicar TINYINT NOT NULL DEFAULT 1, atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$fim",
        "CREATE TABLE IF NOT EXISTS radar_config (chave VARCHAR(40) NOT NULL PRIMARY KEY, valor VARCHAR(255) NOT NULL)$fim",
        "CREATE TABLE IF NOT EXISTS radar_log (
          id $id, usuario_id INT NULL, acao VARCHAR(60) NOT NULL, detalhe TEXT NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$fim",
    ];
    foreach ($sqls as $s) {
        try { $db->exec($s); } catch (Throwable $e) { /* índice/tabela já existe */ }
    }
    $ins = $sqlite ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    $st = $db->prepare("$ins INTO radar_disciplinas (disciplina) VALUES (?)");
    foreach (RADAR_DISCIPLINAS as $d) $st->execute([$d]);
}

function radar_cfg(PDO $db): array
{
    $c = RADAR_CFG_PADRAO;
    try {
        foreach ($db->query('SELECT chave, valor FROM radar_config') as $l) $c[$l['chave']] = (string)$l['valor'];
        // uma única vez: aplica o item 13 do Edital 014/2026 (arredondamento 13.4.2 e listagem geral 13.4 a)
        if (($c['regras_edital'] ?? '') !== '13.4') {
            radar_salvar_cfg($db, ['arredondamento' => 'normal', 'base_geral' => 'total', 'regras_edital' => '13.4']);
            $db->prepare('INSERT INTO radar_log (usuario_id, acao, detalhe, criado_em) VALUES (NULL, ?, ?, ?)')
               ->execute(['aplicou regras do edital', 'Item 13.4: limite = 1,7 × vagas do código de opção (geral) / reservadas (PPP, PcD); arredondamento 13.4.2 (0,5 sobe)', radar_agora()]);
            $c['arredondamento'] = 'normal';
            $c['base_geral'] = 'total';
            $c['regras_edital'] = '13.4';
        }
        // uma única vez: vagas imediatas do Edital 014/2026 (só preenche disciplina ainda sem vagas)
        if (($c['vagas_edital'] ?? '') !== '1') {
            $st = $db->prepare('UPDATE radar_disciplinas SET vagas_ampla = ?, vagas_ppp = ?, vagas_pcd = ?, atualizado_em = ?
                WHERE disciplina = ? AND vagas_ampla IS NULL AND vagas_ppp IS NULL AND vagas_pcd IS NULL');
            foreach (RADAR_VAGAS_EDITAL as $d => [$a, $p, $pd]) $st->execute([$a, $p, $pd, radar_agora(), $d]);
            radar_salvar_cfg($db, ['vagas_edital' => '1']);
            $db->prepare('INSERT INTO radar_log (usuario_id, acao, detalhe, criado_em) VALUES (NULL, ?, ?, ?)')
               ->execute(['cadastrou vagas do edital', '2.000 vagas imediatas (1.498 ampla, 400 PPP, 102 PcD) nas 14 disciplinas', radar_agora()]);
            $c['vagas_edital'] = '1';
        }
    } catch (Throwable $e) {
    }
    return $c;
}

function radar_salvar_cfg(PDO $db, array $valores): void
{
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $st = $db->prepare($sqlite ? 'INSERT OR REPLACE INTO radar_config (chave, valor) VALUES (?, ?)' : 'INSERT INTO radar_config (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
    foreach ($valores as $k => $v) $st->execute([$k, (string)$v]);
}

function radar_disciplina_valida(string $d): bool
{
    return in_array($d, RADAR_DISCIPLINAS, true);
}

function radar_disc(PDO $db, string $d): array
{
    $st = $db->prepare('SELECT * FROM radar_disciplinas WHERE disciplina = ?');
    $st->execute([$d]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: ['disciplina' => $d, 'publicar' => 1, 'corte_ajuste' => 0];
}

function radar_whatsapp(string $v): string
{
    $n = preg_replace('/\D+/', '', $v);
    if (strlen($n) >= 12 && str_starts_with($n, '55')) $n = substr($n, 2);
    return $n;
}

function radar_whatsapp_valido(string $n): bool
{
    return (bool)preg_match('/^[1-9]{2}9?\d{8}$/', $n);
}

function radar_whatsapp_formatado(string $n): string
{
    if (strlen($n) === 11) return '(' . substr($n, 0, 2) . ') ' . substr($n, 2, 5) . '-' . substr($n, 7);
    if (strlen($n) === 10) return '(' . substr($n, 0, 2) . ') ' . substr($n, 2, 4) . '-' . substr($n, 6);
    return $n;
}

/**
 * Calcula P1, P2, total, aproveitamento e o perfil mínimo.
 * Devolve também a lista de critérios não cumpridos.
 */
function radar_pontuar(array $a): array
{
    $r = [];
    foreach (RADAR_MATERIAS as $k => [, $max]) {
        $r[$k] = max(0, min($max, (int)($a[$k] ?? 0)));
    }
    $r['p1'] = $r['lp'] + $r['eb'] + $r['ap'] + $r['ie'];
    $r['p2'] = $r['ce'];
    $r['total'] = $r['p1'] + $r['p2'];
    $r['aproveitamento'] = round($r['total'] / 80 * 100, 2);
    $falhas = [];
    foreach (RADAR_MATERIAS as $k => [$nome, , $min]) {
        if ($r[$k] < $min) $falhas[] = "$nome: {$r[$k]} acerto" . ($r[$k] === 1 ? '' : 's') . " (mínimo $min)";
    }
    if ($r['p1'] < 12) $falhas[] = "Total da P1 (conhecimentos gerais): {$r['p1']} pontos (mínimo 12)";
    if ($r['total'] < 40) $falhas[] = "Total da prova: {$r['total']} pontos (mínimo 40)";
    $r['apto'] = $falhas ? 0 : 1;
    $r['falhas'] = $falhas;
    return $r;
}

/** Vagas usadas para o limite de convocação da listagem. */
function radar_vagas(array $disc, array $cfg, string $lista): ?int
{
    $a = (int)($disc['vagas_ampla'] ?? 0);
    $p = (int)($disc['vagas_ppp'] ?? 0);
    $d = (int)($disc['vagas_pcd'] ?? 0);
    $v = match ($lista) {
        'ppp' => $p,
        'pcd' => $d,
        default => $cfg['base_geral'] === 'ampla' ? $a : $a + $p + $d,
    };
    return $v > 0 ? $v : null;
}

function radar_limite(array $disc, array $cfg, string $lista): ?int
{
    $v = radar_vagas($disc, $cfg, $lista);
    if ($v === null) return null;
    $x = $v * (float)str_replace(',', '.', $cfg['multiplicador'] ?: '1.7');
    $x = round($x, 6); // evita 509.99999
    return (int)match ($cfg['arredondamento']) {
        'baixo' => floor($x),
        'cima' => ceil($x),
        default => floor($x + 0.5), // edital 13.4.2
    };
}

function radar_inscritos(array $disc, string $lista): ?int
{
    $v = (int)($disc['inscritos_' . $lista] ?? 0);
    return $v > 0 ? $v : null;
}

/** Filtro SQL da listagem: todos estão na geral; PPP e PcD só quem marcou. */
function radar_sql_lista(string $lista): string
{
    return match ($lista) {
        'ppp' => ' AND ppp = 1',
        'pcd' => ' AND pcd = 1',
        default => '',
    };
}

/** Aptos ativos da disciplina/listagem, já em ordem de classificação (critérios conhecidos do edital). */
function radar_aptos(PDO $db, string $disc, string $lista): array
{
    $st = $db->prepare("SELECT id, total, ce, lp, eb, ie FROM radar_participantes
        WHERE disciplina = ? AND status = 'ativo' AND apto = 1" . radar_sql_lista($lista) . '
        ORDER BY total DESC, ce DESC, lp DESC, eb DESC, ie DESC');
    $st->execute([$disc]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Posição do candidato entre os aptos: [inicial, final].
 * Desempate do edital (13.5): a) idade >= 60, b) P2, c) Língua Portuguesa, d) Educação Brasileira,
 * e) Indicadores Educacionais, f) jurado, g) maior idade. Idade e jurado não são coletados:
 * empate em b–e vira posição compartilhada (intervalo), nunca ordem de cadastro.
 */
function radar_posicao(array $aptos, array $eu): ?array
{
    $chave = fn($r) => [(int)$r['total'], (int)$r['ce'], (int)$r['lp'], (int)$r['eb'], (int)$r['ie']];
    $minha = $chave($eu);
    $melhores = 0;
    $iguais = 0;
    $estou = false;
    foreach ($aptos as $r) {
        $c = $chave($r);
        if ($c > $minha) $melhores++;
        elseif ($c === $minha) $iguais++;
        if ((int)$r['id'] === (int)($eu['id'] ?? 0)) $estou = true;
    }
    if (!$estou) return null;
    return [$melhores + 1, $melhores + max(1, $iguais)];
}

function radar_posicao_texto(?array $p): string
{
    if (!$p) return '—';
    return $p[0] === $p[1] ? $p[0] . 'º' : $p[0] . 'º a ' . $p[1] . 'º';
}

/** Nota no topo da amostra: fração $q dos melhores (0–1). $totais em ordem decrescente. */
function radar_quantil(array $totais, float $q): float
{
    $n = count($totais);
    if ($n === 0) return 0;
    $pos = max(0.0, min($n - 1, $q * $n - 1));
    $i = (int)floor($pos);
    $f = $pos - $i;
    $a = $totais[$i];
    $b = $totais[min($n - 1, $i + 1)];
    return $a + ($b - $a) * $f;
}

/**
 * Convergência progressiva: quanto mais aptos cadastrados, mais estreita a faixa.
 * [a partir de N aptos => [divisor da nota mínima, divisor da nota central, divisor da nota máxima]]
 * A nota é a do candidato na posição (aptos ÷ divisor) do ranking dos aptos.
 */
const RADAR_CONVERGENCIA = [
    800 => [3.90, 4, 4.10],
    600 => [3.85, 4, 4.15],
    400 => [3.75, 4, 4.25],
    200 => [3.65, 4, 4.35],
    100 => [3.50, 4, 4.50],
    50  => [3.25, 4, 4.75],
    30  => [3.00, 4, 5.00],
];

/** Nota na posição fracionária $pos (1 = primeiro) do ranking em ordem decrescente, interpolando vizinhos. */
function radar_nota_posicao(array $totais, float $pos): float
{
    $n = count($totais);
    $pos = max(1.0, min((float)$n, $pos));
    $i = (int)floor($pos);
    $f = $pos - $i;
    $a = (float)$totais[$i - 1];
    $b = (float)$totais[min($n, $i + 1) - 1];
    return $a + ($b - $a) * $f;
}

/**
 * Nota de corte, por disciplina e listagem:
 *  - menos de 30 aptos cadastrados: dados insuficientes;
 *  - de 30 até o limite de convocação: ESTIMADA por convergência progressiva
 *    (nota central = posição aptos ÷ 4; mínima e máxima pelos divisores da tabela);
 *  - aptos cadastrados chegaram ao limite (ex.: 221 em Biologia): OBSERVADA = nota de quem
 *    ocupa a posição-limite (sem divisão).
 * $totais em ordem decrescente. Devolve null quando não há dados suficientes.
 */
function radar_projecao(array $totais, ?int $limite, ?int $inscritos, array $cfg, float $ajuste = 0): ?array
{
    $n = count($totais);
    if (!$limite || $n < max(1, (int)$cfg['amostra_minima'])) return null;
    $lim = fn($v) => round(max(40, min(80, $v + $ajuste)), 2);
    if ($n >= $limite) {
        $obs = $lim($totais[$limite - 1]);
        return ['min' => $obs, 'max' => $obs, 'central' => $obs, 'tipo' => 'observada', 'posicao' => $limite, 'cenarios' => ['observada' => $obs]];
    }
    $div = RADAR_CONVERGENCIA[30];
    foreach (RADAR_CONVERGENCIA as $desde => $d) {
        if ($n >= $desde) { $div = $d; break; }
    }
    [$dMin, $dCen, $dMax] = $div;
    // divisor menor = posição mais funda no ranking = nota mais baixa
    $minima = $lim(radar_nota_posicao($totais, $n / $dMin));
    $central = $lim(radar_nota_posicao($totais, $n / $dCen));
    $maxima = $lim(radar_nota_posicao($totais, $n / $dMax));
    return ['min' => min($minima, $central), 'max' => max($maxima, $central), 'central' => $central, 'tipo' => 'estimada',
            'posicao' => (int)round($n / $dCen), 'divisores' => $div, 'cenarios' => ['minima' => $minima, 'central' => $central, 'maxima' => $maxima]];
}

function radar_desvio(array $v): float
{
    $n = count($v);
    if ($n < 2) return 0;
    $m = array_sum($v) / $n;
    $s = 0;
    foreach ($v as $x) $s += ($x - $m) ** 2;
    return sqrt($s / ($n - 1));
}

function radar_observada(array $totais, ?int $limite): ?int
{
    // nota de quem ocupa a posição-limite quando já há aptos suficientes
    if (!$limite || count($totais) < $limite) return null;
    return (int)$totais[$limite - 1];
}

/** Todos os números públicos de uma disciplina + listagem. */
function radar_resumo(PDO $db, string $disc, string $lista, ?array $cfg = null): array
{
    $cfg ??= radar_cfg($db);
    $d = radar_disc($db, $disc);
    $filtro = radar_sql_lista($lista);
    $st = $db->prepare("SELECT COUNT(*) AS n, MAX(total) AS maior, MAX(atualizado_em) AS ult FROM radar_participantes WHERE disciplina = ? AND status = 'ativo'$filtro");
    $st->execute([$disc]);
    $g = $st->fetch(PDO::FETCH_ASSOC);
    $aptos = radar_aptos($db, $disc, $lista);
    $totais = array_map(fn($r) => (int)$r['total'], $aptos);
    $limite = radar_limite($d, $cfg, $lista);
    $inscritos = radar_inscritos($d, $lista);
    $publicar = ($cfg['publicar'] ?? '1') === '1' && (int)($d['publicar'] ?? 1) === 1;
    $proj = radar_projecao($totais, $limite, $inscritos, $cfg, (float)($d['corte_ajuste'] ?? 0));
    $faixas = [];
    foreach (RADAR_FAIXAS as [$a, $b]) {
        $faixas["{$a}–{$b}"] = count(array_filter($totais, fn($t) => $t >= $a && $t <= $b));
    }
    return [
        'disciplina'    => $disc,
        'lista'         => $lista,
        'participantes' => (int)$g['n'],
        'aptos'         => count($totais),
        'media'         => $totais ? array_sum($totais) / count($totais) : null,
        'maior'         => $g['maior'] !== null ? (int)$g['maior'] : null,
        'inscritos'     => $inscritos,
        'vagas'         => radar_vagas($d, $cfg, $lista),
        'limite'        => $limite,
        'observada'     => radar_observada($totais, $limite),
        'projecao'      => $publicar ? $proj : null,
        'projecao_interna' => $proj,
        'publicado'     => $publicar,
        'atualizado'    => $g['ult'],
        'faixas'        => $faixas,
        'aptos_lista'   => $aptos,
    ];
}

/** Situação do candidato em relação à faixa projetada. */
function radar_situacao(array $p, ?array $proj): string
{
    if (!$p['apto']) return 'inapto';
    if (!$proj) return 'sem_dados';
    if ($p['total'] > $proj['max']) return 'acima';
    if ($p['total'] >= $proj['min']) return 'dentro';
    return 'abaixo';
}

const RADAR_MENSAGENS = [
    'acima'     => ['Acima da faixa projetada', 'Sua pontuação está acima da faixa de corte atualmente estimada.'],
    'dentro'    => ['Dentro da faixa projetada', 'Sua pontuação está dentro da faixa de corte projetada. Os critérios de desempate poderão ser decisivos.'],
    'abaixo'    => ['Abaixo da faixa projetada', 'Sua pontuação está abaixo da faixa atualmente estimada. Continue acompanhando as atualizações.'],
    'inapto'    => ['Perfil mínimo não atingido', 'Você não atingiu todos os critérios mínimos de pontuação exigidos pelo edital.'],
    'sem_dados' => ['Dados insuficientes', 'Ainda não existem informações suficientes para estimar a nota de corte da sua disciplina.'],
];

function radar_num(?float $v, int $casas = 0): string
{
    return $v === null ? '—' : number_format($v, $casas, ',', '.');
}

function radar_data(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date('d/m/Y \à\s H:i', $t) : '—';
}

/** Número com 2 casas: 76,00. */
function radar_pts(float $v): string
{
    return number_format($v, 2, ',', '.');
}

/** "76,00 pontos" (central) — ou a nota observada. */
function radar_faixa_texto(?array $proj, bool $pontos = true): string
{
    if (!$proj) return 'Dados insuficientes';
    return radar_pts($proj['central'] ?? $proj['min']) . ($pontos ? ' pontos' : '');
}

/** "75,50 a 76,50" */
function radar_janela_texto(?array $proj): string
{
    if (!$proj || $proj['tipo'] !== 'estimada') return '';
    return radar_pts($proj['min']) . ' a ' . radar_pts($proj['max']);
}
