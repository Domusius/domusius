<?php
// system/modules/growatt-solar/index.php

/**
 * 1. HENT INSTALLATIONSDATO OG INDSTILLINGER
 */
$installDate = '2023-01-01'; 
if (isset($pdo)) {
    $stmtSettings = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'solceller_install' LIMIT 1");
    $stmtSettings->execute();
    $res = $stmtSettings->fetchColumn();
    if ($res) $installDate = $res;
}

$installYear = date('Y', strtotime($installDate));
$installMonthTS = strtotime(date('Y-m-01', strtotime($installDate)));

/**
 * 2. NAVIGATION OG DATO-LOGIK
 */
$view = $_GET['view'] ?? 'month';
if (!in_array($view, ['month', 'year', 'comparison'])) {
    $view = 'month';
}

$date = $_GET['date'] ?? date('Y-m');
$currentTime = strtotime($date . "-01");
$selectedYear = date('Y', $currentTime);

$prevMonthTS = strtotime("-1 month", $currentTime);
$nextMonthTS = strtotime("+1 month", $currentTime);

$prevMonthDisabled = ($prevMonthTS < $installMonthTS) ? 'disabled' : '';
$nextMonthDisabled = ($nextMonthTS > time()) ? 'disabled' : '';
$prevYearDisabled = (($selectedYear - 1) < $installYear) ? 'disabled' : '';
$nextYearDisabled = (($selectedYear + 1) > date('Y')) ? 'disabled' : '';

/**
 * 3. DATAHENTNING
 */
$history = [];
$comparisonData = [];
$availableYears = [];
$stats_yesterday = 0;
$stats_period_total = 0;
$stats_grand_total = 0;
$avg_period = 0;

