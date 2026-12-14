<?php
function sendApprovalEmail($email, $name) {
    $url = 'I-PASTE_DINHI_ANG_WEB_APP_URL';
    $secret = 'IMONG_SECRET';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => json_encode(['secret' => $secret, 'email' => $email, 'name' => $name])
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    return $response === 'sent';
}