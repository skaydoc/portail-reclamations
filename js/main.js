document.addEventListener('DOMContentLoaded', function() {
    // Menu mobile
    const menuToggle = document.querySelector('.menu-toggle');
    const nav = document.querySelector('nav');

    if (menuToggle) {
        menuToggle.addEventListener('click', function() {
            nav.classList.toggle('active');
        });
    }
    

    // Basculer l'affichage du mot de passe
    const togglePassword = document.querySelectorAll('.toggle-password');
    
    togglePassword.forEach(function(toggle) {
        toggle.addEventListener('click', function() {
            const passwordField = this.previousElementSibling;
            const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordField.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    });

    // Onglets d'authentification
    const authTabs = document.querySelectorAll('.auth-tab');
    const authForms = document.querySelectorAll('.auth-form');
    const switchToLogin = document.querySelector('.switch-to-login');

    if (authTabs.length > 0) {
        authTabs.forEach(function(tab) {
            tab.addEventListener('click', function() {
                const tabId = this.getAttribute('data-tab');
                
                // Supprimer la classe active de tous les onglets et formulaires
                authTabs.forEach(function(t) {
                    t.classList.remove('active');
                });
                
                authForms.forEach(function(form) {
                    form.classList.remove('active');
                });
                
                // Ajouter la classe active à l'onglet et au formulaire actuels
                this.classList.add('active');
                document.getElementById(tabId + '-form').classList.add('active');
            });
        });
    }

    if (switchToLogin) {
        switchToLogin.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Supprimer la classe active de tous les onglets et formulaires
            authTabs.forEach(function(t) {
                t.classList.remove('active');
            });
            
            authForms.forEach(function(form) {
                form.classList.remove('active');
            });
            
            // Ajouter la classe active à l'onglet et au formulaire de connexion
            document.querySelector('[data-tab="login"]').classList.add('active');
            document.getElementById('login-form').classList.add('active');
        });
    }

    // Témoignages (défilement automatique simple)
    const testimonialSlider = document.querySelector('.testimonial-slider');
    
    if (testimonialSlider) {
        let scrollAmount = 0;
        const testimonialWidth = testimonialSlider.querySelector('.testimonial').offsetWidth + 30; // largeur + écart
        const maxScroll = testimonialSlider.scrollWidth - testimonialSlider.clientWidth;
        
        setInterval(() => {
            scrollAmount += testimonialWidth;
            
            if (scrollAmount > maxScroll) {
                scrollAmount = 0;
            }
            
            testimonialSlider.scrollTo({
                left: scrollAmount,
                behavior: 'smooth'
            });
        }, 5000);
    }

    // Validation du formulaire d'inscription
    const registerForm = document.getElementById('registerForm');
    
    if (registerForm) {
        // Champs de saisie
        const nomInput = document.getElementById('nom');
        const prenomInput = document.getElementById('prenom');
        const ddnInput = document.getElementById('ddn');
        const cinInput = document.getElementById('cin');
        const emailInput = document.getElementById('email');
        const telephoneInput = document.getElementById('telephone');
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirm_password');

        // Messages d'erreur
        const nomError = nomInput.nextElementSibling;
        const prenomError = prenomInput.nextElementSibling;
        const ddnError = ddnInput.nextElementSibling;
        const cinError = cinInput.nextElementSibling;
        const emailError = emailInput.nextElementSibling;
        const telephoneError = telephoneInput.nextElementSibling;
        const passwordError = passwordInput.parentElement.nextElementSibling;
        const confirmPasswordError = confirmPasswordInput.parentElement.nextElementSibling;

        // Fonctions de validation
        function validateNom() {
            if (nomInput.value.trim() === '') {
                nomError.textContent = 'Le nom est requis';
                return false;
            } else if (!/^[a-zA-ZÀ-ÿ\s]{2,50}$/.test(nomInput.value.trim())) {
                nomError.textContent = 'Le nom doit contenir uniquement des lettres (2-50 caractères)';
                return false;
            } else {
                nomError.textContent = '';
                return true;
            }
        }

        function validatePrenom() {
            if (prenomInput.value.trim() === '') {
                prenomError.textContent = 'Le prénom est requis';
                return false;
            } else if (!/^[a-zA-ZÀ-ÿ\s]{2,50}$/.test(prenomInput.value.trim())) {
                prenomError.textContent = 'Le prénom doit contenir uniquement des lettres (2-50 caractères)';
                return false;
            } else {
                prenomError.textContent = '';
                return true;
            }
        }

        function validateDdn() {
            if (ddnInput.value === '') {
                ddnError.textContent = 'La date de naissance est requise';
                return false;
            }
            
            const dob = new Date(ddnInput.value);
            const today = new Date();
            const age = today.getFullYear() - dob.getFullYear();
            const monthDiff = today.getMonth() - dob.getMonth();
            
            if (dob > today) {
                ddnError.textContent = 'La date de naissance ne peut pas être dans le futur';
                return false;
            } else if (age < 18 || (age === 18 && monthDiff < 0)) {
                ddnError.textContent = 'Vous devez avoir au moins 18 ans';
                return false;
            } else if (age > 120) {
                ddnError.textContent = 'Veuillez entrer une date de naissance valide';
                return false;
            } else {
                ddnError.textContent = '';
                return true;
            }
        }

        function validateCin() {
            if (cinInput.value.trim() === '') {
                cinError.textContent = 'Le CIN est requis';
                return false;
            } else if (!/^[A-Z0-9]{7}$/.test(cinInput.value.trim())) {
                cinError.textContent = 'Le CIN doit contenir 7 caractères (lettres majuscules et chiffres)';
                return false;
            } else {
                // Vérifier si le CIN existe déjà dans la base de données
                checkCinExists(cinInput.value.trim());
                return cinError.textContent === '';
            }
        }

        function validateEmail() {
            if (emailInput.value.trim() === '') {
                emailError.textContent = 'L\'email est requis';
                return false;
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value.trim())) {
                emailError.textContent = 'Veuillez entrer une adresse email valide';
                return false;
            } else {
                // Vérifier si l'email existe déjà dans la base de données
                checkEmailExists(emailInput.value.trim());
                return emailError.textContent === '';
            }
        }

        function validateTelephone() {
            if (telephoneInput.value.trim() === '') {
                telephoneError.textContent = 'Le numéro de téléphone est requis';
                return false;
            } else if (!/^0[5-7][0-9]{8}$/.test(telephoneInput.value.trim())) {
                telephoneError.textContent = 'Veuillez entrer un numéro de téléphone marocain valide (10 chiffres commençant par 05, 06 ou 07)';
                return false;
            } else {
                telephoneError.textContent = '';
                return true;
            }
        }

        function validatePassword() {
            if (passwordInput.value === '') {
                passwordError.textContent = 'Le mot de passe est requis';
                return false;
            } else if (passwordInput.value.length < 8) {
                passwordError.textContent = 'Le mot de passe doit contenir au moins 8 caractères';
                return false;
            } else if (!/[A-Z]/.test(passwordInput.value)) {
                passwordError.textContent = 'Le mot de passe doit contenir au moins une lettre majuscule';
                return false;
            } else if (!/[a-z]/.test(passwordInput.value)) {
                passwordError.textContent = 'Le mot de passe doit contenir au moins une lettre minuscule';
                return false;
            } else if (!/[0-9]/.test(passwordInput.value)) {
                passwordError.textContent = 'Le mot de passe doit contenir au moins un chiffre';
                return false;
            } else if (!/[^A-Za-z0-9]/.test(passwordInput.value)) {
                passwordError.textContent = 'Le mot de passe doit contenir au moins un caractère spécial';
                return false;
            } else {
                passwordError.textContent = '';
                return true;
            }
        }

        function validateConfirmPassword() {
            if (confirmPasswordInput.value === '') {
                confirmPasswordError.textContent = 'Veuillez confirmer votre mot de passe';
                return false;
            } else if (confirmPasswordInput.value !== passwordInput.value) {
                confirmPasswordError.textContent = 'Les mots de passe ne correspondent pas';
                return false;
            } else {
                confirmPasswordError.textContent = '';
                return true;
            }
        }

        // Appels API pour vérifier si l'email ou le CIN existe déjà
        function checkEmailExists(email) {
            // Dans une application réelle, ce serait un appel AJAX au serveur
            fetch(`includes/validation.php?type=email&value=${encodeURIComponent(email)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.exists) {
                        emailError.textContent = data.message || 'Cette adresse email est déjà utilisée';
                        
                        // Afficher une notification SweetAlert2
                        Swal.fire({
                            title: 'Email déjà utilisé',
                            text: 'Cette adresse email est déjà associée à un compte existant.',
                            icon: 'warning',
                            confirmButtonColor: '#0056b3'
                        });
                    } else {
                        emailError.textContent = '';
                    }
                })
                .catch(error => {
                    console.error('Erreur lors de la vérification de l\'email:', error);
                });
        }

        function checkCinExists(cin) {
            // Dans une application réelle, ce serait un appel AJAX au serveur
            fetch(`includes/validation.php?type=cin&value=${encodeURIComponent(cin)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.exists) {
                        cinError.textContent = data.message || 'Ce CIN est déjà utilisé';
                        
                        // Afficher une notification SweetAlert2
                        Swal.fire({
                            title: 'CIN déjà utilisé',
                            text: 'Ce numéro de CIN est déjà associé à un compte existant.',
                            icon: 'warning',
                            confirmButtonColor: '#0056b3'
                        });
                    } else {
                        cinError.textContent = '';
                    }
                })
                .catch(error => {
                    console.error('Erreur lors de la vérification du CIN:', error);
                });
        }

        // Validation en temps réel
        nomInput.addEventListener('blur', validateNom);
        prenomInput.addEventListener('blur', validatePrenom);
        ddnInput.addEventListener('blur', validateDdn);
        cinInput.addEventListener('blur', validateCin);
        emailInput.addEventListener('blur', validateEmail);
        telephoneInput.addEventListener('blur', validateTelephone);
        passwordInput.addEventListener('blur', validatePassword);
        confirmPasswordInput.addEventListener('blur', validateConfirmPassword);

        // Soumission du formulaire
        registerForm.addEventListener('submit', function(e) {
            // Valider tous les champs
            const isNomValid = validateNom();
            const isPrenomValid = validatePrenom();
            const isDdnValid = validateDdn();
            const isCinValid = validateCin();
            const isEmailValid = validateEmail();
            const isTelephoneValid = validateTelephone();
            const isPasswordValid = validatePassword();
            const isConfirmPasswordValid = validateConfirmPassword();
            
            // Vérifier si toutes les validations sont passées
            if (!isNomValid || !isPrenomValid || !isDdnValid || !isCinValid || 
                !isEmailValid || !isTelephoneValid || !isPasswordValid || !isConfirmPasswordValid) {
                
                e.preventDefault();
                
                // Afficher un message d'erreur
                Swal.fire({
                    title: 'Erreur',
                    text: 'Veuillez corriger les erreurs dans le formulaire.',
                    icon: 'error',
                    confirmButtonColor: '#0056b3'
                });
            }
        });
    }

    // Formulaire de contact
    const contactForm = document.getElementById('contactForm');
    
    if (contactForm) {
        contactForm.addEventListener('submit', function(e) {
            // Le formulaire est traité côté serveur, mais nous pouvons ajouter une validation côté client ici
            // Pour l'instant, nous laissons le formulaire se soumettre normalement
        });
    }

    // Formulaire de connexion
    const loginForm = document.getElementById('loginForm');
    
    if (loginForm) {
        loginForm.addEventListener('submit', function(e) {
            // Le formulaire est traité côté serveur, mais nous pouvons ajouter une validation côté client ici
            // Pour l'instant, nous laissons le formulaire se soumettre normalement
        });
    }

    // Vérifier si l'utilisateur vient de s'inscrire
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('registered') === '1') {
        Swal.fire({
            title: 'Inscription réussie!',
            text: 'Votre compte a été créé avec succès. Vous pouvez maintenant vous connecter.',
            icon: 'success',
            confirmButtonColor: '#0056b3'
        });
    }



});