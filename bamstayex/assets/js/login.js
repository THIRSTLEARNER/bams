"use strict";

(() => {
    const prefersReducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (!prefersReducedMotion) {
        document.body.classList.add("page-transition-ready");
        window.requestAnimationFrame(() => {
            document.body.classList.add("page-transition-in");
            document.body.classList.remove("page-transition-ready");
        });
        window.addEventListener("pageshow", (event) => {
            if (event.persisted) {
                document.body.classList.remove("page-transition-out", "page-transition-ready");
                document.body.classList.add("page-transition-in");
            }
        });
        document.addEventListener("click", (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const link = event.target instanceof Element ? event.target.closest("a[href]") : null;
            if (!(link instanceof HTMLAnchorElement)) return;
            if (link.target && link.target !== "_self") return;
            if (link.hasAttribute("download")) return;
            const href = link.getAttribute("href") || "";
            if (href.startsWith("#") || href.startsWith("mailto:") || href.startsWith("tel:") || href.startsWith("javascript:")) return;
            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) return;
            if (url.href === window.location.href) return;
            event.preventDefault();
            document.body.classList.remove("page-transition-in");
            document.body.classList.add("page-transition-out");
            window.setTimeout(() => { window.location.href = url.href; }, 180);
        });
    }
})();

const passwordForm = document.getElementById("password-login-form");
const qrForm = document.getElementById("qr-login-form");
const qrStartButton = document.getElementById("qr-camera-start");
const qrStopButton = document.getElementById("qr-camera-stop");
const qrCameraPanel = document.getElementById("qr-camera-panel");
const qrCameraVideo = document.getElementById("qr-camera-video");
const qrCameraStatus = document.getElementById("qr-camera-status");
const loginSlides = [...document.querySelectorAll(".portal-login__slideshow img")];
let qrCameraStream = null;
let qrScanTimer = null;
let qrScanInProgress = false;

if (loginSlides.length > 1 && !window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
    let activeSlide = 0;
    window.setInterval(() => {
        loginSlides[activeSlide].classList.remove("is-active");
        activeSlide = (activeSlide + 1) % loginSlides.length;
        loginSlides[activeSlide].classList.add("is-active");
    }, 4000);
}

function stopQrCamera() {
    if (qrScanTimer !== null) {
        window.clearTimeout(qrScanTimer);
        qrScanTimer = null;
    }
    if (qrCameraStream !== null) {
        qrCameraStream.getTracks().forEach((track) => track.stop());
        qrCameraStream = null;
    }
    if (qrCameraVideo instanceof HTMLVideoElement) {
        qrCameraVideo.srcObject = null;
    }
    if (qrCameraPanel instanceof HTMLElement) qrCameraPanel.hidden = true;
    if (qrStartButton instanceof HTMLButtonElement) qrStartButton.hidden = false;
    if (qrStopButton instanceof HTMLButtonElement) qrStopButton.hidden = true;
    qrScanInProgress = false;
}

function showQrLogin(token) {
    if (!/^[a-f0-9]{64}$/.test(token) || !(qrForm instanceof HTMLFormElement)) return false;

    stopQrCamera();
    if (passwordForm instanceof HTMLFormElement) passwordForm.hidden = true;
    if (qrStartButton instanceof HTMLButtonElement) qrStartButton.hidden = true;
    document.getElementById("login-registration-link")?.setAttribute("hidden", "");
    document.getElementById("login-back-link")?.setAttribute("hidden", "");
    document.getElementById("login-title").textContent = "Tenant sign-in";
    document.getElementById("login-lead").textContent = "The QR identifies your tenant account. Enter your password to continue.";
    qrForm.elements.qr_login.value = token;
    qrForm.hidden = false;
    document.getElementById("qr-login-password")?.focus();
    return true;
}

function tokenFromQrValue(value) {
    if (/^[a-f0-9]{64}$/.test(value)) return value;

    try {
        const scannedUrl = new URL(value);
        if (scannedUrl.origin !== window.location.origin) return null;
        const token = new URLSearchParams(scannedUrl.hash.slice(1)).get("qr_login");
        return token && /^[a-f0-9]{64}$/.test(token) ? token : null;
    } catch {
        return null;
    }
}

