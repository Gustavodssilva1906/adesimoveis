<?php
// Lê o site atual da AdeS e grava imoveis.json. Rodar pelo cron da hospedagem a cada hora:
// 0 * * * * php /caminho/da/pasta/importar.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
set_time_limit(0);
$base = 'https://adesimoveis.com.br/';

function baixar($url) {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 60, CURLOPT_ENCODING => '', CURLOPT_COOKIEFILE => '',
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ImportadorAdeS/1.0)']);
    $h = curl_exec($c);
    $cod = curl_getinfo($c, CURLINFO_HTTP_CODE);
    if ($cod !== 200 || !$h) echo "FALHA $url | HTTP $cod | " . curl_error($c) . "\n";
    if (curl_getinfo($c, CURLINFO_HTTP_CODE) !== 200 || !$h) return '';
    return mb_check_encoding($h, 'UTF-8') ? $h : mb_convert_encoding($h, 'UTF-8', 'ISO-8859-1');
}
function limpo($t) {
    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}
function meta($h, $nome) {
    // aceita os atributos em qualquer ordem, com ou sem aspas simples
    preg_match_all('/<meta\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/i', $h, $tags);
    $valor = '';
    // a página tem um cabeçalho genérico e depois o do imóvel: vale o último específico
    foreach ($tags[0] as $tag) {
        if (!preg_match('/(?:property|name)\s*=\s*["\']?' . preg_quote($nome, '/') . '(?=["\'\s\/>])/i', $tag)) continue;
        if (preg_match('/content\s*=\s*("|\')(.*?)\1/is', $tag, $m)) {
            $v = limpo($m[2]);
            if ($v !== '' && $v !== 'Ades Imoveis') $valor = $v;
        }
    }
    return $valor;
}
function num($re, $t) { return preg_match($re, $t, $m) ? (int)$m[1] : 0; }

$trava = fopen(__DIR__ . '/importar.lock', 'c');
if (!flock($trava, LOCK_EX | LOCK_NB)) exit; // já há uma leitura em andamento
$arq = __DIR__ . '/imoveis.json';
$velhos = [];
foreach ((is_file($arq) ? json_decode(file_get_contents($arq), true) : null) ?: [] as $o) $velhos[$o['neg'] . $o['id']] = $o;
$saida = [];
foreach (['V' => 'Venda', 'L' => 'Aluguel'] as $filtro => $neg) {
    $lista = baixar($base . 'resultado.asp?filtro=' . $filtro);
    preg_match_all('/detalhes\.asp\?id(?:_imovel)?=(\d+)/i', $lista, $m);
    echo "Lista $neg: " . strlen($lista) . " bytes, " . count(array_unique($m[1])) . " imóveis\n";
    if (!$m[1]) { // lista não lida: mantém o que já havia desta modalidade
        foreach ($velhos as $o) if ($o['neg'] === $neg) $saida[] = $o;
        continue;
    }
    foreach (array_unique($m[1]) as $id) {
        $h = baixar($base . 'detalhes.asp?id=' . $id);
        // og:title no formato "Casa | Santa Amelia | R$ 630.000,00"
        $titulo = meta($h, 'og:title');
        if (substr_count($titulo, '|') < 2) {
            preg_match_all('#<title[^>]*>(.*?)</title>#is', $h, $tt);
            foreach ($tt[1] as $x) if (substr_count($x, '|') >= 2) $titulo = limpo($x);
        }
        $p = array_map('trim', explode('|', $titulo));
        if (count($p) < 3 && empty($avisou)) { $avisou = true; echo "Imóvel $id sem título esperado: '$titulo' (" . strlen($h) . " bytes)\n" . substr($h, 0, 1500) . "\n"; }
        if (count($p) < 3) { if (isset($velhos[$neg . $id])) $saida[] = $velhos[$neg . $id]; continue; }
        // todos os links de fotos deste imóvel
        preg_match_all('#https://corretorsipisistemas\.com\.br/fotos/\d+/' . $id . '_[^"\'<>\s)]+\.(?:jpe?g|png|webp)#i', $h, $f);
        $fotos = array_values(array_unique($f[0]));
        $t = limpo($h);
        // descrição completa: texto entre o código do anúncio e o quadro de preço, mantendo os parágrafos
        $x = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $h);
        $x = preg_replace('#<br\s*/?>|</(p|div|h[1-6]|li|ul|tr)>#i', "\n", $x);
        $x = html_entity_decode(strip_tags($x), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $x = preg_replace(["/[^\S\n]+/u", "/ ?\n ?/", "/\n{2,}/"], [' ', "\n", "\n"], $x);
        $cidade = ''; $desc = '';
        if (preg_match('/([^\n]*?)\s*C[oó]digo do An[uú]ncio:\s*\d+(.*?)(?=(?:Vende-se|Aluga-se|Aluguel)\s*\/|Quer saber mais|$)/isu', $x, $d)) {
            $cidade = trim($d[1]);
            $linhas = array_values(array_filter(array_map('trim', explode("\n", $d[2]))));
            // as primeiras linhas curtas são as características, já exibidas à parte
            while ($linhas && mb_strlen($linhas[0]) < 60 && preg_match('/\d\s*(m²|Quarto|Vaga|Su[ií]te|Banheiro|Sala)/iu', $linhas[0])) array_shift($linhas);
            $desc = implode("\n\n", $linhas);
        }
        $lat = $lng = null;
        if (preg_match('/mapa\.asp\?x=(-?\d+\.\d+)&(?:amp;)?y=(-?\d+\.\d+)/i', $h, $g)) { $lat = (float)$g[1]; $lng = (float)$g[2]; }
        $saida[] = [
            'id' => (int)$id, 'neg' => $neg, 'tipo' => $p[0], 'bairro' => $p[1],
            'preco' => (float)str_replace(',', '.', preg_replace('/[^\d,]/', '', $p[2])),
            'q' => num('/(\d+)\s*Quarto/iu', $t), 'b' => num('/(\d+)\s*Banheiro/iu', $t),
            'v' => num('/(\d+)\s*Vaga/iu', $t), 'm2' => num('/(\d+)\s*m²\s*área/iu', $t),
            'foto' => $fotos[0] ?? meta($h, 'og:image'), 'fotos' => $fotos, 'desc' => $desc ?: meta($h, 'og:description'),
            'cidade' => $cidade, 'lat' => $lat, 'lng' => $lng,
        ];
        sleep(1); // não sobrecarregar o site atual
    }
}
$antes = count($velhos);
// se a leitura falhar ou vier muito incompleta, mantém os dados anteriores
if (!$saida || count($saida) < $antes / 2) { fwrite(STDERR, "Leitura incompleta; nada alterado.\n"); exit(1); }
file_put_contents("$arq.tmp", json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
rename("$arq.tmp", $arq);
echo count($saida) . " imóveis importados\n";
