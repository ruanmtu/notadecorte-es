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

/** Inscritos oficiais por disciplina (total do código de opção). */
const RADAR_INSCRITOS_EDITAL = [
    'História' => 6999, 'Atendimento Educacional Especializado — AEE' => 11477, 'Geografia' => 4847, 'Biologia' => 6460,
    'Língua Portuguesa' => 10958, 'Educação Física' => 6929, 'Química' => 4064, 'Matemática' => 8425,
    'Língua Inglesa' => 2756, 'Arte-Educação' => 2037, 'Filosofia' => 1808, 'Sociologia' => 1728,
    'Física' => 2732, 'Língua Espanhola' => 1064,
];

/** Parâmetros iniciais (%): [abstenção mín, central, máx, habilitação mín, central, máx]. AEE é provisório. */
const RADAR_TAXAS_EDITAL = [
    'História'                                    => [5, 9.73, 18, 37, 47.02, 57],
    'Atendimento Educacional Especializado — AEE' => [5, 13.35, 22, 25, 40, 55],
    'Geografia'                                   => [5, 9.33, 18, 42, 51.50, 62],
    'Biologia'                                    => [5, 10.29, 18, 29, 39.08, 49],
    'Língua Portuguesa'                           => [5, 9.57, 18, 34, 43.79, 54],
    'Educação Física'                             => [5, 10.70, 19, 10, 18.00, 28],
    'Química'                                     => [5, 8.93, 17, 32, 41.76, 52],
    'Matemática'                                  => [5, 9.85, 18, 14, 24.22, 34],
    'Língua Inglesa'                              => [5, 8.88, 17, 31, 40.91, 51],
    'Arte-Educação'                               => [7, 13.15, 22, 43, 53.48, 63],
    'Filosofia'                                   => [5, 10.53, 19, 27, 37.13, 47],
    'Sociologia'                                  => [5, 11.02, 20, 40, 49.55, 60],
    'Física'                                      => [5, 8.81, 17, 29, 38.98, 49],
    'Língua Espanhola'                            => [5, 11.21, 20, 43, 52.84, 63],
];

const RADAR_TAXAS_CAMPOS = ['abst_min', 'abst_cen', 'abst_max', 'hab_min', 'hab_cen', 'hab_max'];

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
    'amostra_minima' => '30',      // aptos cadastrados para começar a projeção
    'simulacoes'     => '10000',   // Monte Carlo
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
        radar_migrar($db);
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
    radar_migrar($db);
}

