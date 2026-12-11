<?php
// Set cache control headers for this specific page
header('Cache-Control: max-age=900, public');
header('Expires: '.gmdate('D, d M Y H:i:s', time() + 900).' GMT');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bible Quiz</title>
    <link href="https://fonts.googleapis.com/css2?family=Anek+Tamil:wght@400&display=swap" rel="stylesheet">
   <!-- Only preload the immediately needed images -->
<link rel="preload" href="check-icon.png" as="image">
<link rel="preload" href="cross-icon.png" as="image">
<link rel="preload" href="audio-on.png" as="image">

<!-- For audio files, use regular audio elements with preload attribute -->
<audio id="correctSound" src="correct.mp3" preload="auto"></audio>
<audio id="wrongSound" src="wrong.mp3" preload="auto"></audio>
    <style>
    
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            /* Disable selection for all elements */
            user-select: none;
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
        }

       .container {
    max-width: 600px;
    margin: auto;
    padding: 0px 20px 20px 20px;
    background: white;
    border-radius: 5px;
    box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
    height: 100vh;
    text-align: center;
    position: relative;
}
        
        h1 { 
            margin-bottom: 10px;
            margin-top: 10px;
        }
        
.score-display {
    font-size: 2em;
    margin: 10px 0;
}

        button {
            margin-top: 20px;
            padding: 10px 20px; 
            font-size: 16px; 
        }

        .options-container {
            display: block; 
            margin-top: 10px;
        }

        .option {
            display: block; 
            font-size: 20px;
            width: 100%; 
            margin: 5px 0; 
            padding: 10px;
            background-color: #fff;
            border: 1px solid #ccc;
            cursor: pointer;
            text-align: left;
            font-family: 'Anek Tamil', Arial, sans-serif; /* Apply Anek Tamil font */
        }

        .question {
            font-family: 'Anek Tamil', Arial, sans-serif; /* Apply Anek Tamil font to question */
            font-size: 20px;
            margin-bottom: 10px; /* Add some space below the question */
            margin-top: 20px;
            text-align: left;
        }

        .correct {
            background-color: #c8e6c9; 
            color: green; /* Change text color to green for correct answers */
        }

        .wrong {
            background-color: #ffcdd2; 
            color: red; /* Change text color to red for wrong answers */
        }

        .result {
            margin-top: 20px;
            font-size: 24px; 
        }
        
        .date {
    font-size: 16px;
    color: #555;
    margin: 0; /* Remove default margins */
}



        .icon {
            width: 20px; /* Adjust icon size as needed */
            vertical-align: middle; /* Align icons with text */
        }

        .stars {
            margin-top: 10px;
        }

        .star, .empty-star {
            font-size: 40px; /* Ensures both filled and empty stars have the same size */
            line-height: 1; /* Aligns stars properly */
        }
        
        .star {
            color: gold; /* Color for filled stars */
        }
        
        .empty-star {
            color: #999; /* Color for empty stars */
        }
        
       .overlay {
    position: fixed;
    width: 100%;
    height: 100%;
    top: 0;
    left: 0;
    background-color: rgba(0, 0, 0, 0.7);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
    transition: transform 0.5s ease;
    transform: translateX(100%); /* Start off-screen to the right */
    visibility: hidden; /* Use visibility instead of display: none */
}

.overlay.visible {
    transform: translateX(0);
    visibility: visible;
}
                
        .overlay-content {
            background-color: white; /* White background for content */
            padding: 5px 20px;
            border-radius: 10px;
            text-align: left;
            width: 80%; /* Width of the overlay content */
            max-width: 600px; /* Maximum width */
            font-family: 'Anek Tamil', Arial, sans-serif; /* Apply Anek Tamil font */
        }

        .close {
            color: #666; /* Close button color */
            float: right; /* Position it to the right */
            font-size: 40px; /* Font size */
            font-weight: bold;
        }

        .close:hover,
        .close:focus {
            color: black; /* Change color on hover */
            text-decoration: none;
            cursor: pointer;
        }

        .error-message {
            color: red;
            font-size: 20px;
            margin-top: 20px;
            font-family: arial, sans-serif;
            border: 1px solid red;
            background-color: #ff0000;
            color: #fff;
            text-align: center;
            padding: 10px;
            border-radius: 15px;
        }
        
        /* Mute button styles */
       .mute-button {
    position: static;
    cursor: pointer;
    background: none;
    border: none;
    outline: none;
    padding: 5px;
    margin: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}

.mute-button img {
    width: 40px;
    height: 40px;
    vertical-align: middle;
}
        
.top-row {
    display: flex;
    justify-content: space-between; /* Space between logo and controls */
    align-items: center;
    width: 100%;
    padding: 10px 0;
    background-color: white;
}

.logo-container {
    /* Logo aligned to the left */
    padding-left: 10px;
}

.controls-container {
    /* Container for mute and help icons */
    display: flex;
    align-items: center;
    padding-right: 10px;
    gap: 10px; /* Adds consistent spacing between icons */
}

.mute-button {
    position: static; /* Remove absolute positioning */
    cursor: pointer;
    font-size: 24px;
    background: none;
    border: none;
    outline: none;
    padding: 5px;
    margin: 0; /* Remove any margin */
}

.help-icon {
    cursor: pointer;
    padding: 5px;
padding-top:10px;
}
.page-title {
    font-size: 20px;
    margin: 0; /* Remove default margins */
}

.header-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0 10px;
}


#nextBtn.visible {
    display: block;
}
#showResultBtn {
    margin: 50px auto;
    padding: 15px 40px;
    font-size: 20px;
    background-color: #555;
    color: white;
    border: none;
    border-radius: 5px;
    cursor: pointer;
    display: none;
}

#showResultBtn.visible {
    display: block;
}

#result {
    text-align: center;
    margin: 50px auto;
    padding: 15px 40px;
   font-size: 20px;
}

.feedback-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 20px;
    width: 100%;
}

.feedback-section {
    display: flex;
    align-items: center;
}

#feedbackCorrect, #feedbackWrong {
    display: flex;
    align-items: center;
    gap: 5px;
    padding-left:10px;
    font-size: 18px; 
}



#nextBtn {
    margin: 0;
    padding: 15px 40px;
    font-size: 20px;
    background-color: #555;
    color: white;
    border: none;
    border-radius: 5px;
    cursor: pointer;
}

.icon {
    width: 20px;
    vertical-align: middle;
    margin-right: 5px;
}

.hidden {
    display: none !important;
}

    </style>

</head>
<body>
<div class="container">
    <div class="top-row">
        <div class="logo-container">
            <img src="vlogo-300.png" alt="Logo" style="height: 23px; width: 128px;">
        </div>
        <div class="controls-container">
            <button id="muteButton" class="mute-button">
                <img src="audio-on.png" alt="Audio" id="muteIcon" style="width: 40px; height: 40px;">
            </button>
            <div class="help-icon">
                <img src="help.png" alt="Help" id="helpIcon" style="width: 40px; height: 40px;">
            </div>
        </div>
    </div>
    
    <!-- Daily Quiz title moved below logo -->
    <div class="header-row">
        <div class="page-title">Daily Quiz</div>
        
        <div id="clock-error" class="error-message" style="display:none;">
            <strong>CLOCK TIME IS WRONG</strong><br/> Please correct your device time to load this page correctly.
        </div>
        
        <div id="date" class="date"></div>
    </div>
    <hr>

    <div id="quiz">
        <div id="questionContainer"></div>
        
        <!-- Feedback and Next button container -->
<div id="feedbackContainer" class="feedback-container">
    <div class="feedback-section">
        <div id="feedbackCorrect" class="hidden">
            <img src="check-icon.png" class="icon" alt="Correct!"> 
            <span style="color: green; font-weight:bold;">CORRECT</span>
        </div>
        <div id="feedbackWrong" class="hidden">
            <img src="cross-icon.png" class="icon" alt="Wrong!"> 
            <span style="color:red;font-weight:bold;">WRONG</span>
        </div>
    </div>
    <button id="nextBtn" class="hidden">NEXT</button>
</div>

        <div id="feedback" class="hidden"></div>
        <div id="result" class="result hidden"></div>
        <button id="showResultBtn" class="hidden">RESULT</button>
    </div>
</div>
    
<!-- Help Overlay -->
<div id="helpOverlay" class="overlay">
    <div class="overlay-content">
        <span class="close" id="closeHelp">&times;</span>
        <h2>Instructions</h2>
        <p>ஒவ்வொரு நாளும் 5 கேள்விகள் கேட்கப்படும்.</p>
        <p>ஒவ்வொரு சரியான பதிலுக்கும் 20 மதிப்பெண்கள் வழங்கப்படும். ஒவ்வொரு தவறான பதிலுக்கும் 10 மதிப்பெண்கள் கழிக்கப்படும்.</p>
	<p>இதில் நீங்கள் எத்தனை முறை வேண்டுமானாலும் கலந்து கொள்ளலாம்.</p>
        <p>கேள்விகளில் அல்லது பதில்களில் தவறு இருந்தாலோ, எழுத்துப் பிழைகள் இருந்தாலோ எங்களுக்குத் தெரியப்படுத்தவும்.</p>
    </div>
