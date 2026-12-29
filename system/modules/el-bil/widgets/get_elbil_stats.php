<?php
/**
 * system/modules/el-bil/api/get_elbil_stats.json.php
 * Returnerer data til grafer og oversigter
 */
header('Content-Type: application/json');

// 1. Hent bilerne
$cars_stmt = $pdo->query("SELECT id, navn, start_dato, kwh_per_km, gamle_bil_km_l, braendstof_type FROM elbiler WHERE slut_dato IS NULL");
$cars = $cars_stmt->fetchAll(PDO::FETCH_ASSOC);

$response = [
    'labels' => [], // Måneder (X-akse)
    'datasets' => [],
    'summary' => [
        'total_saved' => 0,
        'total_km' => 0,
        'total_kwh' => 0
    ]
];

// Find alle unikke måneder på tværs af alle opladninger for at lave en fælles X-akse
$month_stmt = $pdo->query("SELECT DISTINCT DATE_FORMAT(dato, '%Y-%m') as maaned FROM elbil_opladning ORDER BY maaned ASC");
$all_months = $month_stmt->fetchAll(PDO::FETCH_COLUMN);
$response['labels'] = $all_months;

foreach ($cars as $car) {
    $car_id = $car['id'];
    $fuel_col = (strpos(strtolower($car['braendstof_type']), 'diesel') !== false) ? 'diesel_pris' : 'benzin_pris';
    
    // Hent lade-data for denne bil pr. måned
    $history_stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(dato, '%Y-%m') as maaned,
            SUM(kwh_ladet) as mnd_kwh,
            SUM(pris_betalt) as mnd_el_pris
        FROM elbil_opladning 
        WHERE bil_id = ? 
        GROUP BY maaned
    ");
    $history_stmt->execute([$car_id]);
    $mnd_data = $history_stmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

    $running_total = 0;
    $data_points = [];

    foreach ($all_months as $maaned) {
        if (isset($mnd_data[$maaned])) {
            $row = $mnd_data[$maaned];
            
            // Find gennemsnitspris for brændstof i denne måned
            $f_stmt = $pdo->prepare("SELECT AVG($fuel_col) as avg_p FROM fuel_rates_history WHERE DATE_FORMAT(start_dato, '%Y-%m') = ?");
            $f_stmt->execute([$maaned]);
            $f_res = $f_stmt->fetch();
            $avg_fuel = (float)($f_res['avg_p'] ?? 13.50);

            // Beregning (Din logik: KM -> Liter -> Pris)
            $km = $row['mnd_kwh'] / $car['kwh_per_km'];
            $liter = $km / $car['gamle_bil_km_l'];
            $besparelse = ($liter * $avg_fuel) - $row['mnd_el_pris'];
            
            $running_total += $besparelse;
            
            // Opdater total summary
            $response['summary']['total_km'] += $km;
            $response['summary']['total_kwh'] += $row['mnd_kwh'];
        }
        
        // Vi tilføjer det akkumulerede tal for hver måned (også hvis der ikke er ladet i en måned)
        $data_points[] = round($running_total, 2);
    }
    
    $response['datasets'][] = [
        'label' => $car['navn'],
        'data' => $data_points,
        'car_id' => $car_id
    ];
    
    $response['summary']['total_saved'] += $running_total;
}

echo json_encode($response, JSON_PRETTY_PRINT);