/** Versão 2: taxas por disciplina, limites por modalidade, nota oficial e histórico das projeções. */
function radar_migrar(PDO $db): void
{
    try {
        $v = $db->query("SELECT valor FROM radar_config WHERE chave = 'schema_v2'")->fetchColumn();
        if ($v === '1') return;
    } catch (Throwable $e) {
        return;
    }
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $cols = ['abst_min' => 'DECIMAL(5,2) NULL', 'abst_cen' => 'DECIMAL(5,2) NULL', 'abst_max' => 'DECIMAL(5,2) NULL',
             'hab_min' => 'DECIMAL(5,2) NULL', 'hab_cen' => 'DECIMAL(5,2) NULL', 'hab_max' => 'DECIMAL(5,2) NULL',
             'limite_geral' => 'INT NULL', 'limite_ppp' => 'INT NULL', 'limite_pcd' => 'INT NULL', 'corte_oficial' => 'DECIMAL(5,2) NULL'];
    foreach ($cols as $c => $t) {
        try { $db->exec("ALTER TABLE radar_disciplinas ADD COLUMN $c $t"); } catch (Throwable $e) { /* já existe */ }
    }
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS radar_projecoes (
          id $id, disciplina VARCHAR(60) NOT NULL, lista VARCHAR(8) NOT NULL, aptos INT NOT NULL, limite INT NULL, inscritos INT NULL,
          p5 DECIMAL(5,2) NULL, p50 DECIMAL(5,2) NULL, p95 DECIMAL(5,2) NULL, h_p5 INT NULL, h_p50 INT NULL, h_p95 INT NULL,
          sem_corte DECIMAL(5,2) NULL, pos_ref INT NULL, simulacoes INT NULL, assinatura CHAR(32) NOT NULL,
          criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$fim");
        $db->exec('CREATE INDEX idx_radar_proj_ass ON radar_projecoes (assinatura)');
    } catch (Throwable $e) {
    }
    try { $db->exec('CREATE INDEX idx_radar_proj_disc ON radar_projecoes (disciplina, lista, id)'); } catch (Throwable $e) {}
    // dados iniciais do documento (só onde ainda está vazio)
    $st = $db->prepare('UPDATE radar_disciplinas SET inscritos_geral = ? WHERE disciplina = ? AND inscritos_geral IS NULL');
    foreach (RADAR_INSCRITOS_EDITAL as $d => $n) $st->execute([$n, $d]);
    $st = $db->prepare('UPDATE radar_disciplinas SET abst_min=?, abst_cen=?, abst_max=?, hab_min=?, hab_cen=?, hab_max=? WHERE disciplina = ? AND abst_cen IS NULL');
    foreach (RADAR_TAXAS_EDITAL as $d => $t) $st->execute(array_merge($t, [$d]));
    radar_salvar_cfg($db, ['schema_v2' => '1']);
    $db->prepare('INSERT INTO radar_log (usuario_id, acao, detalhe, criado_em) VALUES (NULL, ?, ?, ?)')
       ->execute(['nova metodologia', 'Projeção estatística (Monte Carlo + bootstrap): inscritos (72.284) e taxas de abstenção/habilitação por disciplina cadastrados', radar_agora()]);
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
    if ($r['p1'] < 12) $falhas[] = "Total da P1 (conhecimentos gerais): {$r['p1']} acertos (mínimo 12)";
    if ($r['total'] < 40) $falhas[] = "Total da prova: {$r['total']} acertos (mínimo 40)";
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
    $manual = (int)($disc['limite_' . $lista] ?? 0);
    if ($manual > 0) return $manual; // limite cadastrado pelo administrador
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

/** Taxas da disciplina em fração (0–1): [abst mín, cen, máx, hab mín, cen, máx]. */
function radar_taxas(array $disc): array
{
    $pad = RADAR_TAXAS_EDITAL[$disc['disciplina']] ?? [5, 10, 18, 30, 40, 50];
    $t = [];
    foreach (RADAR_TAXAS_CAMPOS as $i => $c) {
        $v = $disc[$c] ?? null;
        $t[] = (($v === null || $v === '') ? $pad[$i] : (float)$v) / 100;
    }
    // garante mín <= central <= máx
    [$a1, $a2, $a3, $h1, $h2, $h3] = $t;
    return [min($a1, $a2), $a2, max($a3, $a2), min($h1, $h2), $h2, max($h3, $h2)];
}

function radar_rand(): float
{
    return mt_rand() / (mt_getrandmax() + 1.0);
}

/** Distribuição triangular (mínimo, moda, máximo). */
function radar_triangular(float $a, float $c, float $b): float
{
    if ($b - $a < 1e-9) return $c;
    $u = radar_rand();
    $fc = ($c - $a) / ($b - $a);
    return $u < $fc ? $a + sqrt($u * ($b - $a) * ($c - $a)) : $b - sqrt((1 - $u) * ($b - $a) * ($b - $c));
}

function radar_poisson(float $l): int
{
    $L = exp(-$l);
    $k = 0;
    $p = 1.0;
    do { $k++; $p *= radar_rand(); } while ($p > $L);
    return $k - 1;
}

/** Binomial(m, p): Poisson nas pontas, Normal no meio (rápido e suficiente para contar candidatos). */
function radar_binomial(int $m, float $p): int
{
    if ($m <= 0 || $p <= 0) return 0;
    if ($p >= 1) return $m;
    if ($m <= 25) {
        $k = 0;
        for ($i = 0; $i < $m; $i++) if (radar_rand() < $p) $k++;
        return $k;
    }
    $mp = $m * $p;
    if ($mp < 12) return min($m, radar_poisson($mp));
    if ($m - $mp < 12) return max(0, $m - radar_poisson($m - $mp));
    $z = sqrt(-2 * log(1 - radar_rand())) * cos(2 * M_PI * radar_rand());
    return max(0, min($m, (int)round($mp + $z * sqrt($mp * (1 - $p)))));
}

/**
 * Projeção estatística da nota de corte (Monte Carlo + bootstrap).
 * Em cada simulação: sorteia abstenção e habilitação (triangular), estima os habilitados
 * (nunca menos que os aptos cadastrados), completa a população com notas reamostradas dos
 * aptos cadastrados (os reais são mantidos, sem duplicar), ordena e pega a nota da posição-limite.
 * Resultado: percentis 5, 50 e 95. Semente fixa pelos dados → mesmo resultado para os mesmos dados.
 */
function radar_simular(array $totais, int $limite, int $inscritos, array $taxas, int $sims, int $semente, float $ajuste = 0): array
{
    $n = count($totais);
    $hist = array_count_values($totais);
    krsort($hist); // da maior nota para a menor
    $notas = array_keys($hist);
    $reais = array_values($hist);
    $prob = array_map(fn($c) => $c / $n, $reais);
    [$a1, $a2, $a3, $h1, $h2, $h3] = $taxas;
    mt_srand($semente);
    $cortes = [];
    $habs = [];
    $semCorte = 0;
    for ($s = 0; $s < $sims; $s++) {
        $ab = radar_triangular($a1, $a2, $a3);
        $hb = radar_triangular($h1, $h2, $h3);
        $H = max($n, (int)round($inscritos * (1 - $ab) * $hb));
        $habs[] = $H;
        if ($H <= $limite) { // todos os habilitados seriam convocados
            $semCorte++;
            $cortes[] = 40;
            continue;
        }
        $resto = $H - $n;          // candidatos ainda não cadastrados
        $massa = 1.0;
        $acum = 0;
        $corte = end($notas);
        foreach ($notas as $i => $nota) {
            $q = $massa > 1e-12 ? min(1.0, $prob[$i] / $massa) : 1.0;
            $sim = $resto > 0 ? radar_binomial($resto, $q) : 0;
            $resto -= $sim;
            $massa -= $prob[$i];
            $acum += $reais[$i] + $sim;
            if ($acum >= $limite) { $corte = $nota; break; }
        }
        $cortes[] = $corte;
    }
    sort($cortes);
    sort($habs);
    $pct = fn(array $v, float $q) => $v[(int)floor($q * (count($v) - 1))];
    $aj = fn($v) => round(max(40, min(80, $v + $ajuste)), 2);
    $hCen = max($n, $inscritos * (1 - $a2) * $h2);
    return [
        'min'       => $aj($pct($cortes, 0.05)),
        'central'   => $aj($pct($cortes, 0.50)),
        'max'       => $aj($pct($cortes, 0.95)),
        'h'         => [$pct($habs, 0.05), $pct($habs, 0.50), $pct($habs, 0.95)],
        'sem_corte' => round($semCorte / $sims * 100, 2),
        'pos_ref'   => max(1, min($n, (int)ceil($n * $limite / $hCen))),
        'proporcao' => round($limite / $hCen * 100, 2),
        'cobertura' => round($n / $hCen * 100, 2),
        'simulacoes'=> $sims,
        'tipo'      => 'estimada',
    ];
}

/** Projeção com cache: só simula de novo quando muda algo (nota, cadastro, parâmetro ou limite). */
function radar_projecao_cache(PDO $db, array $disc, string $lista, array $totais, ?int $limite, array $cfg): array
{
    $n = count($totais);
    $min = max(1, (int)$cfg['amostra_minima']);
    if ($n < $min) return ['motivo' => 'amostra'];
    if (!$limite) return ['motivo' => 'limite'];
    $inscritos = radar_inscritos($disc, $lista);
    if (!$inscritos) return ['motivo' => $lista === 'geral' ? 'inscritos' : 'modalidade'];
    $taxas = radar_taxas($disc);
    $sims = max(1000, min(50000, (int)$cfg['simulacoes']));
    $ajuste = (float)($disc['corte_ajuste'] ?? 0);
    $hist = array_count_values($totais);
    krsort($hist);
    $assin = md5(json_encode(['v2', $disc['disciplina'], $lista, $hist, $limite, $inscritos, $taxas, $sims, $ajuste]));
    static $memo = [];
    if (isset($memo[$assin])) return $memo[$assin];
    try {
        $st = $db->prepare('SELECT * FROM radar_projecoes WHERE assinatura = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$assin]);
        if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $hCen = max($n, $inscritos * (1 - $taxas[1]) * $taxas[4]);
            return $memo[$assin] = [
                'min' => (float)$r['p5'], 'central' => (float)$r['p50'], 'max' => (float)$r['p95'],
                'h' => [(int)$r['h_p5'], (int)$r['h_p50'], (int)$r['h_p95']], 'sem_corte' => (float)$r['sem_corte'],
                'pos_ref' => (int)$r['pos_ref'], 'proporcao' => round($limite / $hCen * 100, 2), 'cobertura' => round($n / $hCen * 100, 2),
                'simulacoes' => (int)$r['simulacoes'], 'tipo' => 'estimada', 'calculada_em' => $r['criado_em'],
            ];
        }
    } catch (Throwable $e) {
    }
    $p = radar_simular($totais, $limite, $inscritos, $taxas, $sims, (int)hexdec(substr($assin, 0, 7)), $ajuste);
    $p['calculada_em'] = radar_agora();
    try {
        $db->prepare('INSERT INTO radar_projecoes (disciplina, lista, aptos, limite, inscritos, p5, p50, p95, h_p5, h_p50, h_p95, sem_corte, pos_ref, simulacoes, assinatura, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$disc['disciplina'], $lista, $n, $limite, $inscritos, $p['min'], $p['central'], $p['max'], $p['h'][0], $p['h'][1], $p['h'][2], $p['sem_corte'], $p['pos_ref'], $sims, $assin, $p['calculada_em']]);
    } catch (Throwable $e) {
    }
    return $memo[$assin] = $p;
}

const RADAR_MOTIVOS = [
    'amostra'    => 'Aguardando quantidade mínima de candidatos aptos para iniciar a projeção da nota de corte.',
    'limite'     => 'Aguardando o limite de convocação desta listagem.',
    'inscritos'  => 'Aguardando o número oficial de inscritos desta disciplina.',
    'modalidade' => 'Ainda não há número oficial de inscritos nesta modalidade. Sem esse dado, a projeção específica da listagem não seria bem fundamentada.',
];

/** Histórico das projeções e estabilidade (últimas 20 atualizações). */
function radar_estabilidade(PDO $db, string $disc, string $lista): array
{
    try {
        $st = $db->prepare('SELECT * FROM radar_projecoes WHERE disciplina = ? AND lista = ? ORDER BY id DESC LIMIT 20');
        $st->execute([$disc, $lista]);
        $h = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $h = [];
    }
    if (count($h) < 2) return ['historico' => $h, 'variacao' => null, 'situacao' => 'Poucas atualizações'];
    $c = array_map(fn($r) => (float)$r['p50'], $h);
    $var = max($c) - min($c);
    $amp = (float)$h[0]['p95'] - (float)$h[0]['p5'];
    $sit = $var <= 1 && $amp <= 3 ? 'Estável' : ($var <= 3 ? 'Em ajuste' : 'Instável');
    return ['historico' => $h, 'variacao' => $var, 'amplitude' => $amp, 'situacao' => $sit];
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
    $sim = radar_projecao_cache($db, $d, $lista, $totais, $limite, $cfg);
    $proj = isset($sim['motivo']) ? null : $sim;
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
        'projecao'      => $publicar ? $proj : null,
        'projecao_interna' => $proj,
        'motivo'        => $sim['motivo'] ?? (!$publicar ? 'oculta' : null),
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

/** Acertos sem casas decimais: 76. */
function radar_ac(float $v): string
{
    return number_format(round($v), 0, ',', '.');
}

/** "76 acertos" (estimativa central). */
function radar_faixa_texto(?array $proj, bool $pontos = true): string
{
    if (!$proj) return 'Dados insuficientes';
    return radar_ac($proj['central'] ?? $proj['min']) . ($pontos ? ' acertos' : '');
}

/** "75,50 a 76,50" */
function radar_janela_texto(?array $proj): string
{
    if (!$proj) return '';
    return radar_ac($proj['min']) . ' a ' . radar_ac($proj['max']);
}

/* ------------------------------------------------------------------ cadastros suspeitos */

const RADAR_DDDS = [11,12,13,14,15,16,17,18,19,21,22,24,27,28,31,32,33,34,35,37,38,41,42,43,44,45,46,47,48,49,51,53,54,55,
    61,62,63,64,65,66,67,68,69,71,73,74,75,77,79,81,82,83,84,85,86,87,88,89,91,92,93,94,95,96,97,98,99];

const RADAR_MOTIVOS_SUSPEITA = [
    'nota80'   => 'Nota máxima (80/80)',
    'ce50'     => '50/50 em Conhecimentos Específicos',
    'p1max'    => '30/30 nos conhecimentos gerais',
    'muitoalta'=> 'Nota muito alta (75 ou mais)',
    'fora'     => 'Muito acima dos demais da disciplina',
    'nome'     => 'Nome com cara de falso',
    'telefone' => 'Telefone com cara de falso',
    'ip'       => 'Muitos cadastros da mesma internet',
];

/** Telefone suspeito: DDD que não existe, todos os dígitos iguais, sequência ou poucos dígitos diferentes. */
function radar_telefone_suspeito(string $n): bool
{
    if (!radar_whatsapp_valido($n)) return true;
    if (!in_array((int)substr($n, 0, 2), RADAR_DDDS, true)) return true;
    $resto = substr($n, 2);
    if (strlen($resto) === 9 && $resto[0] !== '9') return true;
    $num = substr($resto, -8);
    if (count(array_unique(str_split($num))) <= 2) return true;               // 99999999, 98989898
    foreach (['01234567', '12345678', '23456789', '87654321', '98765432'] as $seq) {
        if (str_contains($resto, substr($seq, 0, 6))) return true;            // 123456…
    }
    return (bool)preg_match('/(\d)\1{5,}/', $resto);                          // 6+ dígitos repetidos
}

/** Nome suspeito: uma palavra só, números, letras repetidas, palavras de teste ou teclado. */
function radar_nome_suspeito(string $nome): bool
{
    $n = mb_strtolower(trim($nome));
    $sem = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $n) ?: $n;
    if (preg_match('/\d/', $n)) return true;
    $palavras = preg_split('/\s+/u', $n, -1, PREG_SPLIT_NO_EMPTY);
    if (count($palavras) < 2) return true;
    if (preg_match('/(.)\1{2,}/u', str_replace(' ', '', $n))) return true;   // aaa, kkk
    if (preg_match('/\b(teste|test|fake|falso|asdf|qwer|xxx+|aaa+|nada|ninguem|anonimo|lol|kkk+|hahaha|admin|usuario|fulano|ciclano|beltrano|sei la)\b/', $sem)) return true;
    foreach ($palavras as $p) {
        if (mb_strlen($p) >= 4 && !preg_match('/[aeiouy]/', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $p) ?: $p)) return true; // sem vogais
    }
    return false;
}

/**
 * Lista os cadastros suspeitos com os motivos.
 * Notas: 80/80 sempre entra. Os outros motivos somam pontos; entra quem tem nota impossível de crer
 * ou junta mais de um sinal (ex.: nome falso + nota alta).
 */
function radar_suspeitos(PDO $db): array
{
    $todos = $db->query('SELECT * FROM radar_participantes ORDER BY total DESC, criado_em DESC')->fetchAll(PDO::FETCH_ASSOC);
    $porDisc = [];
    $porIp = [];
    foreach ($todos as $t) {
        $porDisc[$t['disciplina']][] = (int)$t['total'];
        if ($t['ip']) $porIp[$t['ip']] = ($porIp[$t['ip']] ?? 0) + 1;
    }
    $est = [];
    foreach ($porDisc as $d => $v) $est[$d] = [array_sum($v) / count($v), radar_desvio($v), count($v)];
    $lista = [];
    foreach ($todos as $t) {
        $m = [];
        $tot = (int)$t['total'];
        if ($tot >= 80) $m[] = 'nota80';
        if ((int)$t['ce'] >= 50 && $tot < 80) $m[] = 'ce50';
        if ((int)$t['p1'] >= 30 && $tot < 80) $m[] = 'p1max';
        if ($tot >= 75 && $tot < 80) $m[] = 'muitoalta';
        [$media, $sd, $qtd] = $est[$t['disciplina']];
        if ($qtd >= 20 && $sd > 0 && $tot > $media + 3 * $sd && $tot < 75) $m[] = 'fora';
        if (radar_nome_suspeito($t['nome'])) $m[] = 'nome';
        if (radar_telefone_suspeito($t['whatsapp'])) $m[] = 'telefone';
        if ($t['ip'] && $porIp[$t['ip']] > 3) $m[] = 'ip';
        $forte = array_intersect($m, ['nota80', 'ce50', 'p1max']);
        if ($forte || count($m) >= 2 || in_array('telefone', $m, true) || (in_array('muitoalta', $m, true))) {
            $t['motivos'] = $m;
            $t['gravidade'] = in_array('nota80', $m, true) ? 3 : ($forte || count($m) >= 3 ? 2 : 1);
            $lista[] = $t;
        }
    }
    usort($lista, fn($a, $b) => [$b['gravidade'], (int)$b['total']] <=> [$a['gravidade'], (int)$a['total']]);
    return $lista;
}

/** Apaga cadastros do Radar (e o histórico deles). Guarda uma cópia no registro do painel. */
function radar_limpar(PDO $db, array $ids, ?int $usuarioId = null): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return 0;
    $q = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("SELECT nome, whatsapp, disciplina, lp, eb, ap, ie, ce, total FROM radar_participantes WHERE id IN ($q)");
    $st->execute($ids);
    $copia = $st->fetchAll(PDO::FETCH_ASSOC);
    $db->prepare("DELETE FROM radar_historico WHERE participante_id IN ($q)")->execute($ids);
    $db->prepare("DELETE FROM radar_participantes WHERE id IN ($q)")->execute($ids);
    $db->prepare('INSERT INTO radar_log (usuario_id, acao, detalhe, criado_em) VALUES (?, ?, ?, ?)')
       ->execute([$usuarioId, 'limpou cadastros suspeitos', count($copia) . ' cadastro(s): ' . json_encode($copia, JSON_UNESCAPED_UNICODE), radar_agora()]);
    return count($copia);
}

