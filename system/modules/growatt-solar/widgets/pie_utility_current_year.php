<?php
/**
 * system/modules/growatt-solar/widgets/pie_utility_current_year.php
 * Viser udnyttelsesgrad for det nuværende år
 */

$currentYear = date('Y');

$totalProd = 0;
$totalSelf = 0;

try {
    // Hent kun data for det aktuelle år
    $stmt = $pdo->prepare("SELECT SUM(system_production) as tp, SUM(self_consumption) as ts FROM produktion WHERE YEAR(dato) = ?");
    $stmt->execute([$currentYear]);
    $row = $stmt->fetch();
    
    if ($row) {
        $totalProd = (float)$row['tp'];
        $totalSelf = (float)$row['ts'];
    }
} catch (Exception $e) {
    echo "";
}

$totalExport = max(0, $totalProd - $totalSelf);
$utilityRate = $totalProd > 0 ? round(($totalSelf / $totalProd) * 100, 1) : 0;

$pieData = json_encode([$totalSelf, $totalExport]);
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
        <div style="background: #fff7ed; padding: 8px; border-radius: 8px;">
            <i class="fas fa-calendar-check" style="color: #f97316;"></i>
        </div>
        <h3 style="margin: 0; font-size: 16px; color: #1e293b; font-weight: 700;">Udnyttelse (<?= $currentYear ?>)</h3>
    </div>

    <div style="display: flex; align-items: center; justify-content: space-around; flex-wrap: wrap; gap: 20px;">
        <div style="position: relative; width: 180px; height: 180px;">
            <canvas id="canvasUtilityPieCurrentYear"></canvas>
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center; width: 100%;">
                <span style="display: block; font-size: 26px; font-weight: 800; color: #1e293b;"><?= $utilityRate ?>%</span>
                <span style="font-size: 9px; color: #94a3b8; font-weight: 700; text-transform: uppercase;">I år</span>
            </div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 12px; min-width: 160px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 12px; height: 12px; background: #10b981; border-radius: 3px;"></div>
                <div>
                    <div style="font-size: 11px; color: #64748b; font-weight: 600;">EGET FORBRUG</div>
                    <div style="font-size: 14px; font-weight: 700; color: #1e293b;"><?= number_format($totalSelf, 0, ',', '.') ?> kWh</div>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 12px; height: 12px; background: #3b82f6; border-radius: 3px;"></div>
                <div>
                    <div style="font-size: 11px; color: #64748b; font-weight: 600;">EXPORTERET</div>
                    <div style="font-size: 14px; font-weight: 700; color: #1e293b;"><?= number_format($totalExport, 0, ',', '.') ?> kWh</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const initPieYear = () => {
        const canvas = document.getElementById('canvasUtilityPieCurrentYear');
        if (typeof Chart === 'undefined' || !canvas) {
            setTimeout(initPieYear, 250);
            return;
        }

        new Chart(canvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Eget forbrug', 'Exporteret'],
                datasets: [{
                    data: <?= $pieData ?>,
                    backgroundColor: ['#10b981', '#3b82f6'],
                    borderWidth: 4,
                    borderColor: '#ffffff',
                    hoverOffset: 5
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
                            label: (c) => ' ' + c.label + ': ' + c.raw.toLocaleString('da-DK') + ' kWh'
                        }
                    }
                }
            }
        });
    };
    initPieYear();
})();
</script>