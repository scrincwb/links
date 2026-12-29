<?php
/**
 * Relatório dos cliques da bio (só linha de comando; pela web responde 404).
 *   php relatorio-cliques.php [dias=30]
 * No VPS: php /home/ddf/web/diretamentedafronteira.com.br/public_html/links/ferramentas/relatorio-cliques.php 30
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$dias = max(1, (int)($argv[1] ?? 30));
$pasta = getenv('BIO_CLIQUES_DIR') ?: dirname(__DIR__, 3) . '/private/bio-cliques';
$desde = gmdate('c', time() - $dias * 86400);
$porLink = $porOrigem = $porApp = $porIntencao = $porLugar = $porVersao = []; $pessoas = []; $total = 0;

foreach (glob($pasta . '/*.jsonl') ?: [] as $f) {
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
        $d = json_decode($l, true);
        if (!$d || ($d['t'] ?? '') < $desde || ($d['app'] ?? '') === 'robo') continue;
        $total++;
        $porLink[$d['s']] = ($porLink[$d['s']] ?? 0) + 1;
        $porOrigem[$d['src']] = ($porOrigem[$d['src']] ?? 0) + 1;
        $porApp[$d['app']] = ($porApp[$d['app']] ?? 0) + 1;
        if (!empty($d['p'])) { $k = $d['s'] . ' @' . $d['p']; $porLugar[$k] = ($porLugar[$k] ?? 0) + 1; }
        $k = 'v' . (($d['ver'] ?? '') ?: '9'); $porVersao[$k] = ($porVersao[$k] ?? 0) + 1;
        if (!empty($d['i'])) $porIntencao[$d['i']] = ($porIntencao[$d['i']] ?? 0) + 1;
        $pessoas[substr($d['t'], 0, 10) . $d['u']] = 1;
    }
}
$mostrar = function (string $titulo, array $a) { arsort($a); echo "\n$titulo\n"; foreach ($a as $k => $n) printf("  %-26s %5d\n", $k, $n); };
echo "Cliques da bio nos últimos $dias dias: $total (pessoas-dia: " . count($pessoas) . ")\n";
$mostrar('Por link', $porLink);
$mostrar('Por origem (?src=)', $porOrigem);
$mostrar('Por app', $porApp);
$mostrar('Por intenção escolhida', $porIntencao);
$mostrar('Por botão e lugar', $porLugar);
$mostrar('Por versão da página', $porVersao);
