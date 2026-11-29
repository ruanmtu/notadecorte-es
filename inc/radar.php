<?php
/* Radar da Nota de Corte — base comum das páginas (conexão, segurança e layout). */
if (defined('RADAR_CARREGADO')) return;
define('RADAR_CARREGADO', 1);

date_default_timezone_set('America/Fortaleza');
ini_set('display_errors', '0');
error_reporting(E_ALL);

const RADAR_SITE_PRINCIPAL = 'https://esconcursos.com.br';
const RADAR_VERSAO_CSS = '7';

if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php'; // só para testes
require __DIR__ . '/conexao.php';
require __DIR__ . '/radar_calc.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('radar_sessao');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

function radar_db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $op = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    try {
        if (defined('RADAR_DB_DSN')) {
            $pdo = new PDO(RADAR_DB_DSN, null, null, $op);
        } else {
            $pdo = new PDO('mysql:host=' . RADAR_DB_HOST . ';dbname=' . RADAR_DB_NAME . ';charset=utf8mb4', RADAR_DB_USER, RADAR_DB_PASS, $op);
            $pdo->exec("SET time_zone = '" . date('P') . "'");
        }
    } catch (PDOException $e) {
        error_log('Radar: erro de conexão: ' . $e->getMessage());
        http_response_code(503);
        exit('<!doctype html><meta charset="utf-8"><title>Radar da Nota de Corte</title><p style="font-family:sans-serif;padding:40px">Estamos com uma instabilidade. Tente de novo em alguns minutos.</p>');
    }
    radar_schema($pdo);
    radar_barrar_ip($pdo);
    return $pdo;
}

