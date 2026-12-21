/* =====================================================================
   BRUTBOX & CO. — admin-auth.js
   Server-backed admin authentication via HTTP-only session cookies
   enforcing up to 3 concurrent admin seats in SQL.
   ===================================================================== */
(function (global) {
  "use strict";
  var B = global.Brutbox;
  var S = global.BBServer;

  var pageUrl = function (p) {
    return (S && typeof S.pageUrl === "function") ? S.pageUrl(p) : ("/" + String(p || "").replace(/^\/+/, ""));
  };

  var ALLOWED_NEXT = {
    "admin": "admin",
    "/admin": "admin",
    "admin#dashboard": "admin#dashboard",
    "admin#database": "admin#database",
    "admin/inventory": "admin/inventory",
    "/admin/inventory": "admin/inventory",
    "admin.html": "admin",
    "admin.html#dashboard": "admin#dashboard",
    "admin.html#database": "admin#database",
    "inventory.html": "admin/inventory"
  };

  var _status = {
    authenticated: false,
    adminId: null,
    activeCount: 0,
    maxAdmins: null,
    idleTtlSeconds: null,
    needsSetup: false,
    adminIdHint: "admin1"
  };

  function syncConfigLimits(res) {
    if (!res || !B || !B.CONFIG) return;
    if (Number(res.maxAdmins) > 0) B.CONFIG.maxAdmins = Number(res.maxAdmins);
    if (Number(res.idleTtlSeconds) > 0) B.CONFIG.sessionTtlMs = Number(res.idleTtlSeconds) * 1000;
  }

  function sanitizeNext(raw) {
    var clean = String(raw || "").trim().replace(/^\/+/, "");
    if (ALLOWED_NEXT[clean]) return ALLOWED_NEXT[clean];
    if (/^admin(\.html)?#[a-z-]+$/i.test(clean)) return clean.replace(/^admin\.html/i, "admin");
    return "";
  }

  function checkStatus() {
    if (!S) return Promise.resolve(_status);
    return S.request("GET", "/api/admin/auth/status").then(function (res) {
      if (res && res.ok) {
        _status = res;
        S.state.adminStatus = res;
        syncConfigLimits(res);
      }
      return _status;
    });
  }

  function isValid() {
    return Boolean(_status && _status.authenticated);
  }

  function requireSession(nextTarget) {
    return checkStatus().then(function (st) {
      if (!st.authenticated) {
        var next = sanitizeNext(nextTarget);
        location.replace(pageUrl("admin/login?reason=auth" + (next ? "&next=" + encodeURIComponent(next) : "")));
        return false;
      }
      return true;
    });
  }

  function heartbeat() {
    if (!S) return Promise.resolve(false);
    return S.request("POST", "/api/admin/auth/heartbeat").then(function (res) {
      if (res && res.ok) {
        _status.authenticated = true;
        _status.activeCount = res.activeCount;
        if (res.maxAdmins != null) _status.maxAdmins = res.maxAdmins;
        if (res.idleTtlSeconds != null) _status.idleTtlSeconds = res.idleTtlSeconds;
        syncConfigLimits(res);
        return true;
      }
      _status.authenticated = false;
      return false;
    });
  }

  function logout() {
    if (!S) {
      location.replace(pageUrl("admin/login?reason=logout"));
      return Promise.resolve();
    }
    return S.request("POST", "/api/admin/auth/logout").then(function () {
      _status.authenticated = false;
      location.replace(pageUrl("admin/login?reason=logout"));
    });
  }

  function login(id, password) {
    return S.request("POST", "/api/admin/auth/login", { id: id, password: password }).then(function (res) {
      if (res && res.ok) {
        _status.authenticated = true;
        _status.adminId = res.adminId;
        _status.activeCount = res.activeCount;
        if (res.maxAdmins != null) _status.maxAdmins = res.maxAdmins;
        if (res.idleTtlSeconds != null) _status.idleTtlSeconds = res.idleTtlSeconds;
        syncConfigLimits(res);
      }
      return res;
    });
  }

  function setup(id, password) {
    return S.request("POST", "/api/admin/auth/setup", { id: id, password: password }).then(function (res) {
      if (res && res.ok) {
        _status.authenticated = true;
        _status.needsSetup = false;
        _status.adminId = res.adminId;
        _status.activeCount = res.activeCount;
        if (res.maxAdmins != null) _status.maxAdmins = res.maxAdmins;
        if (res.idleTtlSeconds != null) _status.idleTtlSeconds = res.idleTtlSeconds;
        syncConfigLimits(res);
      }
      return res;
    });
  }

  function getMaxAdmins() {
    return Number(
      _status.maxAdmins ||
      (S && S.state && S.state.limits && S.state.limits.adminMaxSessions) ||
      (B && B.CONFIG && B.CONFIG.maxAdmins) ||
      0
    );
  }

  global.AdminAuth = {
    checkStatus: checkStatus,
    isValid: isValid,
    requireSession: requireSession,
    heartbeat: heartbeat,
    logout: logout,
    login: login,
    setup: setup,
    activeCount: function () { return Number(_status.activeCount || 0); },
    maxAdmins: getMaxAdmins,
    adminId: function () { return _status.adminId || ""; }
  };

  document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("admin-login-form");
    var setupForm = document.getElementById("admin-setup-form");
    if (!form) return;

    var alertBox = document.getElementById("login-alert");
    var seats = document.getElementById("seat-count");
    var eyebrow = document.getElementById("admin-gate-eyebrow");
    var titleEl = document.getElementById("admin-login-title");
    var subEl = document.getElementById("admin-login-subtitle");
    var params = new URLSearchParams(location.search);
    var reason = params.get("reason");
    var nextTarget = sanitizeNext(params.get("next"));

    function showAlert(type, text) {
      if (!alertBox) return;
      alertBox.className = "alert alert-" + type;
      alertBox.textContent = text;
      alertBox.hidden = false;
    }

    function refreshSeats(st) {
      if (seats) {
        var max = Number((st && st.maxAdmins) || getMaxAdmins() || 0);
        seats.textContent = (st.activeCount || 0) + (max ? (" of " + max) : "") + " active sessions";
      }
    }

    checkStatus().then(function (st) {
      if (st.authenticated) {
        location.replace(pageUrl(nextTarget || "admin"));
        return;
      }
      refreshSeats(st);

      if (st.needsSetup && setupForm) {
        form.hidden = true;
        setupForm.hidden = false;
        if (eyebrow) eyebrow.textContent = "First-Run Admin Claim";
        if (titleEl) titleEl.textContent = "Initialize Admin Access";
        if (subEl) subEl.textContent = "Create your owner Admin ID and password to secure the SQL control center & database explorer.";
        var hintInp = document.getElementById("setup-admin-id");
        if (hintInp && st.adminIdHint) hintInp.value = st.adminIdHint;
        showAlert("warning", "No admin password is configured yet. Create your owner credentials below to lock admin access.");
      } else {
        form.hidden = false;
        if (setupForm) setupForm.hidden = true;
        var adminIdInput = document.getElementById("admin-id");
        if (adminIdInput && st.adminIdHint && !adminIdInput.value) {
          adminIdInput.placeholder = "e.g. " + st.adminIdHint;
        }
        if (reason === "expired") showAlert("warning", "Your admin session ended. Sign in again with Admin ID and password.");
        else if (reason === "auth") {
          var destLabel = nextTarget === "admin/inventory" ? "Live Inventory" : "Control Center";
          showAlert("warning", "Admin ID and password required to open " + destLabel + ".");
        } else if (reason === "logout") {
          showAlert("success", "Signed out cleanly.");
        } else if (st.configuredViaEnv && subEl) {
          subEl.textContent = "Admin ID: " + (st.adminIdHint || "admin1") + " · Password uses your configured ADMIN_PASSCODE environment secret.";
        }
      }
    });

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var btn = form.querySelector("button[type=submit]");
      if (btn) btn.disabled = true;
      login(document.getElementById("admin-id").value, document.getElementById("admin-password").value)
        .then(function (result) {
          if (result && result.ok) {
            location.replace(pageUrl(nextTarget || "admin"));
            return;
          }
          showAlert("danger", (result && result.error) || "Sign in failed.");
          checkStatus().then(refreshSeats);
          if (btn && !(result && result.blocked)) btn.disabled = false;
        });
    });

    if (setupForm) {
      setupForm.addEventListener("submit", function (e) {
        e.preventDefault();
        var id = document.getElementById("setup-admin-id").value.trim();
        var pw = document.getElementById("setup-admin-pass").value;
        var cf = document.getElementById("setup-admin-confirm").value;
        if (pw !== cf) {
          showAlert("danger", "Admin password confirmation does not match.");
          return;
        }
        var btn = setupForm.querySelector("button[type=submit]");
        if (btn) btn.disabled = true;
        setup(id, pw).then(function (res) {
          if (res && res.ok) {
            location.replace(pageUrl(nextTarget || "admin"));
            return;
          }
          showAlert("danger", (res && res.error) || "Could not initialize admin account.");
          if (btn) btn.disabled = false;
        });
      });
    }
  });
})(window);
