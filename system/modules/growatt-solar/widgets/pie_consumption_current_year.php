<?php
/**
 * system/modules/growatt-solar/widgets/pie_consumption_current_year.php
 * Viser forbrugsdækning baseret på totalt load minus egetforbrug.
 */

$currentYear = date('Y');

$totalLoad = 0;
$selfCons = 0;

try {
    // Vi henter totalerne for det nuværende år
    $stmt = $pdo->prepare("
        SELECT 
            SUM(load_consumption) as tl, 
            SUM(self_consumption) as ts 
        FROM produktion 
        WHERE YEAR(dato) = ?
    ");
    $stmt->execute([$currentYear]);
    $row = $stmt->fetch();
    
    if ($row) {
        $totalLoad = (float)$row['tl'];
        $selfCons = (float)$row['ts'];
    }
} catch (Exception $e) {
    echo "";
}

// Udregning efter din formel: Import = Load - Egetforbrug
$importedFromGrid = max(0, $totalLoad - $selfCons);
$coverageRate = ($totalLoad > 0) ? round(($selfCons / $totalLoad) * 100, 1) : 0;

$pieDataCons = json_encode([$selfCons, $importedFromGrid]);
?>

<script>
if (typeof Chart === 'undefined') {
    var script = document.createElement('script');
    script.src = "https://cdn.jsdelivr.net/npm/chart.js";
    document.getElementsByTagName('head')[0].appendChild(script);
}
</script>

<div style="background: white; padding: 25px; border-radius: 15px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); border: 1px solid #e2e8f0;">
    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 25px;">
        <div style="background: #fefce8; padding: 8px; border-radius: 8px;">
            <i class="fas fa-bolt" style="color: #eab308;"></i>
        </div>
        <h3 style="margin: 0; font-size: 16px; color: #1e293b; font-weight: 700;">Forbrugsdækning (<?= $currentYear ?>)</h3>
    </div>

    <?php if ($totalLoad <= 0): ?>
        <div style="text-align: center; padding: 40px; color: #64748b;">
            <i class="fas fa-database" style="display: block; font-size: 24px; margin-bottom: 10px; color: #cbd5e1;"></i>
            Ingen data i load_consumption for <?= $currentYear ?>
        </div>
    <?php else: ?>
        <div style="display: flex; align-items: center; justify-content: space-around; flex-wrap: wrap; gap: 20px;">
            <div style="position: relative; width: 180px; height: 180px;">
                <canvas id="canvasConsPieFinal"></canvas>
                <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center; width: 100%;">
                    <span style="display: block; font-size: 26px; font-weight: 800; color: #1e293b;"><?= $coverageRate ?>%</span>
                    <span style="font-size: 9px; color: #94a3b8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Egen dækning</span>
                </div>
            </div>

            <div style="display: flex; flex-direction: column; gap: 12px; min-width: 160px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 12px; height: 12px; background: #10b981; border-radius: 3px;"></div>
                    <div>
                        <div style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Fra Solceller</div>
                        <div style="font-size: 14px; font-weight: 700; color: #1e293b;"><?= number_format($selfCons, 1, ',', '.') ?> kWh</div>
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 12px; height: 12px; background: #eab308; border-radius: 3px;"></div>
                    <div>
                        <div style="font-size: 11px; color: #64748b; font-weight: 600; text-transform: uppercase;">Importeret (Net)</div>
                        <div style="font-size: 14px; font-weight: 700; color: #1e293b;"><?= number_format($importedFromGrid, 1, ',', '.') ?> kWh</div>
                    </div>
                </div>
                <div style="border-top: 1px solid #f1f5f9; padding-top: 10px; margin-top: 5px;">
                    <div style="font-size: 10px; color: #94a3b8; font-weight: 600;">TOTALT FORBRUG</div>
                    <div style="font-size: 12px; font-weight: 600; color: #64748b;"><?= number_format($totalLoad, 1, ',', '.') ?> kWh</div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    const initChart = () => {
        const canvas = document.getElementById('canvasConsPieFinal');
        if (!canvas || typeof Chart === 'undefined') {
            setTimeout(initChart, 300);
            return;
        }

        new Chart(canvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Fra Solceller', 'Importeret'],
                datasets: [{
                    data: <?= $pieDataCons ?>,
                    backgroundColor: ['#10b981', '#eab308'],
                    borderWidth: 4,
                    borderColor: '#ffffff',
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '80%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        padding: 12,
                        backgroundColor: '#1e293b',
                        callbacks: {
                            label: (c) => ' ' + c.label + ': ' + c.raw.toLocaleString('da-DK', {minimumFractionDigits: 1}) + ' kWh'
                        }
                    }
                }
            }
        });
    };
    initChart();
})();
</script>