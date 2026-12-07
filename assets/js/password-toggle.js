// Adds a show/hide (eye) button to every password field on the page.
// Display only: the password is still sent and stored hashed as before.
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input[type="password"]').forEach(function (input) {
        // Skip fields that already have an eye button (e.g. Create rider).
        if (input.closest('.password-wrap')) {
            return;
        }

        var wrap = document.createElement('div');
        wrap.className = 'password-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'eye-btn';
        btn.textContent = '\u{1F441}';
        btn.title = 'Show password';
        btn.setAttribute('aria-label', 'Show password');

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? '\u{1F648}' : '\u{1F441}';
            btn.title = show ? 'Hide password' : 'Show password';
            btn.setAttribute('aria-label', btn.title);
        });

        wrap.appendChild(btn);
    });
});