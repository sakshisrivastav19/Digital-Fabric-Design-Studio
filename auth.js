/**
 * Client-side auth UI (demo-only).
 * Replace localStorage-based "authentication" with real backend calls.
 */
(function () {
  "use strict";

  const $ = (sel) => document.querySelector(sel);

  // --- Elements ---
  const overlay = $("#auth-overlay");
  const appShell = $("#app-shell");
  const authFlip = $("#authFlip");

  const themeToggle = $("#themeToggle");
  const signOutBtn = $("#signOutBtn");
  const userNameEl = $("#userName");

  const authFlash = $("#authFlash");

  // Login
  const loginForm = $("#loginForm");
  const loginEmail = $("#loginEmail");
  const loginPassword = $("#loginPassword");
  const loginRemember = $("#loginRemember");

  const loginEmailErr = $("#loginEmailErr");
  const loginPasswordErr = $("#loginPasswordErr");

  // Signup
  const signupForm = $("#signupForm");
  const signupName = $("#signupName");
  const signupEmail = $("#signupEmail");
  const signupPassword = $("#signupPassword");
  const signupConfirmPassword = $("#signupConfirmPassword");
  const signupTerms = $("#signupTerms");

  const signupNameErr = $("#signupNameErr");
  const signupEmailErr = $("#signupEmailErr");
  const signupPasswordErr = $("#signupPasswordErr");
  const signupConfirmErr = $("#signupConfirmErr");
  const signupTermsErr = $("#signupTermsErr");

  const pwStrengthFill = $("#pwStrengthFill");
  const pwStrengthLabel = $("#pwStrengthLabel");

  // Password toggles
  const pwToggles = Array.from(document.querySelectorAll("[data-toggle-for]"));

  // Switchers
  const toSignup = $("#toSignup");
  const toLogin = $("#toLogin");

  // Forgot password
  const forgotPasswordLink = $("#forgotPasswordLink");

  // --- Storage helpers (demo) ---
  const USERS_KEY = "authUsersByEmail";
  const AUTH_LOCAL_KEY = "authUser";
  const AUTH_SESSION_KEY = "authUserSession";
  const THEME_KEY = "themePreference";

  function getUsersMap() {
    try {
      return JSON.parse(localStorage.getItem(USERS_KEY) || "{}") || {};
    } catch {
      return {};
    }
  }

  function setUsersMap(map) {
    localStorage.setItem(USERS_KEY, JSON.stringify(map));
  }

  function setAuthUser(user, rememberMe) {
    const payload = { ...user, authAt: Date.now() };
    if (rememberMe) {
      localStorage.setItem(AUTH_LOCAL_KEY, JSON.stringify(payload));
      sessionStorage.removeItem(AUTH_SESSION_KEY);
    } else {
      sessionStorage.setItem(AUTH_SESSION_KEY, JSON.stringify(payload));
      localStorage.removeItem(AUTH_LOCAL_KEY);
    }
  }

  function getAuthUser() {
    try {
      return (
        parseJson(localStorage.getItem(AUTH_LOCAL_KEY)) ||
        parseJson(sessionStorage.getItem(AUTH_SESSION_KEY)) ||
        null
      );
    } catch {
      return null;
    }
  }

  function clearAuthUser() {
    localStorage.removeItem(AUTH_LOCAL_KEY);
    sessionStorage.removeItem(AUTH_SESSION_KEY);
  }

  function parseJson(v) {
    if (!v) return null;
    return JSON.parse(v);
  }

  // --- Theme ---
  function applyTheme(theme) {
    // Keep in sync with existing inline style variables by toggling on :root.
    document.documentElement.setAttribute("data-theme", theme);
    if (themeToggle) {
      themeToggle.textContent = theme === "dark" ? "Light" : "Dark";
    }
  }

  function initTheme() {
    const preferred = localStorage.getItem(THEME_KEY);
    const systemPrefersDark =
      window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches;
    const theme = preferred || (systemPrefersDark ? "dark" : "light");
    applyTheme(theme);
  }

  // --- Auth UI state ---
  function showFlash(message, kind) {
    if (!authFlash) return;
    authFlash.textContent = message;
    authFlash.classList.remove("is-error", "is-success", "is-visible");
    if (kind) authFlash.classList.add(kind === "error" ? "is-error" : "is-success");
    authFlash.classList.add("is-visible");
  }

  function clearFlash() {
    if (!authFlash) return;
    authFlash.textContent = "";
    authFlash.classList.remove("is-error", "is-success", "is-visible");
  }

  function setAuthLocked(isLocked) {
    if (isLocked) document.body.classList.add("auth-locked");
    else document.body.classList.remove("auth-locked");

    if (overlay) overlay.classList.toggle("is-active", isLocked);
    if (appShell) appShell.style.display = isLocked ? "none" : "flex";
    if (signOutBtn) signOutBtn.style.display = isLocked ? "none" : "inline-flex";
  }

  // --- Validation ---
  function validateEmail(value) {
    // Simple, practical email validation.
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim());
  }

  function passwordScore(pw) {
    const s = String(pw || "");
    const hasLower = /[a-z]/.test(s);
    const hasUpper = /[A-Z]/.test(s);
    const hasNumber = /[0-9]/.test(s);
    const hasSpecial = /[^A-Za-z0-9]/.test(s);
    const lengthOk = s.length >= 8;

    let points = 0;
    if (lengthOk) points += 1;
    if (hasLower && hasUpper) points += 1;
    if (hasNumber) points += 1;
    if (hasSpecial) points += 1;
    // 0-4
    return points;
  }

  function scoreToLabel(score) {
    if (score <= 1) return { label: "Weak", fill: "25%" };
    if (score === 2) return { label: "Medium", fill: "55%" };
    if (score === 3) return { label: "Strong", fill: "80%" };
    return { label: "Very Strong", fill: "100%" };
  }

  function setStrengthUI(passwordValue) {
    if (!pwStrengthFill || !pwStrengthLabel) return;
    const score = passwordScore(passwordValue);
    const meta = scoreToLabel(score);
    pwStrengthFill.style.width = meta.fill;
    pwStrengthLabel.textContent = meta.label;
  }

  function setFieldError(errEl, message) {
    if (!errEl) return;
    if (message) {
      errEl.textContent = message;
      errEl.classList.add("is-visible");
    } else {
      errEl.textContent = "";
      errEl.classList.remove("is-visible");
    }
  }

  function clearErrors() {
    // Login
    setFieldError(loginEmailErr, "");
    setFieldError(loginPasswordErr, "");

    // Signup
    setFieldError(signupNameErr, "");
    setFieldError(signupEmailErr, "");
    setFieldError(signupPasswordErr, "");
    setFieldError(signupConfirmErr, "");
    setFieldError(signupTermsErr, "");
  }

  function validateLogin() {
    let ok = true;
    const email = loginEmail ? loginEmail.value : "";
    const pw = loginPassword ? loginPassword.value : "";

    if (!email || !validateEmail(email)) {
      setFieldError(loginEmailErr, "Please enter a valid email.");
      ok = false;
    } else setFieldError(loginEmailErr, "");

    if (!pw || String(pw).length < 6) {
      setFieldError(loginPasswordErr, "Password must be at least 6 characters.");
      ok = false;
    } else setFieldError(loginPasswordErr, "");

    return ok;
  }

  function validateSignupRealtime() {
    // Name
    const name = signupName ? signupName.value : "";
    if (!name || name.trim().length < 2) {
      setFieldError(signupNameErr, "Please enter your full name.");
    } else setFieldError(signupNameErr, "");

    // Email
    const email = signupEmail ? signupEmail.value : "";
    if (!email || !validateEmail(email)) {
      setFieldError(signupEmailErr, "Please enter a valid email address.");
    } else setFieldError(signupEmailErr, "");

    // Password
    const pw = signupPassword ? signupPassword.value : "";
    const score = passwordScore(pw);
    const pwOk = pw && pw.length >= 8 && score >= 2;
    if (!pwOk) {
      setFieldError(
        signupPasswordErr,
        "Use at least 8 characters with a mix of types (upper/lower/number/symbol)."
      );
    } else setFieldError(signupPasswordErr, "");

    // Confirm password
    const confirm = signupConfirmPassword ? signupConfirmPassword.value : "";
    if (confirm && confirm !== pw) {
      setFieldError(signupConfirmErr, "Passwords do not match.");
    } else setFieldError(signupConfirmErr, "");

    // Terms
    if (!signupTerms || signupTerms.checked !== true) {
      setFieldError(signupTermsErr, "You must agree to the Terms & Conditions.");
    } else setFieldError(signupTermsErr, "");
  }

  function validateSignupSubmit() {
    validateSignupRealtime();
    const errors = Array.from(
      document.querySelectorAll(".field-error.is-visible")
    );
    return errors.length === 0;
  }

  // --- Auth actions (demo) ---
  function switchMode(mode) {
    if (!authFlip) return;
    authFlip.classList.toggle("is-signup", mode === "signup");
    clearFlash();
  }

  function handleForgotPassword(e) {
    e.preventDefault();
    showFlash("Password reset link would be sent to your email (demo).", "success");
  }

  function handleSocial(provider) {
    showFlash(`${provider} login is UI-only in this demo.`, "success");
  }

  function submitLogin(e) {
    e.preventDefault();
    clearFlash();

    if (!validateLogin()) return;

    const email = String(loginEmail.value).trim().toLowerCase();
    const pw = String(loginPassword.value);

    const users = getUsersMap();
    if (!users[email]) {
      showFlash("No account found for that email. Please sign up first.", "error");
      return;
    }
    if (users[email].password !== pw) {
      showFlash("Incorrect password. Please try again.", "error");
      return;
    }

    const user = { fullName: users[email].fullName, email: users[email].email };
    setAuthUser(user, !!loginRemember.checked);

    showFlash("Login successful. Redirecting...", "success");
    window.setTimeout(() => {
      clearFlash();
      setAuthLocked(false);
      if (userNameEl) userNameEl.textContent = user.fullName;
    }, 450);
  }

  function submitSignup(e) {
    e.preventDefault();
    clearFlash();

    if (!validateSignupSubmit()) {
      showFlash("Please fix the highlighted errors.", "error");
      return;
    }

    const fullName = signupName.value.trim();
    const email = String(signupEmail.value).trim().toLowerCase();
    const pw = String(signupPassword.value);

    const users = getUsersMap();
    if (users[email]) {
      setFieldError(signupEmailErr, "That email is already registered. Try logging in.");
      showFlash("Account already exists. ", "error");
      return;
    }

    // Demo-only: storing password in localStorage is NOT secure.
    users[email] = { fullName, email, password: pw };
    setUsersMap(users);

    // Auto-login after signup
    setAuthUser({ fullName, email }, true);
    showFlash("Signup successful. Welcome!", "success");
    window.setTimeout(() => {
      clearFlash();
      setAuthLocked(false);
      if (userNameEl) userNameEl.textContent = fullName;
    }, 500);
  }

  // --- Bind events ---
  function initPasswordToggles() {
    if (!pwToggles.length) return;
    pwToggles.forEach((btn) => {
      btn.addEventListener("click", () => {
        const targetId = btn.getAttribute("data-toggle-for");
        const input = document.getElementById(targetId);
        if (!input) return;
        const isPassword = input.type === "password";
        input.type = isPassword ? "text" : "password";
        btn.textContent = isPassword ? "Hide" : "Show";
      });
    });
  }

  function initRealtimeValidation() {
    if (signupName) signupName.addEventListener("input", validateSignupRealtime);
    if (signupEmail) signupEmail.addEventListener("input", validateSignupRealtime);
    if (signupPassword)
      signupPassword.addEventListener("input", () => {
        setStrengthUI(signupPassword.value);
        validateSignupRealtime();
      });
    if (signupConfirmPassword) signupConfirmPassword.addEventListener("input", validateSignupRealtime);
    if (signupTerms) signupTerms.addEventListener("change", validateSignupRealtime);

    if (signupPassword) setStrengthUI(signupPassword.value);
  }

  function initModeSwitch() {
    if (toSignup) toSignup.addEventListener("click", (e) => { e.preventDefault(); switchMode("signup"); });
    if (toLogin) toLogin.addEventListener("click", (e) => { e.preventDefault(); switchMode("login"); });
  }

  function initForms() {
    if (loginForm) loginForm.addEventListener("submit", submitLogin);
    if (signupForm) signupForm.addEventListener("submit", submitSignup);

    if (forgotPasswordLink) forgotPasswordLink.addEventListener("click", handleForgotPassword);
  }

  function initThemeToggle() {
    if (!themeToggle) return;
    themeToggle.addEventListener("click", () => {
      const current = document.documentElement.getAttribute("data-theme") || "light";
      const next = current === "dark" ? "light" : "dark";
      localStorage.setItem(THEME_KEY, next);
      applyTheme(next);
    });
  }

  function initSignOut() {
    if (!signOutBtn) return;
    signOutBtn.addEventListener("click", () => {
      clearAuthUser();
      showFlash("Signed out.", "success");
      window.setTimeout(() => {
        clearFlash();
        setAuthLocked(true);
      }, 250);
      if (userNameEl) userNameEl.textContent = "Guest";
    });
  }

  function initSocialButtons() {
    const buttons = Array.from(document.querySelectorAll("[data-social-provider]"));
    buttons.forEach((b) => {
      b.addEventListener("click", () => handleSocial(b.getAttribute("data-social-provider")));
    });
  }

  // --- Boot ---
  document.addEventListener("DOMContentLoaded", () => {
    // Ensure UI is ready even if the DOM is partial.
    if (!overlay || !loginForm || !signupForm) return;

    initTheme();
    initPasswordToggles();
    initModeSwitch();
    initForms();
    initRealtimeValidation();
    initThemeToggle();
    initSignOut();
    initSocialButtons();

    const existingUser = getAuthUser();
    if (existingUser && existingUser.fullName) {
      if (userNameEl) userNameEl.textContent = existingUser.fullName;
      setAuthLocked(false);
      clearFlash();
      return;
    }

    setAuthLocked(true);
    // Default to login mode on first load
    switchMode("login");
  });
})();

