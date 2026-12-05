<?php
// Reuse a recent forecast before requesting the official pages again.

function fetchPagasa(string $key, string $url): ?string
{
    if (!function_exists('curl_init') || !class_exists('DOMDocument')) {
        return null;
    }
    $cached = $_SESSION['pagasa_weather'][$key] ?? null;

    if (
        is_array($cached) &&
        is_string($cached['html'] ?? null) &&
        is_int($cached['fetched'] ?? null) &&
        time() - $cached['fetched'] < 900
    ) {
        return $cached['html'];
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_MAXFILESIZE => 1000000,
        CURLOPT_USERAGENT => 'Atok MDRRM System weather display'
    ]);
    $html = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);

    if (!is_string($html) || $status !== 200 || $html === '') {
        error_log('PAGASA page request failed: ' . ($curlError ?: 'HTTP ' . $status));

        return null;
    }

    $_SESSION['pagasa_weather'][$key] = ['html' => $html, 'fetched' => time()];

    return $html;
}

function pagasaText(DOMNode $node): string
{
    return trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
}

$nationalHtml = fetchPagasa('national', 'https://bagong.pagasa.dost.gov.ph/weather');
$forecast = null;
$nationalIssued = '';

if ($nationalHtml !== null) {
    $document = new DOMDocument();
    $document->loadHTML(
        '<?xml encoding="UTF-8">' . $nationalHtml,
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    $xpath = new DOMXPath($document);
    $issueNode = $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," issue ")]')->item(0);

    if ($issueNode) {
        $nationalIssued = pagasaText($issueNode);
    }
    $generalForecast = null;
    foreach (
        $xpath->query(
            '//h3[normalize-space(.)="Forecast Weather Conditions"]/following-sibling::table[1]/tbody/tr'
        )
        as $row
    ) {
        $cells = $xpath->query('./td', $row);

        if ($cells->length === 4) {
            $area = pagasaText($cells->item(0));
            $rowForecast = [
                'area' => $area,
                'condition' => pagasaText($cells->item(1)),
                'cause' => pagasaText($cells->item(2)),
                'impacts' => pagasaText($cells->item(3))
            ];
            if (preg_match('/\b(Benguet|Cordillera Administrative Region|CAR)\b/i', $area)) {
                $forecast = $rowForecast;
                break;
            }
            if (preg_match('/\brest of the country\b/i', $area)) {
                $generalForecast = $rowForecast;
            }
        }
    }
    $forecast ??= $generalForecast;
}

$regionalHtml = fetchPagasa('regional', 'https://bagong.pagasa.dost.gov.ph/regional-forecast/nlprsd');
$regionalAdvisory = '';

if ($regionalHtml !== null) {
    $document = new DOMDocument();
    $document->loadHTML(
        '<?xml encoding="UTF-8">' . $regionalHtml,
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    $advisory = (new DOMXPath($document))->query('//*[@id="rainfalls"]')->item(0);

    if ($advisory) {
        $markup = '';
        foreach ($advisory->childNodes as $child) {
            $markup .= $document->saveHTML($child);
        }
        $markup = preg_replace('~<br\s*/?>|</p>|</div>~i', "\n", $markup) ?? $markup;
$regionalAdvisory = html_entity_decode(strip_tags($markup), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$regionalAdvisory = preg_replace('/#(?=\p{L})/u', '', $regionalAdvisory) ?? $regionalAdvisory;
$regionalAdvisory = preg_replace('/[ \t]*\n[ \t]*/u', "\n", $regionalAdvisory) ?? $regionalAdvisory;
$regionalAdvisory = trim(preg_replace('/\n{2,}/u', "\n", $regionalAdvisory) ?? $regionalAdvisory);
}
}
