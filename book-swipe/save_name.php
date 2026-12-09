<?php

session_start();

// Basic name validation
if (isset($_POST['name'])) {
    $name = trim($_POST['name']);

    // Validate name
    if (strlen($name) >= 2 && strlen($name) <= 20) {
        // Remove any special characters
        $sanitized_name = preg_replace("/[^a-zA-Z\s]/", '', $name);

        // Store in session
        $_SESSION['player_name'] = $sanitized_name;

        echo json_encode([
            'success' => true,
            'name' => $sanitized_name,
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Name must be 2-20 characters',
        ]);
    }
    exit();
}
