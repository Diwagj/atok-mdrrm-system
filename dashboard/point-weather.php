<?php
require __DIR__ . '/../includes/session.php';
requireRole('staff');
require_once __DIR__ . '/../map/boundary.php';

$_SESSION['weather_signing_key'] ??= bin2hex(random_bytes(32));
$key = $_SESSION['weather_signing_key'];
session_write_close();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entries = json_decode(posted('snapshot'), true);
    if (!is_array($entries) || !$entries || count($entries) > 5) {
        http_response_code(400);
        exit('Select a location before printing.');
    }
    $rows = [];
    foreach ($entries as $entry) {
        $snapshot = $entry['snapshot'] ?? null;
        $signature = $entry['signature'] ?? null;
        if (!is_string($snapshot) || !is_string($signature) ||
            !hash_equals(hash_hmac('sha256', $snapshot, $key), $signature)) {
            http_response_code(400);
            exit('Refresh the weather checks before printing.');
        }
        $sample = json_decode($snapshot, true);
        $data ??= $sample;
        if ($sample['point'] !== $data['point'] || !isset($sample['row'])) {
            http_response_code(400);
            exit('Print checks for one selected location.');
        }
        $rows[] = $sample['row'];
    }
    require __DIR__ . '/../includes/report_pdf.php';
    $pdf = startOfficeReport('Atok Weather Planning Summary');
    $pdf->fields(['Selected place'=>$data['place'], 'Coordinates'=>$data['point']]);
    $pdf->lineText('Source: Open-Meteo (CC BY 4.0). Hourly model estimates. Times are Philippine time.');
    $pdf->lineText('Last successful check: ' . $data['checked']);
    if (posted('delayed') === '1') $pdf->lineText('Update unavailable. Last successful readings shown.');
    $pdf->table($data['headers'], $rows, [29,26,29,19,28,22,23]);
    $pdf->Output('I','atok-weather-summary.pdf');
    exit;
}
$lat = filter_input(INPUT_GET,'lat',FILTER_VALIDATE_FLOAT);
$lng = filter_input(INPUT_GET,'lng',FILTER_VALIDATE_FLOAT);
if (!is_float($lat) || !is_float($lng) || !insideAtok($lat,$lng)) jsonResponse(['error'=>'Choose a point inside Atok.'],400);
$fields = ['weather_code','temperature_2m','precipitation','relative_humidity_2m','wind_speed_10m','wind_direction_10m'];
$params = ['latitude'=>$lat,'longitude'=>$lng,'timezone'=>'Asia/Manila','hourly'=>implode(',',$fields),'past_days'=>1,'forecast_days'=>1];
// Reuse the provider response while staff poll the selected point.
$cache = sys_get_temp_dir() . '/atok-hourly-' . hash('sha256', sprintf('%.5f,%.5f', $lat, $lng));
$checked = is_file($cache) ? filemtime($cache) : 0;
$hourly = [];
if ($checked && time() - $checked < 300) {
    $hourly = json_decode((string) @file_get_contents($cache), true) ?: [];
}
if (!$hourly) {
    if (!function_exists('curl_init')) jsonResponse(['error'=>'Weather connection unavailable.'],503);
    $curl = curl_init('https://api.open-meteo.com/v1/forecast?' . http_build_query($params));
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8]);
    $body = curl_exec($curl);
    if (is_string($body) && curl_getinfo($curl,CURLINFO_RESPONSE_CODE) === 200) {
        $hourly = json_decode($body,true)['hourly'] ?? [];
    }
    if (!empty($hourly['time'])) {
        $checked = time();
        @file_put_contents($cache, json_encode($hourly), LOCK_EX);
    }
}
$zone = new DateTimeZone('Asia/Manila');
$now = new DateTimeImmutable('now',$zone);
$row = [];
$conditions = [0=>'Clear',1=>'Mainly clear',2=>'Partly cloudy',3=>'Overcast',45=>'Fog',48=>'Rime fog',51=>'Light drizzle',53=>'Drizzle',55=>'Dense drizzle',56=>'Freezing drizzle',57=>'Freezing drizzle',61=>'Light rain',63=>'Rain',65=>'Heavy rain',66=>'Freezing rain',67=>'Freezing rain',71=>'Light snow',73=>'Snow',75=>'Heavy snow',77=>'Snow grains',80=>'Light showers',81=>'Showers',82=>'Violent showers',85=>'Snow showers',86=>'Heavy snow showers',95=>'Thunderstorm',96=>'Thunderstorm with hail',99=>'Thunderstorm with hail'];
foreach (array_reverse($hourly['time'] ?? [],true) as $i=>$time) {
    if ($time > $now->format('Y-m-d\TH:i')) continue;
    foreach ($fields as $field) $value[$field] = $hourly[$field][$i] ?? null;
    $dir = $value['wind_direction_10m'];
    $wind = $value['wind_speed_10m'];
    $row = [$now->format('Y-m-d H:i:s'), str_replace('T',' ',$time),$conditions[$value['weather_code']] ?? 'Unavailable',
        $value['temperature_2m'] ?? 'Unavailable',$value['precipitation'] ?? 'Unavailable',
        $value['relative_humidity_2m'] ?? 'Unavailable',$wind === null ? 'Unavailable' : $wind . ($dir === null ? '' : ' ' . ['N','NE','E','SE','S','SW','W','NW'][(int)round($dir/45)%8])];
    break;
}
if (!$row) jsonResponse(['error'=>'Weather estimates are temporarily unavailable.'],503);
$place = is_string($_GET['place'] ?? null) ? mb_substr(trim($_GET['place']),0,160) : '';
$data = ['place'=>$place ?: 'Selected point','point'=>sprintf('%.5f, %.5f',$lat,$lng),'checked'=>$now->format('Y-m-d H:i:s'),
    'headers'=>['Checked (PHT)','Estimate hour (PHT)','Condition','Temp (°C)','Precipitation (mm, past hour)','Humidity (%)','Wind (km/h, from)'],'row'=>$row];
$snapshot = json_encode($data,JSON_THROW_ON_ERROR);
jsonResponse(['snapshot'=>$snapshot,'signature'=>hash_hmac('sha256',$snapshot,$key)]);
