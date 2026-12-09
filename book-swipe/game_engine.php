<?php

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', 'game_engine_errors.log');

// Start session
session_start();

// Set headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Log request
error_log('=== GAME ENGINE REQUEST ===');
error_log('Time: '.date('Y-m-d H:i:s'));
error_log('Method: '.$_SERVER['REQUEST_METHOD']);

// Game Configuration - Old Testament Books (Swipe Left)
$OLD_TESTAMENT_BOOKS = [
    'ஆதியாகமம்' => 50,
    'யாத்திராகமம்' => 40,
    'லேவியராகமம்' => 27,
    'எண்ணாகமம்' => 36,
    'உபாகமம்' => 34,
    'யோசுவா' => 24,
    'நியாயாதிபதிகள்' => 21,
    'ரூத்' => 4,
    '1 சாமுவேல்' => 31,
    '2 சாமுவேல்' => 24,
    '1 இராஜாக்கள்' => 22,
    '2 இராஜாக்கள்' => 25,
    '1 நாளாகமம்' => 29,
    '2 நாளாகமம்' => 36,
    'எஸ்றா' => 10,
    'நெகேமியா' => 13,
    'எஸ்தர்' => 10,
    'யோபு' => 42,
    'சங்கீதம்' => 150,
    'நீதிமொழிகள்' => 31,
    'பிரசங்கி' => 12,
    'உன்னதப்பாட்டு' => 8,
    'ஏசாயா' => 66,
    'எரேமியா' => 52,
    'புலம்பல்' => 5,
    'எசேக்கியேல்' => 48,
    'தானியேல்' => 12,
    'ஓசியா' => 14,
    'யோவேல்' => 3,
    'ஆமோஸ்' => 9,
    'ஒபதியா' => 1,
    'யோனா' => 4,
    'மீகா' => 7,
    'நாகூம்' => 3,
    'ஆபகூக்' => 3,
    'செப்பனியா' => 3,
    'ஆகாய்' => 2,
    'சகரியா' => 14,
    'மல்கியா' => 4,
];

// Game Configuration - New Testament Books (Swipe Right)
$NEW_TESTAMENT_BOOKS = [
    'மத்தேயு' => 28,
    'மாற்கு' => 16,
    'லூக்கா' => 24,
    'யோவான்' => 21,
    'அப்போஸ்தலர்' => 28,
    'ரோமர்' => 16,
    '1 கொரிந்தியர்' => 16,
    '2 கொரிந்தியர்' => 13,
    'கலாத்தியர்' => 6,
    'எபேசியர்' => 6,
    'பிலிப்பியர்' => 4,
    'கொலோசெயர்' => 4,
    '1 தெசலோனிக்கேயர்' => 5,
    '2 தெசலோனிக்கேயர்' => 3,
    '1 தீமோத்தேயு' => 6,
    '2 தீமோத்தேயு' => 4,
    'தீத்து' => 3,
    'பிலேமோன்' => 1,
    'எபிரெயர்' => 13,
    'யாக்கோபு' => 5,
    '1 பேதுரு' => 5,
    '2 பேதுரு' => 3,
    '1 யோவான்' => 5,
    '2 யோவான்' => 1,
    '3 யோவான்' => 1,
    'யூதா' => 1,
    'வெளிப்படுத்தல்' => 22,
];

// Combine all books into a single array with testament type
$ALL_BOOKS = [];

foreach ($OLD_TESTAMENT_BOOKS as $book => $chapters) {
    $ALL_BOOKS[] = [
        'type' => 'OldTestament',
        'name' => $book,
        'chapters' => $chapters,
    ];
}

foreach ($NEW_TESTAMENT_BOOKS as $book => $chapters) {
    $ALL_BOOKS[] = [
        'type' => 'NewTestament',
        'name' => $book,
        'chapters' => $chapters,
    ];
}

