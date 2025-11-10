<?php
// Start session
session_start();

// Check if user is logged in and is an employee
if (!isset($_SESSION['UserLogin']) || $_SESSION['Role'] !== 'employee') {
    header("Location: login.php");
    exit();
}

// Database connection
require_once 'connections.php';
$conn = connection();

// Get current user information
$username = $_SESSION['UserLogin'];
$user_query = "SELECT id, username, department FROM users WHERE username = '$username' LIMIT 1";
$user_result = $conn->query($user_query);
$user = $user_result->fetch_assoc();

// Get tickets for this user
$employee_id = $user['id'];
$tickets_query = "SELECT * FROM tickets WHERE user_id = $employee_id ORDER BY created_at DESC LIMIT 5";
$tickets_result = $conn->query($tickets_query);
$tickets = $tickets_result->fetch_all(MYSQLI_ASSOC);

// Get knowledge base articles (using only existing columns)
$kb_query = "SELECT id, title, solution FROM knowledge_base 
             WHERE department = '{$user['department']}' OR department = 'General' 
             ORDER BY title ASC LIMIT 10";
$kb_result = $conn->query($kb_query);
$kb_articles = $kb_result->fetch_all(MYSQLI_ASSOC);

// Prepare common problems for the AI assistant
$common_problems = [];
foreach ($kb_articles as $article) {
    $common_problems[] = [
        'id' => $article['id'],
        'title' => $article['title'],
        'solution' => $article['solution']
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Dashboard | Helpdesk System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color:rgb(44, 160, 8);
            --secondary-color: #f0f2f5;
            --accent-color: #2e59d9;
            --text-color: #050505;
            --light-gray: #e4e6eb;
            --message-bubble-user: #0084ff;
            --message-bubble-bot: #e4e6eb;
        }
        
        body {
            background-color: #f8f9fa;
            color: var(--text-color);
            padding-top: 0;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .main-container {
            display: flex;
            min-height: 100vh;
        }
        
        .content-wrapper {
            flex: 1;
            padding: 20px;
            margin-left: 250px;
            transition: all 0.3s;
        }
        
        /* Messenger-style AI Assistant */
        .assistant-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 380px;
            z-index: 1000;
            font-family: 'Segoe UI', sans-serif;
        }
        
        .assistant-card {
            height: 500px;
            display: flex;
            flex-direction: column;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.15);
            overflow: hidden;
            background-color: white;
        }
        
        .assistant-header {
            background-color: var(--primary-color);
            color: white;
            padding: 12px 16px;
            display: flex;
            align-items: center;
            cursor: pointer;
        }
        
        .assistant-header h5 {
            margin: 0;
            font-size: 16px;
            font-weight: 600;
        }
        
        .assistant-header .btn {
            color: white;
            margin-left: auto;
            padding: 4px 8px;
        }
        
        .assistant-body {
            flex: 1;
            padding: 16px;
            overflow-y: auto;
            background-color: var(--secondary-color);
            display: flex;
            flex-direction: column;
        }
        
        .assistant-footer {
            padding: 12px 16px;
            background-color: white;
            border-top: 1px solid #ddd;
        }
        
        .message {
            margin-bottom: 8px;
            max-width: 80%;
            padding: 8px 12px;
            border-radius: 18px;
            font-size: 14px;
            line-height: 1.4;
            position: relative;
            word-wrap: break-word;
        }
        
        .bot-message {
            background-color: var(--message-bubble-bot);
            color: var(--text-color);
            align-self: flex-start;
            border-bottom-left-radius: 4px;
            margin-right: auto;
        }
        
        .user-message {
            background-color: var(--message-bubble-user);
            color: white;
            align-self: flex-end;
            border-bottom-right-radius: 4px;
            margin-left: auto;
        }
        
        .quick-reply {
            display: inline-block;
            background-color: white;
            border: 1px solid #ddd;
            border-radius: 18px;
            padding: 8px 12px;
            margin: 4px;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.2s;
        }
        
        .quick-reply:hover {
            background-color: #f0f0f0;
        }
        
        .solution-box {
            background-color: white;
            border-radius: 12px;
            padding: 12px;
            margin-top: 8px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
            border-left: 3px solid var(--primary-color);
        }
        
        .solution-box h6 {
            margin-top: 0;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 600;
        }
        
        .solution-box p {
            margin-bottom: 12px;
            font-size: 13px;
        }
        
        .typing-indicator {
            display: inline-flex;
            padding: 8px 12px;
            background-color: var(--message-bubble-bot);
            border-radius: 18px;
            border-bottom-left-radius: 4px;
        }
        
        .typing-dot {
            display: inline-block;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background-color: #666;
            margin: 0 2px;
            animation: typingAnimation 1.4s infinite ease-in-out;
        }
        
        .typing-dot:nth-child(1) {
            animation-delay: 0s;
        }
        
        .typing-dot:nth-child(2) {
            animation-delay: 0.2s;
        }
        
        .typing-dot:nth-child(3) {
            animation-delay: 0.4s;
        }
        
        @keyframes typingAnimation {
            0%, 60%, 100% { transform: translateY(0); }
            30% { transform: translateY(-3px); }
        }
        
        .chat-input {
            display: flex;
            align-items: center;
        }
        
        .chat-input input {
            flex: 1;
            border-radius: 18px;
            border: 1px solid #ddd;
            padding: 8px 12px;
            outline: none;
            font-size: 14px;
        }
        
        .chat-input button {
            margin-left: 8px;
            border: none;
            background: none;
            color: var(--primary-color);
            cursor: pointer;
        }
        
        .problem-suggestion {
            background-color: white;
            border-radius: 12px;
            padding: 12px;
            margin: 8px 0;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
            cursor: pointer;
        }
        
        .problem-suggestion:hover {
            background-color: #f5f5f5;
        }
        
        .problem-suggestion h6 {
            margin: 0;
            font-size: 14px;
            font-weight: 600;
        }
        
    </style>
