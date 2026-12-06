Separated by | are displayed in box for Tamil


***************Voila Hint*************
Got HInt from Voila and updated and got code from Voila again
*****************************************

const words = ["ONE", "TWO", "THREE", "FOUR", "FIVE"];
-------------------------------
Create a word search game that can be coded using HTML, CSS, and JavaScript:

Game Overview

The word search game will allow players to find hidden words in a grid of letters. The game should be interactive, responsive, and visually appealing.

Requirements

1. Game Board

- Grid Generation: 

- The game should generate a grid of letters (e.g., 10x10).
- Letters should be randomly placed in the grid.
- Words should be placed horizontally, vertically, or diagonally in the grid.


- Word List:

- A predefined list of words should be provided for players to find.
- The list should be displayed to the player.

2. User Interface

- HTML Structure:

- A section to display the game board.
- A section for the word list.
- A score display area to show found words and remaining words.


- CSS Styling:

- Basic styling for the grid (e.g., borders for cells).
- Highlighting for found words.
- A visually appealing layout.

3. Game Logic

- Word Searching:

- Allow players to click and drag over letters to select words.
- Detect and validate if the selected letters form a valid word from the word list.


- Scoring System:

- Each found word should be marked off the list.
- Keep track of the number of words found and display this to the player.

4. Interactivity

- Event Handling:- Implement mouse events to handle letter selection.
- Provide visual feedback when a word is selected or validated.

5. Additional Features

- Timer:

- A countdown timer to increase the challenge.


- Restart Game:

- A button to restart the game without refreshing the page.
- A button to display right answer.

- Mobile Responsiveness:

- Ensure the game is playable on mobile devices with proper resizing.
- play some sound after finding each word and completing game 

6. Code Structure

- Organize code into separate files:- index.html: Main HTML file.
- styles.css: Stylesheet for the game.
- script.js: JavaScript logic for game functionality.

Example Game Flow

1. The player opens the game and sees the grid and word list.
2. The player selects letters by clicking and dragging over them.
3. If the selection matches a word in the list, it is marked as found.
4. The player continues until all words are found or time runs out (if applicable).



**************Additional hints
Words in the words list if separated by |, it should be placed in same box.
Do not highlight cells if it is horizontally or vertically or diagonally not aligned with starting cell.