if (! isset($_SESSION['game_active'])) {
    $_SESSION['game_active'] = false;
    $_SESSION['game_start_time'] = 0;
    $_SESSION['score'] = 0;
    $_SESSION['books_swiped'] = 0;
    $_SESSION['correct_swipes'] = 0;
    $_SESSION['wrong_swipes'] = 0;
    $_SESSION['missed_swipes'] = 0;
    $_SESSION['nt_books_swiped'] = 0;      // ADD THIS
    $_SESSION['ot_books_swiped'] = 0;      // ADD THIS
    $_SESSION['nt_books_missed'] = 0;      // ADD THIS
    $_SESSION['ot_books_missed'] = 0;      // ADD THIS
    $_SESSION['last_swipe'] = 0;
}

// Get the action
$input = file_get_contents('php://input');
error_log('Raw input: '.$input);

$data = json_decode($input, true);
$action = $data['action'] ?? $_GET['action'] ?? $_POST['action'] ?? '';

error_log('Parsed action: '.$action);

// Route to appropriate function
try {
    switch ($action) {
        case 'start_game':
            startGame($data);
            break;
        case 'validate_swipe':
            validateSwipe($data, $ALL_BOOKS);
            break;
        case 'name_expired':
            nameExpired($data);
            break;
        case 'end_game':
            endGame();
            break;
        case 'get_game_state':
            getGameState();
            break;
        case 'get_books':
            getAllBooks($ALL_BOOKS);
            break;
        default:
            error_log('Invalid action received: '.$action);
            echo json_encode(['status' => 'error', 'message' => 'Invalid action: '.$action]);
    }
} catch (Exception $e) {
    error_log('Exception: '.$e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Server error: '.$e->getMessage()]);
}

function startGame($data)
{
    $_SESSION['game_active'] = true;
    $_SESSION['game_start_time'] = time();
    $_SESSION['score'] = 0;
    $_SESSION['books_swiped'] = 0;
    $_SESSION['correct_swipes'] = 0;
    $_SESSION['wrong_swipes'] = 0;
    $_SESSION['missed_swipes'] = 0;
    $_SESSION['nt_books_swiped'] = 0;      // ADD THIS
    $_SESSION['ot_books_swiped'] = 0;      // ADD THIS
    $_SESSION['nt_books_missed'] = 0;      // ADD THIS
    $_SESSION['ot_books_missed'] = 0;      // ADD THIS
    $_SESSION['username'] = $data['username'] ?? 'Player';
    $_SESSION['last_swipe'] = 0;

    error_log('Game started for user: '.$_SESSION['username']);

    echo json_encode([
        'status' => 'success',
        'message' => 'Game started',
        'game_duration' => 180,
    ]);
}

function checkRateLimit()
{
    $now = microtime(true);

    if ($_SESSION['last_swipe'] > 0) {
        $timeSinceLastSwipe = $now - $_SESSION['last_swipe'];

        if ($timeSinceLastSwipe < 0.05) {
            return false;
        }
    }

    $_SESSION['last_swipe'] = $now;

    return true;
}

function validateSwipe($data, $allBooks)
{
    if (! $_SESSION['game_active']) {
        echo json_encode(['status' => 'error', 'message' => 'Game not active']);

        return;
    }

    if (! checkRateLimit()) {
        echo json_encode(['status' => 'error', 'message' => 'Too fast! Slow down.']);

        return;
    }

    $elapsed = time() - $_SESSION['game_start_time'];
    if ($elapsed > 180) {
        $_SESSION['game_active'] = false;
        echo json_encode(['status' => 'error', 'message' => 'Game time expired']);

        return;
    }

    $bookName = trim($data['name'] ?? '');
    $swipeDirection = trim($data['direction'] ?? '');

    if (empty($bookName) || empty($swipeDirection)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid data']);

        return;
    }

    // Validate swipe direction (only left or right allowed)
    if (! in_array($swipeDirection, ['left', 'right'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid swipe direction']);

        return;
    }

    // Find the book in our data
    $foundBook = null;
    foreach ($allBooks as $item) {
        if ($item['name'] === $bookName) {
            $foundBook = $item;
            break;
        }
    }

    if (! $foundBook) {
        error_log('Invalid book swiped: '.$bookName);
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid book',
            'score_change' => 0,
        ]);

        return;
    }

    $scoreChange = 0;
    $isCorrect = false;
    $type = $foundBook['type'];

    // Check if swipe direction matches testament type
    // Old Testament = left, New Testament = right
    if (($type === 'OldTestament' && $swipeDirection === 'left') ||
        ($type === 'NewTestament' && $swipeDirection === 'right')) {
        $isCorrect = true;
        $scoreChange = 10;
        $_SESSION['correct_swipes']++;

        // Track by testament type
        if ($type === 'NewTestament') {
            $_SESSION['nt_books_swiped']++;
        } else {
            $_SESSION['ot_books_swiped']++;
        }
    } else {
        $isCorrect = false;
        $scoreChange = -10;
        $_SESSION['wrong_swipes']++;

        // Track by testament type
        if ($type === 'NewTestament') {
            $_SESSION['nt_books_swiped']++;
        } else {
            $_SESSION['ot_books_swiped']++;
        }
    }

    // Update score and count
    $_SESSION['score'] += $scoreChange;
    $_SESSION['books_swiped']++;

    error_log("Swipe validated: $bookName | Direction: $swipeDirection | Type: $type | Correct: ".($isCorrect ? 'Yes' : 'No'));

    echo json_encode([
        'status' => 'success',
        'is_correct' => $isCorrect,
        'type' => $type,
        'score_change' => $scoreChange,
        'total_score' => $_SESSION['score'],
        'names_swiped' => $_SESSION['books_swiped'],
    ]);
}

function nameExpired($data)
{
    if (! $_SESSION['game_active']) {
        echo json_encode(['status' => 'error', 'message' => 'Game not active']);

        return;
    }

    $bookName = trim($data['name'] ?? '');

    // Find the book type
    global $ALL_BOOKS;
    $bookType = null;
    foreach ($ALL_BOOKS as $book) {
        if ($book['name'] === $bookName) {
            $bookType = $book['type'];
            break;
        }
    }

    $scoreChange = -2;
    $_SESSION['score'] += $scoreChange;
    $_SESSION['missed_swipes']++;

    // Track by testament type
    if ($bookType === 'NewTestament') {
        $_SESSION['nt_books_missed']++;
    } elseif ($bookType === 'OldTestament') {
        $_SESSION['ot_books_missed']++;
    }

    error_log("Book expired: $bookName, Type: $bookType");

    echo json_encode([
        'status' => 'success',
        'message' => 'Book missed',
        'score_change' => $scoreChange,
        'total_score' => $_SESSION['score'],
        'missed_swipes' => $_SESSION['missed_swipes'],
        'nt_books_missed' => $_SESSION['nt_books_missed'],
        'ot_books_missed' => $_SESSION['ot_books_missed'],
    ]);
}

function endGame()
{
    $_SESSION['game_active'] = false;

    $finalStats = [
        'status' => 'success',
        'final_score' => max(0, $_SESSION['score']),
        'names_swiped' => $_SESSION['books_swiped'],
        'correct_swipes' => $_SESSION['correct_swipes'],
        'wrong_swipes' => $_SESSION['wrong_swipes'],
        'missed_swipes' => $_SESSION['missed_swipes'],
        'nt_books_swiped' => $_SESSION['nt_books_swiped'],    // ADD THIS
        'ot_books_swiped' => $_SESSION['ot_books_swiped'],    // ADD THIS
        'nt_books_missed' => $_SESSION['nt_books_missed'],    // ADD THIS
        'ot_books_missed' => $_SESSION['ot_books_missed'],    // ADD THIS
        'username' => $_SESSION['username'],
    ];

    error_log('Game ended - Final score: '.$finalStats['final_score']);

    echo json_encode($finalStats);
}

function getGameState()
{
    $timeRemaining = 0;
    if ($_SESSION['game_active']) {
        $timeRemaining = max(0, 180 - (time() - $_SESSION['game_start_time']));
    }

    echo json_encode([
        'status' => 'success',
        'game_active' => $_SESSION['game_active'],
        'score' => $_SESSION['score'] ?? 0,
        'books_swiped' => $_SESSION['books_swiped'] ?? 0,
        'time_remaining' => $timeRemaining,
    ]);
}

function getAllBooks($allBooks)
{
    error_log('Returning '.count($allBooks).' books');

    echo json_encode([
        'status' => 'success',
        'books' => $allBooks,
        'total_count' => count($allBooks),
    ]);
}
