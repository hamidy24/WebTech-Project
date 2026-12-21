/* =====================================================================
   BRUTBOX & CO. — storeboy-login.js
   Handles Storeboy ID + Password/PIN login, first-run Storeboy setup,
   Show/Hide password toggle, lockout feedback, and CSRF-protected submission.
   ===================================================================== */
(function () {
  "use strict";

  var S = window.BBServer;
  var L = window.BBStoreboyLogic;
  var boot = window.BB_STOREBOY_LOGIN || {};
  function pageUrl(p) {
    return (S && typeof S.pageUrl === "function") ? S.pageUrl(p) : ("/" + String(p || "").replace(/^\/+/, ""));
  }

  if (S && boot.csrfToken) {
    S.state.csrfToken = boot.csrfToken;
  }

  var titleEl = document.getElementById("sb-login-title");
  var descEl = document.getElementById("sb-login-desc");
  var form = document.getElementById("sb-login-form");
  var idInput = document.getElementById("sb-id");
  var pinInput = document.getElementById("sb-pin");
  var pinToggle = document.getElementById("sb-pin-toggle");
  var submitBtn = document.getElementById("sb-login-submit");

  var setupForm = document.getElementById("sb-setup-form");
  var setupIdInput = document.getElementById("sb-setup-id");
  var setupNameInput = document.getElementById("sb-setup-name");
  var setupPassInput = document.getElementById("sb-setup-pass");
  var setupConfirmInput = document.getElementById("sb-setup-confirm");
  var setupToggle = document.getElementById("sb-setup-toggle");
  var setupSubmitBtn = document.getElementById("sb-setup-submit");

  var alertEl = document.getElementById("sb-login-alert");

  function showAlert(kind, msg) {
    if (!alertEl) return;
    if (!msg) {
      alertEl.hidden = true;
      alertEl.textContent = "";
      alertEl.className = "sb-alert";
      return;
    }
    alertEl.hidden = false;
    alertEl.className = "sb-alert sb-alert-" + (kind || "danger");
    alertEl.textContent = msg;
  }

  function applyMode(needsSetup, idHint) {
    var hint = idHint || boot.storeboyIdHint || "storeboy1";
    if (idInput && !idInput.placeholder) idInput.placeholder = hint;
    if (setupIdInput && !setupIdInput.value) setupIdInput.value = hint;

    if (needsSetup && setupForm && form) {
      form.hidden = true;
      setupForm.hidden = false;
      if (titleEl) titleEl.textContent = "Claim Storeboy Account";
      if (descEl) descEl.textContent = "First-run setup: set the password for Storeboy ID \"" + hint + "\" to activate warehouse stock checking.";
    } else if (form) {
      form.hidden = false;
      if (setupForm) setupForm.hidden = true;
      if (titleEl) titleEl.textContent = "Warehouse Stock Sign In";
      if (descEl) descEl.textContent = "Sign in with your assigned Storeboy ID and password to inspect live product stock.";
    }
  }

  var params = new URLSearchParams(window.location.search || "");
  var reason = params.get("reason");
  if (boot.dbError) {
    showAlert("danger", boot.dbError);
  } else if (reason === "auth") {
    showAlert("warning", "Please sign in with your Storeboy ID and password to continue.");
  } else if (reason === "expired") {
    showAlert("warning", "Your Storeboy session ended or was revoked. Please sign in again.");
  } else if (reason === "logout") {
    showAlert("success", "You have securely signed out of Storeboy.");
  }

  applyMode(Boolean(boot.needsSetup), boot.storeboyIdHint || "storeboy1");

  if (typeof boot.needsSetup !== "boolean" && S && S.request) {
    S.request("GET", "/api/v1/storeboy/status").then(function (st) {
      if (st && st.ok) {
        if (st.authenticated) {
          window.location.replace(pageUrl("storeboy"));
          return;
        }
        applyMode(Boolean(st.needsSetup), st.storeboyIdHint || "storeboy1");
      }
    }).catch(function () {});
  }

  function bindToggle(btn, input) {
    if (!btn || !input) return;
    btn.addEventListener("click", function () {
      var show = input.type === "password";
      input.type = show ? "text" : "password";
      btn.textContent = show ? "Hide" : "Show";
      btn.setAttribute("aria-pressed", String(show));
      input.focus();
    });
  }

  bindToggle(pinToggle, pinInput);
  bindToggle(setupToggle, setupPassInput);

  if (form) {
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      showAlert("", "");

      var idCheck = L
        ? L.validateStoreboyId(idInput ? idInput.value : "")
        : { ok: true, code: (idInput.value || "").trim().toUpperCase() };
      if (!idCheck.ok) {
        showAlert("danger", idCheck.error);
        if (idInput) idInput.focus();
        return;
      }

      var pinCheck = L
        ? L.validatePin(pinInput ? pinInput.value : "")
        : { ok: true, pin: (pinInput.value || "").trim() };
      if (!pinCheck.ok) {
        showAlert("danger", pinCheck.error);
        if (pinInput) pinInput.focus();
        return;
      }

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = "Verifying…";
      }

      var req = S && S.request
        ? S.request("POST", "/api/v1/storeboy/login", {
            storeboyId: idCheck.code,
            password: pinCheck.pin,
            pin: pinCheck.pin
          })
        : Promise.resolve({ ok: false, error: "Client API helper missing." });

      req.then(function (res) {
        if (res && res.ok && res.authenticated) {
          window.location.replace(pageUrl("storeboy"));
          return;
        }
        if (res && res.needsSetup) {
          applyMode(true, boot.storeboyIdHint || "storeboy1");
          showAlert("warning", res.error || "Set your Storeboy password first to activate this account.");
          return;
        }
        var msg = (res && res.error) || "Sign in failed. Check your Storeboy ID and password.";
        showAlert(res && res._status === 429 ? "warning" : "danger", msg);
        if (pinInput) {
          pinInput.value = "";
          pinInput.focus();
        }
      }).finally(function () {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = "Sign In to Storeboy";
        }
      });
    });
  }

  if (setupForm) {
    setupForm.addEventListener("submit", function (e) {
      e.preventDefault();
      showAlert("", "");

      var idCheck = L
        ? L.validateStoreboyId(setupIdInput ? setupIdInput.value : "")
        : { ok: true, code: (setupIdInput.value || "").trim().toUpperCase() };
      if (!idCheck.ok) {
        showAlert("danger", idCheck.error);
        if (setupIdInput) setupIdInput.focus();
        return;
      }

      var pwCheck = L
        ? L.validatePin(setupPassInput ? setupPassInput.value : "")
        : { ok: true, pin: (setupPassInput.value || "").trim() };
      if (!pwCheck.ok) {
        showAlert("danger", pwCheck.error);
        if (setupPassInput) setupPassInput.focus();
        return;
      }

      var confirmVal = String(setupConfirmInput ? setupConfirmInput.value : "").trim();
      if (confirmVal !== pwCheck.pin) {
        showAlert("danger", "Passwords do not match.");
        if (setupConfirmInput) setupConfirmInput.focus();
        return;
      }

      var fullName = String(setupNameInput ? setupNameInput.value : "").trim() || "Warehouse Storeboy";
      if (setupSubmitBtn) {
        setupSubmitBtn.disabled = true;
        setupSubmitBtn.textContent = "Creating account…";
      }

      var req = S && S.request
        ? S.request("POST", "/api/v1/storeboy/setup", {
            storeboyId: idCheck.code,
            fullName: fullName,
            password: pwCheck.pin,
            pin: pwCheck.pin
          })
        : Promise.resolve({ ok: false, error: "Client API helper missing." });

      req.then(function (res) {
        if (res && res.ok && res.authenticated) {
          window.location.replace(pageUrl("storeboy"));
          return;
        }
        showAlert("danger", (res && res.error) || "Could not complete Storeboy setup.");
      }).finally(function () {
        if (setupSubmitBtn) {
          setupSubmitBtn.disabled = false;
          setupSubmitBtn.textContent = "Set Password & Sign In";
        }
      });
    });
  }
})();
