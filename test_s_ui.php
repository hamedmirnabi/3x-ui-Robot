<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config.php';
require_once 's_ui.php';

echo "<h1>3x-ui Panel Adapter Diagnostics</h1>";

// Fetch all panels of type s_ui
$stmt = $pdo->prepare("SELECT * FROM marzban_panel WHERE type = 's_ui'");
$stmt->execute();
$panels = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($panels)) {
    echo "<p style='color: red;'>No panels of type 's_ui' found in the database!</p>";
    exit;
}

foreach ($panels as $p) {
    echo "<h2>Panel: " . htmlspecialchars($p['name_panel']) . "</h2>";
    echo "<ul>";
    echo "<li><b>URL:</b> " . htmlspecialchars($p['url_panel']) . "</li>";
    echo "<li><b>Token Length:</b> " . strlen($p['password_panel']) . " chars</li>";
    echo "<li><b>Token Preview:</b> " . htmlspecialchars(substr($p['password_panel'], 0, 10)) . "...</li>";
    echo "</ul>";

    // Test a basic GET request to /panel/api/clients/onlines
    $url = rtrim($p['url_panel'], '/') . '/panel/api/clients/onlines';
    echo "<h3>Testing POST request to: <code>" . htmlspecialchars($url) . "</code></h3>";

    $curl = curl_init();
    curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer ' . $p['password_panel'],
            'Content-Type: application/json'
        ),
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ));

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $err = curl_error($curl);
    curl_close($curl);

    if ($err) {
        echo "<p style='color: red;'><b>cURL Error:</b> " . htmlspecialchars($err) . "</p>";
    } else {
        echo "<p><b>HTTP Status Code:</b> " . $httpCode . "</p>";
        echo "<p><b>Response Body:</b></p>";
        echo "<pre style='background: #eee; padding: 10px;'>" . htmlspecialchars($response) . "</pre>";
    }
}