</div>

<!-- Audio elements -->
<audio id="correctSound" src="correct.mp3" preload="auto"></audio>
<audio id="wrongSound" src="wrong.mp3" preload="auto"></audio>
    
    <script>
        // Preload the mute icon image
const muteImage = new Image();
muteImage.src = 'audio-mute.png';

// Mute functionality
let isMuted = false;
const muteButton = document.getElementById('muteButton');
const muteIcon = document.getElementById('muteIcon');
const correctSound = document.getElementById('correctSound');
const wrongSound = document.getElementById('wrongSound');

muteButton.addEventListener('click', () => {
    isMuted = !isMuted;
    
    // Change the icon based on the mute state
    muteIcon.src = isMuted ? 'audio-mute.png' : 'audio-on.png';
    
    // Also mute the audio elements
    correctSound.muted = isMuted;
    wrongSound.muted = isMuted;
});

// Function to play sound respecting mute state
function playSound(audioElement) {
    if (!isMuted) {
        audioElement.play();
    }
}

// Shuffle an array randomly
function shuffle(array) {
    for (let i = array.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [array[i], array[j]] = [array[j], array[i]]; // Swap elements
    }
}

// Shuffle questions and their options
function shuffleQuestionsAndOptions(questionsArray) {
    shuffle(questionsArray); // Shuffle the questions
    questionsArray.forEach(question => {
        shuffle(question.options); // Shuffle the options for each question
    });
}

// Quiz state management object
const quizState = {
    selectedQuestions: [],
    currentQuestionIndex: 0,
    score: 0
};

// Function to reset quiz state
function resetQuizState() {
    quizState.selectedQuestions = [];
    quizState.currentQuestionIndex = 0;
    quizState.score = 0;
    
    // Reset UI elements
    document.getElementById('result').classList.add('hidden');
    document.getElementById('showResultBtn').style.display = 'none';
    document.getElementById('nextBtn').classList.add('hidden');
    
    // Reset feedback container
    const feedbackContainer = document.getElementById('feedbackContainer');
    if (feedbackContainer) {
        feedbackContainer.style.display = 'none';
    }
    
    // Reset feedback messages
    document.getElementById('feedbackCorrect').classList.add('hidden');
    document.getElementById('feedbackWrong').classList.add('hidden');
    document.getElementById('feedback').classList.add('hidden');
}

const serverTime = new Date("<?= date('Y-m-d H:i:s') ?>").getTime(); // Server time
const userTime = new Date().getTime(); // User's local time
const timeDifference = Math.abs(userTime - serverTime) / (1000 * 60 * 60); // Difference in hours

// Check if the time difference is more than 1 hour
if (timeDifference > 24) {
    document.getElementById('clock-error').style.display = 'block'; // Show error message
    document.getElementById('quiz').style.display = 'none'; // Hide the main content
} else {
    document.getElementById('clock-error').style.display = 'none'; // Hide error message if within limits
}

