<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo 'Testing game_engine.php...<br><br>';

// Test 1: Check if file exists
if (file_exists('game_engine.php')) {
    echo '✅ game_engine.php exists<br>';
} else {
    echo '❌ game_engine.php NOT FOUND<br>';
}

// Test 2: Try to call it
$url = 'http://'.$_SERVER['HTTP_HOST'].dirname($_SERVER['PHP_SELF']).'/game_engine.php';
echo "Testing URL: $url<br>";

$data = json_encode(['action' => 'get_books']);

$options = [
    'http' => [
        'method' => 'POST',
        'header' => 'Content-Type: application/json',
        'content' => $data,
    ],
];

$context = stream_context_create($options);
$result = @file_get_contents($url, false, $context);

if ($result) {
    echo '✅ Response received<br>';
    echo 'Response: <pre>'.htmlspecialchars($result).'</pre>';
} else {
    echo '❌ No response from game_engine.php<br>';
    echo 'Error: '.error_get_last()['message'];
}
