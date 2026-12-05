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
        time() - $cached['fetched'] < 300
    ) {
        return $cached['html'];
    }

    // Retain the last bulletin during an outage; its issue date is checked below.
    $previous = is_string($cached['html'] ?? null) ? $cached['html'] : null;
    if (time() - ($_SESSION['pagasa_attempt'][$key] ?? 0) < 60) return $previous;
    $_SESSION['pagasa_attempt'][$key] = time();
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

        return $previous;
    }

    $_SESSION['pagasa_weather'][$key] = ['html' => $html, 'fetched' => time()];

    return $html;
}

function pagasaText(DOMNode $node): string
{
    return trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
}

$nationalHtml = fetchPagasa('national', 'https://www.pagasa.dost.gov.ph/weather');
$forecast = null;
$nationalIssued = '';

if ($nationalHtml !== null) {
    $document = new DOMDocument();
    $document->loadHTML(
        '<?xml encoding="UTF-8">' . $nationalHtml,
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    $xpath = new DOMXPath($document);
    $issueNode = $xpath->query('//h3[normalize-space(.)="Forecast Weather Conditions"]/preceding::b[starts-with(normalize-space(.),"Issued at:")][1]')->item(0);
    if ($issueNode) $nationalIssued = pagasaText($issueNode);
    $generalForecast = null;
    $luzonForecast = null;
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
            if (preg_match('/^(?:Luzon|the rest of Luzon|rest of Luzon)$/i', $area)) {
                $luzonForecast = $rowForecast;
            }
            if (preg_match('/\brest of the country\b/i', $area)) {
                $generalForecast = $rowForecast;
            }
        }
    }
    $forecast ??= $luzonForecast ?? $generalForecast;
    $issued = DateTimeImmutable::createFromFormat('!g:i A, d F Y', trim(str_replace('Issued at:', '', $nationalIssued)), new DateTimeZone('Asia/Manila'));
    if (!$issued || $issued->getTimestamp() > time() || time() - $issued->getTimestamp() > 86400) {
        $forecast = null;
    }
}


$weatherFetched = $_SESSION['pagasa_weather']['national']['fetched'] ?? null;
$weatherChecked = $_SESSION['pagasa_attempt']['national'] ?? null;
$weatherDelayed = $weatherChecked && (!$weatherFetched || $weatherChecked > $weatherFetched);
$weatherCheckedLabel = $weatherChecked
    ? (new DateTimeImmutable('@' . $weatherChecked))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, g:i A')
    : null;
