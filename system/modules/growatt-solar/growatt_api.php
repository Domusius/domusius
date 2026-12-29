<?php
/**
 * system/modules/growatt-solar/growatt_api.php
 * Henter rå data fra Growatt OpenAPI
 */

function fetchGrowattData($username, $password, $plant_id, $date, $token) {
    // Growatt kræver datoformatet YYYYMMDD
    $formattedDate = date("Ymd", strtotime($date));

    $curl = curl_init();
    
    // URL opsætning baseret på Growatt OpenAPI v1
    $url = "https://openapi.growatt.com/v1/plant/energy?plant_id=" . urlencode($plant_id) . "&date=" . $formattedDate . "&type=1";
    
    $headers = [
        "token: " . $token,
        "Content-Type: application/x-www-form-urlencoded"
    ];

    curl_setopt_array($curl, [
        CURLOPT_URL => $url,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => "GET",
        CURLOPT_TIMEOUT => 20
    ]);

    $response = curl_exec($curl);
    $err = curl_error($curl);
    curl_close($curl);

    if ($err) {
        return null;
    }

    $json = json_decode($response, true);

    // Returnerer data hvis 'energy_today' findes i svaret
    if (isset($json['data']['energy_today'])) {
        return [
            'system_production' => (float)$json['data']['energy_today'],
            'self_consumption'  => (float)($json['data']['self_consumption'] ?? 0),
            'load_consumption'  => (float)($json['data']['load_consumption'] ?? 0)
        ];
    }

    return null;
}