/* ------------------------------------------------------------------ bloqueio por IP */

function radar_bloqueios_schema(PDO $db): void
{
    static $feito = false;
    if ($feito) return;
    $feito = true;
    try {
        $db->query('SELECT 1 FROM radar_bloqueios LIMIT 1');
        return;
    } catch (Throwable $e) {
    }
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $fim = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS radar_bloqueios (id $id, ip VARCHAR(45) NOT NULL, motivo VARCHAR(255) NULL, tentativas INT NOT NULL DEFAULT 0, ultima_tentativa DATETIME NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)$fim");
        $db->exec('CREATE UNIQUE INDEX uk_radar_bloq_ip ON radar_bloqueios (ip)');
    } catch (Throwable $e) {
    }
    // pedido do professor em 29/11/2026: cadastros com notas falsas vindos deste IP
    radar_bloquear($db, '45.170.221.221', 'Notas e nomes falsos (bloqueado a pedido do professor)', null);
}

/** Aceita IP exato (45.170.221.221) ou faixa com * no fim (45.170.221.*). */
function radar_ip_normalizar(string $ip): ?string
{
    $ip = trim($ip);
    if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    if (preg_match('/^(\d{1,3}\.){1,3}\*$/', $ip)) return $ip;
    return null;
}

function radar_ip_bloqueado(PDO $db, string $ip): ?array
{
    if ($ip === '') return null;
    radar_bloqueios_schema($db);
    try {
        foreach ($db->query('SELECT * FROM radar_bloqueios') as $b) {
            $regra = $b['ip'];
            if ($regra === $ip || (str_ends_with($regra, '*') && str_starts_with($ip, rtrim($regra, '*')))) return $b;
        }
    } catch (Throwable $e) {
    }
    return null;
}

