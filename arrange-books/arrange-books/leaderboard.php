<?php

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Log all requests
error_log('=== NEW REQUEST ===');
error_log('Method: '.$_SERVER['REQUEST_METHOD']);
error_log('GET: '.print_r($_GET, true));
error_log('POST: '.print_r($_POST, true));
error_log('Raw input: '.file_get_contents('php://input'));

// Database configuration
$host = 'localhost';
$db = 'u631335110_bibleq';
$user = 'u631335110_bibleq_user';
$pass = 'Lb91g8&Eq';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    error_log('Database connection successful');
} catch (PDOException $e) {
    error_log('Database connection failed: '.$e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed: '.$e->getMessage()]);
    exit;
}

// Create tables if they don't exist
try {
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS lb_arrange_books (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL,
            score INT NOT NULL,
            game_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ');
    error_log('lb_arrange_books table created/verified');
} catch (Exception $e) {
    error_log('Table creation error: '.$e->getMessage());
}

// Get the action
$input = file_get_contents('php://input');
$data = json_decode($input, true);
$action = $data['action'] ?? $_GET['action'] ?? $_POST['action'] ?? '';

error_log('Action: '.$action);

switch ($action) {
    case 'save_score':
        saveScore($pdo, $data);
        break;
    case 'get_leaderboard':
        getLeaderboard($pdo);
        break;
    default:
        error_log('No valid action found');
        echo json_encode(['status' => 'error', 'message' => 'No valid action specified']);
}

function saveScore($pdo, $data)
{
    try {
        error_log('saveScore function called');
        error_log('Data received: '.print_r($data, true));

        // Validate data
        if (! $data) {
            throw new Exception('No data received');
        }

        if (! isset($data['username']) || ! isset($data['score'])) {
            throw new Exception('Missing required fields. Received: '.print_r($data, true));
        }

        $username = trim($data['username']);
        $score = intval($data['score']);

        error_log("Processed data - Username: $username, Score: $score");

        if (empty($username)) {
            throw new Exception('Username is empty');
        }

        if ($score < 0) {
            throw new Exception('Score is invalid');
        }

        // Insert into lb_arrange_books
        $stmt = $pdo->prepare('INSERT INTO lb_arrange_books (username, score) VALUES (?, ?)');
        $result = $stmt->execute([$username, $score]);

        if ($result) {
            error_log("Successfully inserted score for $username");
            echo json_encode(['status' => 'success', 'message' => 'Score saved successfully']);
        } else {
            throw new Exception('Failed to insert into database');
        }

    } catch (Exception $e) {
        error_log('saveScore error: '.$e->getMessage());
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

function getLeaderboard($pdo)
{
    try {
        error_log('Getting leaderboard');

        // Query: group by username, count attempts, keep scores >= 400
        $sql = '
            SELECT
                u.username,
                u.max_score AS score,
                u.last_game_date AS game_date,
                u.attempts
            FROM (
                SELECT
                    username,
                    MAX(score) AS max_score,
                    MAX(game_date) AS last_game_date,
                    COUNT(*) AS attempts
                FROM lb_arrange_books
                WHERE score >= 400
                GROUP BY username
            ) AS u
            ORDER BY u.max_score DESC
            LIMIT 100
        ';

        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        // Uppercase usernames and add rank
        $leaderboard = [];
        foreach ($rows as $index => $r) {
            $leaderboard[] = [
                'rank' => $index + 1,
                'username' => mb_strtoupper($r['username']),
                'score' => intval($r['score']),
                'attempts' => intval($r['attempts']),
                'game_date' => $r['game_date'],
            ];
        }

        error_log('Found '.count($leaderboard).' leaderboard entries (after filtering)');
        echo json_encode($leaderboard);

    } catch (Exception $e) {
        error_log('getLeaderboard error: '.$e->getMessage());
        echo json_encode(['error' => $e->getMessage()]);
    }
}
