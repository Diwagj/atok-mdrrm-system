<?php
// Display only the current official PAGASA Northern Luzon regional bulletin.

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

    $previous = is_string($cached['html'] ?? null) ? $cached['html'] : null;
    if (time() - ($_SESSION['pagasa_attempt'][$key] ?? 0) < 60) {
        return $previous;
    }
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
    curl_close($curl);

    if (!is_string($html) || $status !== 200 || $html === '') {
        error_log('PAGASA regional forecast request failed: ' . ($curlError ?: 'HTTP ' . $status));
        return $previous;
    }

    $_SESSION['pagasa_weather'][$key] = ['html' => $html, 'fetched' => time()];
    return $html;
}

function pagasaText(DOMNode $node): string
{
    return trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
}

function pagasaTemperature(DOMNode $node): ?string
{
    return preg_match('/-?\d+(?:\.\d+)?/', pagasaText($node), $matches)
        ? $matches[0]
        : null;
}

$pagasaUrl = 'https://www.pagasa.dost.gov.ph/regional-forecast/nlprsd';
$regionalHtml = fetchPagasa('northern_luzon', $pagasaUrl);
$forecast = null;
$regionalIssued = '';
$regionalAdvisories = [];

if ($regionalHtml !== null) {
    $document = new DOMDocument();
    $document->loadHTML(
        '<?xml encoding="UTF-8">' . $regionalHtml,
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
    );
    $xpath = new DOMXPath($document);

    $issueNode = $xpath->query('//span[contains(normalize-space(.), "Issued At:")]')->item(0);
    if ($issueNode) {
        $regionalIssued = preg_replace('/^.*?Issued At:\s*/i', '', pagasaText($issueNode)) ?? '';
    }

    $issued = DateTimeImmutable::createFromFormat(
        '!g:i A, j F, Y',
        $regionalIssued,
        new DateTimeZone('Asia/Manila')
    );
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $isCurrent = $issued instanceof DateTimeImmutable
        && $issued <= $now
        && $now->getTimestamp() - $issued->getTimestamp() <= 86400;

    if ($isCurrent) {
        $periods = [];
        foreach (
            $xpath->query(
                '//div[contains(concat(" ", normalize-space(@class), " "), " regional-forecast ")]'
            ) as $forecastNode
        ) {
            $class = ' ' . $forecastNode->getAttribute('class') . ' ';
            $period = str_contains($class, ' night ') ? 'night' : (str_contains($class, ' day ') ? 'day' : '');
            $condition = $xpath->query(
                './/span[contains(concat(" ", normalize-space(@class), " "), " description ")]',
                $forecastNode
            )->item(0);
            $low = $xpath->query(
                './/span[contains(concat(" ", normalize-space(@class), " "), " low ")]',
                $forecastNode
            )->item(0);
            $high = $xpath->query(
                './/span[contains(concat(" ", normalize-space(@class), " "), " high ")]',
                $forecastNode
            )->item(0);
            $details = [];
            foreach ($xpath->query('.//div[contains(@class, "values-container")]/div', $forecastNode) as $detail) {
                $text = pagasaText($detail);
                if (preg_match('/^Wind Speed:\s*(.+)$/i', $text, $matches)) {
                    $details['wind_speed'] = trim($matches[1]);
                } elseif (preg_match('/^Direction:\s*(.+)$/i', $text, $matches)) {
                    $details['wind_direction'] = trim($matches[1]);
                }
            }

            $lowValue = $low ? pagasaTemperature($low) : null;
            $highValue = $high ? pagasaTemperature($high) : null;
            if ($period !== '' && $condition && $lowValue !== null && $highValue !== null) {
                $periods[$period] = [
                    'condition' => pagasaText($condition),
                    'low' => $lowValue,
                    'high' => $highValue,
                    'wind_speed' => $details['wind_speed'] ?? '',
                    'wind_direction' => $details['wind_direction'] ?? ''
                ];
            }
        }

        if (isset($periods['day'], $periods['night'])) {
            $forecast = ['periods' => $periods];
        }

        $advisorySections = [
            'rainfalls' => 'Heavy rainfall warning',
            'thunderstorms' => 'Thunderstorm advisory',
            'special-forecasts' => 'Special forecast',
            'impact-based-forecasts' => 'Impact-based forecast'
        ];
        foreach ($advisorySections as $sectionId => $label) {
            $section = $xpath->query('//*[@id="' . $sectionId . '"]')->item(0);
            if (!$section) {
                continue;
            }
            foreach ($xpath->query('./div[normalize-space(.) != ""]', $section) as $message) {
                $text = pagasaText($message);
                if ($text !== '' && !in_array($text, array_column($regionalAdvisories, 'message'), true)) {
                    $regionalAdvisories[] = ['label' => $label, 'message' => $text];
                }
            }
        }
    } else {
        $regionalIssued = '';
    }
}

