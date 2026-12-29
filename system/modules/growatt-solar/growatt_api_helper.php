<?php
/**
 * system/modules/growatt-solar/growatt_api_helper.php
 * Denne version henter de specifikke data fra din "Energy Trend" graf.
 */

function fetchGrowattData($username, $password, $plant_id, $date) {
    $p_id = "2051323"; // Dit bekræftede ID
    $clean_date = date("Y-m-d", strtotime($date));
    $cookie_file = __DIR__ . '/growatt_cookie.txt';
    
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => true
    ]);

    // 1. LOGIN
    curl_setopt($ch, CURLOPT_URL, "https://server.growatt.com/login");
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'account' => $username, 
        'password' => $password, 
        'validateCode' => ''
    ]));
    curl_exec($ch);

    // 2. HENT HISTORISK ENERGI (Energy Trend data)
    // Dette er kaldet der henter tallene fra din graf (7.8 og 13)
    curl_setopt($ch, CURLOPT_URL, "https://server.growatt.com/panel/getPlantEnergy");
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'plantId' => $p_id,
        'date' => $clean_date,
        'type' => 1 // Dagsoversigt
    ]));
    
    $response = curl_exec($ch);
    $data = json_decode($response, true);
    curl_close($ch);

    if (isset($data['obj'])) {
        $obj = $data['obj'];
        return [
            'system_production' => $obj['eToday'] ?? 0,
            'self_consumption'  => $obj['eSelf'] ?? 0,
            'load_consumption'  => $obj['eLoad'] ?? 0,
            'date_parts' => [
                'Y' => date('Y', strtotime($clean_date)),
                'm' => date('n', strtotime($clean_date)),
                'd' => date('j', strtotime($clean_date)),
                'full' => $clean_date
            ]
        ];
    }
    return false;
}