</head>
<body>
    <div class="main-container">
        <?php include 'employeesidebar.php'; ?>
        
        <div class="content-wrapper">
            <!-- Welcome Header -->
            <div class="welcome-header mb-4">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h2 class="mb-1">Hello, <?php echo htmlspecialchars($user['username']); ?></h2>
                        <p class="text-muted mb-0"><?php echo date('l, F j, Y'); ?> | <?php echo $user['department']; ?> Department</p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <a href="create_ticket.php" class="btn btn-primary btn-lg">
                            <i class="bi bi-plus-circle"></i> New Ticket
                        </a>
                    </div>
                </div>
            </div>
            
            <div class="row">
<div class="col-lg-8">
    <div class="card dashboard-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-ticket-detailed me-2"></i>Your Recent Tickets</span>
            <a href="view_tickets.php" class="text-white">View All</a>
        </div>
        <div class="card-body">
            <?php if (!empty($tickets)): ?>
                <div class="list-group">
                    <?php foreach ($tickets as $ticket): ?>
                        <div class="list-group-item list-group-item-action ticket-item">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="me-3 flex-grow-1">
                                    <div class="d-flex justify-content-between">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($ticket['subject']); ?></h6>
                                        <span class="badge rounded-pill 
                                            <?php echo $ticket['status'] === 'Closed' ? 'bg-success' : 
                                                 ($ticket['status'] === 'Pending' ? 'bg-warning' : 'bg-primary'); ?>">
                                            <?php echo $ticket['status']; ?>
                                        </span>
                                    </div>
                                    <small class="text-muted"><?php echo substr(htmlspecialchars($ticket['description']), 0, 60); ?>...</small>
                                    <div class="mt-2">
                                        <small class="text-muted">Created: <?php echo date('M j, Y', strtotime($ticket['created_at'])); ?></small>
                                        <?php if ($ticket['status'] !== 'Closed'): ?>
                                            <a href="followup_ticket.php?id=<?php echo $ticket['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary float-end">
                                               <i class="bi bi-chat-dots"></i> Follow Up
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="bi bi-ticket-detailed" style="font-size: 3rem; color: #dddfeb;"></i>
                    <h5 class="mt-3 text-muted">No tickets yet</h5>
                    <p class="text-muted">Submit your first ticket to get started</p>
                    <a href="create_ticket.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Create Ticket
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
                
                <!-- Knowledge Base Section -->
               <div class="col-lg-4">
    <div class="card dashboard-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-exclamation-circle me-2"></i>Common Problems</span>
            <a href="common_problems.php" class="text-white">View All</a>
        </div>
        <div class="card-body">
            <?php if (!empty($common_problems)): ?>
                <p class="text-muted mb-3">Common issues faced by your department:</p>
                <?php foreach ($common_problems as $problem): ?>
                    <div class="problem-item" onclick="toggleSolution('sol-<?php echo $problem['id']; ?>')">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-bug me-2"></i>
                            <h6 class="mb-0"><?php echo htmlspecialchars($problem['title']); ?></h6>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="bi bi-exclamation-circle" style="font-size: 3rem; color: #dddfeb;"></i>
                    <h5 class="mt-3 text-muted">No common problems reported</h5>
                    <p class="text-muted">Check back later for updates or report a new issue</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>              
                    <!-- Quick Stats Card -->
                    <div class="card dashboard-card">
                        <div class="card-header">
                            <i class="bi bi-speedometer2 me-2"></i>Your Ticket Stats
                        </div>
                        <div class="card-body">
                            <?php
                            // Get ticket stats
                            $stats_query = "SELECT 
                                SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) as open,
                                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
                                SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) as closed
                                FROM tickets WHERE user_id = $employee_id";
                            $stats_result = $conn->query($stats_query);
                            $stats = $stats_result->fetch_assoc();
                            ?>
                            <div class="row text-center">
                                <div class="col-4">
                                    <div class="h5 mb-0 font-weight-bold text-primary"><?php echo $stats['open'] ?? 0; ?></div>
                                    <small class="text-muted">Open</small>
                                </div>
                                <div class="col-4">
                                    <div class="h5 mb-0 font-weight-bold text-warning"><?php echo $stats['pending'] ?? 0; ?></div>
                                    <small class="text-muted">Pending</small>
                                </div>
                                <div class="col-4">
                                    <div class="h5 mb-0 font-weight-bold text-danger"><?php echo $stats['closed'] ?? 0; ?></div>
                                    <small class="text-muted">Closed</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Messenger-style AI Assistant -->
    <div class="assistant-container">
        <div class="assistant-card">
            <div class="assistant-header" onclick="toggleAssistant()">
                <i class="bi bi-robot me-2"></i>
                <h5>Gourmet Assistant</h5>
                <button class="btn btn-sm">
                    <i class="bi bi-dash" id="toggle-icon"></i>
                </button>
            </div>
            <div class="assistant-body" id="chat-messages">
                <!-- Messages will appear here -->
            </div>
            <div class="assistant-footer">
                <div class="chat-input">
                    <input type="text" id="user-input" placeholder="Type your message..." autocomplete="off">
                    <button onclick="sendMessage()">
                        <i class="bi bi-send-fill"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Store common problems from PHP
        const commonProblems = <?php echo json_encode($common_problems); ?>;
        let currentProblemId = null;
        let assistantMinimized = false;

        // Initialize the chat
        document.addEventListener('DOMContentLoaded', function() {
            // Start conversation
            setTimeout(() => {
                addBotMessage("Hi there! I'm your Gourmet Assistant. How can I help you today?");
                
                // Show common problems after a delay
                setTimeout(() => {
                    showCommonProblems();
                }, 800);
            }, 500);
        });

        // Add a message from the bot
        function addBotMessage(text, isHTML = false) {
            const chatContainer = document.getElementById('chat-messages');
            const messageDiv = document.createElement('div');
            messageDiv.className = 'message bot-message';
            
            if (isHTML) {
                messageDiv.innerHTML = text;
            } else {
                messageDiv.textContent = text;
            }
            
            chatContainer.appendChild(messageDiv);
            chatContainer.scrollTop = chatContainer.scrollHeight;
        }

        // Add a message from the user
        function addUserMessage(text) {
            const chatContainer = document.getElementById('chat-messages');
            const messageDiv = document.createElement('div');
            messageDiv.className = 'message user-message';
            messageDiv.textContent = text;
            chatContainer.appendChild(messageDiv);
            chatContainer.scrollTop = chatContainer.scrollHeight;
        }

        // Show typing indicator
        function showTypingIndicator() {
            const chatContainer = document.getElementById('chat-messages');
            const typingDiv = document.createElement('div');
            typingDiv.className = 'message bot-message typing-indicator';
            typingDiv.id = 'typing-indicator';
            typingDiv.innerHTML = `
                <div class="typing-dot"></div>
                <div class="typing-dot"></div>
                <div class="typing-dot"></div>
            `;
            chatContainer.appendChild(typingDiv);
            chatContainer.scrollTop = chatContainer.scrollHeight;
        }

        // Hide typing indicator
        function hideTypingIndicator() {
            const typingDiv = document.getElementById('typing-indicator');
            if (typingDiv) {
                typingDiv.remove();
            }
        }

        // Show common problems
        function showCommonProblems() {
            let problemsHTML = '<p>Here are some common issues I can help with:</p>';
            
            commonProblems.forEach(problem => {
                problemsHTML += `
                    <div class="problem-suggestion" onclick="selectProblem(${problem.id}, '${problem.title.replace("'", "\\'")}')">
                        <h6>${problem.title}</h6>
                    </div>
                `;
            });
            
            addBotMessage(problemsHTML, true);
        }

        // Handle problem selection
        function selectProblem(id, title) {
            currentProblemId = id;
            addUserMessage(title);
            
            showTypingIndicator();
            
            // Simulate bot thinking
            setTimeout(() => {
                hideTypingIndicator();
                
                const problem = commonProblems.find(p => p.id == id);
                if (problem) {
                    addBotMessage(`Let me check the solution for "${title}"...`);
                    
                    // Show solution after delay
                    setTimeout(() => {
                        showSolution(problem);
                    }, 1000);
                }
            }, 1500);
        }

        // Show solution for selected problem