$weatherFetched = $_SESSION['pagasa_weather']['northern_luzon']['fetched'] ?? null;
$weatherChecked = $_SESSION['pagasa_attempt']['northern_luzon'] ?? null;
$weatherDelayed = $weatherChecked && (!$weatherFetched || $weatherChecked > $weatherFetched);
$weatherCheckedLabel = $weatherChecked
    ? (new DateTimeImmutable('@' . $weatherChecked))
        ->setTimezone(new DateTimeZone('Asia/Manila'))
        ->format('M j, g:i A')
    : null;

// Keep the national synopsis, weather and winds from the same dated issue.
$bulletin = null;
$national = fetchPagasa('national', 'https://www.pagasa.dost.gov.ph/weather');
$zone = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now', $zone);
if ($national) {
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $national, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $path = new DOMXPath($doc);
    $stamp = $path->query('//b[contains(.,"Issued at:")]')->item(0);
    $synopsis = $path->query('//div[normalize-space(.)="Synopsis"]/following-sibling::div[1]')->item(0);
    $issue = $stamp ? DateTimeImmutable::createFromFormat('!g:i A, d F Y', trim(str_replace('Issued at:', '', pagasaText($stamp))), $zone) : false;
    // PAGASA occasionally posts the next issue a few minutes early.
    if ($issue && $issue > $now) unset($_SESSION['pagasa_weather']['national']);
    if ($issue && $issue <= $now && $now->getTimestamp() - $issue->getTimestamp() < 86400 && $synopsis) {
        $bulletin = ['issued'=>$issue->format('g:i A, d F Y'), 'synopsis'=>pagasaText($synopsis)];
        foreach (['weather'=>'Forecast Weather Conditions','wind'=>'Forecast Wind and Coastal Water Conditions'] as $kind=>$heading) {
            $best = 0;
            $rows = $path->query("//h3[normalize-space(.)='$heading']/following-sibling::table[1]//tr[td]");
            foreach ($rows as $row) {
                $cells = [];
                foreach ($path->query('./td', $row) as $cell) $cells[] = pagasaText($cell);
                if (count($cells) !== 4) continue;
                $score = 0;
                foreach (['rest of the country','rest of Luzon','Northern Luzon','Cordillera','CAR','Benguet','Atok'] as $rank=>$place) {
                    if (preg_match('/\b'.preg_quote($place,'/').'\b/i', $cells[0])) $score = $rank + 1;
                }
                if ($score > $best) {
                    $bulletin[$kind] = $cells;
                    $best = $score;
                }
            }
        }
        if (empty($bulletin['weather'])) $bulletin = null;
    }
}
$mapArea = json_decode(file_get_contents(__DIR__.'/../assets/data/atok.geojson'), true);
[$latSun, $lngSun] = $mapArea['properties']['opening_view'];
$rise = date_sun_info($now->setTime(12, 0)->getTimestamp(), $latSun, $lngSun)['sunrise'];
