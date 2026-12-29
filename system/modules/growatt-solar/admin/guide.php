<!DOCTYPE html>
<html>
<head>
    <title>Guide til Google Sheets Opsætning</title>
    <link rel="stylesheet" href="../../../admin/themes/default/css/styles.css"> <style>
        body { font-family: sans-serif; padding: 40px; background: #f4f7f6; line-height: 1.6; }
        .guide-container { max-width: 800px; margin: auto; background: white; padding: 40px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f9f9f9; }
        .highlight { background: #fffdf5; font-weight: bold; color: #f39c12; }
    </style>
</head>
<body>
    <div class="guide-container">
        <h2>📄 Vejledning til Google Sheets</h2>
        <p>For at systemet kan læse dine data korrekt, skal dine kolonner være placeret præcis som følger:</p>
        
        <table>
            <thead>
                <tr><th>Kolonne</th><th>Indhold</th><th>Format Eksempel</th></tr>
            </thead>
            <tbody>
                <tr><td>B (Index 1)</td><td class="highlight">Dato</td><td>19-02-2026</td></tr>
                <tr><td>E (Index 4)</td><td class="highlight">Produktion (kWh)</td><td>35,60</td></tr>
                <tr><td>F (Index 5)</td><td class="highlight">Egetforbrug (kWh)</td><td>10,80</td></tr>
                <tr><td>H (Index 7)</td><td>Batteri Opladning</td><td>5,20</td></tr>
                <tr><td>I (Index 8)</td><td>Batteri Afladning</td><td>4,80</td></tr>
                <tr><td>O (Index 14)</td><td class="highlight">Forbrug / Load (kWh)</td><td>11,90</td></tr>
            </tbody>
        </table>

        <div style="background: #e1f5fe; padding: 15px; border-radius: 8px; color: #01579b;">
            <strong>Husk:</strong> I Google Sheets skal du vælge <i>Filer -> Del -> Publicer på nettet</i>. Vælg <b>Kommadelt fil (.csv)</b> og indsæt det link i dit admin-panel.
        </div>
    </div>
</body>
</html>