function showSolution(problem) {
    showTypingIndicator();

    setTimeout(() => {
        hideTypingIndicator();

        addBotMessage(`Redirecting you to view all problems...`, true);

        setTimeout(() => {
            window.location.href = "knowledge_base.php?view=all";
        }, 2000); 

    }, 1500); // Delay before showing the "redirecting" message
}

        // Handle problem solved response
        function problemSolved(solved) {
            if (solved) {
                addUserMessage("This solved my problem");
                addBotMessage("Great! I'm glad I could help. 😊 Is there anything else you need assistance with?");
                
                // Show common problems again after delay
                setTimeout(() => {
                    showCommonProblems();
                }, 1000);
            } else {
                addUserMessage("I still need help");
                addBotMessage("I'm sorry to hear that. Here are your options:");
                
                const optionsHTML = `
                    <div class="d-flex flex-column gap-2">
                        <button class="btn btn-sm btn-primary" onclick="createTicketForProblem('${commonProblems.find(p => p.id == currentProblemId).title.replace("'", "\\'")}')">
                            <i class="bi bi-ticket-detailed"></i> Create a support ticket
                        </button>    
                `;
                
                addBotMessage(optionsHTML, true);
            }
        }

        // Create ticket for current problem
        function createTicketForProblem(problemTitle) {
            window.location.href = `create_ticket.php?subject=${encodeURIComponent(problemTitle)}`;
        }

        // Talk to human agent
        function talkToHuman() {
            addUserMessage("I'd like to talk to a human agent");
            addBotMessage("I'll connect you with one of our support agents. Please hold on...");
            
            // Simulate transfer
            setTimeout(() => {
                addBotMessage("All our agents are currently busy. I've created a high-priority ticket for you and an agent will contact you soon.");
            }, 2000);
        }

        // Send user message
        function sendMessage() {
            const userInput = document.getElementById('user-input');
            const message = userInput.value.trim();
            
            if (message) {
                addUserMessage(message);
                userInput.value = '';
                
                showTypingIndicator();
                
                // Simulate bot response
                setTimeout(() => {
                    hideTypingIndicator();
                    
                    // Simple response logic - in a real app you'd use NLP/AI here
                    if (message.toLowerCase().includes('thank')) {
                        addBotMessage("You're welcome! Is there anything else I can help you with?");
                    } else if (message.toLowerCase().includes('hi') || message.toLowerCase().includes('hello')) {
                        addBotMessage("Hello! How can I assist you today?");
                        setTimeout(() => {
                            showCommonProblems();
                        }, 800);
                    } else {
                        addBotMessage("I understand you're having an issue. Let me check our knowledge base for solutions...");
                        
                        setTimeout(() => {
                            showCommonProblems();
                        }, 1000);
                    }
                }, 1500);
            }
        }

        // Toggle assistant visibility
        function toggleAssistant() {
            const assistant = document.querySelector('.assistant-card');
            const body = document.querySelector('.assistant-body');
            const footer = document.querySelector('.assistant-footer');
            const icon = document.getElementById('toggle-icon');
            
            if (assistantMinimized) {
                // Expand
                assistant.style.height = '500px';
                body.style.display = 'flex';
                footer.style.display = 'block';
                icon.className = 'bi bi-dash';
                assistantMinimized = false;
            } else {
                // Minimize
                assistant.style.height = 'auto';
                body.style.display = 'none';
                footer.style.display = 'none';
                icon.className = 'bi bi-plus';
                assistantMinimized = true;
            }
        }

        // Allow pressing Enter to send message
        document.getElementById('user-input').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                sendMessage();
            }
        });
    </script>
</body>
</html>