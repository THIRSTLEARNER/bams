"use strict";

(() => {
    const eyeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    const eyeOffIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.5 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.5 7 10 7c1.2 0 2.3-.2 3.3-.6"/></svg>';

    document.querySelectorAll('input[type="password"]').forEach((input, index) => {
        const fieldWrap = input.closest(".login-field-wrap");
        if (fieldWrap && fieldWrap.querySelector(".login-pw-toggle")) {
            // This input already has a dedicated toggle button and its own handler.
            return;
        }

        let wrapper = input.closest(".portal-login__password, .password-toggle-field");
        if (!wrapper) {
            wrapper = document.createElement("div");
            wrapper.className = "password-toggle-field";
            input.parentNode.insertBefore(wrapper, input);
            wrapper.append(input);
        }

        if (!input.id) input.id = `password-toggle-generated-${index + 1}`;

        let button = wrapper.querySelector(".portal-login__password-toggle, .password-toggle-button");
        if (!button) {
            button = document.createElement("button");
            button.type = "button";
            button.className = "password-toggle-button portal-login__password-toggle";
            button.setAttribute("aria-label", "Show password");
            button.setAttribute("aria-pressed", "false");
            wrapper.append(button);
        }
        button.setAttribute("aria-controls", input.id);
        button.title = "Show password";
        button.innerHTML = eyeIcon;
    });

    document.addEventListener("click", (event) => {
        if (!(event.target instanceof Element)) return;
        const button = event.target.closest(".portal-login__password-toggle, .password-toggle-button");
        if (!button) return;

        const input = document.getElementById(button.getAttribute("aria-controls") || "");
        if (!(input instanceof HTMLInputElement)) return;

        const showPassword = input.type === "password";
        input.type = showPassword ? "text" : "password";
        button.setAttribute("aria-label", showPassword ? "Hide password" : "Show password");
        button.setAttribute("aria-pressed", String(showPassword));
        button.title = showPassword ? "Hide password" : "Show password";
        button.innerHTML = showPassword ? eyeOffIcon : eyeIcon;
    });
})();
