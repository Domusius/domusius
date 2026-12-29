<?php
/**
 * system/modules/el-bil/widgets/widget_status.php
 */

// 1. Hent bilerne
$cars_stmt = $pdo->query("SELECT * FROM elbiler WHERE slut_dato IS NULL");
$active_cars = $cars_stmt->fetchAll();

$car_data = [];

foreach ($active_cars as $car) {
    // A. Find købsdatoen (start_dato) for bilen
    $start_dato = $car['start_dato'];
    $fuel_type = strtolower($car['braendstof_type'] ?? 'benzin');
    $is_diesel = (strpos($fuel_type, 'diesel') !== false);
    $price_column = $is_diesel ? 'diesel_pris' : 'benzin_pris';

    // B. Beregn GENNEMSNITSPRIS fra købsdato til nu
    $avg_fuel_stmt = $pdo->prepare("SELECT AVG($price_column) as gns_pris FROM fuel_rates_history WHERE start_dato >= ?");
    $avg_fuel_stmt->execute([$start_dato]);
    $avg_res = $avg_fuel_stmt->fetch();
    
    // Hvis databasen er tom, bruger vi din foreslåede pris på 13.00 kr.
    $gns_fuel_pris = (float)($avg_res['gns_pris'] ?? 13.00);

    // C. Hent el-forbrug og udgift
    $stats_stmt = $pdo->prepare("SELECT SUM(kwh_ladet) as total_kwh, SUM(pris_betalt) as total_pris FROM elbil_opladning WHERE bil_id = ?");
    $stats_stmt->execute([$car['id']]);
    $stats = $stats_stmt->fetch();
    
    $total_kwh = (float)($stats['total_kwh'] ?? 0);
    $faktisk_el_udgift = (float)($stats['total_pris'] ?? 0);

    // D. Beregn estimeret kørsel og besparelse
    $kwh_pr_km = ($car['kwh_per_km'] > 0) ? (float)$car['kwh_per_km'] : 0.160;
    $km_l_gammel = ($car['gamle_bil_km_l'] > 0) ? (float)$car['gamle_bil_km_l'] : 14.38;

    $estimeret_km = ($kwh_pr_km > 0) ? ($total_kwh / $kwh_pr_km) : 0;
    $liter_fossil = ($km_l_gammel > 0) ? ($estimeret_km / $km_l_gammel) : 0;
    $pris_hvis_fossil = $liter_fossil * $gns_fuel_pris;
    
    $netto_besparelse = $pris_hvis_fossil - $faktisk_el_udgift;

    $car_data[] = [
        'navn' => $car['navn'],
        'km' => number_format($estimeret_km, 0, ',', '.'),
        'kwh' => number_format($total_kwh, 0, ',', '.'),
        'el_pris' => number_format($faktisk_el_udgift, 0, ',', '.'),
        'fossil_pris' => number_format($pris_hvis_fossil, 0, ',', '.'),
        'besparelse' => number_format($netto_besparelse, 0, ',', '.'),
        'fuel_type' => ucfirst($fuel_type),
        'gns_pris_info' => number_format($gns_fuel_pris, 2, ',', '.')
    ];
}

$json_cars = json_encode($car_data);
?>

<div id="elbil-carousel-container" style="padding: 10px; transition: opacity 0.4s ease;">
    <div style="text-align: center; margin-bottom: 12px;">
        <span id="car-name-badge" style="background: #3b82f6; color: white; padding: 5px 15px; border-radius: 20px; font-size: 13px; font-weight: 700; box-shadow: 0 4px 6px rgba(59,130,246,0.2);">
             <span id="display-car-name">...</span>
        </span>
    </div>

    <div style="display: grid; gap: 10px;">
        <div style="background: #f8fafc; border-radius: 10px; padding: 12px; border: 1px solid #e2e8f0; display: flex; justify-content: space-between;">
            <div>
                <div style="font-size: 9px; font-weight: 800; color: #64748b;">ESTIMERET KØRSEL</div>
                <div style="font-size: 18px; font-weight: 800; color: #1e293b;"><span id="display-km">0</span> km</div>
            </div>
            <div style="text-align: right;">
                <div style="font-size: 9px; font-weight: 800; color: #64748b;">FORBRUG</div>
                <div style="font-size: 18px; font-weight: 800; color: #1e293b;"><span id="display-kwh">0</span> kWh</div>
            </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
            <div style="background: #fef2f2; border-radius: 10px; padding: 10px; border: 1px solid #fee2e2;">
                <div style="font-size: 8px; font-weight: 800; color: #ef4444;">UDGIFT EL</div>
                <div style="font-size: 15px; font-weight: 800; color: #dc2626;">- <span id="display-el-pris">0</span> kr.</div>
            </div>
            <div style="background: #fff1f2; border-radius: 10px; padding: 10px; border: 1px solid #ffe4e6;">
                <div style="font-size: 8px; font-weight: 800; color: #e11d48;">PRIS HVIS <span id="display-fuel-type"></span></div>
                <div style="font-size: 15px; font-weight: 800; color: #1e293b;"><span id="display-fossil-pris">0</span> kr.</div>
            </div>
        </div>

        <div id="status-box" style="background: #f0fdf4; border-radius: 12px; padding: 15px; border: 2px solid #dcfce7; display: flex; justify-content: space-between; align-items: center;">
            <div>
                <div style="font-size: 10px; font-weight: 800; color: #166534; text-transform: uppercase;">Total besparelse</div>
                <div style="font-size: 24px; font-weight: 900; color: #15803d;">+ <span id="display-besparelse">0</span> kr.</div>
            </div>
            <i class="fas fa-chart-line" style="color: #22c55e; font-size: 26px;"></i>
        </div>
    </div>
    
    <p style="font-size: 8px; color: #94a3b8; text-align: center; margin-top: 10px;">
        Beregnet med gns. <span id="display-fuel-type-small"></span>pris på <span id="display-fuel-price">0</span> kr. siden <span id="display-start-dato">køb</span>.
    </p>
</div>

<script>
(function() {
    const cars = <?= $json_cars ?>;
    let currentIndex = 0;

    function update() {
        if (!cars.length) return;
        const car = cars[currentIndex];
        const container = document.getElementById('elbil-carousel-container');
        
        container.style.opacity = '0';
        setTimeout(() => {
            document.getElementById('display-car-name').innerText = car.navn;
            document.getElementById('display-km').innerText = car.km;
            document.getElementById('display-kwh').innerText = car.kwh;
            document.getElementById('display-el-pris').innerText = car.el_pris;
            document.getElementById('display-fossil-pris').innerText = car.fossil_pris;
            document.getElementById('display-besparelse').innerText = car.besparelse;
            document.getElementById('display-fuel-type').innerText = car.fuel_type.toUpperCase();
            document.getElementById('display-fuel-type-small').innerText = car.fuel_type.toLowerCase();
            document.getElementById('display-fuel-price').innerText = car.gns_pris_info;
            container.style.opacity = '1';
        }, 400);
        currentIndex = (currentIndex + 1) % cars.length;
    }
    update();
    setInterval(update, 8000);
})();
</script>