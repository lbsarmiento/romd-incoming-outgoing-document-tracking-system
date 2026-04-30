// Get all users for mentions
let users = [];
fetch('api/get_users.php')
    .then(response => response.json())
    .then(data => {
        users = data;
    })
    .catch(error => console.error('Error fetching users:', error));

function initializeMentions(textareaId) {
    const textarea = document.getElementById(textareaId);
    let mentionStart = -1;

    textarea.addEventListener('input', function(e) {
        const text = e.target.value;
        const cursorPosition = e.target.selectionStart;
        
        // Check if we're typing a mention
        if (text[cursorPosition - 1] === '@') {
            mentionStart = cursorPosition;
            showMentionSuggestions(text, cursorPosition);
        } else if (mentionStart !== -1) {
            // We're in a mention, check if we should close it
            const spaceIndex = text.indexOf(' ', mentionStart);
            if (spaceIndex !== -1 && spaceIndex < cursorPosition) {
                mentionStart = -1;
                hideMentionSuggestions();
            } else {
                showMentionSuggestions(text, cursorPosition);
            }
        }
    });

    function showMentionSuggestions(text, cursorPosition) {
        const mentionText = text.slice(mentionStart, cursorPosition).toLowerCase();
        const searchText = mentionText.slice(1); // Remove the @ symbol
        
        // If only @ is typed, show all users
        let filteredUsers = users;
        if (searchText.length > 0) {
            filteredUsers = users.filter(user => 
                user.fullname.toLowerCase().includes(searchText)
            );
        }
        
        const suggestionsDiv = document.getElementById('mentionSuggestions') || createMentionSuggestions();
        suggestionsDiv.innerHTML = '';
        
        if (filteredUsers.length > 0) {
            filteredUsers.forEach((user, index) => {
                const div = document.createElement('div');
                div.className = `mention-suggestion ${index === 0 ? 'selected' : ''}`;
                div.textContent = user.fullname;
                div.onclick = () => selectMention(user);
                suggestionsDiv.appendChild(div);
            });
            
            // Position the suggestions relative to the textarea
            const textareaRect = textarea.getBoundingClientRect();
            const textBeforeCursor = text.slice(0, cursorPosition);
            const lines = textBeforeCursor.split('\n');
            const currentLine = lines.length;
            
            // Calculate position
            const lineHeight = parseInt(window.getComputedStyle(textarea).lineHeight);
            const top = textareaRect.top + (currentLine - 1) * lineHeight + 5;
            const left = textareaRect.left;
            
            suggestionsDiv.style.top = `${top}px`;
            suggestionsDiv.style.left = `${left}px`;
            suggestionsDiv.style.display = 'block';
        } else {
            suggestionsDiv.style.display = 'none';
        }
    }

    function createMentionSuggestions() {
        const div = document.createElement('div');
        div.id = 'mentionSuggestions';
        div.className = 'mention-suggestions';
        document.body.appendChild(div);
        return div;
    }

    function hideMentionSuggestions() {
        const suggestionsDiv = document.getElementById('mentionSuggestions');
        if (suggestionsDiv) {
            suggestionsDiv.style.display = 'none';
        }
        mentionStart = -1;
    }

    function selectMention(user) {
        const text = textarea.value;
        const cursorPosition = textarea.selectionStart;
        
        // Replace the mention text with the selected user
        const newText = text.slice(0, mentionStart) + 
                       `@${user.fullname}` + 
                       text.slice(cursorPosition);
        
        textarea.value = newText;
        textarea.selectionStart = mentionStart + user.fullname.length + 1; // +1 for @
        textarea.selectionEnd = textarea.selectionStart;
        
        hideMentionSuggestions();
        
        // Add space after mention
        textarea.value = newText + ' ';
        textarea.selectionStart = textarea.value.length;
        textarea.selectionEnd = textarea.selectionStart;
    }

    // Close suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!textarea.contains(e.target)) {
            const suggestionsDiv = document.getElementById('mentionSuggestions');
            if (suggestionsDiv && !suggestionsDiv.contains(e.target)) {
                hideMentionSuggestions();
            }
        }
    });
}

// Add styles for mention suggestions
const style = document.createElement('style');
style.textContent = `
    .mention-suggestions {
        position: fixed;
        background: white;
        border: 1px solid #ddd;
        border-radius: 4px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        max-height: 200px;
        overflow-y: auto;
        z-index: 9999;
        display: none;
        min-width: 200px;
        margin-top: 5px;
    }
    .mention-suggestion {
        padding: 8px 12px;
        cursor: pointer;
        transition: background-color 0.2s;
    }
    .mention-suggestion:hover,
    .mention-suggestion.selected {
        background: #f0f0f0;
    }
`;
document.head.appendChild(style); 