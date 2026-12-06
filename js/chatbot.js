document.addEventListener('DOMContentLoaded', function() {
    // Éléments du DOM
    const chatbotIcon = document.getElementById('chatbot-icon');
    const chatbotContainer = document.getElementById('chatbot-container');
    const chatbotClose = document.getElementById('chatbot-close');
    const chatbotMessages = document.getElementById('chatbot-messages');
    const chatbotInput = document.getElementById('chatbot-input');
    const chatbotSend = document.getElementById('chatbot-send');
  
    // État du chatbot
    let userStatus = 'anonymous'; // Par défaut: 'anonymous', 'connected', ou 'with_claim'
  
    // Vérifier le statut de l'utilisateur
    checkUserStatus();
  
    // Ouvrir le chatbot
    chatbotIcon.addEventListener('click', function() {
      chatbotContainer.classList.remove('hidden');
      chatbotInput.focus();
    });
  
    // Fermer le chatbot
    chatbotClose.addEventListener('click', function() {
      chatbotContainer.classList.add('hidden');
    });
  
    // Envoyer un message
    chatbotSend.addEventListener('click', sendMessage);
    
    // Envoyer un message avec la touche Entrée
    chatbotInput.addEventListener('keypress', function(e) {
      if (e.key === 'Enter') {
        sendMessage();
      }
    });
  
    // Fonction pour envoyer un message
    function sendMessage() {
      const message = chatbotInput.value.trim();
      if (message === '') return;
  
      // Ajouter le message de l'utilisateur à l'interface
      addMessage(message, 'user');
      chatbotInput.value = '';
  
      // Afficher l'indicateur de chargement
      showTypingIndicator();
  
      // Envoyer le message au serveur
      fetch('/chat', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          message: message,
          userStatus: userStatus
        })
      })
      .then(response => response.json())
      .then(data => {
        // Supprimer l'indicateur de chargement
        hideTypingIndicator();
        
        // Ajouter la réponse du bot à l'interface
        addMessage(data.response, 'bot');
      })
      .catch(error => {
        console.error('Erreur:', error);
        hideTypingIndicator();
        addMessage("Désolé, une erreur est survenue. Veuillez réessayer plus tard.", 'bot');
      });
    }
  
    // Ajouter un message à l'interface
    function addMessage(content, sender) {
      const messageDiv = document.createElement('div');
      messageDiv.classList.add('message', sender);
      
      const messageContent = document.createElement('div');
      messageContent.classList.add('message-content');
      messageContent.textContent = content;
      
      messageDiv.appendChild(messageContent);
      chatbotMessages.appendChild(messageDiv);
      
      // Scroll vers le bas
      chatbotMessages.scrollTop = chatbotMessages.scrollHeight;
    }
  
    // Afficher l'indicateur de chargement
    function showTypingIndicator() {
      const typingDiv = document.createElement('div');
      typingDiv.classList.add('message', 'bot', 'typing-indicator-container');
      
      const typingIndicator = document.createElement('div');
      typingIndicator.classList.add('typing-indicator');
      typingIndicator.innerHTML = '<span></span><span></span><span></span>';
      
      typingDiv.appendChild(typingIndicator);
      chatbotMessages.appendChild(typingDiv);
      chatbotMessages.scrollTop = chatbotMessages.scrollHeight;
    }
  
    // Masquer l'indicateur de chargement
    function hideTypingIndicator() {
      const typingIndicator = document.querySelector('.typing-indicator-container');
      if (typingIndicator) {
        typingIndicator.remove();
      }
    }
  
    // Vérifier le statut de l'utilisateur (connecté ou non)
    function checkUserStatus() {
      fetch('/check-user-status.php')
        .then(response => response.json())
        .then(data => {
          if (data.isLoggedIn) {
            userStatus = data.hasActiveComplaint ? 'with_claim' : 'connected';
            
            // Si l'utilisateur a une réclamation active avec statut "en cours"
            if (data.hasActiveComplaint && data.complaintStatus === 'en cours') {
              userStatus = 'with_claim_in_progress';
            }
          } else {
            userStatus = 'anonymous';
          }
        })
        .catch(error => {
          console.error('Erreur lors de la vérification du statut:', error);
        });
    }
  });
  