async function startQrCamera() {
    if (!(qrCameraPanel instanceof HTMLElement) || !(qrCameraStatus instanceof HTMLElement)) return;
    qrCameraPanel.hidden = false;

    if (!navigator.mediaDevices?.getUserMedia || !(qrCameraVideo instanceof HTMLVideoElement)) {
        qrCameraStatus.textContent = "Camera access is not available. Use a secure HTTPS connection and allow camera access.";
        return;
    }

    qrCameraStatus.textContent = "Requesting camera access…";
    try {
        const detector = "BarcodeDetector" in window
            ? new window.BarcodeDetector({ formats: ["qr_code"] })
            : null;
        const canvas = detector === null ? document.createElement("canvas") : null;
        const context = canvas?.getContext("2d", { willReadFrequently: true }) ?? null;
        if (detector === null && (typeof window.jsQR !== "function" || canvas === null || context === null)) {
            qrCameraStatus.textContent = "QR scanning is not available in this browser. Try a current browser or scan the code with your device camera.";
            return;
        }

        qrCameraStream = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: { ideal: "environment" } }
        });
        qrCameraVideo.srcObject = qrCameraStream;
        await qrCameraVideo.play();
        qrCameraStatus.textContent = "Position the tenant QR code inside the camera view.";
        if (qrStartButton instanceof HTMLButtonElement) qrStartButton.hidden = true;
        if (qrStopButton instanceof HTMLButtonElement) qrStopButton.hidden = false;

        const scanFrame = async () => {
            if (qrCameraStream === null) return;
            if (!qrScanInProgress && qrCameraVideo.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) {
                qrScanInProgress = true;
                try {
                    let values = [];
                    if (detector !== null) {
                        values = (await detector.detect(qrCameraVideo)).map((code) => code.rawValue);
                    } else if (canvas !== null && context !== null) {
                        const scale = Math.min(1, 720 / qrCameraVideo.videoWidth);
                        canvas.width = Math.round(qrCameraVideo.videoWidth * scale);
                        canvas.height = Math.round(qrCameraVideo.videoHeight * scale);
                        context.drawImage(qrCameraVideo, 0, 0, canvas.width, canvas.height);
                        const image = context.getImageData(0, 0, canvas.width, canvas.height);
                        const decoded = window.jsQR(image.data, image.width, image.height, {
                            inversionAttempts: "attemptBoth"
                        });
                        if (decoded !== null) values = [decoded.data];
                    }
                    for (const value of values) {
                        const token = tokenFromQrValue(value);
                        if (token) {
                            sho wQrLogin(token);
                            return;
                        }
                    }
                    if (values.length > 0) {
                        qrCameraStatus.textContent = "That QR code is not a BAMStay tenant sign-in code.";
                    }
                } catch {
                    qrCameraStatus.textContent = "The camera could not read this QR code. Adjust the lighting and try again.";
                } finally {
                    qrScanInProgress = false;
                }
            }
            qrScanTimer = window.setTimeout(scanFrame, 180);
        };
        qrScanTimer = window.setTimeout(scanFrame, 180);
    } catch (error) {
        stopQrCamera();
        qrCameraPanel.hidden = false;
        qrCameraStatus.textContent = error instanceof DOMException && error.name === "NotAllowedError"
            ? "Camera access was denied. Allow camera access in your browser settings, then try again."
            : "Could not start the camera. Use HTTPS (or localhost), allow camera access, and try again.";
    }
}

if (qrStartButton instanceof HTMLButtonElement) {
    qrStartButton.addEventListener("click", startQrCamera);
}
if (qrStopButton instanceof HTMLButtonElement) {
    qrStopButton.addEventListener("click", stopQrCamera);
}

const qrToken = new URLSearchParams(window.location.hash.slice(1)).get("qr_login")
    || (qrForm instanceof HTMLFormElement ? qrForm.elements.qr_login.value : "");
if (qrToken) {
    window.history.replaceState(null, "", window.location.pathname + window.location.search);
    if (!showQrLogin(qrToken) && qrCameraStatus instanceof HTMLElement && qrCameraPanel instanceof HTMLElement) {
        qrCameraStatus.textContent = "This is not a valid BAMStay tenant sign-in QR code.";
        qrCameraPanel.hidden = false;
    }
}

const signInForms = document.querySelectorAll("#password-login-form, #qr-login-form, .login-form");
signInForms.forEach((form) => {
    if (!(form instanceof HTMLFormElement)) return;
    form.addEventListener("submit", (event) => {
        if (!form.checkValidity()) return;
        event.preventDefault();
        const button = form.querySelector(".login-submit");
        if (!(button instanceof HTMLButtonElement)) return;
        button.classList.add("is-loading");
        button.setAttribute("aria-busy", "true");
        button.disabled = true;
        const label = button.querySelector(".login-submit-text");
        if (label) label.textContent = "Signing in";
        const dots = button.querySelector(".login-submit-loading");
        if (dots) dots.hidden = false;
        // Hold the branded loading state briefly so it's always visible, then submit natively.
        window.setTimeout(() => { HTMLFormElement.prototype.submit.call(form); }, 450);
    });
});

const passwordField = document.getElementById("login-password");
const capsLockHint = document.getElementById("login-capslock");
if (passwordField instanceof HTMLInputElement && capsLockHint instanceof HTMLElement) {
    const toggleCapsLockHint = (event) => {
        capsLockHint.hidden = !event.getModifierState || !event.getModifierState("CapsLock");
    };
    passwordField.addEventListener("keydown", toggleCapsLockHint);
    passwordField.addEventListener("keyup", toggleCapsLockHint);
    passwordField.addEventListener("blur", () => { capsLockHint.hidden = true; });
}