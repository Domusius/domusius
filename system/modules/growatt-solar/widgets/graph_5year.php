<?php
/**
 * system/modules/growatt-solar/widgets/graph_5year.php
 * Formål: Viser Produktion, Eget Forbrug og Eksport (5 år)
 */

$currentYear = date('Y');
$startYear = $currentYear - 4;
$years = range($startYear, $currentYear);

$prodData = array_fill_keys($years, 0);
$selfData = array_fill_keys($years, 0);
$exportData = array_fill_keys($years, 0);

try {
    // Hent data baseret på dato-kolonnen
    $stmt = $pdo->prepare("
        SELECT 
            YEAR(dato) as aar, 
            SUM(system_production) as total_prod, 
            SUM(self_consumption) as total_self 
        FROM produktion 
        WHERE dato >= ? 
        GROUP BY aar 
        ORDER BY aar ASC
    ");
    $stmt->execute([$startYear . "-01-01"]);
    
    while ($row = $stmt->fetch()) {
        $y = (int)$row['aar'];
        if (isset($prodData[$y])) {
            $p = (float)$row['total_prod'];
            $s = (float)$row['total_self'];
            
            $prodData[$y] = $p;
            $selfData[$y] = $s;
            // Beregn eksport (produktion minus det vi selv brugte)
            $exportData[$y] = max(0, $p - $s);
        }
    }
} catch (Exception $e) {
    echo "";
}

$labelsJson = json_encode(array_values($years));
$prodJson = json_encode(array_values($prodData));
$selfJson = json_encode(array_values($selfData));
$exportJson = json_encode(array_values($exportData));
?>

<script>
if (typeof Chart === 'undefined') {
    var script = document.createElement('script');
    script.src = "https://cdn.jsdelivr.net/npm/chart.js";
    script.type = "text/javascript";
    document.getElementsByTagName('head')[0].appendChild(script);
}
</script>

<div style="background: white; padding: 20px; border-radius: 15px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); border: 1px solid #e2e8f0;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <div style="background: #fefce8; padding: 8px; border-radius: 8px;">
                <i class="fas fa-sun" style="color: #eab308;"></i>
            </div>
            <h3 style="margin: 0; font-size: 16px; color: #1e293b; font-weight: 700;">Årlig Produktion & Eksport</h3>
        </div>
        <span style="font-size: 11px; color: #94a3b8; font-weight: 600; text-transform: uppercase;">kWh pr. år</span>
    </div>

    <div style="position: relative; height: 300px;">
        <canvas id="canvasGrowattFiveYear"></canvas>
    </div>
</div>

<script>
(function() {
    const initGrowattChart = () => {
        const canvas = document.getElementById('canvasGrowattFiveYear');
        
        // Vent indtil både canvas og Chart.js biblioteket er til stede
        if (typeof Chart === 'undefined' || !canvas) {
            setTimeout(initGrowattChart, 200);
            return;
        }

        const ctx = canvas.getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= $labelsJson ?>,
                datasets: [
                    {
                        label: 'Produceret',
                        data: <?= $prodJson ?>,
                        backgroundColor: '#10b981',
                        borderRadius: 4
                    },
                    {
                        label: 'Eget forbrug',
                        data: <?= $selfJson ?>,
                        backgroundColor: '#f87171',
                        borderRadius: 4
                    },
                    {
                        label: 'Exporteret',
                        data: <?= $exportJson ?>,
                        backgroundColor: '#3b82f6',
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, padding: 20, font: { size: 11, weight: '600' } }
                    },
                    tooltip: {
                        backgroundColor: '#1e293b',
                        callbacks: {
                            label: (c) => c.dataset.label + ': ' + c.raw.toLocaleString('da-DK') + ' kWh'
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: { callback: (v) => v + ' kWh', font: { size: 10 } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 11, weight: '600' } }
                    }
                }
            }
        });
    };

    // Start forsøget på at tegne grafen
    if (document.readyState === 'complete') {
        initGrowattChart();
    } else {
        window.addEventListener('load', initGrowattChart);
    }
})();
</script>