/** IP bloqueado pelo professor: não abre nenhuma página do Radar. */
function radar_barrar_ip(PDO $db): void
{
    $b = radar_ip_bloqueado($db, radar_ip());
    if (!$b) return;
    try {
        $db->prepare('UPDATE radar_bloqueios SET tentativas = tentativas + 1, ultima_tentativa = ? WHERE id = ?')->execute([radar_agora(), $b['id']]);
    } catch (Throwable $e) {
    }
    http_response_code(403);
    header('Cache-Control: no-store');
    exit('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acesso bloqueado · Radar da Nota de Corte</title>'
        . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0B1631;font-family:system-ui,sans-serif;color:#fff;text-align:center;padding:24px">'
        . '<div style="max-width:440px"><h1 style="font-size:24px;margin:0 0 12px">Acesso bloqueado</h1>'
        . '<p style="color:#CED7EA;line-height:1.6;margin:0">O acesso ao Radar da Nota de Corte foi bloqueado para esta conexão por uso indevido da ferramenta. Se você acredita que é um engano, fale com o ES Concursos.</p></div></body></html>');
}

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function radar_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function radar_csrf(): string
{
    if (empty($_SESSION['radar_csrf'])) $_SESSION['radar_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['radar_csrf'];
}

function radar_csrf_ok(): bool
{
    return hash_equals(radar_csrf(), (string)($_POST['csrf'] ?? ''));
}

/** Participante deste aparelho: sessão ou cookie (o cookie só reconhece; quem garante 1 registro por pessoa é o WhatsApp). */
function radar_participante_atual(): ?array
{
    $db = radar_db();
    if (!empty($_SESSION['radar_pid'])) {
        $st = $db->prepare('SELECT * FROM radar_participantes WHERE id = ?');
        $st->execute([(int)$_SESSION['radar_pid']]);
        if ($p = $st->fetch()) return $p;
    }
    $tk = (string)($_COOKIE['radar_tk'] ?? '');
    if (preg_match('/^[a-f0-9]{40}$/', $tk)) {
        $st = $db->prepare('SELECT * FROM radar_participantes WHERE token = ?');
        $st->execute([$tk]);
        if ($p = $st->fetch()) {
            $_SESSION['radar_pid'] = (int)$p['id'];
            return $p;
        }
    }
    return null;
}

/** Conta uma consulta (no máximo uma a cada 10 minutos por pessoa). */
function radar_registrar_consulta(array $p): void
{
    $ult = $p['ultima_consulta'] ? strtotime($p['ultima_consulta']) : 0;
    if ($ult && time() - $ult < 600) return;
    $db = radar_db();
    $db->prepare('UPDATE radar_participantes SET consultas = consultas + 1, ultima_consulta = ? WHERE id = ?')->execute([radar_agora(), $p['id']]);
    $db->prepare('INSERT INTO radar_historico (participante_id, acao, disciplina, total, apto, ip, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)')
       ->execute([$p['id'], 'consulta', $p['disciplina'], $p['total'], $p['apto'], radar_ip(), radar_agora()]);
}

function radar_icone(string $nome, int $tam = 18): string
{
    $p = [
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/>',
        'youtube'   => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="M10 9.2v5.6l5-2.8z" fill="currentColor"/>',
        'whatsapp'  => '<path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.5A8.4 8.4 0 1 1 21 11.5z"/>',
        'email'     => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 6l-10 7L2 6"/>',
        'inicio'    => '<path d="M3 10l9-7 9 7v10a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'livro'     => '<path d="M2 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h8z"/>',
        'grafico'   => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 6-6"/>',
        'alvo'      => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1" fill="currentColor"/>',
        'aviso'     => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'escudo'    => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
        'lapis'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
    ][$nome] ?? '';
    return '<svg width="' . $tam . '" height="' . $tam . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function radar_topo(string $titulo, string $ativo): void
{
    $v = RADAR_VERSAO_CSS;
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · Radar da Nota de Corte · ES Concursos</title>
<meta name="description" content="Radar da Nota de Corte SEDUC/CE 2026: informe seus acertos, veja se atingiu o perfil mínimo e acompanhe o ranking colaborativo da sua disciplina.">
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/favicon.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<meta name="theme-color" content="#0B1631">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/radar.css?v=<?= $v ?>">
<script src="assets/radar.js?v=<?= $v ?>" defer></script>
</head>
<body>
<a class="pular" href="#conteudo">Pular para o conteúdo</a>
<header class="topo-publico">
  <div class="topo-publico-linha">
    <a class="topo-publico-logo" href="index.php"><img src="assets/img/logo.webp" alt="ES Concursos – Prof. Erasmo Souza" width="1100" height="546"></a>
    <nav class="topo-publico-menu" aria-label="Páginas do Radar">
      <a href="index.php" class="<?= $ativo === 'notas' ? 'ativo' : '' ?>" <?= $ativo === 'notas' ? 'aria-current="page"' : '' ?>>Meu resultado</a>
      <a href="ranking.php" class="<?= $ativo === 'ranking' ? 'ativo' : '' ?>" <?= $ativo === 'ranking' ? 'aria-current="page"' : '' ?>>Ranking</a>
    </nav>
    <a class="btn btn-laranja topo-site" href="<?= RADAR_SITE_PRINCIPAL ?>"><span class="so-pc">Site </span>ES Concursos</a>
  </div>
</header>
<main id="conteudo">
<?php
}

function radar_capa(string $titulo, string $texto): void
{
    ?>
<section class="rd-capa">
  <div class="container">
    <p class="rd-capa-marca">ES Concursos <span>Concurso SEDUC/CE 2026</span></p>
    <h1><?= e($titulo) ?></h1>
    <p class="rd-capa-sub"><?= e($texto) ?></p>
  </div>
</section>
<?php
}

function radar_rodape(): void
{
    $s = RADAR_SITE_PRINCIPAL;
    $links = [['inicio', 'Início', "$s/"], ['livro', 'Cursos', "$s/cursos.php"], ['alvo', 'Radar: meu resultado', 'index.php'], ['grafico', 'Radar: ranking', 'ranking.php']];
    $redes = [['youtube', 'YouTube', 'https://www.youtube.com/@prof_erasmosouza'], ['instagram', 'Instagram', 'https://www.instagram.com/e_s_concursos/']];
    ?>
</main>
<footer class="rodape">
  <div class="container rd-aviso">
    <span class="rd-aviso-ic"><?= radar_icone('escudo', 20) ?></span>
    <p>O Radar da Nota de Corte ES Concursos é uma ferramenta colaborativa e independente, sem vínculo oficial com a CEV/UECE ou com a SEDUC. As informações são autodeclaradas pelos participantes. As classificações e notas de corte apresentadas possuem caráter estimativo e poderão sofrer alterações. Somente os resultados oficiais da banca determinam a habilitação dos candidatos.</p>
  </div>
  <div class="container rodape-grade">
    <div class="rodape-marca">
      <a href="<?= $s ?>/"><img src="assets/img/logo.webp" alt="ES Concursos – Prof. Erasmo Souza" class="rodape-logo"></a>
      <p class="rodape-texto">Preparação estratégica para concursos da Educação, com aulas direcionadas, materiais organizados, simulados comentados e acompanhamento focado nas suas dificuldades.</p>
    </div>
    <nav class="rodape-col" aria-label="Links rápidos">
      <h2>Links rápidos</h2>
      <?php foreach ($links as [$ic, $rot, $href]): ?><a href="<?= e($href) ?>"><span class="rodape-ic"><?= radar_icone($ic, 16) ?></span><?= e($rot) ?></a><?php endforeach; ?>
    </nav>
    <nav class="rodape-col" aria-label="Redes sociais">
      <h2>Redes sociais</h2>
      <?php foreach ($redes as [$ic, $rot, $href]): ?><a href="<?= e($href) ?>" target="_blank" rel="noopener"><span class="rodape-ic"><?= radar_icone($ic, 16) ?></span><?= e($rot) ?></a><?php endforeach; ?>
    </nav>
    <nav class="rodape-col" aria-label="Contato">
      <h2>Contato</h2>
      <a href="https://wa.me/558598631981?text=<?= rawurlencode('Olá, professor! Vim pelo Radar da Nota de Corte.') ?>" target="_blank" rel="noopener"><span class="rodape-ic"><?= radar_icone('whatsapp', 16) ?></span>WhatsApp</a>
      <a href="mailto:atendimento@esconcursos.com.br"><span class="rodape-ic"><?= radar_icone('email', 16) ?></span>E-mail</a>
      <a href="<?= $s ?>/grupos.php"><span class="rodape-ic"><?= radar_icone('whatsapp', 16) ?></span>Grupos</a>
    </nav>
  </div>
  <div class="container rodape-base">
    <p>© <?= date('Y') ?> <strong>ES Concursos</strong>. Todos os direitos reservados.</p>
    <p class="rodape-dev">Desenvolvido por <a href="https://www.instagram.com/ruanmtu_" target="_blank" rel="noopener">Ruan Uchoa</a></p>
  </div>
</footer>
</body>
</html>
<?php
}

/** Aviso obrigatório da projeção (item 15 do documento). */
function radar_aviso_projecao(): string
{
    return '<p class="rd-aviso-proj">' . radar_icone('aviso', 16) . '<span>Projeção estatística colaborativa, baseada nas notas cadastradas e em parâmetros estimados de concorrência. Os resultados estão sujeitos a alterações e não correspondem à classificação oficial do concurso.</span></p>';
}

/** Mensagem quando ainda não há projeção. */
function radar_sem_projecao(?string $motivo): string
{
    $t = RADAR_MOTIVOS[$motivo ?? ''] ?? 'Projeção indisponível no momento.';
    return '<p class="rd-sem-proj">' . e($t) . '</p>';
}

/**
 * Barrinha da projeção: estimativa central em destaque, faixa por cenários (percentis 5 e 95 das simulações),
 * limite inferior e superior embaixo.
 */
function radar_barra_convergencia(?array $proj, int $aptos, ?int $limite = null): string
{
    if (!$proj) return '';
    $min = (float)$proj['min'];
    $max = (float)$proj['max'];
    $cen = (float)$proj['central'];
    $amp = $max - $min;
    $meia = max(5.0, max($cen - $min, $max - $cen) * 1.4 + 1.5);
    $ini = $cen - $meia;
    $fim = $cen + $meia;
    if ($ini < 40) { $fim += 40 - $ini; $ini = 40; }
    if ($fim > 80) { $ini = max(40, $ini - ($fim - 80)); $fim = 80; }
    $x = fn($v) => round(($v - $ini) / ($fim - $ini) * 100, 3) . '%';
    $larg = max(0.6, ($max - $min) / ($fim - $ini) * 100);
    $esq = min(max(0, ($min - $ini) / ($fim - $ini) * 100), 100 - $larg);
    ob_start(); ?>
<figure class="rd-cf" aria-label="Estimativa central <?= e(radar_ac($cen)) ?>; faixa por cenários de <?= e(radar_ac($min)) ?> a <?= e(radar_ac($max)) ?>">
  <figcaption class="rd-cf-topo"><span><?= radar_num($aptos) ?> candidatos aptos cadastrados<?= $limite ? ' · limite de convocação ' . radar_num($limite) : '' ?></span><span>Amplitude: <?= e(radar_ac($amp)) ?> acertos</span></figcaption>
  <div class="rd-cf-regua">
    <strong class="rd-cf-central" style="left:<?= $x($cen) ?>"><?= e(radar_ac($cen)) ?></strong>
    <div class="rd-cf-trilho">
      <span class="rd-cf-faixa" style="left:<?= round($esq, 3) ?>%;width:<?= round($larg, 3) ?>%"></span>
      <span class="rd-cf-linha" style="left:<?= $x($cen) ?>"></span>
      <span class="rd-cf-ponto" style="left:<?= $x($cen) ?>"></span>
    </div>
    <span class="rd-cf-rot rd-cf-rot-min" style="left:<?= $x($min) ?>"><?= e(radar_ac($min)) ?></span>
    <span class="rd-cf-rot rd-cf-rot-max" style="left:<?= $x($max) ?>"><?= e(radar_ac($max)) ?></span>
  </div>
  <ul class="rd-cf-cen">
    <li><span>Limite inferior</span><b><?= e(radar_ac($min)) ?></b><small>concorrência menos elevada</small></li>
    <li class="rd-cf-cen-destaque"><span>Estimativa central</span><b><?= e(radar_ac($cen)) ?></b><small>mediana das simulações</small></li>
    <li><span>Limite superior</span><b><?= e(radar_ac($max)) ?></b><small>concorrência elevada</small></li>
  </ul>
  <?php if (($proj['sem_corte'] ?? 0) >= 50): ?><p class="rd-cf-leg"><b>Na maior parte dos cenários, todos os habilitados caberiam no limite de convocação:</b> não haveria corte competitivo além do perfil mínimo.</p><?php endif; ?>
  <p class="rd-cf-leg">Faixa por cenários de concorrência (<?= radar_num($proj['simulacoes'] ?? 10000) ?> simulações). Não é um intervalo de confiança nem garantia de classificação.</p>
</figure>
<?php
    return (string)ob_get_clean();
}
