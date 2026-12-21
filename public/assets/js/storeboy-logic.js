/* =====================================================================
   BRUTBOX & CO. — storeboy-logic.js
   Pure, deterministic helpers shared by Storeboy login/scanner UI, Admin QR
   label generator/print sheets, and Node unit tests (UMD).
   ===================================================================== */
(function (root, factory) {
  if (typeof module === "object" && module.exports) {
    var qrLib = null;
    try { qrLib = require("./vendor/qrcode.js"); } catch (e) {}
    module.exports = factory(qrLib);
  } else {
    root.BBStoreboyLogic = factory(root.qrcode || null);
  }
})(typeof globalThis !== "undefined" ? globalThis : this, function (bundledQr) {
  "use strict";

  function getQrFactory() {
    if (typeof bundledQr === "function") return bundledQr;
    if (typeof globalThis !== "undefined" && typeof globalThis.qrcode === "function") {
      return globalThis.qrcode;
    }
    return null;
  }

  function escHtml(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  function validateStoreboyId(raw) {
    var clean = String(raw == null ? "" : raw).trim().toUpperCase().replace(/\s+/g, "");
    if (!clean) {
      return { ok: false, code: "", error: "Enter your Storeboy ID." };
    }
    if (!/^[A-Z0-9_-]{3,32}$/.test(clean)) {
      return { ok: false, code: clean, error: "Storeboy ID must be 3–32 characters (letters, numbers, hyphen, or underscore)." };
    }
    return { ok: true, code: clean, error: "" };
  }

  function validatePin(raw) {
    var secret = String(raw == null ? "" : raw).trim();
    if (!secret) {
      return { ok: false, pin: "", error: "Enter your password or PIN." };
    }
    if (secret.length < 6 || secret.length > 64 || /\s/.test(secret)) {
      return { ok: false, pin: "", error: "Password or PIN must be 6–64 characters without spaces." };
    }
    return { ok: true, pin: secret, error: "" };
  }

  function normalizeQrInput(raw) {
    var trimmed = String(raw == null ? "" : raw).trim();
    if (!trimmed) {
      return { ok: false, code: "", error: "Enter or scan a product QR identifier." };
    }

    var extracted = trimmed;
    if (/^https?:\/\//i.test(trimmed)) {
      try {
        var u = new URL(trimmed);
        var qp = u.searchParams.get("code") || u.searchParams.get("qr") || u.searchParams.get("id");
        if (qp) {
          extracted = qp;
        } else {
          var segs = u.pathname.split("/").filter(Boolean);
          if (segs.length) extracted = segs[segs.length - 1];
        }
      } catch (e) {}
    }

    var clean = String(extracted).toUpperCase().replace(/\s+/g, "");
    if (!clean || clean.length > 40 || !/^[A-Z0-9_-]{3,40}$/.test(clean)) {
      return { ok: false, code: "", error: "Invalid QR identifier. Use letters/numbers/hyphens (e.g. BBQ-7H4K9M)." };
    }
    return { ok: true, code: clean, error: "" };
  }

  function formatAvailabilityStatus(qty, threshold) {
    var limit = Number(threshold) > 0 ? Math.floor(Number(threshold)) : 5;
    var n = Math.max(0, Math.floor(Number(qty) || 0));
    if (n <= 0) {
      return { code: "OUT_OF_STOCK", label: "Out of Stock", tone: "danger", quantity: 0, threshold: limit };
    }
    if (n <= limit) {
      return { code: "LOW_STOCK", label: "Low Stock", tone: "warning", quantity: n, threshold: limit };
    }
    return { code: "IN_STOCK", label: "In Stock", tone: "success", quantity: n, threshold: limit };
  }

  function shouldAcceptScanHit(lastState, rawCode, nowMs, cooldownMs) {
    var parsed = normalizeQrInput(rawCode);
    if (!parsed.ok) {
      return { accept: false, reason: "invalid", code: "", error: parsed.error };
    }
    var cd = Number(cooldownMs) >= 0 ? Number(cooldownMs) : 2200;
    var now = Number(nowMs) || Date.now();
    if (lastState && lastState.code === parsed.code && (now - Number(lastState.at || 0)) < cd) {
      return { accept: false, reason: "cooldown", code: parsed.code };
    }
    return {
      accept: true,
      reason: "accepted",
      code: parsed.code,
      nextState: { code: parsed.code, at: now }
    };
  }

  function buildQrMatrix(text, ecLevel) {
    var factory = getQrFactory();
    if (!factory) {
      throw new Error("Offline QR generator library (qrcode.js) is not loaded.");
    }
    var clean = String(text == null ? "" : text).trim();
    if (!clean) {
      throw new Error("QR payload text cannot be empty.");
    }
    var qr = factory(0, ecLevel || "M");
    qr.addData(clean);
    qr.make();
    var count = qr.getModuleCount();
    var modules = [];
    for (var r = 0; r < count; r++) {
      var row = [];
      for (var c = 0; c < count; c++) {
        row.push(Boolean(qr.isDark(r, c)));
      }
      modules.push(row);
    }
    return { count: count, modules: modules };
  }

  function generateQrSvg(text, opts) {
    var o = opts || {};
    var matrix = buildQrMatrix(text, o.ecLevel || "M");
    var margin = o.margin != null ? Math.max(1, Number(o.margin)) : 3;
    var sizePx = Math.max(96, Number(o.size) || 240);
    var fg = String(o.fg || "#182536");
    var bg = String(o.bg || "#ffffff");
    var totalUnits = matrix.count + margin * 2;
    var rects = "";
    for (var r = 0; r < matrix.count; r++) {
      for (var c = 0; c < matrix.count; c++) {
        if (matrix.modules[r][c]) {
          rects += '<rect x="' + (c + margin) + '" y="' + (r + margin) + '" width="1" height="1"/>';
        }
      }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + totalUnits + ' ' + totalUnits +
      '" width="' + sizePx + '" height="' + sizePx + '" shape-rendering="crispEdges" role="img" aria-label="QR Code for ' +
      escHtml(text) + '"><rect width="' + totalUnits + '" height="' + totalUnits + '" fill="' + escHtml(bg) + '"/>' +
      '<g fill="' + escHtml(fg) + '">' + rects + "</g></svg>";
  }

  function renderQrCanvas(canvas, text, opts) {
    if (!canvas || !canvas.getContext) return false;
    var o = opts || {};
    var matrix = buildQrMatrix(text, o.ecLevel || "M");
    var margin = o.margin != null ? Math.max(1, Number(o.margin)) : 3;
    var targetSize = Math.max(120, Number(o.size) || 320);
    var fg = String(o.fg || "#182536");
    var bg = String(o.bg || "#ffffff");
    var totalUnits = matrix.count + margin * 2;
    var cellPx = Math.max(2, Math.floor(targetSize / totalUnits));
    var exactPx = cellPx * totalUnits;

    canvas.width = exactPx;
    canvas.height = exactPx;
    var ctx = canvas.getContext("2d");
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, exactPx, exactPx);
    ctx.fillStyle = fg;
    for (var r = 0; r < matrix.count; r++) {
      for (var c = 0; c < matrix.count; c++) {
        if (matrix.modules[r][c]) {
          ctx.fillRect((c + margin) * cellPx, (r + margin) * cellPx, cellPx, cellPx);
        }
      }
    }
    return true;
  }

  function generateQrDataUrl(text, opts) {
    var svg = generateQrSvg(text, opts);
    return "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
  }

  function buildPrintSheetHtml(items, opts) {
    var list = Array.isArray(items) ? items : [];
    var o = opts || {};
    var title = o.title || "BRUTBOX & CO. — Product Variant QR Labels";
    var cards = list.map(function (item) {
      var code = String(item.qrIdentifier || "");
      var svg = code ? generateQrSvg(code, { size: 168, margin: 3, fg: "#111111", bg: "#ffffff" }) : "";
      return '<article class="qr-print-card">' +
        '<div class="qr-print-brand">BRUTBOX &amp; CO.</div>' +
        '<div class="qr-print-graphic">' + svg + '</div>' +
        '<div class="qr-print-id">' + escHtml(code) + '</div>' +
        '<div class="qr-print-name">' + escHtml(item.productName || "") + '</div>' +
        '<div class="qr-print-meta">' + escHtml(item.color || "") + " &middot; " + escHtml(item.size || "") + '</div>' +
        '<div class="qr-print-sku">SKU: ' + escHtml(item.sku || "") + '</div>' +
      '</article>';
    }).join("");

    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8" />' +
      '<title>' + escHtml(title) + '</title>' +
      '<style>' +
        '*{box-sizing:border-box}body{margin:0;padding:18px;font-family:system-ui,-apple-system,Roboto,sans-serif;color:#111;background:#fff}' +
        '.sheet-bar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px;padding-bottom:10px;border-bottom:1px solid #ddd}' +
        '.sheet-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}' +
        '.qr-print-card{border:1px solid #ccc;border-radius:8px;padding:12px;text-align:center;break-inside:avoid;page-break-inside:avoid}' +
        '.qr-print-brand{font-size:10px;letter-spacing:0.14em;font-weight:700;color:#182536;margin-bottom:6px}' +
        '.qr-print-graphic{display:flex;justify-content:center;margin:4px 0}' +
        '.qr-print-id{font-family:ui-monospace,monospace;font-size:13px;font-weight:700;letter-spacing:0.06em;margin-top:4px}' +
        '.qr-print-name{font-size:12px;font-weight:700;margin-top:4px;line-height:1.3}' +
        '.qr-print-meta{font-size:11px;color:#444;margin-top:2px}' +
        '.qr-print-sku{font-family:ui-monospace,monospace;font-size:10px;color:#555;margin-top:3px}' +
        '.btn-print{padding:8px 14px;background:#182536;color:#fff;border:0;border-radius:6px;font-weight:600;cursor:pointer}' +
        '@media print{.sheet-bar{display:none!important}body{padding:6px}}' +
      '</style></head><body>' +
      '<div class="sheet-bar"><strong>' + escHtml(title) + ' (' + list.length + ' label' + (list.length === 1 ? "" : "s") + ')</strong>' +
      '<button type="button" class="btn-print" onclick="window.print()">Print Labels</button></div>' +
      '<section class="sheet-grid">' + cards + '</section>' +
      '</body></html>';
  }

  return {
    validateStoreboyId: validateStoreboyId,
    validatePin: validatePin,
    validatePassword: validatePin,
    normalizeQrInput: normalizeQrInput,
    formatAvailabilityStatus: formatAvailabilityStatus,
    shouldAcceptScanHit: shouldAcceptScanHit,
    buildQrMatrix: buildQrMatrix,
    generateQrSvg: generateQrSvg,
    renderQrCanvas: renderQrCanvas,
    generateQrDataUrl: generateQrDataUrl,
    buildPrintSheetHtml: buildPrintSheetHtml
  };
});
