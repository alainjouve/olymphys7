const initializeUsernameAutofill = () => {
    if (!document.body.classList.contains('ea-new')) {
        return;
    }

    const prenomInput = document.querySelector('input[name$="[prenom]"]');
    const nomInput = document.querySelector('input[name$="[nom]"]');
    const usernameInput = document.querySelector('input[name$="[username]"]');

    if (!prenomInput || !nomInput || !usernameInput) {
        return;
    }

    const sanitize = (value) => value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]/g, '');

    let usernameModifiedManually = usernameInput.value.trim() !== '';

    const buildUsername = () => {
        const prenom = sanitize(prenomInput.value);
        const nom = sanitize(nomInput.value);

        if (!prenom || !nom) {
            return '';
        }

        return `${prenom.charAt(0)}_${nom}`;
    };

    const updateUsername = () => {
        if (usernameModifiedManually) {
            return;
        }

        usernameInput.value = buildUsername();
    };

    usernameInput.addEventListener('input', () => {
        usernameModifiedManually = usernameInput.value.trim() !== '';
    });

    prenomInput.addEventListener('input', updateUsername);
    nomInput.addEventListener('input', updateUsername);

    updateUsername();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeUsernameAutofill);
} else {
    initializeUsernameAutofill();
}