if (isset($pdo)) {
    try {
        // Hent alle tilgængelige år til sammenligning
        $stmtYears = $pdo->prepare("SELECT DISTINCT YEAR(dato) as y FROM produktion ORDER BY y DESC");
        $stmtYears->execute();
        $availableYears = $stmtYears->fetchAll(PDO::FETCH_COLUMN);

        // Produktion i går
        $stmtYest = $pdo->prepare("SELECT system_production FROM produktion WHERE dato = DATE_SUB(CURDATE(), INTERVAL 1 DAY) LIMIT 1");
        $stmtYest->execute();
        $stats_yesterday = (float)$stmtYest->fetchColumn();

        // Total produceret nogensinde
        $stmtTotal = $pdo->prepare("SELECT SUM(system_production) FROM produktion");
        $stmtTotal->execute();
        $stats_grand_total = (float)$stmtTotal->fetchColumn();

        if ($view === 'year') {
            $stmt = $pdo->prepare("SELECT DATE_FORMAT(dato, '%Y-%m') as periode, SUM(system_production) as system_production FROM produktion WHERE YEAR(dato) = ? GROUP BY periode ORDER BY periode ASC");
            $stmt->execute([$selectedYear]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($view === 'comparison') {
            $selectedYears = $_GET['years'] ?? array_slice($availableYears, 0, 3);
            if (!is_array($selectedYears)) $selectedYears = [$selectedYears];
            
            foreach ($selectedYears as $y) {
                $y = (int)$y;
                $stmtC = $pdo->prepare("SELECT MONTH(dato) as m, SUM(system_production) as system_production FROM produktion WHERE YEAR(dato) = ? GROUP BY m ORDER BY m ASC");
                $stmtC->execute([$y]);
                $rows = $stmtC->fetchAll(PDO::FETCH_ASSOC);
                
                $monthsMap = array_fill(1, 12, 0);
                foreach ($rows as $r) {
                    $monthsMap[(int)$r['m']] = (float)$r['system_production'];
                }
                $comparisonData[$y] = array_values($monthsMap);
            }
        } else {
            $stmt = $pdo->prepare("SELECT dato, SUM(system_production) as system_production FROM produktion WHERE dato LIKE ? GROUP BY dato ORDER BY dato ASC");
            $stmt->execute([$date . '%']);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        if (!empty($history)) {
            $stats_period_total = array_sum(array_column($history, 'system_production'));
            $avg_period = $stats_period_total / count($history);
        }
    } catch (PDOException $e) {
        echo "<div style='color:red; padding:20px;'>Databasefejl: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

/**
 * 4. AKSE OG DYNAMISKE FARVER
 */
$max_val = 0;
if (!empty($history)) {
    $max_val = max(array_column($history, 'system_production'));
}

$max_axis = ceil(($max_val * 1.20) / 2) * 2; 
if ($max_axis <= 0) $max_axis = 5;

$steps = 5;
$step_size = $max_axis / $steps;

function getDynamicColor($current_val, $max_in_period) {
    if ($current_val <= 0) return '#f5f5f5';
    $pct = ($current_val / $max_in_period) * 100;
    if ($pct < 20) return '#c0392b';
    if ($pct < 40) return '#e67e22';
    if ($pct < 60) return '#f1c40f';
    if ($pct < 80) return '#2ecc71';
    return '#1e8449';
}
?>

<!-- Inkluder Chart.js til søjlegrafen -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link rel="stylesheet" href="system/modules/growatt-solar/styles.css?v=<?= time() ?>">

<div class="el-module">
    <div class="el-navigation">
        <div class="nav-combined">
            <?php if ($view !== 'comparison'): ?>
            <div class="nav-unit">
                <span class="nav-label">ÅR</span>
                <div class="nav-controls">
                    <a href="?side=GrowattSolar&view=<?= $view ?>&date=<?= ($selectedYear - 1) ?>-01" class="nav-btn <?= $prevYearDisabled ?>"><i class="fas fa-angle-double-left"></i></a>
                    <span class="nav-display"><?= $selectedYear ?></span>
                    <a href="?side=GrowattSolar&view=<?= $view ?>&date=<?= ($selectedYear + 1) ?>-01" class="nav-btn <?= $nextYearDisabled ?>"><i class="fas fa-angle-double-right"></i></a>
                </div>
            </div>

            <?php if ($view !== 'year'): ?>
            <div class="nav-unit">
                <span class="nav-label">MÅNED</span>
                <div class="nav-controls">
                    <a href="?side=GrowattSolar&view=<?= $view ?>&date=<?= date('Y-m', $prevMonthTS) ?>" class="nav-btn <?= $prevMonthDisabled ?>"><i class="fas fa-chevron-left"></i></a>
                    <span class="nav-display"><?= date('F', $currentTime) ?></span>
                    <a href="?side=GrowattSolar&view=<?= $view ?>&date=<?= date('Y-m', $nextMonthTS) ?>" class="nav-btn <?= $nextMonthDisabled ?>"><i class="fas fa-chevron-right"></i></a>
                </div>
            </div>
            <?php endif; ?>
            <?php else: ?>
            <div class="nav-unit">
                <span class="nav-label">SAMMENLIGNING</span>
                <div class="nav-controls" style="font-size: 0.85rem; padding: 4px 6px; color: #555;">Vælg år nedenfor</div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="view-switcher">
            <a href="?side=GrowattSolar&view=month&date=<?= $date ?>" class="view-btn <?= $view == 'month' ? 'active' : '' ?>">Måned</a>
            <a href="?side=GrowattSolar&view=year&date=<?= $date ?>" class="view-btn <?= $view == 'year' ? 'active' : '' ?>">År</a>
            <a href="?side=GrowattSolar&view=comparison" class="view-btn <?= $view == 'comparison' ? 'active' : '' ?>">Sammenlign</a>
        </div>
    </div>

    <div class="el-stats-grid">
        <div class="el-card highlight">
            <span class="el-label">PRODUKTION I GÅR</span>
            <span class="el-value"><?= number_format($stats_yesterday, 2, ',', '.') ?> kWh</span>
        </div>
        <div class="el-card">
            <span class="el-label">TOTAL FOR PERIODE</span>
            <span class="el-value"><?= number_format($stats_period_total, 2, ',', '.') ?> kWh</span>
        </div>
        <div class="el-card">
            <span class="el-label">TOTAL PRODUCERET</span>
            <span class="el-value" style="color: #27ae60;"><?= number_format($stats_grand_total, 0, ',', '.') ?> kWh</span>
        </div>
        <div class="el-card">
            <span class="el-label">STATUS</span>
            <span class="el-value" style="color:#27ae60;"><i class="fas fa-solar-panel"></i> Aktiv</span>
        </div>
    </div>

    <div class="el-chart-box" style="padding: 40px 20px 60px 20px;">
        <?php if ($view === 'comparison'): ?>
            <!-- Års-sammenligning med tjekbokse og grupperet søjlegraf (Bar Chart) -->
            <form method="GET" action="" style="margin-bottom: 25px; display: flex; gap: 15px; align-items: center; flex-wrap: wrap; background: #f8fafc; padding: 15px; border-radius: 8px;">
                <input type="hidden" name="side" value="GrowattSolar">
                <input type="hidden" name="view" value="comparison">
                <span style="font-weight: 600; font-size: 0.9rem; color: #333;">Vælg år der skal vises:</span>
                <?php foreach ($availableYears as $y): 
                    $isChecked = isset($_GET['years']) ? in_array($y, $_GET['years']) : true;
                ?>
                    <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 0.9rem;">
                        <input type="checkbox" name="years[]" value="<?= $y ?>" <?= $isChecked ? 'checked' : '' ?>> <?= $y ?>
                    </label>
                <?php endforeach; ?>
                <button type="submit" style="background: #2563eb; color: white; border: none; padding: 6px 14px; border-radius: 6px; cursor: pointer; font-weight: 600;">Opdater graf</button>
            </form>

            <div style="position: relative; height: 320px; width: 100%;">
                <canvas id="yearlyComparisonChart"></canvas>
            </div>

            <script>
                const ctx = document.getElementById('yearlyComparisonChart').getContext('2d');
                const comparisonData = <?= json_encode($comparisonData) ?>;
                
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Maj', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dec'];
                const colors = ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'];
                
                let datasets = [];
                let colorIdx = 0;

                for (const [year, monthlyPrices] of Object.entries(comparisonData)) {
                    datasets.push({
                        label: 'År ' + year,
                        data: monthlyPrices,
                        backgroundColor: colors[colorIdx % colors.length],
                        borderRadius: 4,
                        borderWidth: 0
                    });
                    colorIdx++;
                }

                new Chart(ctx, {
                    type: 'bar', // Ændret til søjlegraf (bar)
                    data: {
                        labels: months,
                        datasets: datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: { color: '#f1f5f9' }
                            },
                            x: {
                                grid: { display: false }
                            }
                        }
                    }
                });
            </script>

        <?php elseif (!empty($history)): ?>
            <div style="display: flex; height: 300px; position: relative; align-items: stretch;">
                
                <div style="display: flex; flex-direction: column-reverse; justify-content: space-between; width: 45px; color: #999; font-size: 0.75rem; border-right: 2px solid #f0f0f0; text-align: right; padding-right: 10px; margin-bottom: 0;">
                    <?php for ($i = 0; $i <= $steps; $i++): ?>
                        <span style="height: 0; line-height: 0; display: flex; align-items: center; justify-content: flex-end;"><?= round($i * $step_size) ?></span>
                    <?php endfor; ?>
                </div>

                <div style="flex: 1; display: flex; align-items: flex-end; gap: 4px; position: relative; padding-left: 5px;">
                    
                    <?php for ($i = 1; $i <= $steps; $i++): ?>
                        <div style="position: absolute; left: 0; right: 0; bottom: <?= ($i / $steps) * 100 ?>%; border-bottom: 1px dashed #eee; height: 0; z-index: 1;"></div>
                    <?php endfor; ?>

                    <?php foreach($history as $row): 
                        $val = (float)$row['system_production'];
                        $heightPct = ($val / $max_axis) * 100;
                        $barColor = getDynamicColor($val, $max_val); 
                        $label = ($view == 'year') ? date('M', strtotime($row['periode']."-01")) : date('d', strtotime($row['dato']));
                    ?>
                        <div style="flex: 1; display: flex; flex-direction: column; justify-content: flex-end; height: 100%; position: relative; z-index: 2;">
                            
                            <?php if ($val > 0): ?>
                            <span style="position: absolute; bottom: <?= $heightPct ?>%; left: 50%; transform: translate(-50%, -5px); font-size: 0.65rem; font-weight: bold; color: #444; white-space: nowrap;">
                                <?= number_format($val, ($val < 10 ? 1 : 0), ',', '.') ?>
                            </span>
                            <?php endif; ?>

                            <div style="height: <?= max(0.5, $heightPct) ?>%; background-color: <?= $barColor ?>; width: 100%; border-radius: 2px 2px 0 0; margin: 0; display: block;" 
                                 title="<?= $label ?>: <?= number_format($val, 2, ',', '.') ?> kWh">
                            </div>
                            
                            <span style="position: absolute; top: 100%; left: 0; right: 0; text-align: center; font-size: 0.7rem; color: #888; padding-top: 8px;">
                                <?= $label ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        <?php else: ?>
            <div class="no-data-msg" style="padding: 50px;">Ingen data fundet.</div>
        <?php endif; ?>
    </div>
</div>