const questions = {
	
"12-01":[	
	{ "question": "தாவீதோடு, கர்த்தரைப் பாடின ஞானதிருஷ்டிக்காரன் யார்?", "options": ["ஆசாப்பு", "சாப்பாத்", "எதுத்தூன்", "மோசே", "சாலொமோன்"], "answer": "ஆசாப்பு" },
	{ "question": "எசேக்கியாவின் தாயின் பெயர் என்ன?", "options": ["அத்தாராள்", "அபியாள்", "திம்னாள்", "யெசுபாள்", "செருயாள்"], "answer": "அபியாள்" },
	{ "question": "சரியா? தவறா? தங்களை சுத்தம்பண்ணிக்கொள்ளாமல் பஸ்காவை சாப்பிட்டவர்களை தேவன் வாதித்தார்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
	{ "question": "யூதாவின் ராஜாவாகிய எசேக்கியா, சபைக்கு _____ காளைகளையும் _____ ஆடுகளையும் கொடுத்தான்.", "options": ["1000, 10000", "5000, 7000", "1000, 7000", "7000, 7000", "3000, 5000"], "answer": "1000, 7000" },
	{ "question": "நிருபங்களை எடுத்துக்கொண்டு ஊர் ஊராக திரிந்தவர்கள் யார்?", "options": ["நியாயாதிபதிகள்", "பிரபுக்கள்", "ஆசாரியர்கள்", "அஞ்சல்காரர்கள்", "தீர்க்கதரிசிகள்"], "answer": "அஞ்சல்காரர்கள்" },
],	
"12-02":[	
	{ "question": "தேவனுடைய ஆலயத்தின் விசாரணைக்காரனாய் இருந்தவன் யார்?", "options": ["அசசியா", "யெரிமோத்து", "இஸ்மகியா", "மாகாத்", "அசரியா"], "answer": "அசரியா" },
	{ "question": "சனகெரிப் எதற்காக நிருபங்களை எழுதினான்?", "options": ["ஜனங்களை பயமுறுத்த", "அலங்கங்களை இடிக்க", "ஜனங்களை பலப்படுத்த", "கர்த்தரை நிந்திக்க", "யுத்தத்தை நிறுத்த"], "answer": "கர்த்தரை நிந்திக்க" },
	{ "question": "எசேக்கியாவின் _____ நிமித்தம் எருசலேமில் கடும் கோபம் மூண்டது.", "options": ["குமாரர்களின்", "வேசித்தனத்தின்", "கீழ்படியாமையின்", "மனைவியின்", "மனமேட்டிமையின்"], "answer": "மனமேட்டிமையின்" },
	{ "question": "சரியா? தவறா? கர்த்தர் மனாசேயோடும் அவனுடைய ஜனத்தோடும் பேசியதை அவர்கள் கவனிக்காதே போனார்கள்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "மனாசேயின் ஸ்தானத்தில் ராஜாவானவன் யார்?", "options": ["ஆகாப்", "ஆமோன்", "யோசியா", "உசியா", "யோயாக்கீன்"], "answer": "ஆமோன்" },
],	
"12-03":[	
	{ "question": "யோசியா யூதாவின் ராஜாவாகிறபோது _____ வயதாயிருந்து _____ வருஷம் எருசலேமில் அரசாண்டான்.", "options": ["20, 25", "8, 31", "7, 13", "12, 32", "22, 50"], "answer": "8, 31" },
	{ "question": "இல்க்கியா யார்?", "options": ["ஆசாரியன்", "கணக்கன்", "சம்பிரதி", "பிரதானி", "பாடகன்"], "answer": "ஆசாரியன்" },
	{ "question": "தீர்க்கதரிசியானவள் யார்?", "options": ["செபுதாள்", "தெபோராள்", "நொவதியாள்", "மெகதபேல்", "உல்தாள்"], "answer": "உல்தாள்" },
	{ "question": "எட்டு வயதில் ராஜாவானவன் யார்?", "options": ["யோயாக்கீம்", "யோவாகாஸ்", "சிதேக்கியா", "யோயாக்கீன்", "யோதாம்"], "answer": "சிதேக்கியா" },
	{ "question": "எருசலேமில் கர்த்தருடைய ஆலயத்தைக் கட்டுவிக்கும்படி யூதா ஜனங்கள் போகவேண்டும் என்று விளம்பரப்படுத்திய ராஜா யார்?", "options": ["அகாஸ்வேரு", "நேபுகாத்நேச்சார்", "பார்வோன் நேகோ", "ஏவில் மெரொதாக்", "கோரேஸ்"], "answer": "கோரேஸ்" },
],	
"12-04":[	
	{ "question": "'எருசலேமில் வாசம்பண்ணுகிற தேவனே தேவன்' என்று சொன்னது யார்?", "options": ["அகாஸ்வேரு", "எரேமியா", "கோரேஸ்", "செஸ்பாத்சார்", "நெகேமியா"], "answer": "கோரேஸ்" },
	{ "question": "கர்த்தருடைய ஆலயத்தைக் கட்டுகிறதற்கு எழும்பினவர்களை ஜனங்கள், தங்கள் _____ அவர்கள் கைகளை திடப்படுத்தினார்கள்.", "options": ["தைரியமான செயல்களினால்", "உற்சாகமான காணிக்கைகளினால்", "ஊக்கமான வார்த்தைகளினால்", "மனப்பூர்வமான ஒத்துழைப்பினால்", "தாழ்மையான வேண்டுதலினால்"], "answer": "உற்சாகமான காணிக்கைகளினால்" },
	{ "question": "பெர்சிய ராஜாவின் பொக்கிஷகாரன் யார்?", "options": ["சேஸ்பாத்சார்", "நெபுசராதான்", "மித்திரேதாத்", "நெபுசமின்", "நெர்கல்சரேத்சேர்"], "answer": "மித்திரேதாத்" },
	{ "question": "பாபிலோனிலுள்ள கர்த்தருடைய ஆலய பணிமூட்டுக்களை எடுத்து, எண்ணிக்கொடுத்தது யார்?", "options": ["நேபுசஸ்பான்", "மித்திரேதாத்", "ரப்சாரீஸ்", "சேஸ்பாத்சார்", "ரப்மாக்"], "answer": "மித்திரேதாத்" },
	{ "question": "ஆசாரிய ஊழியத்திற்கு விலக்கமானவர்கள் என்று என்னப்பட்டவர்கள் யார்?", "options": ["பர்சில்லாயின் புத்திரர்", "பர்கோசின் புத்திரர்", "பக்பூகின் புத்திரர்", "பஸ்லூதின் புத்திரர்", "பாதோனின் புத்திரர்"], "answer": "பர்சில்லாயின் புத்திரர்" },
],	
"12-05":[	
	{ "question": "தாளங்களைக் கொட்டுகிற லேவியர் யார்?", "options": ["ஏமானின் புத்திரர்", "ஏனாக்கின் புத்திரர்", "ஆசாபின் புத்திரர்", "எதுத்தூனின் புத்திரர்", "யோவாக்கின் புத்திரர்"], "answer": "ஆசாபின் புத்திரர்" },
	{ "question": "கர்த்தருடைய ஆலயத்தின் அஸ்திபாரம் போடப்படும்போது, முந்தின ஆலயத்தைக் கண்டிருந்தவர்கள் என்ன செய்தார்கள்?", "options": ["கல்லெறிந்தார்கள்", "கோபமடைந்தார்கள்", "அழுதார்கள்", "தூஷித்தார்கள்", "தீர்க்கதரிசனம் உரைத்தார்கள்"], "answer": "அழுதார்கள்" },
	{ "question": "'பூர்வகாலம் முதல் ராஜாக்களுக்கு விரோதமாய் எழும்பின பட்டணம்' என்று எந்த பட்டணத்தைக் குறித்து சொல்லப்பட்டுள்ளது?", "options": ["சீகோன்", "எஸ்போன்", "மோப்", "எருசலேம்", "கீலேயாத்"], "answer": "எருசலேம்" },
	{ "question": "இத்தோவின் குமாரன் யார்?", "options": ["எஸ்றா", "நெகேமியா", "சகரியா", "ஆகாய்", "யோவேல்"], "answer": "சகரியா" },
	{ "question": "சரியா? தவறா? கோரேசின் மூன்றாம் வருஷத்தில் கோரேஸ் ராஜாவானவர் தேவனுடைய ஆலயத்தைக் கட்டும்படி கட்டளையிட்டார்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
],	
"12-06":[	
	{ "question": "அக்மேதா பட்டணத்தின் அரமனையில் அகப்பட்டது எது?", "options": ["சாட்சியின் பெட்டி", "சாட்சியின் ஆகமம்", "தேவாலயத்தின் பணிமூட்டுக்கள்", "கோரேசின் முத்திரை மோதிரம்", "சுருள்"], "answer": "சுருள்" },
	{ "question": "பரலோகத்தின் தேவனுக்கு சர்வாங்க தகனபலிகள் தாழ்ச்சியில்லாமல் கொடுக்கப்படவேண்டும் என்று கட்டளையிட்டது யார்?", "options": ["அர்தசஷ்டா", "அகாஸ்வேரு", "கோரேஸ்", "தரியு", "ஆதாரேசர்"], "answer": "தரியு" },
	{ "question": "எஸ்றா யார்?", "options": ["யூதாவின் அதிபதி", "பொக்கிஷ அதிபதி", "வேதபாரகன்", "சம்பிரதி", "ஞானதிருஷ்டிக்காரன்"], "answer": "வேதபாரகன்" },
	{ "question": "சரியா? தவறா? எஸ்றா கர்த்தருடைய வேதத்தை ஆராய தன் இருதயத்தைப் பக்குவப்படுத்தி இருந்தான்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "எஸ்றா, பெர்சிய ராஜாவாகிய _____ காலத்தில் பாபிலோனிலிருந்து எருசலேமுக்கு வந்தான்.", "options": ["அர்தசஷ்டாவின்", "தரியுவின்", "கோரேசின்", "அகாஸ்வேருவின்", "பெல்ஷாத்சாரின்"], "answer": "அர்தசஷ்டாவின்" },
],	
"12-07":[	
	{ "question": "பாபிலோனில் இருந்து எருசலேமுக்கு வந்த பிதாக்களின் வம்சத்தலைவர்களுல் தாவீதின் புத்திரர் வம்சத்தில் இருந்து வந்தவன் பெயர் என்ன?", "options": ["கெர்சோம்", "தானியேல்", "செக்கனியா", "அத்தூஸ்", "செரகியா"], "answer": "அத்தூஸ்" },
	{ "question": "எலியேசர், நாத்தான், சகரியா என்பவர்கள் யார்?", "options": ["அதோனிகாமின் கடைசி புத்திரர்கள்", "தலைவர்கள்", "புத்திமான்கள்", "ஆசாரியர்கள்", "வாசல்காவலாளிகள்"], "answer": "தலைவர்கள்" },
	{ "question": "மகேலியின் புத்திரரில் 'புத்தியுள்ள மனுஷன்' என்று எஸ்றாவால் குறிப்பிடப்படுபவர் யார்?", "options": ["மெரேமோத்", "செரபியா", "செக்கனியா", "யெகியேல்", "ஒபதியா"], "answer": "செரபியா" },
	{ "question": "'கர்த்தாவே நீர் _____ அதினாலே நாங்கள் தப்பி மீந்திருக்கிறோம்' என்று எஸ்றா கூறினார்.", "options": ["நீதியுள்ளவர்", "பெரியவர்", "யுத்தத்தில் வல்லவர்", "பராக்கிரமம் செய்கிறவர்", "அதிசயமானவர்"], "answer": "நீதியுள்ளவர்" },
	{ "question": "'மறுஜாதியான ஸ்திரீகளையும் அவர்களிடத்தில் பிறந்தவர்களையும்... அகற்றிப்போடுவோம்' என்றது யார்?", "options": ["செக்கனியா", "செரகியா", "ஒபதியா", "யோகனான்", "யொசிபியா"], "answer": "செக்கனியா" },
],	
"12-08":[	
	{ "question": "'_____ குமாரனாகிய நெகேமியாவின் நடபடிகள்' என்று நெகேமியாவின் புத்தகம் துவங்குகிறது.", "options": ["செயல்த்தியேலின்", "அகலியாவின்", "யோத்சதாக்கின்", "செப்பனியாவின்", "ரேகாபின்"], "answer": "அகலியாவின்" },
	{ "question": "'நீங்கள் என் கட்டளையை மீறினால் _____' என்று கர்த்தர் மோசேக்கு கட்டளையிட்டிருந்தார்.", "options": ["சிதறடிப்பேன்", "கொன்றுபோடுவேன்", "சிங்கங்களை அனுப்புவேன்", "கொடிய வாதையால் வாதிப்பேன்", "பஞ்சத்தை வரப்பண்ணுவேன்"], "answer": "சிதறடிப்பேன்" },
	{ "question": "வனத்துக்காவலாளன் பெயர் என்ன?", "options": ["சல்லூம்", "ஆனதோத்", "ஆசாப்", "அதொனிகாம்", "சன்பல்லாத்து"], "answer": "ஆசாப்" },
	{ "question": "மீன் வாசலலைக் கட்டியவர்கள் யார்?", "options": ["எரிகோவின் மனுஷர்", "அசெனாவின் குமாரர்", "ஆசாரியர்கள்", "கிபியோன் மிஸ்பா ஊரார்", "நிதனீமியரைச் சேர்ந்த மனிதர்"], "answer": "அசெனாவின் குமாரர்" },
	{ "question": "அலங்கத்தை வெகு ஜாக்கிரதையோடே பழுது பார்த்துக் கட்டினவன் பெயர் என்ன?", "options": ["மெரெமோத்", "பாபாயி", "எலியாசீப்", "அசரியா", "பாரூக்"], "answer": "பாரூக்" },
],	
"12-09":[	
	{ "question": "சரியா? தவறா? 'அலங்கம் கட்டக் கூடாதபடிக்கு கட்டுப்பாடு பண்ணின பகைஞரின் ஆலோசனைகளை தேவன் அபத்தமாக்கினார்' என்று நெகேமியா சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "'பத்து நாளைக்கு ஒருதரம் _____ செலவழிந்தது' என்று நெகேமியா குறிப்பிடுகிறார்.", "options": ["தண்ணீர்", "எண்ணெய்", "இறைச்சி", "தானியங்கள்", "திராட்சரசம்"], "answer": "திராட்சரசம்" },
	{ "question": "நெகேமியாவுக்கு பயம் உண்டாக்கப் பார்த்த தீர்க்கதரிசியானவள் பெயர் என்ன?", "options": ["உல்தாள்", "அன்னாள்", "நொவதியாள்", "தெபோராள்", "அத்தாள்"], "answer": "நொவதியாள்" },
	{ "question": "அலங்கம் எத்தனை நாட்களுக்குள்ளாக கட்டப்பட்டது?", "options": ["65", "48", "52", "68", "45"], "answer": "52" },
	{ "question": "இவர்களில் 'அரபியன்' என்று குறிப்பிடப்படுபவர் யார்?", "options": ["தெலாயா", "சன்பல்லாத்து", "கேஷேம்", "இத்தோ", "ஆராகு"], "answer": "கேஷேம்" },
],	
"12-10":[	
	{ "question": "தேவனுக்கு பயந்த அரமனைத்தலைவன் யார்?", "options": ["ஆனானி", "யோகனான்", "அனனியா", "பானா", "செபத்தியா"], "answer": "அனனியா" },
	{ "question": "'அநேகரைப் பார்க்கிலும் உண்மையுள்ளவன்' என்று நெகேமியா யாரைக் குறிப்பிடுகிறார்?", "options": ["மொர்தெகாய்", "அனனியா", "யெசுவா", "ராமியா", "நகமானி"], "answer": "அனனியா" },
	{ "question": "நியாயபிரமாணத்தின் வார்த்தைகளைக் கேட்டபோது ஜனங்கள் என்ன செய்தார்கள்?", "options": ["அழுதார்கள்", "ஆர்ப்பரித்தார்கள்", "ஆணையிட்டுக் கொண்டார்கள்", "கோபமடைந்தார்கள்", "புழுதியைப் போட்டுக்கொண்டார்கள்"], "answer": "அழுதார்கள்" },
	{ "question": "யோசுவாவின் நாட்கள் முதல் இஸ்ரவேல் புத்திரர்கள் அனுசரிக்காமல் இருந்தது எது?", "options": ["பலி செலுத்துதல்", "சபைகூடி வருதல்", "கூடாரப் பண்டிகை", "சபை சுத்திகரிப்பு", "பஸ்கா பண்டிகை"], "answer": "கூடாரப் பண்டிகை" },
	{ "question": "கடலின் நடுவாகக் கால்நனையாமல் நடந்தவர்கள் யார்?", "options": ["இஸ்ரவேலர்", "கானானியர்", "எகிப்தியர்", "பாபிலோனியர்", "மீதியானியர்"], "answer": "இஸ்ரவேலர்" },
],	
"12-11":[	
	{ "question": "எந்த வருஷத்தை 'விடுதலையின் வருஷமாக்கி கடன்களை விட்டுவிடுவோம்' என்றார்கள்?", "options": ["ஆறாம்", "ஓன்பதாம்", "ஏழாம்", "ஐந்தாம்", "பன்னிரண்டாம்"], "answer": "ஏழாம்" },
	{ "question": "லேவியர் தசமபாகம் சேர்க்கும்போது _____ குமாரனாகிய ஒரு ஆசாரியன் லேவியரோடு கூட இருக்கவேண்டும் என்று திட்டம் பண்ணினார்கள்?", "options": ["சாமுவேலின்", "யோசுவாவின்", "ஆரோனின்", "மோசேயின்", "எஸ்றாவின்"], "answer": "ஆரோனின்" },
	{ "question": "'ஜனத்தில் பத்து பேரில் ஒருவர் _____ இருக்கவேண்டும்' என்று சீட்டு போட்டார்கள்.", "options": ["யுத்த வீரனாய்", "எருசலேமில்", "மற்ற பட்டணத்தில்", "தலைவனாய்", "இரண்டாம் வகுப்பில்"], "answer": "எருசலேமில்" },
	{ "question": "கப்பாய், சல்லாய் என்பவர்கள் யார்?", "options": ["நிதனீமியர்கள்", "யூதா புத்திரர்", "சாலொமோனின் வேலைக்காரரின் புத்திரர்", "பென்யமீன் புத்திரர்", "ஆசாரியர்கள்"], "answer": "பென்யமீன் புத்திரர்" },
	{ "question": "'அன்றாடகப்படி' யாருக்கு கொடுக்க வேண்டும் என்று ராஜாவினால் கட்டளை இடப்பட்டு இருந்தது?", "options": ["வாசல் காவலர்கள்", "பாடகர்கள்", "நிதனீமியர்", "தீர்க்கதரிசிகள்", "வேதபாரகர்கள்"], "answer": "பாடகர்கள்" },
],	
"12-12":[	
	{ "question": "மிலாலாய், கிலாலாய் என்பவர்கள் யார்?", "options": ["பூரிகைகளை பிடித்த ஆசாரியர்கள்", "பொக்கிஷ அறை காவலாளர்கள்", "தாவீதின் கீதவாத்தியத்தை வாசிக்கிறவர்கள்", "துதிசெய்தலை விசாரித்தவர்கள்", "சுத்திகரிப்பின் காவலை காத்தவர்கள்"], "answer": "தாவீதின் கீதவாத்தியத்தை வாசிக்கிறவர்கள்" },
	{ "question": "யாருடைய வீட்டின் தட்டு முட்டுக்களை எல்லாம் வெளியே எறிந்து விட்டதாக நெகேமியா குறிப்பிடுகிறார்?", "options": ["கேஷேம்", "பாரூக்", "தொபியா", "நெதனெயேல்", "அசரயேல்"], "answer": "தொபியா" },
	{ "question": "மறுஜாதியான ஸ்திரீயினிமித்தம் பாவம் செய்ததாக நெகேமியா யாரைக் குறிப்பிடுகிறார்?", "options": ["ஆபிரகாம்", "மோசே", "தாவீது", "சாலொமோன்", "ஆரோன்"], "answer": "சாலொமோன்" },
	{ "question": "சரியா? தவறா? சில யூதர்களின் பிள்ளைகள் பேசின பாஷையில் பாதி அஸ்தோத் பாஷை இருந்ததாக நெகேமியா குறிப்பிடுகிறார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "தொபியாவோடு சம்மந்தம் கலந்த பிரதான ஆசாரியன் பெயர் என்ன?", "options": ["இல்க்கியா", "யெதாயா", "மெரேமோத்", "செராயா", "எலியாசீப்"], "answer": "எலியாசீப்" },
],	
"12-13":[	
	{ "question": "எஸ்தரின் புத்தகம் _____ ராஜா அரசாண்டபோது சம்பவித்ததை உள்ளடக்கியது.", "options": ["அர்தசஷ்டா", "தரியு", "கோரேஸ்", "அகாஸ்வேரு", "நேபுகாத்நேச்சார்"], "answer": "அகாஸ்வேரு" },
	{ "question": "ராஜஸ்திரீயாகிய வஸ்தி யாருக்கு விருந்து செய்தாள்?", "options": ["ஊழியர்களுக்கு", "பிரதானிகளுக்கு", "ஸ்திரீகளுக்கு", "பண்டிதர்களுக்கு", "நியாய சாஸ்திரிகளுக்கு"], "answer": "ஸ்திரீகளுக்கு" },
	{ "question": "மொர்தெகாய் என்பவன் யார்?", "options": ["ஆலோசனைக்காரன்", "பாபிலோனியன்", "சிறைபிடிக்கப்பட்டவன்", "ஸ்திரீகளின் காவல் பிரதானி", "தேறின வேதபாரகன்"], "answer": "சிறைபிடிக்கப்பட்டவன்" },
	{ "question": "எஸ்தரின் மறுபெயர் என்ன?", "options": ["அக்சாள்", "அகோலிபாமாள்", "அத்தாலியாள்", "அத்சாள்", "வஸ்தி"], "answer": "அத்சாள்" },
	{ "question": "முதல் மாதத்தின் பெயர் என்ன?", "options": ["ஆதார்", "நிசான்", "ஆபிப்", "பூல்", "எலூல்"], "answer": "நிசான்" },
],	
"12-14":[	
	{ "question": "ராஜாவுக்கு நித்திரை வராதபடியால் அந்த ராத்திரியில் என்ன வாசிக்கப்பட்டது?", "options": ["ஏசாயாவின் ஆகமம்", "நடபடி புஸ்தகம்", "மோசேயின் நியாயபிரமாணம்", "ராஜாக்களின் புஸ்தகம்", "தானியேலின் புஸ்தகம்"], "answer": "நடபடி புஸ்தகம்" },
	{ "question": "யூதகுலத்துக்கு சத்துருவும் பகைஞனுமாய் இருந்தது யார்?", "options": ["அகாஸ்வேரு", "அற்பேனா", "வஸ்தி", "ஆமான்", "மெகுமான்"], "answer": "ஆமான்" },
	{ "question": "ஆமானின் வீடு யாருக்கு கொடுக்கப்பட்டது?", "options": ["எஸ்தருக்கு", "அவன் மனைவிக்கு", "அவன் குமாரர்களுக்கு", "வஸ்திக்கு", "மொர்தெகாய்க்கு"], "answer": "எஸ்தருக்கு" },
	{ "question": "சீவான் மாதம் என்பது _____ மாதம் ஆகும்.", "options": ["மூன்றாம்", "ஐந்தாம்", "பன்னிரண்டாம்", "ஏழாம்", "பத்தாம்"], "answer": "மூன்றாம்" },
	{ "question": "எதனால் சூசான் நகரம் ஆர்ப்பரித்து மகிழ்ந்தது?", "options": ["எஸ்தர் ராஜாத்தி ஆக்கப்பட்டதால்", "யூதர் தங்கள் பகைஞரை சரிகட்டியதால்", "யூதர் சிறையிருப்பினின்று விடுதலை ஆனதால்", "குடியிருக்க நல்ல தேசம் கிடைத்ததால்", "தேவாலயம் பிரதிஷ்டை பண்ணப்பட்டதால்"], "answer": "யூதர் தங்கள் பகைஞரை சரிகட்டியதால்" },
],	
"12-15":[	
	{ "question": "யோபு எந்த தேசத்தில் இருந்தான்?", "options": ["சிநெயார்", "ஊத்ஸ்", "நோத்", "மீதியான்", "கீலேயாத்"], "answer": "ஊத்ஸ்" },
	{ "question": "'பூமி எங்கும் உலாவி அதில் சுற்றித் திரிந்து வருகிறேன்' என்று சொன்னது யார்?", "options": ["காபிரியேல் தூதன்", "தேவ புத்திரர்", "யோபு", "யோபுவின் மனைவி", "சாத்தான்"], "answer": "சாத்தான் " },
	{ "question": "தலையில் புழுதியைத் தூற்றிக்கொண்டது யார்?", "options": ["யோபுவின் சிநேகிதர்கள்", "யோபுவின் வேலைக்காரர்கள்", "யோபுவின் மனைவி", "யோபு", "யோபுவின் குமாரர்கள்"], "answer": "யோபுவின் சிநேகிதர்கள்" },
	{ "question": "'தேவன் கையில் நன்மையைப் பெற்ற நாம் தீமையைப் பெற வேண்டாமோ' என்று சொன்னது யார்?", "options": ["யோபுவின் மனைவி", "யோபுவின் சிநேகிதர்", "யோபு", "யோபுவின் வேலைக்காரர்கள்", "யோபுவின் குமாரர்கள்"], "answer": "யோபு" },
	{ "question": "இரையில்லாமல் மாண்டு போகும் - எது?", "options": ["லிவியாதான்", "காண்டாமிருகம்", "ஆடும்மாடும்", "கரடியும் ஓனாயும்", "கிழச்சிங்கம்"], "answer": "கிழச்சிங்கம்" },
],	
"12-16":[	
	{ "question": "'ஆராய்ந்து முடியாத பெரிய காரிங்களையும் எண்ணிமுடியாத அதிசயங்களையும் அவர் செய்கிறார்' இந்த வசனத்தின் இருப்பிடம் எது?", "options": ["யோபு 5:20", "யோபு 5:9", "யோபு 5:5", "யோபு 5:27", "யோபு 5:15"], "answer": "யோபு 5:9" },
	{ "question": "'என் உயிரைக்குடிக்கிறது' என்று எதைக்குறித்து யோபு சொன்னார்?", "options": ["கர்த்தருடைய அம்புகள்", "சிநேகிதரின் வார்த்தைகள்", "தன் நோவு", "குளிர்கால பனிக்கட்டி", "உதாசீனங்கள்"], "answer": "கர்த்தருடைய அம்புகள்" },
	{ "question": "யார் தனக்கு படுகுழியை வெட்டுவதாக யோபு சொன்னார்?", "options": ["மனைவி", "உறவினர்கள்", "வேலையாட்கள்", "சிநேகிதர்கள்", "அண்டை வீட்டார்"], "answer": "சிநேகிதர்கள்" },
	{ "question": "தன் பிராணன் எதைப்போல் இருக்கிறது என்று யோபு சொன்னார்?", "options": ["மேகம்", "மரம்", "தண்ணீர்", "காற்று", "மழை"], "answer": "காற்று" },
	{ "question": "சரியா? தவறா? தேவன் உத்தமனை வெறுக்கிறதுமில்லை, பொல்லாதவர்களுக்குக் கைக்கொடுக்கிறதுமில்லை என்று பில்தாத் கூறினார்", "options": ["சரி", "தவறு"], "answer": "சரி" },
],	
"12-17":[	
	{ "question": "'ஆராய்ந்து முடியாத பெரிய காரியங்களையும், எண்ணிமுடியாத அதிசயங்களையும் அவர் செய்கிறார்' இந்த வசனத்தின் இருப்பிடம் எது?", "options": ["யோபு 9:1", "யோபு 9:10", "யோபு 9:19", "யோபு 9:24", "யோபு 9:32"], "answer": "யோபு 9:10" },
	{ "question": "'நான் _____ அல்ல என்பது உமக்குத் தெரியும்' என்று யோபு சொன்னார்.", "options": ["நீதிமான்", "உத்தமன்", "பரியாசக்காரன்", "துன்மார்க்கன்", "சன்மார்க்கன்"], "answer": "துன்மார்க்கன்" },
	{ "question": "'வாய்ச்சாலகன் _____ விளங்குவானோ?' என்று சொல்லப்பட்டுள்ளது.", "options": ["துன்மார்க்கனாய்", "குற்றவாளியாய்", "நீதிமானாய்", "வீரனாய்", "துப்புரவுள்ளவனாய்"], "answer": "நீதிமானாய்" },
	{ "question": "யாருடைய கூடாரங்களில் செல்வமுண்டு என்று யோபு சொன்னார்?", "options": ["கள்ளர்", "நீதிமான்", "மோசம்போகிறவன்", "சோம்பேறி", "ஆகடியம் பண்ணுகிறவன்"], "answer": "கள்ளர்" },
	{ "question": "'உங்கள் மேட்டிமைகள் _____ சமானம்' என்று யோபு சொன்னார்.", "options": ["சேற்றுக்கு", "சாம்பலுக்கு", "தூசுக்கு", "மண்ணுக்கு", "குப்பைக்கு"], "answer": "சேற்றுக்கு" },
],	
"12-18":[	
	{ "question": "தோமானியன் யார்?", "options": ["பில்தாது", "யோபு", "சோப்பார்", "எலிப்பாஸ்", "நகசோன்"], "answer": "எலிப்பாஸ்" },
	{ "question": "சரியா? தவறா? பரிதானம் வாங்கினவர்களின் கூடாரங்களை அக்கினி பட்சிக்கும் என்று எலிப்பாஸ் சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "தேவன் தன்னை யார் வசமாக ஒப்புவித்ததாக யோபு சொன்னார்?", "options": ["கள்ளர்", "தீழ்ப்பானவன்", "அநியாயக்காரன்", "நியாயம் விசாரிப்பவர்", "உக்கிராணக்காரன்"], "answer": "அநியாயக்காரன்" },
	{ "question": "என் சிநேகிதர் என்னை _____ என்று யோபு சொன்னார்.", "options": ["பயமுறுத்துகிறார்கள்", "அற்றுபோகப்பண்ணுகிறார்கள்!", "பரியாசம் பண்ண வொட்டாதிரும்!", "வாரி தூற்றுகிறார்கள்!", "பரியாசம் பண்ணுகிறார்கள்"], "answer": "பரியாசம் பண்ணுகிறார்கள்" },
	{ "question": "'புத்திமான்களாயிருங்கள்' என்று சொன்னது யார்?", "options": ["சோப்பார்", "யோபு", "பில்தாத்", "எலிபாஸ்", "தோமானியன்"], "answer": "பில்தாத்" },
],	
"12-19":[	
	{ "question": "துன்மார்க்கனின் அக்கிரமத்தை எது வெளிப்படுத்தும்?", "options": ["சமுத்திரம்", "வீங்கிய வயிறு", "வியாகுலம்", "வானம்", "போஜனம்"], "answer": "வானம்" },
	{ "question": "சரியா? தவறா? 'நீதிமான் தான் பிரயாசப்பட்டு தேடினதை அவன் விழுங்காமல் திரும்பக்கொடுப்பான்' என்று சோப்பார் சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
	{ "question": "சரியா? தவறா? 'துன்மார்க்கன் ஆபத்துநாளுக்கென்று வைக்கப்படுகிறான். அவன் கோபாக்கினையின் நாளுக்கென்று கொண்டுவரப்படுகிறான்' என்று யோபு சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "'அவர் என்னைச் சோதித்தபின் நான் _____ விளங்குவேன்' என்று யோபு சொன்னார்.", "options": ["நீதிமானாக", "பொன்னாக", "சுத்தமுள்ளவனாக", "வைரமாக", "பிரியமுள்ளவனாக"], "answer": "பொன்னாக" },
	{ "question": "' _____ விட்டு நான் பின்வாங்குவதில்லை' என்று யோபு சொன்னார்.", "options": ["விசுவாசத்தை", "வழிகளை", "மனசாட்சியை", "கற்பனைகளை", "ஆலோசனைகளை"], "answer": "கற்பனைகளை" },
],	
"12-20":[	
	{ "question": "பட்டமரத்தைப்போல முறிந்து விழும் எது?", "options": ["தரிசனம்", "தேவபக்தி", "அக்கிரமம்", "ஞானம்", "விசுவாசம்"], "answer": "அக்கிரமம்" },
	{ "question": "ஸ்திரீயினிடத்தில் பிறந்தவன் _____ எப்படி? என்று பில்தாத் சொன்னார்.", "options": ["சந்தோஷமாய் இருப்பது", "சஞ்சலமில்லாமலிருப்பது", "ஆரோக்கியமாயிருப்பது", "ஆயுள் நீண்டவனாயிருப்பது", "சுத்தமாயிருப்பது"], "answer": "சுத்தமாயிருப்பது" },
	{ "question": "சரியா? தவறா? 'நீங்கள் பேசுகிறது நீதியென்று நான் ஒத்துக்கொள்வது எனக்கு தூரமாய் இருப்பதாக' என்று யோபு சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "'முத்துக்களைப் பார்க்கிலும் _____ விலை உயர்ந்தது' என்று யோபு சொன்னார்.", "options": ["பரிசுத்தம்", "உத்தமம்", "ஞானம்", "ஓப்பீர் தங்கம்", "இந்திரநீலம்"], "answer": "ஞானம்" },
	{ "question": "சரியா? தவறா? நான் குருடனுக்கு குருடனும் சப்பாணிக்கு சப்பாணியுமாய் இருந்தேன் என்று யோபு சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
],	
"12-21":[	
	{ "question": "எது தன்மேல் திரும்பி வருகிறது என்று யோபு சொன்னார்?", "options": ["வியாகுலங்கள்", "உபத்திரவத்தின் நாட்கள்", "பயங்கரங்கள்", "சதி ஆலோசனைகள்", "சுகவாழ்வு"], "answer": "பயங்கரங்கள்" },
	{ "question": "எது மேகத்தைப்போல கடந்துபோனதாக யோபு சொன்னார்?", "options": ["இளைப்பாறுதல்", "ஆபத்து", "சுகவாழ்வு", "உபத்திரவத்தின் நாட்கள்", "இரட்சிப்பு"], "answer": "சுகவாழ்வு" },
	{ "question": "பூசியன் யார்?", "options": ["எலிப்பாஸ்", "சோப்பார்", "எலிகூ", "பில்தாது", "யோபு"], "answer": "எலிகூ" },
	{ "question": "'இதோ என் உள்ளம் _____' என்று எலிகூ சொன்னார்.", "options": ["திறக்கப்பட்டிருக்கிறது", "துயரப்பட்டிருக்கிறது", "நிறையப்பட்டிருக்கிறது", "அடைக்கப்பட்டிருக்கிறது", "காயப்பட்டிருக்கிறது"], "answer": "அடைக்கப்பட்டிருக்கிறது" },
	{ "question": "சரியா? தவறா? 'நான் அறிந்ததை உன் உதடுகள் சுத்தமாய் வசனிக்கும்' என்று எலிகூ சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
],	
"12-22":[	
	{ "question": "'மகா நீதிபரரை குற்றப்படுத்துவீரோ' யார் யாரிடம் கூறியது?", "options": ["யோபு, எலிகூவிடம்", "எலிப்பாஸ், எலிகூவிடம்", "யோபு, எலிப்பாசிடம்", "பில்தாது, யோபுவிடம்", "எலிகூ, யோபுவிடம்"], "answer": "எலிகூ, யோபுவிடம்" },
	{ "question": "சரியா? தவறா? 'அக்கிரமம் தேவனுக்கும் அநீதி சர்வ வல்லவருக்கும் தூரமாயிருக்கிறது' என்று எலிகூ சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "'பூமியின் மிருகங்களைப் பார்க்கிலும் எங்களை _____ ஆக்கினீர்' என்று எலிகூ சொன்னார்.", "options": ["புத்திமான்களாய்", "சௌந்தர்யமுள்ளவர்களாய்", "அருவருப்புள்ளவர்களாய்", "விஷேசித்தவர்களாய்", "இரக்கமுள்ளவர்களாய்"], "answer": "புத்திமான்களாய்" },
	{ "question": "'மெய்யாகவே என் வார்த்தைகள் பொய்யற்றிருக்கும்' இதைச் சொன்னது யார்?", "options": ["கர்த்தர்", "யோபு", "எலிகூ", "பில்தாது", "சோப்பார்"], "answer": "எலிகூ" },
	{ "question": "'தெற்கே இருந்து _____ வரும்' என்று எலிகூ சொன்னார்.", "options": ["ஜெயம்", "வெள்ளம்", "தென்றல்", "பொன்மயமான காந்தி", "சூறாவளி"], "answer": "சூறாவளி" },
],	
"12-23":[	
	{ "question": "பட்டணத்தின் இரைச்சலை அலட்சியம் பண்ணும் - எது?", "options": ["குதிரை", "வெட்டுக்கிளி", "காட்டுக்கழுதை", "லிவியாதான்", "வரையாடு"], "answer": "காட்டுக்கழுதை" },
	{ "question": "மாட்டைப்போல் புல்லைத் திண்ணும் - எது?", "options": ["லிவியாதான்", "காட்டுக்கழுதை", "குதிரை", "காண்டாமிருகம்", "பிகெமோத்"], "answer": "பிகெமோத்" },
	{ "question": "'தேவரீர் சகலத்தையும் செய்ய வல்லவர்; நீர் செய்ய நினைத்தது தடைபடாது' இந்த வசனத்தின் இருப்பிடம் எது?", "options": ["யோபு 42:6", "யோபு 42:9", "யோபு 42:13", "யோபு 42:17", "யோபு 42:2"], "answer": "யோபு 42:2" },
	{ "question": "'உன் மேலும் உன் சிநேகிதர் மேலும் எனக்கு கோபம் மூளுகிறது' என்று கர்த்தர் யாரிடம் சொன்னார்?", "options": ["எலிகூவிடம்", "பில்தாதிடம்", "யோபுவிடம்", "சோப்பாரிடம்", "எலிப்பாசிடம்"], "answer": "எலிப்பாசிடம்" },
	{ "question": "யோபுவுக்கு _____ குமாரரும் _____ குமாரத்திகளும் பிறந்தார்கள்.", "options": ["பத்து, எட்டு", "ஐந்து, மூன்று", "ஏழு, மூன்று", "எட்டு, ஐந்து", "நான்கு, மூன்று"], "answer": "ஏழு, மூன்று" },
],	
"12-24":[	
	{ "question": "நீதிமான்களின் சபையில் யார் நிலைநிற்பதில்லை?", "options": ["பரியாசக்காரர்கள்", "பாவிகள்", "பரதேசிகள்", "பயந்திருக்கிறவர்கள்", "மதுபான பிரியர்கள்"], "answer": "பாவிகள்" },
	{ "question": "சரியா? தவறா? துன்மார்க்கருடைய ஆலோசனையில் நடவாமல், இரவும் பகலும் அவருடைய வேதத்தில் தியானமாயிருக்கிற மனுஷன் பாக்கியவான்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "நீங்கள் கோபம் கொண்டாலும் _____ .", "options": ["தாழ்மையாய் இருங்கள்", "பாவம் செய்யாதிருங்கள்", "சந்தோஷமாயிருங்கள்", "எரிச்சலடையாதிருங்கள்", "அமைதலாய் இருங்கள்"], "answer": "பாவம் செய்யாதிருங்கள்" },
	{ "question": "யார் கர்த்தருடைய கண்களுக்கு முன்பாக நிலைநிற்க மாட்டார்கள் என்று தாவீது குறிப்பிடுகிறார்?", "options": ["துன்மார்க்கர்", "வீம்புக்காரர்", "பொய்யன்", "மாறுபாடானவன்", "ஞானவான்"], "answer": "வீம்புக்காரர்" },
	{ "question": "தீவினையை கர்ப்பந்தரித்து பொய்யைப் பெறுபவன் யார்?", "options": ["நீதிமான்", "ஞானவான்", "பாவி", "ஐசுவரியவான்", "சன்மார்க்கன்"], "answer": "பாவி" },
],	
"12-25":[	
	{ "question": "அம்புகளை நாணிலே தொடுப்பவர்கள் யார்?", "options": ["ஞானிகள்", "பகைஞர்", "பலவான்கள்", "துன்மார்க்கர்", "வாலிபர்"], "answer": "துன்மார்க்கர்" },
	{ "question": "'கர்த்தாவே _____ அற்றுப்போகிறான்' என்று தாவீது சொன்னார்.", "options": ["சக்தியுள்ளவன்", "புத்தியுள்ளவன்", "பக்தியுள்ளவன்", "பரியாசக்காரன்", "துன்மார்க்கன்"], "answer": "பக்தியுள்ளவன்" },
	{ "question": "சரியா? தவறா? கர்த்தர் சிறுமைப்பட்டவனுக்கு அடைக்கலமாய் இருக்கிறார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? கர்த்தருடைய வலதுபாரிசத்தில் நித்திய பேரின்பம் உண்டு.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "நான் விழிக்கும்போது உம்முடைய _____ திருப்தியாவேன்.", "options": ["சாயலால்", "சம்பூரணத்தினால்", "கிருபையினால்", "சமாதானத்தினால்", "உடன்படிக்கையினால்"], "answer": "சாயலால்" },
],	
"12-26":[	
	{ "question": "சரியா? தவறா? கர்த்தருடைய கற்பனை தூய்மையும் கண்களை தெளிவிக்கிறதுமாய் இருக்கிறது.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? கர்த்தர் தாம் அபிஷேகம்பண்ணினவரை இரட்சிக்கிறார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "என் ஜீவனுள்ள நாளெல்லாம் _____ என்னைத் தொடரும்.", "options": ["மேட்டிமையும் கனமும்", "பாவமும் சாபமும்", "சஞ்சலமும் தவிப்பும்", "நன்மையும் கிருபையும்", "கவலையும் கண்ணீரும்"], "answer": "நன்மையும் கிருபையும்" },
	{ "question": "நான் மரண இருளின் பள்ளத்தாக்கிலே நடந்தாலும் _____ .", "options": ["என்னோடு கூட வருகிறீர்", "பொல்லாப்புக்கு பயப்படேன்", "நீர் தப்புவித்து இரட்சிக்கிறீர்", "என்னை சுகமாய் தங்கப்பண்ணுகிறீர்", "என் முன்பாக செல்கிறீர்"], "answer": "பொல்லாப்புக்கு பயப்படேன்" },
	{ "question": "கர்த்தர் யாரை நியாயத்திலே நடத்துவார்?", "options": ["கொடுமையுள்ளவனை", "அக்கிரமக்காரனை", "அநீதியுள்ளவனை", "சாந்தகுணமுள்ளவனை", "மாறுபாடான இருதயமுள்ளவனை"], "answer": "சாந்தகுணமுள்ளவனை" },
],	
"12-27":[	
	{ "question": "கர்த்தர் _____ வனாந்தரத்தை அதிரப்பண்ணுகிறார்.", "options": ["பாரான்", "பெயர்செபா", "காதேஸ்", "சீனாய்", "சீன்"], "answer": "காதேஸ்" },
	{ "question": "சரியா? தவறா? கர்த்தருடைய கோபம் ஒரு நிமிஷம். அவருடைய தயவோ நீடிய வாழ்வு.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? 'என் காலங்கள் கர்த்தருடைய கரத்திலிருக்கிறது' என்று தாவீது சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? எவனுடைய மீறுதல் மன்னிக்கப்பட்டதோ, எவனுடைய பாவம் மூடப்பட்டதோ, அவன் பாக்கியவான்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? கர்த்தர் தமக்குச் சுதந்தரமாகத் தெரிந்துகொண்ட ஜனம் பாக்கியமுள்ளது.", "options": ["சரி", "தவறு"], "answer": "சரி" },
],	
"12-28":[	
	{ "question": "சரியா? தவறா? 'என் நாவு உமது நீதியையும், நாள்முழுதும் உமது துதியையும் சொல்லிக்கொண்டிருக்கும்' என்று தாவீது சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "'பச்சை மரத்தைப்போல் தழைத்தவன்' என்று சொல்லப்படுபவன் யார்?", "options": ["புத்திமான்", "துன்மார்க்கன்", "வாலவயதுள்ளவன்", "பிராண சிநேகிதன்", "முதிர்வயதுள்ளவன்"], "answer": "துன்மார்க்கன்" },
	{ "question": "சரியா? தவறா? நீதிமான்களுடைய புயங்கள் முறியும்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
	{ "question": "சரியா? தவறா? நான் தீமையை பின்பற்றுகிறபடியால் தீமை செய்கிறவர்கள் என்னை விரோதிக்கிறார்கள் என்று தாவீது சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "தவறு" },
	{ "question": "'இல்லாததுபோலிருக்கிறது' என்று தாவீது எதனைக் குறிப்பிடுகிறார்?", "options": ["ஆரோக்கியம்", "ஆயுசு", "ஆஸ்தி", "ஆலயம்", "ஆகாரம்"], "answer": "ஆயுசு" },
],	
"12-29":[	
	{ "question": "சரியா? தவறா? 'கர்த்தரையே தன் நம்பிக்கையாக வைக்கிற மனுஷன் பாக்கியவான்' என்று தாவீது சொன்னார்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சிறுமைபட்டவன் மேல் சிந்தையுள்ளவன் _____ .", "options": ["பாக்கியவான்", "அழிந்துபோவான்", "பரிசுத்தவான்", "வீட்டெஜமான்", "சொஸ்தமாவான்"], "answer": "பாக்கியவான்" },
	{ "question": "'எழுத்தாணி' என்று குறிப்பிடப்படுவது எது?", "options": ["காது", "கை", "இருதயம்", "வாய்", "நாவு"], "answer": "நாவு" },
	{ "question": "சரியா? தவறா? தேவன் நமக்கு அடைக்கலமும் பெலனும், ஆபத்துக்காலத்தில் அநுகூலமான துணையுமானவர்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? தேவன் பூமி அனைத்திற்கும் ராஜா.", "options": ["சரி", "தவறு"], "answer": "சரி" },
],	
"12-30":[	
	{ "question": "சரியா? தவறா? ஸ்தோத்திர பலியிடுகிறவன் கர்த்தரை மகிமைப்படுத்துகிறான்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "சரியா? தவறா? பூமியும் அதின் நிறைவும் கர்த்தருடையவைகள்.", "options": ["சரி", "தவறு"], "answer": "சரி" },
	{ "question": "தேவனுக்கேற்கும் பலிகளாக தாவீது குறிப்பிடுவது எது?", "options": ["தகனபலி", "நொறுங்குண்ட ஆவி", "சர்வாங்க தகனபலி", "போஜனபலி", "சமாதானபலி"], "answer": "நொறுங்குண்ட ஆவி" },
	{ "question": "'பச்சையான ஒலிவமரம்' என்று தாவீது யாரைக் குறிப்பிடுகிறார்?", "options": ["தன்னை", "கர்த்தரை", "ஆசாரியர்களை", "பலவான்களை", "தன் குமாரர்களை"], "answer": "தன்னை" },
	{ "question": "_____ மேல் உன் பாரத்தை வைத்துவிடு.", "options": ["சாத்தான்", "ஆசாரியன்", "கர்த்தர்", "தலையின்", "தோள்களின்"], "answer": "கர்த்தர்" },
],
"12-31":[	
	{"question":"யாருடைய நாட்களில் உசியா தேவனைத் தேட மனதிணங்கினான்?","options": ["செமாயா","அசரியா","சகரியா","மாசேயா","அனனியா"],"answer":"சகரியா" },
	{"question":"'வெள்ளாண்மைப் பிரியன்' என்று குறிப்பிடப்படுபவர் யார்?","options": ["அமத்சியா","யோவாஸ்","மனாசே","உசியா","அகசியா"],"answer":"உசியா" },
	{"question":"உசியாவின் ஸ்தானத்தில் ராஜாவானவன் யார்?","options": ["யோவாஸ்","யோதாம்","சிம்ரி","உம்ரி","ஏலா"],"answer":"யோதாம்" },
	{"question":"யோதாமின் ஸ்தானத்தில் ராஜாவானவன் யார்?","options": ["எசேக்கியா","ஆகாஸ்","ஆசகேல்","சிதேக்கியா","மனாசே"],"answer":"ஆகாஸ்" },
	{"question":"'பேரீச்சமரங்களின் பட்டணம்' என்று அழைக்கப்படும் பட்டணம் எது?","options": ["எப்ரோன்","பெத்ஷிமேஸ்","தமஸ்கு","எரிகோ","எஸ்போன்"],"answer":"எரிகோ" },
]

};

function formatDate(date) {
    const options = { year: 'numeric', month: 'long', day: 'numeric' };
    const day = date.getDate(); // Get the day
    const month = date.toLocaleString('en-US', { month: 'long' });
    const year = date.getFullYear(); // Get the year
    return `${day} ${month} ${year}`; // Construct the desired format
}

function formatDateToMMDD(date) {
    const month = (date.getMonth() + 1).toString().padStart(2, '0'); // getMonth() returns 0-11
    const day = date.getDate().toString().padStart(2, '0');
    return `${month}-${day}`;
}

function selectQuestionsForToday() {
    const today = new Date();
    //today.setHours(today.getHours() + 24);// to test future quiz
    const currentDateString = formatDateToMMDD(today); // Format MM-DD
    if (questions[currentDateString]) { // Check if questions exist for today
        quizState.selectedQuestions = questions[currentDateString]; // Assign selected questions
        shuffleQuestionsAndOptions(quizState.selectedQuestions); // Shuffle questions and options
        document.getElementById('date').innerText = formatDate(today); // Display formatted date
        displayQuestion(); // Show the first question
    } else { 
        alert('No questions available for today.'); 
        quizState.selectedQuestions = []; 
        return; 
    }
}

function cleanString(str) {
    return str.replace(/\s+/g, ' ').trim();
}

function cleanQuestionData(data) {
    data.question = cleanString(data.question).trim();
    data.options = data.options.map(option => cleanString(option).trim());
    data.answer = cleanString(data.answer).trim();
    return data;
}    

function displayQuestion() {
    const questionContainer = document.getElementById('questionContainer');
    const nextBtn = document.getElementById('nextBtn');
    const showResultBtn = document.getElementById('showResultBtn');
    const feedbackContainer = document.getElementById('feedbackContainer');
    
    // Clear previous question and feedback
    questionContainer.innerHTML = '';
    document.getElementById('feedback').classList.add('hidden');
    document.getElementById('feedbackCorrect').classList.add('hidden');
    document.getElementById('feedbackWrong').classList.add('hidden');
    nextBtn.classList.add('hidden');
    showResultBtn.classList.add('hidden');

    if (quizState.currentQuestionIndex >= quizState.selectedQuestions.length) {
        // Hide feedback container
        feedbackContainer.style.display = 'none';
        
        // Quiz is complete
        questionContainer.innerHTML = `
            <h2 id="completionMessage" style="font-family:'Anek Tamil', Arial, sans-serif; line-height:1.5;font-weight:normal;">
                🙏<br/>DAILY QUIZல் <br/>பங்குபெற்றதற்கு நன்றி.<br/><br/>உங்கள் மதிப்பெண்களைத் தெரிந்துகொள்ள கீழே உள்ள பட்டனை க்ளிக் செய்யவும்.
            </h2>
        `;
        nextBtn.style.display = 'none';
        document.getElementById('muteButton').classList.add('hidden');
        showResultBtn.classList.remove('hidden');
        showResultBtn.style.display = 'block';
        return;
    }

    const uncleanQuestionData = quizState.selectedQuestions[quizState.currentQuestionIndex];
    const questionData = cleanQuestionData(uncleanQuestionData);
    questionContainer.innerHTML = `
        <div class="question">${questionData.question}</div>
        <div class="options-container">
            ${questionData.options.map((option) => `
                <button class="option" onclick="checkAnswer('${option}')">${option}</button>
            `).join('')}
        </div>
    `;
}

function checkAnswer(selectedOption) {
    selectedOption = selectedOption;
    
    const questionData = quizState.selectedQuestions[quizState.currentQuestionIndex];
    const isCorrect = selectedOption === questionData.answer;

    const options = document.querySelectorAll('.option');
    const feedbackCorrect = document.getElementById('feedbackCorrect');
    const feedbackWrong = document.getElementById('feedbackWrong');
    const nextBtn = document.getElementById('nextBtn');
    const feedbackContainer = document.getElementById('feedbackContainer');

    // Make sure feedback container is visible
    feedbackContainer.style.display = 'flex';

    // Disable all options after an answer is selected
    options.forEach(option => {
        option.disabled = true;
        if (option.innerText === selectedOption) {
            if (isCorrect) {
                option.classList.add('correct');
                feedbackCorrect.classList.remove('hidden');
                feedbackWrong.classList.add('hidden');
                quizState.score += 20;
                playSound(document.getElementById('correctSound'));
            } else {
                option.classList.add('wrong');
                feedbackWrong.classList.remove('hidden');
                feedbackCorrect.classList.add('hidden');
                quizState.score -= 10;
                playSound(document.getElementById('wrongSound'));
            }
        }
        
        // Always show the correct answer
        if (option.innerText === questionData.answer) {
            option.classList.add('correct');
        }
    });

    // Show the Next button
    nextBtn.classList.remove('hidden');
    nextBtn.style.display = 'block';
}

// Modify the Next button click handler
document.getElementById('nextBtn').addEventListener('click', () => {
    quizState.currentQuestionIndex++;
    
    if (quizState.currentQuestionIndex >= quizState.selectedQuestions.length) {
        // If this was the last question, show completion message and Result button
        const questionContainer = document.getElementById('questionContainer');
        const feedbackContainer = document.getElementById('feedbackContainer');
        const showResultBtn = document.getElementById('showResultBtn');
        
        // Hide feedback messages and Next button
        feedbackContainer.style.display = 'none';
        
        // Show completion message
        questionContainer.innerHTML = `
            <h2 id="completionMessage" style="font-family:'Anek Tamil', Arial, sans-serif; line-height:1.5;font-weight:normal;">
                🙏<br/>DAILY QUIZல் <br/>பங்குபெற்றதற்கு நன்றி.<br/><br/>உங்கள் மதிப்பெண்களைத் தெரிந்துகொள்ள கீழே உள்ள பட்டனை க்ளிக் செய்யவும்.
            </h2>
        `;
        
        // Audio toggle is not relevant once the quiz is complete
        document.getElementById('muteButton').classList.add('hidden');

        // Show Result button
        showResultBtn.classList.remove('hidden');
        showResultBtn.style.display = 'block';
    } else {
        // If not the last question, display the next question
        displayQuestion();
    }
});

document.getElementById('showResultBtn').addEventListener('click', () => {
    // Hide feedback messages
    document.getElementById('feedbackCorrect').classList.add('hidden');
    document.getElementById('feedbackWrong').classList.add('hidden');
    document.getElementById('feedback').classList.add('hidden');

    // Hide the Quiz Completed message
    const completionMessage = document.getElementById('completionMessage');
    if (completionMessage) {
        completionMessage.style.display = 'none';
    }

    const totalStars = quizState.selectedQuestions.length;
    let filledStars = Math.max(quizState.score / 20, 0);

    const resultContainer = document.getElementById('result');
    resultContainer.classList.remove('hidden');

    resultContainer.innerHTML = `
        <h4 style="font-family:'Anek Tamil', Arial, sans-serif; line-height:1.5;font-weight:normal;">நன்றி. மீண்டும் வருக.</h4>
        <h2 class="score-display">${quizState.score} / ${totalStars * 20}</h2>
        <div class="stars">
            ${Array(totalStars).fill(0).map((_, i) => 
                i < filledStars 
                    ? '<span class="star">★</span>' 
                    : '<span class="empty-star">☆</span>'
            ).join('')}
        </div>
        <div style="text-align:center;margin-top:20px;">
            <button id="retakeQuizBtn" style="
                padding: 15px 40px;
                font-size: 20px;
                background-color: #555;
                color: white;
                border: none;
                border-radius: 5px;
                cursor: pointer;">RETAKE QUIZ</button>
        </div>
    `;

    // Hide the show result button
    document.getElementById('showResultBtn').style.display = 'none';

    // Add event listener for retake quiz button
    document.getElementById('retakeQuizBtn').addEventListener('click', () => {
        // Hide feedback messages
        document.getElementById('feedbackCorrect').classList.add('hidden');
        document.getElementById('feedbackWrong').classList.add('hidden');
        document.getElementById('feedback').classList.add('hidden');
        
        // Reset quiz state
        resetQuizState();
        
        // Hide result container
        resultContainer.classList.add('hidden');
        
        // Clear question container
        document.getElementById('questionContainer').innerHTML = '';
        
        // Reset feedback container display
        const feedbackContainer = document.getElementById('feedbackContainer');
        if (feedbackContainer) {
            feedbackContainer.style.display = 'flex'; // or 'none' depending on your initial state
        }
        
        // Reset Next button
        const nextBtn = document.getElementById('nextBtn');
        nextBtn.classList.add('hidden');
        nextBtn.style.display = 'none';
        
        // Remove completion message if it exists
        const completionMessage = document.getElementById('completionMessage');
        if (completionMessage) {
            completionMessage.remove();
        }

        // Start fresh quiz
        selectQuestionsForToday();
        displayQuestion();
    });
});

document.getElementById('helpIcon').addEventListener('click', () => {
    const helpOverlay = document.getElementById('helpOverlay');
    helpOverlay.classList.add('visible');
});

document.getElementById('closeHelp').addEventListener('click', () => {
    const helpOverlay = document.getElementById('helpOverlay');
    helpOverlay.classList.remove('visible');
});

// Initialize quiz state and start the quiz
resetQuizState();
selectQuestionsForToday();


</script>
<script type="text/javascript">
      (
        function() {
          var sbSiteSecret = '47bf24cf-48b9-40e3-8200-a4858c364c7b';
          window.sitebehaviourTrackingSecret = sbSiteSecret;
          var scriptElement = document.createElement('script');
          scriptElement.defer = true;
          scriptElement.id = 'site-behaviour-script-v2';
          scriptElement.src = 'https://sitebehaviour-cdn.fra1.cdn.digitaloceanspaces.com/index.min.js?sitebehaviour-secret=' + sbSiteSecret;
          document.head.appendChild(scriptElement); 
        }
      )()
</script>

</body>
</html>