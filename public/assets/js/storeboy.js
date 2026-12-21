/* =====================================================================
   BRUTBOX & CO. — storeboy.js
   Read-only Storeboy client controller:
   - Dashboard (Manual ID Entry + Camera QR Scanner)
   - Manual QR identifier lookup
   - Live device camera QR scanning via BarcodeDetector or offline jsQR
   - Clean MediaStreamTrack cleanup on result, navigation, pagehide, logout
   ===================================================================== */
(function () {
  "use strict";

  var S = window.BBServer;
  var L = window.BBStoreboyLogic;
  var boot = window.BB_STOREBOY || {};
  function pageUrl(p) {
    return (S && typeof S.pageUrl === "function") ? S.pageUrl(p) : ("/" + String(p || "").replace(/^\/+/, ""));
  }

  if (S && boot.csrfToken) {
    S.state.csrfToken = boot.csrfToken;
  }

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  var viewDash = $("sb-view-dashboard");
  var viewManual = $("sb-view-manual");
  var viewScanner = $("sb-view-scanner");
  var viewResult = $("sb-view-result");

  var qrInput = $("sb-qr-input");
  var manualForm = $("sb-manual-form");
  var manualSubmit = $("sb-manual-submit");
  var manualAlert = $("sb-manual-alert");

  var videoEl = $("sb-video");
  var canvasEl = $("sb-scan-canvas");
  var camFrame = $("sb-cam-frame");
  var camStatus = $("sb-cam-status");
  var scannerAlert = $("sb-scanner-alert");
  var camSwitchBtn = $("sb-cam-switch");

  var state = {
    lastMode: "manual",
    stream: null,
    rafId: 0,
    lastScanTick: 0,
    lastHit: null,
    facingMode: "environment",
    lookingUp: false
  };

  function showAlert(el, kind, msg) {
    if (!el) return;
    if (!msg) {
      el.hidden = true;
      el.textContent = "";
      el.className = "sb-alert";
      return;
    }
    el.hidden = false;
    el.className = "sb-alert sb-alert-" + (kind || "danger");
    el.textContent = msg;
  }

  function stopScanner() {
    if (state.rafId) {
      cancelAnimationFrame(state.rafId);
      state.rafId = 0;
    }
    if (state.stream) {
      try {
        state.stream.getTracks().forEach(function (t) { t.stop(); });
      } catch (e) {}
      state.stream = null;
    }
    if (videoEl) {
      try { videoEl.pause(); } catch (e) {}
      videoEl.srcObject = null;
    }
  }

  function showView(name) {
    if (name !== "scanner") {
      stopScanner();
    }
    if (viewDash) viewDash.hidden = name !== "dashboard";
    if (viewManual) viewManual.hidden = name !== "manual";
    if (viewScanner) viewScanner.hidden = name !== "scanner";
    if (viewResult) viewResult.hidden = name !== "result";
  }

  function openManual(prefill) {
    state.lastMode = "manual";
    showAlert(manualAlert, "", "");
    showView("manual");
    if (qrInput) {
      if (typeof prefill === "string") qrInput.value = prefill;
      setTimeout(function () { qrInput.focus(); }, 30);
    }
  }

  function renderResult(item) {
    showView("result");
    var st = L
      ? L.formatAvailabilityStatus(item.availableQuantity, item.lowStockThreshold)
      : { code: item.stockStatus, label: item.stockLabel, tone: item.availableQuantity > 5 ? "success" : (item.availableQuantity > 0 ? "warning" : "danger") };

    var banner = $("sb-result-banner");
    if (banner) banner.className = "sb-result-banner is-" + st.tone;
    if ($("sb-result-status-pill")) $("sb-result-status-pill").textContent = st.label || st.code.replace(/_/g, " ");
    if ($("sb-result-qty")) {
      var u = Number(item.availableQuantity || 0);
      $("sb-result-qty").textContent = u + (u === 1 ? " unit" : " units");
    }

    var checkedEl = $("sb-result-checked-at");
    if (checkedEl) {
      var dt = item.checkedAt ? new Date(item.checkedAt) : new Date();
      checkedEl.textContent = "Checked " + dt.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit", second: "2-digit" }) + " · " + (item.lookupMethod === "camera" ? "QR Camera" : "Manual ID");
    }

    var mediaEl = $("sb-result-media");
    if (mediaEl) {
      var imgUrl = item.primaryImage ? (S && S.resolveUrl ? S.resolveUrl(item.primaryImage) : item.primaryImage) : "";
      if (imgUrl) {
        mediaEl.innerHTML = "<img class='sb-result-thumb' src='" + esc(imgUrl) + "' alt='" + esc(item.productName) + "' />";
      } else {
        var initial = String(item.productName || "B").charAt(0).toUpperCase();
        mediaEl.innerHTML = "<div class='sb-result-thumb-empty' aria-hidden='true'>" + esc(initial) + "</div>";
      }
    }

    if ($("sb-result-category")) $("sb-result-category").textContent = item.categoryName || "Product";
    if ($("sb-result-title")) $("sb-result-title").textContent = item.productName || "";
    if ($("sb-result-price")) {
      var cur = item.currencySymbol || boot.currencySymbol || "৳";
      $("sb-result-price").textContent = cur + Math.round(Number(item.sellingPrice) || 0).toLocaleString("en-US");
    }

    var specsHost = $("sb-result-specs");
    if (specsHost) {
      var cells = [
        "<div class='sb-spec-cell'><dt>Colour</dt><dd><span class='sb-color-dot' style='background:" +
          esc(item.colorHex || "#4a4f57") + "'></span>" + esc(item.color || "-") + "</dd></div>",
        "<div class='sb-spec-cell'><dt>Size</dt><dd>" + esc(item.size || "-") + "</dd></div>",
        "<div class='sb-spec-cell'><dt>SKU</dt><dd class='sb-mono'>" + esc(item.sku || "-") + "</dd></div>",
        "<div class='sb-spec-cell'><dt>QR Identifier</dt><dd class='sb-mono'>" + esc(item.qrIdentifier || "-") + "</dd></div>"
      ];
      if (item.shelfLocation) {
        cells.push("<div class='sb-spec-cell'><dt>Shelf / Bin</dt><dd class='sb-mono'>" + esc(item.shelfLocation) + "</dd></div>");
      }
      specsHost.innerHTML = cells.join("");
    }
  }

  function performLookup(rawCode, method) {
    if (state.lookingUp) return;
    var parsed = L ? L.normalizeQrInput(rawCode) : { ok: true, code: String(rawCode || "").trim().toUpperCase() };
    if (!parsed.ok) {
      if (method === "camera") {
        showAlert(scannerAlert, "danger", parsed.error);
      } else {
        showAlert(manualAlert, "danger", parsed.error);
      }
      return;
    }

    state.lookingUp = true;
    state.lastMode = method === "camera" ? "camera" : "manual";
    if (method !== "camera" && manualSubmit) {
      manualSubmit.disabled = true;
      manualSubmit.textContent = "Checking stock…";
    }
    if (method === "camera" && camStatus) {
      camStatus.textContent = "Found " + parsed.code + " — fetching live stock…";
    }

    var url = "/api/v1/storeboy/lookup?code=" + encodeURIComponent(parsed.code) + "&method=" + encodeURIComponent(state.lastMode);
    var req = S && S.request
      ? S.request("GET", url)
      : Promise.resolve({ ok: false, error: "Client API helper missing." });

    req.then(function (res) {
      if (res && res._status === 401) {
        stopScanner();
        window.location.replace(pageUrl("storeboy/login?reason=expired"));
        return;
      }
      if (res && res.ok && res.item) {
        stopScanner();
        renderResult(res.item);
        return;
      }

      var msg = (res && res.error) || "Unable to retrieve stock information.";
      if (method === "camera") {
        stopScanner();
        openManual(parsed.code);
        showAlert(manualAlert, res && res._status === 410 ? "warning" : "danger", msg);
      } else {
        showAlert(manualAlert, res && res._status === 410 ? "warning" : "danger", msg);
      }
    }).finally(function () {
      state.lookingUp = false;
      if (manualSubmit) {
        manualSubmit.disabled = false;
        manualSubmit.textContent = "Check Stock";
      }
    });
  }

  function startScanner() {
    state.lastMode = "camera";
    showView("scanner");
    showAlert(scannerAlert, "", "");
    if (camFrame) camFrame.hidden = false;

    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== "function") {
      if (camFrame) camFrame.hidden = true;
      showAlert(
        scannerAlert,
        "warning",
        "Camera scanning requires a supported browser over HTTPS or localhost. Use Manual Product ID Entry instead."
      );
      if (camStatus) camStatus.textContent = "Camera unavailable on this origin.";
      return;
    }

    if (camStatus) camStatus.textContent = "Starting camera…";
    stopScanner();

    navigator.mediaDevices.getUserMedia({
      audio: false,
      video: {
        facingMode: { ideal: state.facingMode },
        width: { ideal: 1280 },
        height: { ideal: 720 }
      }
    }).then(function (stream) {
      state.stream = stream;
      if (videoEl) {
        videoEl.srcObject = stream;
        videoEl.play().catch(function () {});
      }
      if (navigator.mediaDevices.enumerateDevices && camSwitchBtn) {
        navigator.mediaDevices.enumerateDevices().then(function (devs) {
          var cams = devs.filter(function (d) { return d.kind === "videoinput"; });
          camSwitchBtn.hidden = cams.length < 2;
        }).catch(function () {});
      }
      if (camStatus) camStatus.textContent = "Align BRUTBOX product QR code inside the frame.";
      beginScanLoop();
    }).catch(function (err) {
      if (camFrame) camFrame.hidden = true;
      var msg = "Could not access camera. Use Manual Product ID Entry instead.";
      if (err && (err.name === "NotAllowedError" || err.name === "PermissionDeniedError")) {
        msg = "Camera permission was denied. Allow camera access in your browser settings or use Manual Product ID Entry.";
      } else if (err && err.name === "NotFoundError") {
        msg = "No camera hardware was detected on this device. Use Manual Product ID Entry.";
      }
      showAlert(scannerAlert, "warning", msg);
      if (camStatus) camStatus.textContent = "Camera inactive.";
    });
  }

  function beginScanLoop() {
    var detector = null;
    if (typeof window.BarcodeDetector === "function") {
      try {
        detector = new window.BarcodeDetector({ formats: ["qr_code"] });
      } catch (e) {
        detector = null;
      }
    }

    function step(ts) {
      if (!state.stream) return;
      if (videoEl && videoEl.readyState >= 2 && (ts - state.lastScanTick) >= 130 && !state.lookingUp) {
        state.lastScanTick = ts;

        if (detector) {
          detector.detect(videoEl).then(function (codes) {
            if (!state.stream || state.lookingUp || !codes || !codes.length) return;
            handleDecodedText(codes[0].rawValue || "");
          }).catch(function () {
            scanWithJsQr();
          });
        } else {
          scanWithJsQr();
        }
      }
      state.rafId = requestAnimationFrame(step);
    }

    function scanWithJsQr() {
      if (typeof window.jsQR !== "function" || !canvasEl || !videoEl) return;
      var vw = videoEl.videoWidth || 0;
      var vh = videoEl.videoHeight || 0;
      if (vw < 32 || vh < 32) return;
      var maxSide = 560;
      var scale = Math.min(1, maxSide / Math.max(vw, vh));
      var w = Math.max(64, Math.floor(vw * scale));
      var h = Math.max(64, Math.floor(vh * scale));
      if (canvasEl.width !== w || canvasEl.height !== h) {
        canvasEl.width = w;
        canvasEl.height = h;
      }
      var ctx = canvasEl.getContext("2d", { willReadFrequently: true });
      ctx.drawImage(videoEl, 0, 0, w, h);
      var imgData = ctx.getImageData(0, 0, w, h);
      var hit = window.jsQR(imgData.data, w, h, { inversionAttempts: "attemptBoth" });
      if (hit && hit.data) {
        handleDecodedText(hit.data);
      }
    }

    state.rafId = requestAnimationFrame(step);
  }

  function handleDecodedText(rawText) {
    if (!rawText || state.lookingUp) return;
    if (L && typeof L.shouldAcceptScanHit === "function") {
      var res = L.shouldAcceptScanHit(state.lastHit, rawText, Date.now(), 2200);
      if (!res.accept) {
        if (res.reason === "invalid") {
          showAlert(scannerAlert, "warning", res.error);
        }
        return;
      }
      state.lastHit = res.nextState;
      performLookup(res.code, "camera");
    } else {
      performLookup(rawText, "camera");
    }
  }

  function doLogout() {
    stopScanner();
    var req = S && S.request
      ? S.request("POST", "/api/v1/storeboy/logout")
      : Promise.resolve({ ok: true });
    req.finally(function () {
      window.location.replace(pageUrl("storeboy/login?reason=logout"));
    });
  }

  /* ---------- Event Wiring ---------- */
  if ($("sb-card-manual")) {
    $("sb-card-manual").addEventListener("click", function () { openManual(""); });
  }
  if ($("sb-card-camera")) {
    $("sb-card-camera").addEventListener("click", startScanner);
  }
  document.querySelectorAll("[data-sb-home]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      showAlert(manualAlert, "", "");
      showAlert(scannerAlert, "", "");
      showView("dashboard");
    });
  });

  if (qrInput) {
    qrInput.addEventListener("input", function () {
      var pos = qrInput.selectionStart;
      qrInput.value = qrInput.value.toUpperCase();
      try { qrInput.setSelectionRange(pos, pos); } catch (e) {}
    });
  }
  if ($("sb-manual-clear")) {
    $("sb-manual-clear").addEventListener("click", function () {
      if (qrInput) {
        qrInput.value = "";
        qrInput.focus();
      }
      showAlert(manualAlert, "", "");
    });
  }
  if ($("sb-manual-to-cam")) {
    $("sb-manual-to-cam").addEventListener("click", startScanner);
  }
  if (manualForm) {
    manualForm.addEventListener("submit", function (e) {
      e.preventDefault();
      performLookup(qrInput ? qrInput.value : "", "manual");
    });
  }

  if (camSwitchBtn) {
    camSwitchBtn.addEventListener("click", function () {
      state.facingMode = state.facingMode === "environment" ? "user" : "environment";
      startScanner();
    });
  }
  if ($("sb-cam-to-manual")) {
    $("sb-cam-to-manual").addEventListener("click", function () { openManual(""); });
  }
  if ($("sb-cam-stop")) {
    $("sb-cam-stop").addEventListener("click", function () {
      stopScanner();
      showView("dashboard");
    });
  }

  if ($("sb-scan-another")) {
    $("sb-scan-another").addEventListener("click", function () {
      state.lastHit = null;
      if (state.lastMode === "camera") {
        startScanner();
      } else {
        openManual("");
      }
    });
  }

  if ($("sb-logout-btn")) $("sb-logout-btn").addEventListener("click", doLogout);
  if ($("sb-result-logout")) $("sb-result-logout").addEventListener("click", doLogout);

  window.addEventListener("pagehide", stopScanner);
  document.addEventListener("visibilitychange", function () {
    if (document.hidden) stopScanner();
  });
})();
