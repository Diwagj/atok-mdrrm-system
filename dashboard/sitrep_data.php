<?php
require __DIR__ . '/../includes/session.php';
requireRole('staff');
$_SESSION['sitrep_key'] ??= bin2hex(random_bytes(32));
session_write_close();
date_default_timezone_set('Asia/Manila');
$pdo->exec("SET time_zone = '+08:00'");
$area = $_GET['barangay'] ?? '';
$date = $_GET['date'] ?? '';
$time = $_GET['time'] ?? '';
if (($_GET['current'] ?? '') === 'yes' && $date === date('Y-m-d')) {
    $time = date('H:i');
}
if (!in_array($area, BARANGAYS, true) || !is_string($date) || !validDate($date) ||
    !is_string($time) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D', $time) ||
    "$date $time" > date('Y-m-d H:i')) {
    jsonResponse(['error'=>'Choose a barangay and a valid Philippine date and time up to now.'], 400);
}
$start = "$date 00:00:00";
$end = min("$date $time:59", date('Y-m-d H:i:s'));
$period = [$area, $start, $end];
function records($sql, $parameters)
{
    global $pdo;
    $query = $pdo->prepare($sql);
    $query->execute($parameters);
    return $query->fetchAll();
}

$pdo->beginTransaction();
$counts = [];
foreach (['Flooding','Fire','Landslide','Road obstruction','Other'] as $type) {
    $counts[$type] = [0,0,0,0,0];
}
// Use the last recorded action at the reporting cutoff.
$cases = records("SELECT i.incident_type,
    COALESCE((SELECT a.incident_status FROM response_actions a WHERE a.incident_id=i.id
        AND a.recorded_at<=? ORDER BY a.recorded_at DESC,a.id DESC LIMIT 1),'Pending') AS stage
    FROM incidents i WHERE i.barangay=? AND i.reported_at BETWEEN ? AND ? ORDER BY i.id", [$end,$area,$start,$end]);
foreach ($cases as $case) {
    $type = $case['incident_type'];
    $status = $case['stage'];
    if ($status === 'Rejected') continue;
    if (!isset($counts[$type])) $type = 'Other';
    $counts[$type][0]++;
    if ($status === 'Pending') $counts[$type][1]++;
    if ($status === 'Responding') $counts[$type][2]++;
    if ($status === 'Verified') $counts[$type][4]++;
    if ($status === 'Resolved') $counts[$type][3]++;
}
$rows = [];
foreach ($counts as $type=>$values) $rows[] = array_merge([$type], $values);
$activity = [];
foreach (records("SELECT a.recorded_at,a.action_taken,a.remarks,t.name,i.incident_type FROM response_actions a
    JOIN incidents_history_labels i ON i.id=a.incident_id LEFT JOIN response_teams_history_labels t ON t.id=a.team_id
    WHERE i.barangay=? AND a.recorded_at BETWEEN ? AND ? ORDER BY a.recorded_at,a.id",$period) as $action) {
    $activity[] = implode(' · ', array_filter(array_values($action),fn($value) => $value !== null && $value !== ''));
}
foreach (records("SELECT title FROM announcements WHERE status='Published' AND archived_at IS NULL AND published_at BETWEEN ? AND ?
    ORDER BY published_at,id",[$start,$end]) as $notice) {
    $activity[] = 'Municipal notice · ' . $notice['title'];
}
$prior = records("SELECT snapshot FROM situational_reports WHERE barangay=? AND report_datetime<=?
    ORDER BY report_datetime DESC,id DESC LIMIT 1",[$area,$end]);
$pdo->commit();
$previous = $prior ? json_decode($prior[0]['snapshot'],true) : null;
$report = ['area'=>$area,'cutoff'=>"$date $time",'rows'=>$rows,'activity'=>$activity];
$version = hash('sha256',json_encode([$rows,$activity]));
if (isset($_GET['check'])) jsonResponse(['version'=>$version]);

// Request only the selected day and barangay reference point.
$weather = [];
$places = json_decode(file_get_contents(__DIR__.'/../assets/data/atok-public-places.json'),true);
foreach ($places['barangays'] as $point) {
    if ($point['name'] !== $area || !function_exists('curl_init')) continue;
    $archive = $date < date('Y-m-d',strtotime('-7 days'));
    $url = $archive ? 'https://archive-api.open-meteo.com/v1/archive' : 'https://api.open-meteo.com/v1/forecast';
    $params = ['latitude'=>$point['lat'],'longitude'=>$point['lng'],'start_date'=>$date,'end_date'=>$date,
        'timezone'=>'Asia/Manila','hourly'=>'temperature_2m,precipitation,relative_humidity_2m,wind_speed_10m,wind_direction_10m,weather_code'];
    $curl = curl_init($url.'?'.http_build_query($params));
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_CONNECTTIMEOUT=>3]);
    $hourly = json_decode((string)curl_exec($curl),true)['hourly'] ?? [];
    $hour = substr($time,0,2).':00';
    $index = array_search($date.'T'.$hour,$hourly['time'] ?? [],true);
    if ($index === false) continue;
    $code = $hourly['weather_code'][$index] ?? null;
    $condition = match(true) {
        $code === null => 'Condition unavailable', $code === 0 => 'Clear', $code <= 3 => 'Cloudy',
        $code <= 48 => 'Fog', $code <= 57 => 'Drizzle', $code <= 67 => 'Rain',
        $code <= 77 => 'Snow', $code <= 86 => 'Showers', default => 'Thunderstorm'
    };
    $weather = ["$date $hour PHT", $condition];
    foreach (['temperature_2m'=>' °C','precipitation'=>' mm','relative_humidity_2m'=>'%',
        'wind_speed_10m'=>' km/h','wind_direction_10m'=>'°'] as $field=>$unit) {
        $weather[] = isset($hourly[$field][$index]) ? $hourly[$field][$index].$unit : 'Unavailable';
    }
}
$report['weather'] = $weather;
$report['key'] = bin2hex(random_bytes(16));
$payload = json_encode($report,JSON_THROW_ON_ERROR);
jsonResponse(['version'=>$version,'payload'=>$payload,'signature'=>hash_hmac('sha256',$payload,$_SESSION['sitrep_key']),
    'previous'=>$previous ? ['cutoff'=>$previous['cutoff'],'conditions'=>$previous['conditions']] : null]);
