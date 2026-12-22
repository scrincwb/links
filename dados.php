<?php
/**
 * Dados ao vivo da bio, no mesmo domínio (a API do Paraguai na Mão não libera CORS para este site).
 *   GET /links/dados.php  →  { dolar, dolar_fonte, produtos, lojas, video: {id, titulo, data} }
 * Fontes: paraguainamao.com/api/v1/cambio e /resumo (casa de câmbio de CDE, atualizada ao longo do dia)
 *         e o feed público do canal no YouTube. Guarda 10 min em cache. Se algo falhar, o campo some
 *         e a página esconde o bloco (nunca mostra número inventado).
 * Números reais e dinâmicos (dólar, contagem do sistema, título do vídeo) saem como são (regra do 13: exceção 3).
 */
declare(strict_types=1);

const CANAL_YT = 'UC3GXwZmPzbxDO7mA7t7HsxA';
const VALIDADE = 600;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
header('X-Robots-Tag: noindex');

$pasta = getenv('BIO_CACHE_DIR') ?: dirname(__DIR__, 2) . '/private/bio-cache';
if (!is_dir($pasta)) @mkdir($pasta, 0750, true);
$arq = $pasta . '/dados.json';
if (is_file($arq) && time() - filemtime($arq) < VALIDADE) { readfile($arq); exit; }

function baixar(string $url): ?string {
    $ctx = stream_context_create(['http' => ['timeout' => 4, 'user_agent' => 'DDF-bio/1.0', 'ignore_errors' => true]]);
    $r = @file_get_contents($url, false, $ctx);
    return ($r === false || $r === '') ? null : $r;
}

$out = ['gerado' => gmdate('c')];

$c = json_decode((string)baixar('https://www.paraguainamao.com/api/v1/cambio'), true);
$usd = $c['dados']['usd_brl'] ?? null;
if (is_numeric($usd) && $usd > 3 && $usd < 10) {
    $out['dolar'] = 'R$ ' . number_format((float)$usd, 2, ',', '.');
    $out['dolar_fonte'] = 'casa de câmbio de Ciudad del Este, atualizada hoje';
}

$r = json_decode((string)baixar('https://www.paraguainamao.com/api/v1/resumo'), true);
$p = $r['dados']['produtos'] ?? null; $l = $r['dados']['lojas'] ?? null;
if (is_int($p) && $p > 1000) $out['produtos'] = '+' . number_format(intdiv($p, 1000), 0, ',', '.') . ' mil';
if (is_int($l) && $l > 0)    $out['lojas'] = (string)$l;

$xml = baixar('https://www.youtube.com/feeds/videos.xml?channel_id=' . CANAL_YT);
if ($xml && ($feed = @simplexml_load_string($xml))) {
    $feed->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
    $feed->registerXPathNamespace('yt', 'http://www.youtube.com/xml/schemas/2015');
    foreach ($feed->xpath('//a:entry') ?: [] as $e) {
        $e->registerXPathNamespace('a', 'http://www.w3.org/2005/Atom');
        $e->registerXPathNamespace('yt', 'http://www.youtube.com/xml/schemas/2015');
        $id = (string)($e->xpath('yt:videoId')[0] ?? '');
        $link = (string)($e->xpath('a:link/@href')[0] ?? '');
        $tit = trim((string)($e->xpath('a:title')[0] ?? ''));
        if (!preg_match('~^[A-Za-z0-9_-]{11}$~', $id) || str_contains($link, '/shorts/')) continue; // prefere vídeo longo
        $out['video'] = ['id' => $id, 'titulo' => $tit];
        break;
    }
}

$json = json_encode(array_filter($out, fn($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@file_put_contents($arq, $json, LOCK_EX);
echo $json;
