<?php

echo '<h2>Server Configuration Check</h2>';

echo '<h3>PHP Version:</h3>';
echo phpversion().' (Required: 7.0+)<br>';

echo '<h3>Session Support:</h3>';
echo (function_exists('session_start') ? '✅ Enabled' : '❌ Disabled').'<br>';

echo '<h3>JSON Support:</h3>';
echo (function_exists('json_encode') ? '✅ Enabled' : '❌ Disabled').'<br>';

echo '<h3>File Permissions:</h3>';
if (file_exists('game_engine.php')) {
    echo '✅ game_engine.php exists<br>';
    echo 'Permissions: '.substr(sprintf('%o', fileperms('game_engine.php')), -4).'<br>';
} else {
    echo '❌ game_engine.php NOT FOUND<br>';
}

echo '<h3>Session Test:</h3>';
session_start();
$_SESSION['test'] = 'working';
echo ($_SESSION['test'] === 'working' ? '✅ Sessions working' : '❌ Sessions not working').'<br>';

echo '<h3>Error Log Location:</h3>';
echo ini_get('error_log').'<br>';

echo '<h3>Display Errors:</h3>';
echo ini_get('display_errors').'<br>';
