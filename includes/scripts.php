<script src="assets/js/main.js"></script>
<script>
    // Affichage / masquage du mot de passe
    document.querySelectorAll('.toggle-password').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = btn.previousElementSibling;
            input.type = input.type === 'password' ? 'text' : 'password';
            btn.classList.toggle('fa-eye-slash');
        });
    });
</script>
