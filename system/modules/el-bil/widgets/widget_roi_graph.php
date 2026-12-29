<?php
/**
 * system/modules/el-bil/elbil_stats.php
 */

// 1. Hent bilerne
$cars_stmt = $pdo->query("SELECT id, navn, start_dato, kwh_per_km, gamle_bil_km_l, braendstof_type FROM elbiler WHERE slut_dato IS NULL");
$cars = $cars_stmt->fetchAll();

$chart_data = [];

foreach ($cars as $car) {
    $car_id = $car['id'];
    $fuel_col = (strpos(strtolower($car['braendstof_type']), 'diesel') !== false) ? 'diesel_pris' : 'benzin_pris';
    
    // Hent lade-data grupperet pr. måned
    $history_stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(dato, '%Y-%m') as maaned,
            SUM(kwh_ladet) as mnd_kwh,
            SUM(pris_betalt) as mnd_el_pris
        FROM elbil_opladning 
        WHERE bil_id = ? 
        GROUP BY maaned 
        ORDER BY maaned ASC
    ");
    $history_stmt->execute([$car_id]);
    $months = $history_stmt->fetchAll();

    $running_total_saved = 0;
    $car_series = [];

    foreach ($months as $m) {
        // Find gennemsnitlig brændstofpris for den specifikke måned
        $f_stmt = $pdo->prepare("SELECT AVG($fuel_col) as avg_p FROM fuel_rates_history WHERE DATE_FORMAT(start_dato, '%Y-%m') = ?");
        $f_stmt->execute([$m['maaned']]);
        $f_res = $f_stmt->fetch();
        $mnd_fuel_price = (float)($f_res['avg_p'] ?? 13.50);

        // Beregn månedens besparelse
        $est_km = $m['mnd_kwh'] / $car['kwh_per_km'];
        $liter = $est_km / $car['gamle_bil_km_l'];
        $fossil_cost = $liter * $mnd_fuel_price;
        
        $mnd_besparelse = $fossil_cost - $m['mnd_el_pris'];
        $running_total_saved += $mnd_besparelse;

        $car_series[] = [
            'maaned' => $m['maaned'],
            'besparelse' => round($running_total_saved, 0)
        ];
    }
    $chart_data[$car['navn']] = $car_series;
}

// Forbered data til Chart.js
$all_months = [];
foreach($chart_data as $name => $data) {
    foreach($data as $d) $all_months[] = $d['maaned'];
}
$unique_months = array_values(array_unique($all_months));
sort($unique_months);
?>

<div class="card" style="margin: 20px; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.05);">
    <div class="card-header" style="background: white; border-bottom: 1px solid #f0f0f0; padding: 20px;">
        <h3 style="margin:0; color: #1e293b;"><i class="fas fa-chart-line" style="color: #10b981; margin-right: 10px;"></i>Økonomisk Udvikling (ROI)</h3>
        <p style="margin: 5px 0 0 0; font-size: 12px; color: #64748b;">Akkumuleret besparelse sammenlignet med tidligere benzin/dieselbil</p>
    </div>
    <div class="card-body" style="padding: 20px;">
        <canvas id="savingsChart" style="width: 100%; height: 400px;"></canvas>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('savingsChart').getContext('2d');
const labels = <?= json_encode($unique_months) ?>;
const rawData = <?= json_encode($chart_data) ?>;

const colors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444'];
let colorIdx = 0;

const datasets = Object.keys(rawData).map(carName => {
    const carData = rawData[carName];
    const dataPoints = labels.map(label => {
        const found = carData.find(d => d.maaned === label);
        return found ? found.besparelse : null;
    });

    const color = colors[colorIdx % colors.length];
    colorIdx++;

    return {
        label: carName + ' (Total besparelse)',
        data: dataPoints,
        borderColor: color,
        backgroundColor: color + '20',
        fill: true,
        tension: 0.4,
        pointRadius: 5,
        pointHoverRadius: 8
    };
});

new Chart(ctx, {
    type: 'line',
    data: { labels, datasets },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'top' },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return context.dataset.label + ': ' + context.parsed.y.toLocaleString('da-DK') + ' kr.';
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) { return value.toLocaleString('da-DK') + ' kr.'; }
                },
                grid: { color: '#f1f5f9' }
            },
            x: { grid: { display: false } }
        }
    }
});
</script>