<?php
/**
 * Clique rastreado da bio (primeira parte, sem terceiros).
 *   /links/go/?s=<slug>&src=ig|tt|yt|site|bio
 * - Só redireciona slugs da lista abaixo (nada de redirecionamento aberto).
 * - Grava 1 linha JSON por clique em <domínio>/private/bio-cliques/AAAA-MM.jsonl (fora do public_html).
 *   Sem IP guardado: só um hash do IP + dia (conta pessoas únicas no dia sem identificar ninguém).
 * - Acrescenta UTM nos links das nossas páginas e a etiqueta [IG]/[TT]... no fim da mensagem do WhatsApp.
 * Relatório: php ferramentas/relatorio-cliques.php (no servidor).
 */
declare(strict_types=1);

const WA = 'https://wa.me/595981459106?text=';

function waMsg(string $t): string { return WA . rawurlencode($t); }

$LINKS = [
    // assessoria
    'wa-morar'        => waMsg('Olá, Diego! Vim pelo seu link. Quero montar minha base no Paraguai (residência / empresa / impostos). Meu caso é: '),
    'wa-carro'        => waMsg('Olá, Diego! Vim pelo seu link. Quero rodar no Brasil com carro do Paraguai (cédula + admissão temporária). Meu caso é: '),
    'wa-empresa'      => waMsg('Olá, Diego! Vim pelo seu link. Quero abrir empresa (RUC) no Paraguai. Meu caso é: '),
    'wa-barra'        => waMsg('Olá, Diego! Vim pelo seu link. Quero falar sobre o meu caso: '),
    'assessoria'      => 'https://www.diretamentedafronteira.com.br/assessoria-imigratoria/',
    'documentacao'    => 'https://www.diretamentedafronteira.com.br/documentacao/',
    'empresa'         => 'https://www.diretamentedafronteira.com.br/abrir-empresa-no-paraguai/',
    // guias pagos
    'guia-morar'      => 'https://www.diretamentedafronteira.com.br/guias/morar-no-paraguai/',
    'guia-carro'      => 'https://www.diretamentedafronteira.com.br/guias/levar-carro-para-o-brasil/',
    'guia-compras'    => 'https://www.diretamentedafronteira.com.br/guias/comprar-em-ciudad-del-este/',
    'plano'           => 'https://www.diretamentedafronteira.com.br/guias/plano-paraguai-sem-cilada/',
    'guias'           => 'https://www.diretamentedafronteira.com.br/guias/',
    // guias grátis
    'gratis-carro'    => 'https://www.diretamentedafronteira.com.br/ebookcarro/',
    'gratis-iphone'   => 'https://www.diretamentedafronteira.com.br/ebookiphone/',
    'gratis-compras'  => 'https://www.diretamentedafronteira.com.br/ebookcompras/',
    'gratis-cota'     => 'https://www.diretamentedafronteira.com.br/ebookcota/',
    'gratis-ponte'    => 'https://www.diretamentedafronteira.com.br/ebookponte/',
    'gratis-mao'      => 'https://www.diretamentedafronteira.com.br/ebookmao/',
    // lojas
    'kitmidia'        => 'https://www.diretamentedafronteira.com.br/kitmidia/',
    // app e conteúdo
    'app'             => 'https://paraguainamao.com/app?o=bio',
    'instagram'       => 'https://www.instagram.com/diretamentedafronteira',
    'facebook'        => 'https://www.facebook.com/diretamentedafronteira',
    'tiktok'          => 'https://www.tiktok.com/@diretamentedafronteira',
    'youtube'         => 'https://www.youtube.com/@diretamentedafronteira',
    'blog'            => 'https://blog.diretamentedafronteira.com.br/',
    'arq'             => 'https://www.arqfinance.com/referrals/general?referralCode=diretamentedafronteira_HUc', // indicação: sem UTM
];
// Domínios nossos recebem UTM. Os outros (redes, ARQ) vão como estão.
const NOSSOS = '~(^|\.)(diretamentedafronteira\.com\.br|fronteiraplay\.com|paraguainamao\.com)$~';
const SRCS = ['ig' => 'IG', 'tt' => 'TT', 'yt' => 'YT', 'site' => 'SITE', 'bio' => 'BIO'];

$slug = strtolower(preg_replace('~[^a-z0-9-]~i', '', (string)($_GET['s'] ?? '')));
$src  = strtolower((string)($_GET['src'] ?? 'bio'));
if (!isset(SRCS[$src])) $src = 'bio';
$i    = strtolower(preg_replace('~[^a-z]~i', '', (string)($_GET['i'] ?? '')));  // intenção escolhida na página
$i    = substr($i, 0, 12);
$pos  = substr(strtolower(preg_replace('~[^a-z]~i', '', (string)($_GET['p'] ?? ''))), 0, 12);   // lugar do botão na página
$ver  = substr(preg_replace('~[^0-9]~', '', (string)($_GET['ver'] ?? '')), 0, 3);              // versão da página

// Último vídeo do YouTube: só id de 11 caracteres válido
$v = (string)($_GET['v'] ?? '');
if ($slug === 'yt-video' && preg_match('~^[A-Za-z0-9_-]{11}$~', $v)) {
    $LINKS['yt-video'] = 'https://www.youtube.com/watch?v=' . $v;
}

$destino = $LINKS[$slug] ?? null;
if ($destino === null) {                          // slug desconhecido: volta para a bio, sem erro na cara da pessoa
    header('Location: /links/', true, 302);
    exit;
}

$host = (string)parse_url($destino, PHP_URL_HOST);
if ($host === 'wa.me') {
    $destino .= (str_ends_with($destino, '%20') ? '' : '%20') . rawurlencode('[' . SRCS[$src] . ']');
} elseif (preg_match(NOSSOS, $host)) {
    $destino .= (str_contains($destino, '?') ? '&' : '?') . http_build_query([
        'utm_source' => $src, 'utm_medium' => 'bio', 'utm_campaign' => 'links', 'utm_content' => $slug,
    ]);
}

// ── registro (nunca impede o redirecionamento) ──
try {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $app = preg_match('~Instagram~i', $ua) ? 'instagram'
        : (preg_match('~musical_ly|TikTok|Bytedance~i', $ua) ? 'tiktok'
        : (preg_match('~FBAN|FBAV|FB_IAB~i', $ua) ? 'facebook'
        : (preg_match('~bot|crawl|spider|preview|facebookexternalhit~i', $ua) ? 'robo' : 'navegador')));
    $linha = json_encode([
        't'   => gmdate('c'),
        's'   => $slug,
        'src' => $src,
        'i'   => $i,
        'p'   => $pos,
        'ver' => $ver,
        'app' => $app,
        'mob' => (bool)preg_match('~iPhone|Android|Mobile~i', $ua),
        'ref' => (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST),
        'u'   => substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . gmdate('Y-m-d') . '|bio'), 0, 12),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $pasta = getenv('BIO_CLIQUES_DIR') ?: dirname(__DIR__, 3) . '/private/bio-cliques';
    if (!is_dir($pasta)) @mkdir($pasta, 0750, true);
    @file_put_contents($pasta . '/' . gmdate('Y-m') . '.jsonl', $linha . "\n", FILE_APPEND | LOCK_EX);
} catch (\Throwable $e) {
    // silencioso
}

header('Cache-Control: no-store');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex');
header('Location: ' . $destino, true, 302);