function radar_bloquear(PDO $db, string $ip, string $motivo, ?int $usuarioId): bool
{
    $ip = radar_ip_normalizar($ip);
    if (!$ip) return false;
    radar_bloqueios_schema($db);
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $st = $db->prepare(($sqlite ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . ' INTO radar_bloqueios (ip, motivo, criado_em) VALUES (?, ?, ?)');
    $st->execute([$ip, mb_substr($motivo, 0, 255), radar_agora()]);
    if ($st->rowCount()) {
        $db->prepare('INSERT INTO radar_log (usuario_id, acao, detalhe, criado_em) VALUES (?, ?, ?, ?)')
           ->execute([$usuarioId, 'bloqueou IP', $ip . ($motivo ? " — $motivo" : ''), radar_agora()]);
    }
    return true;
}

function radar_desbloquear(PDO $db, int $id, ?int $usuarioId): void
{
    $st = $db->prepare('SELECT ip FROM radar_bloqueios WHERE id = ?');
    $st->execute([$id]);
    if ($ip = $st->fetchColumn()) {
        $db->prepare('DELETE FROM radar_bloqueios WHERE id = ?')->execute([$id]);
        $db->prepare('INSERT INTO radar_log (usuario_id, acao, detalhe, criado_em) VALUES (?, ?, ?, ?)')->execute([$usuarioId, 'desbloqueou IP', $ip, radar_agora()]);
    }
}
