/**
 * Client-Side Form Validation Module
 */
document.addEventListener('DOMContentLoaded', () => {
    const forms = document.querySelectorAll('form[data-validate]');

    forms.forEach(form => {
        form.addEventListener('submit', (e) => {
            let isValid = true;
            const requiredInputs = form.querySelectorAll('[required]');

            requiredInputs.forEach(input => {
                // Skip disabled inputs or elements hidden via display: none / hidden sections
                if (input.disabled || input.offsetParent === null || (input.offsetWidth === 0 && input.offsetHeight === 0)) {
                    return;
                }

                if (!input.value.trim()) {
                    isValid = false;
                    input.classList.add('is-invalid');
                } else {
                    input.classList.remove('is-invalid');
                }
            });

            if (!isValid) {
                e.preventDefault();
                alert('Please complete all required fields correctly.');
            }
        });
    });
});
