<?php
/**
 * system/modules/el-bil/admin/test_import.php
 * Bruges kun til at fejlfinde CSV-formatet
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Debug: Looad CSV Test</h2>";

if (isset($_FILES['test_file'])) {
    $file_path = $_FILES['test_file']['tmp_name'];
    $handle = fopen($file_path, "r");

    // 1. Læs første linje for at se rå data og detektere separator
    $first_line = fgets($handle);
    $delimiter = (strpos($first_line, ';') !== false) ? ';' : ',';
    rewind($handle);

    echo "<strong>Detekteret separator:</strong> " . ($delimiter == ';' ? "Semikolon (;)" : "Komma (,)") . "<br><br>";

    echo "<table border='1' style='border-collapse:collapse; font-family:monospace;'>";
    echo "<tr style='background:#eee;'><th>Række</th><th>Indeks 2 (kWh?)</th><th>Indeks 8 (Dato?)</th><th>Rå data (Hele rækken)</th></tr>";

    $row = 1;
    while (($data = fgetcsv($handle, 1000, $delimiter)) !== FALSE) {
        // Vi viser kun de første 15 rækker for at få overblik
        if ($row > 15) break;

        $kwh = isset($data[2]) ? $data[2] : 'IKKE FUNDET';
        $dato = isset($data[8]) ? $data[8] : 'IKKE FUNDET';
        
        echo "<tr>";
        echo "<td>$row</td>";
        echo "<td style='background:#e7f3ff;'>$kwh</td>";
        echo "<td style='background:#fff7e6;'>$dato</td>";
        echo "<td><small>" . htmlspecialchars(json_encode($data)) . "</small></td>";
        echo "</tr>";

        $row++;
    }
    echo "</table>";
    fclose($handle);
}
?>

<hr>
<form method="post" enctype="multipart/form-data">
    <strong>Vælg Looad CSV fil for at teste udlæsning:</strong><br><br>
    <input type="file" name="test_file" required>
    <button type="submit">TEST FIL</button>
</form>