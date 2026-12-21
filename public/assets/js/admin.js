/* =====================================================================
   BRUTBOX & CO. — admin.js
   Admin control center: dashboard, storage monitor, upload, products &
   stock editing, orders & delivery (with stock restore on cancel),
   review moderation, coupon management, reports, and activity log.
   Requires store-logic.js, catalog-data.js, orders.js, admin-core.js,
   and admin-auth.js to be loaded first.
   ===================================================================== */
(function () {
  "use strict";

  var B = window.Brutbox;
  var A = window.AdminAuth;
  var S = window.BBServer;
  var L = window.BBLogic;
  var DAY = 864e5;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var esc = B.esc, money = B.money;

  function getAdminLimits() {
    var lim = (S && typeof S.limits === "function" ? S.limits() : (S && S.state && S.state.limits)) || {};
    var maxBytes = Number(lim.uploadMaxBytes) || 15728640;
    var recW = Number(lim.recommendedWidth) || 1200;
    var recH = Number(lim.recommendedHeight) || 1200;
    return {
      galleryMaxPhotos: Number(lim.galleryMaxPhotos) || 8,
      stagingMaxBatch: Number(lim.stagingMaxBatch) || 24,
      uploadMaxBytes: maxBytes,
      uploadMaxMbLabel: (maxBytes / (1024 * 1024)).toFixed(1).replace(/\.0$/, ""),
      recommendedWidth: recW,
      recommendedHeight: recH,
      chunkMaxFiles: Number(lim.chunkMaxFiles) || 4
    };
  }

  /* ---------- Data access ---------- */
  function products() { return B.read(B.KEY.products, []); }
  function orders() { return B.read(B.KEY.orders, []); }
  function reviews() { return B.read(B.KEY.reviews, []); }
  function coupons() {
    var raw = B.read(B.KEY.coupons, []);
    return L ? L.normalizeCoupons(raw) : raw;
  }
  function saveProducts(list) { return B.write(B.KEY.products, list); }
  function saveReviews(list) { return B.write(B.KEY.reviews, list); }
  function saveCoupons(list) { return B.write(B.KEY.coupons, list); }
  function startOfDay(t) { var d = new Date(t); d.setHours(0, 0, 0, 0); return d.getTime(); }
  function orderUnits(o) { return (o.items || []).reduce(function (s, i) { return s + Number(i.qty || 0); }, 0); }
  function fmtDay(t) { return new Date(t).toLocaleDateString("en-GB", { day: "2-digit", month: "short" }); }

  /* ---------- Notifications ---------- */
  var TOAST_MS = { success: 3800, warning: 5000, danger: 6500 };
  var ICON = { success: "\u2713", warning: "!", danger: "\u00D7" };

  function alertBox(type, text) {
    var root = $("#toast-root");
    if (!root) return null;
    var t = document.createElement("div");
    t.className = "toast toast-" + (type || "success");
    t.setAttribute("role", type === "danger" ? "alert" : "status");
    t.innerHTML = "<span class='toast-icon' aria-hidden='true'>" + ICON[type || "success"] + "</span>" +
      "<span class='toast-text'></span>" +
      "<button type='button' class='toast-x' aria-label='Dismiss notification'>&times;</button>";
    t.querySelector(".toast-text").textContent = text;
    root.appendChild(t);
    while (root.children.length > 3) root.firstElementChild.remove();

    var timer = null;
    function dismiss() {
      clearTimeout(timer);
      if (!t.parentNode) return;
      t.classList.remove("is-in");
      t.classList.add("is-out");
      setTimeout(function () { if (t.parentNode) t.remove(); }, 260);
    }
    function start() { timer = setTimeout(dismiss, TOAST_MS[type] || TOAST_MS.success); }
    t.querySelector(".toast-x").addEventListener("click", dismiss);
    t.addEventListener("mouseenter", function () { clearTimeout(timer); });
    t.addEventListener("mouseleave", start);
    requestAnimationFrame(function () { t.classList.add("is-in"); });
    start();
    return t;
  }

  var DISMISSED_KEY = "bb_dismissed_alerts";
  function dismissedList() {
    try { return JSON.parse(sessionStorage.getItem(DISMISSED_KEY) || "[]"); } catch (e) { return []; }
  }
  var lastStripHtml = "";
  function setPersistent(list) {
    var strip = $("#status-strip");
    if (!strip) return;
    var dismissed = dismissedList();
    var shown = list.filter(function (a) { return dismissed.indexOf(a.text) < 0; });
    var html = shown.map(function (a) {
      return "<div class='status-item is-" + a.type + "' data-text='" + esc(a.text) + "'>" +
        "<span class='status-badge-tag'>" + esc(a.kind || "Notice") + "</span>" +
        "<span class='status-text'>" + esc(a.text) + "</span>" +
        "<button type='button' class='status-x' aria-label='Dismiss this notice'>&times;</button></div>";
    }).join("");
    if (html === lastStripHtml) return;
    lastStripHtml = html;
    strip.innerHTML = html;
    strip.hidden = !shown.length;
  }
  if ($("#status-strip")) {
    $("#status-strip").addEventListener("click", function (e) {
      var btn = e.target.closest(".status-x");
      if (!btn) return;
      var item = btn.closest(".status-item");
      var list = dismissedList();
      list.push(item.getAttribute("data-text"));
      sessionStorage.setItem(DISMISSED_KEY, JSON.stringify(list.slice(-50)));
      lastStripHtml = "";
      item.classList.add("is-out");
      setTimeout(function () { renderDashboard(); }, 220);
    });
  }

  function storageUsage() {
    return L ? L.estimateStorageUsage() : { usedBytes: 0, quotaBytes: 5242880, percent: 0, nearFull: false };
  }

  /* ---------- Sales analytics ---------- */
  function dailySeries(days) {
    var today = startOfDay(Date.now()), out = [];
    for (var i = days - 1; i >= 0; i--) {
      var start = today - i * DAY;
      out.push({ start: start, label: fmtDay(start), revenue: 0, orders: 0, units: 0 });
    }
    orders().forEach(function (o) {
      if (o.status === "cancelled") return;
      var t = Date.parse(o.at);
      out.forEach(function (b) {
        if (t >= b.start && t < b.start + DAY) {
          b.revenue += Number(o.total) || 0; b.orders++; b.units += orderUnits(o);
        }
      });
    });
    return out;
  }

  function spikeAlerts() {
    var series = dailySeries(21);
    var nowT = Date.now();
    function windowRevenue(from, to) {
      return orders().reduce(function (sum, o) {
        if (o.status === "cancelled") return sum;
        var t = Date.parse(o.at);
        return (t > from && t <= to) ? sum + (Number(o.total) || 0) : sum;
      }, 0);
    }
    var rolling = windowRevenue(nowT - DAY, nowT);
    var base = [];
    for (var k = 1; k <= 7; k++) base.push(windowRevenue(nowT - (k + 1) * DAY, nowT - k * DAY));
    var avg = base.reduce(function (s, v) { return s + v; }, 0) / 7;
    var found = [];

    if (rolling >= B.CONFIG.spikeMinRevenue && rolling >= avg * B.CONFIG.spikeMultiple) {
      // With no trading history yet there is no average to compare against,
      // so the alert states the figure instead of printing a meaningless ratio.
      found.push({
        type: "danger",
        kind: "Spike",
        text: avg
          ? "Sudden sales spike in the last 24 hours: " + money(rolling) + ", about " + (rolling / avg).toFixed(1) + "\u00D7 the usual daily average of " + money(avg) + "."
          : "First sales recorded in the last 24 hours: " + money(rolling) + ". There is no earlier daily average to compare against yet."
      });
    } else if (avg >= B.CONFIG.spikeMinRevenue && rolling < avg * 0.5) {
      found.push({ type: "warning", kind: "Drop", text: "Sales are unusually low in the last 24 hours: " + money(rolling) + " against a usual daily average of " + money(avg) + "." });
    }

    var demand = [];
    var yStart = startOfDay(Date.now()) - DAY;
    var priorStart = yStart - 14 * DAY;
    products().forEach(function (p) {
      var recent = 0, prior = 0;
      orders().forEach(function (o) {
        if (o.status === "cancelled") return;
        var t = Date.parse(o.at);
        (o.items || []).forEach(function (i) {
          if (i.productId !== p.id) return;
          if (t >= yStart) recent += Number(i.qty) || 0;
          else if (t >= priorStart) prior += Number(i.qty) || 0;
        });
      });
      var priorAvg = prior / 7;
      if (recent >= 8 && recent >= 3 * Math.max(priorAvg, 1)) {
        demand.push({ recent: recent, text: p.name + " is selling fast: " + recent + " units in the last 2 days (usual about " + Math.round(priorAvg) + ")." });
      }
    });
    demand.sort(function (a, b) { return b.recent - a.recent; }).slice(0, 2).forEach(function (d) {
      found.push({ type: "warning", kind: "Demand", text: d.text });
    });
    return { list: found, series: series, avg: avg, last: series[series.length - 1], rolling: rolling };
  }

  function lowStockList() {
    return products().filter(function (p) {
      var t = B.totalStock(p.stock);
      return !p.hidden && t <= B.CONFIG.lowStock;
    });
  }

  /* ---------- Dashboard ---------- */
  function renderDashboard() {
    var all = orders().filter(function (o) { return o.status !== "cancelled"; });
    var totalRev = all.reduce(function (s, o) { return s + (Number(o.total) || 0); }, 0);
    var units = all.reduce(function (s, o) { return s + orderUnits(o); }, 0);
    var week = dailySeries(7).reduce(function (s, b) { return s + b.revenue; }, 0);
    var spike = spikeAlerts();
    var usage = storageUsage();

    $("#kpis").innerHTML = [
      kpi("Today so far", money(spike.last.revenue), spike.last.orders + " orders"),
      kpi("Last 7 days", money(week), ""),
      kpi("All-time revenue", money(totalRev), all.length + " active orders"),
      kpi("Units sold", units.toLocaleString("en-US"), "all time"),
      kpi("Avg order value", money(all.length ? totalRev / all.length : 0), ""),
      kpi("Active admins", A.activeCount() + " / " + A.maxAdmins(), "sessions in use")
    ].join("");

    var storageHost = $("#storage-meter");
    if (storageHost) {
      var usedKB = Math.round(usage.usedBytes / 1024);
      var quotaKB = Math.round(usage.quotaBytes / 1024);
      var dbStats = (S && S.state && S.state.dbStats) || {};
      var dbKB = Math.max(1, Math.round(Number(dbStats.dbBytes || 0) / 1024));
      var engineEl = $("#db-engine-label");
      if (engineEl && dbStats.engine) engineEl.textContent = dbStats.engine;
      storageHost.innerHTML =
        "<div class='sql-storage-grid'>" +
          "<div class='sql-storage-box'>" +
            "<div class='storage-bar-head'><span>Server database</span><strong>" + dbKB.toLocaleString("en-US") + " KB</strong></div>" +
            "<p class='muted small' style='margin:0;'>" + products().length + " products · " + orders().length + " orders · " + reviews().length + " reviews persisted on server.</p>" +
          "</div>" +
          "<div class='sql-storage-box'>" +
            "<div class='storage-bar-head'><span>Browser localStorage cache</span><strong class='" + (usage.nearFull ? "text-danger" : "") + "'>" + usedKB.toLocaleString("en-US") + " KB / " + quotaKB.toLocaleString("en-US") + " KB (" + usage.percent + "%)</strong></div>" +
            "<div class='bar-track'><div style='width:" + usage.percent + "%' class='" + (usage.nearFull ? "is-danger" : "") + "'></div></div>" +
          "</div>" +
        "</div>";
    }

    drawChart($("#revenue-chart"), spike.series.slice(-14));

    var low = lowStockList();
    $("#low-stock").innerHTML = low.length
      ? "<ul class='plain-list'>" + low.map(function (p) {
          var t = B.totalStock(p.stock);
          return "<li><span>" + esc(p.name) + "</span><strong class='" + (t === 0 ? "text-danger" : "text-warning") + "'>" + (t === 0 ? "Sold out" : "Only " + t + " left") + "</strong></li>";
        }).join("") + "</ul>"
      : "<p class='muted'>All products are above the low-stock level.</p>";

    var sales = {};
    all.forEach(function (o) {
      (o.items || []).forEach(function (i) {
        var key = i.name;
        sales[key] = sales[key] || { units: 0, revenue: 0 };
        sales[key].units += Number(i.qty) || 0;
        sales[key].revenue += (Number(i.qty) || 0) * (Number(i.price) || 0);
      });
    });
    var top = Object.keys(sales).map(function (k) { return { name: k, units: sales[k].units, revenue: sales[k].revenue }; })
      .sort(function (a, b) { return b.units - a.units; }).slice(0, 5);
    $("#best-sellers").innerHTML = top.length
      ? "<ol class='plain-list'>" + top.map(function (t) {
          return "<li><span>" + esc(t.name) + "</span><strong>" + t.units + " sold · " + money(t.revenue) + "</strong></li>";
        }).join("") + "</ol>"
      : "<p class='muted'>No sales yet.</p>";

    var persist = [];
    if (usage.nearFull) {
      persist.push({ type: "danger", kind: "Storage", text: "Browser storage is " + usage.percent + "% full. Delete old uploaded photos to avoid quota errors." });
    }
    if (low.length) {
      persist.push({ type: "danger", kind: "Stock", text: "Low stock: " + low.length + " product" + (low.length === 1 ? "" : "s") + " at " + B.CONFIG.lowStock + " or fewer units." });
    }
    spike.list.forEach(function (a) { persist.push({ type: a.type, kind: a.kind, text: a.text }); });
    setPersistent(persist);
  }

  function kpi(label, value, sub) {
    return '<div class="kpi"><span class="kpi-label">' + esc(label) + '</span><strong class="kpi-value">' + esc(value) + '</strong><span class="kpi-sub">' + esc(sub) + "</span></div>";
  }

  function drawChart(host, series) {
    var W = 600, H = 220, pad = 28;
    var max = Math.max.apply(null, series.map(function (s) { return s.revenue; }).concat([1]));
    var bw = (W - pad * 2) / series.length;
    var bars = series.map(function (s, i) {
      var h = (s.revenue / max) * (H - pad * 2);
      var x = pad + i * bw + bw * 0.15;
      var y = H - pad - h;
      var cls = i === series.length - 1 ? "bar bar-today" : "bar";
      return '<g><title>' + esc(s.label) + ": " + money(s.revenue) + " · " + s.orders + " orders</title>" +
        '<rect class="' + cls + '" x="' + x.toFixed(1) + '" y="' + y.toFixed(1) + '" width="' + (bw * 0.7).toFixed(1) + '" height="' + Math.max(h, 1).toFixed(1) + '" rx="3"/>' +
        (i % 2 === 0 || series.length <= 8 ? '<text class="axis" x="' + (x + bw * 0.35).toFixed(1) + '" y="' + (H - 8) + '" text-anchor="middle">' + esc(s.label) + "</text>" : "") + "</g>";
    }).join("");
    host.innerHTML = '<svg viewBox="0 0 ' + W + " " + H + '" role="img" aria-label="Revenue per day"><line class="grid" x1="' + pad + '" x2="' + (W - pad) + '" y1="' + (H - pad) + '" y2="' + (H - pad) + '"/>' + bars + "</svg>";
  }

  /* ---------- Shared Helpers & Studio Delegation ---------- */
  function processImage(file) {
    var lim = getAdminLimits();
    return new Promise(function (resolve, reject) {
      if (!file || !/^image\/(jpeg|jpg|pjpeg|png|webp)$/i.test(file.type || "")) {
        return reject(new Error("Please choose a JPG, PNG, or WebP image file."));
      }
      if (file.size > lim.uploadMaxBytes) {
        return reject(new Error("That image is larger than " + lim.uploadMaxMbLabel + " MB."));
      }
      var reader = new FileReader();
      reader.onerror = function () { reject(new Error("The file could not be read.")); };
      reader.onload = function () {
        var img = new Image();
        img.onerror = function () { reject(new Error("That file could not be read as an image.")); };
        img.onload = function () {
          var tw = lim.recommendedWidth, th = lim.recommendedHeight;
          var c = document.createElement("canvas");
          c.width = tw;
          c.height = th;
          var ctx = c.getContext("2d");
          var scale = Math.max(tw / img.width, th / img.height);
          var dw = img.width * scale, dh = img.height * scale;
          ctx.fillStyle = "#ffffff";
          ctx.fillRect(0, 0, tw, th);
          ctx.drawImage(img, (tw - dw) / 2, (th - dh) / 2, dw, dh);
          var url = c.toDataURL("image/webp", 0.84);
          if (url.indexOf("data:image/webp") !== 0) url = c.toDataURL("image/jpeg", 0.86);
          resolve(url);
        };
        img.src = reader.result;
      };
      reader.readAsDataURL(file);
    });
  }

  function fillCategories(select, includeAll, allowCustom) {
    if (!select) return;
    var cats = B.allCategories();
    var html = includeAll ? "<option value='all'>All categories</option>" : "";
    html += cats.map(function (c) { return "<option value='" + esc(c.slug) + "'>" + esc(c.name) + "</option>"; }).join("");
    if (allowCustom) html += "<option value='__custom__'>+ Custom category (manual)...</option>";
    select.innerHTML = html;
  }

  window.addEventListener("dragover", function (e) { e.preventDefault(); });
  window.addEventListener("drop", function (e) { e.preventDefault(); });

  /* ---------- Products & stock ---------- */
  var replaceInput = document.createElement("input");
  replaceInput.type = "file";
  replaceInput.accept = "image/*";
  replaceInput.hidden = true;
  document.body.appendChild(replaceInput);
  var replaceTarget = null;

  function uploadOrProcessPhotoFiles(files) {
    var lim = getAdminLimits();
    var batchToken = "prod-edit-" + Date.now().toString(36);
    var plan = L && typeof L.planUploadChunks === "function"
      ? L.planUploadChunks(files, {
          alreadyStaged: 0,
          stagingMaxBatch: lim.stagingMaxBatch,
          maxFileBytes: lim.uploadMaxBytes,
          chunkMaxFiles: lim.chunkMaxFiles,
          maxChunkBytes: lim.uploadMaxBytes
        })
      : { chunks: [files], rejected: [] };

    if (plan.rejected && plan.rejected.length) {
      alertBox("warning", plan.rejected.map(function (r) { return r.name + ": " + r.error; }).join("; "));
    }
    if (!plan.chunks.length) {
      return Promise.resolve([]);
    }

    if (S && typeof S.upload === "function") {
      var collected = [];
      return plan.chunks.reduce(function (chain, chunk) {
        return chain.then(function () {
          var fd = new FormData();
          fd.append("batchToken", batchToken);
          chunk.forEach(function (file) { fd.append("files[]", file, file.name || "photo.jpg"); });
          return S.upload("/api/media/upload", fd).then(function (res) {
            if (res && res.ok && Array.isArray(res.uploaded)) {
              if (Array.isArray(res.failed) && res.failed.length) {
                alertBox("warning", res.failed.map(function (f) { return f.name + ": " + f.error; }).join("; "));
              }
              res.uploaded.forEach(function (u) {
                collected.push({ mediaId: u.id, url: u.url, kb: u.kb, name: u.name, color: u.color || "", role: u.role || "Gallery" });
              });
              return;
            }
            if (res && (res._status === 404 || res._status === 405 || res._status === 501)) {
              return Promise.all(chunk.map(processImage)).then(function (urls) {
                urls.forEach(function (u, idx) {
                  collected.push({ url: u, name: (chunk[idx] && chunk[idx].name) || "photo.webp", color: "", role: "Gallery" });
                });
              });
            }
            throw new Error((res && res.error) || "Upload failed.");
          });
        });
      }, Promise.resolve()).then(function () { return collected; });
    }
    var flat = plan.chunks.reduce(function (acc, c) { return acc.concat(c); }, []);
    return Promise.all(flat.map(processImage)).then(function (urls) {
      return urls.map(function (u, idx) {
        return { url: u, name: (flat[idx] && flat[idx].name) || "photo.webp", color: "", role: "Gallery" };
      });
    });
  }

  replaceInput.addEventListener("change", function () {
    var file = replaceInput.files[0];
    var targetId = replaceTarget;
    replaceInput.value = "";
    replaceTarget = null;
    if (!file || !targetId) return;
    uploadOrProcessPhotoFiles([file]).then(function (uploaded) {
      var first = uploaded[0];
      var p = findProduct(targetId);
      if (!p || !first) return;
      var existingMeta = B.productImages(p).slice(1).map(function (u) { return { url: u }; });
      var nextMeta = [first].concat(existingMeta);
      var nextImages = [first.url].concat(B.productImages(p).slice(1));
      return persistProductPatch(targetId, {
        images: nextImages,
        mediaMeta: nextMeta,
        image: first.url,
        activityType: "photo",
        activityNote: "Replaced main photo of " + p.name + "."
      }, "Photo replaced for " + p.name + ".");
    }).catch(function (err) { alertBox("danger", err.message); });
  });

  function stockCls(t) { return t === 0 ? "pill-out" : t <= B.CONFIG.lowStock ? "pill-low" : "pill-ok"; }
  function stockLabel(t) { return t === 0 ? "Sold out" : t <= B.CONFIG.lowStock ? "Only " + t + " left" : "In stock"; }

  function photoThumbs(p) {
    var imgs = B.productImages(p);
    var map = p.colorImages || {};
    return imgs.map(function (src, i) {
      var id = esc(p.id);
      var assigned = "";
      Object.keys(map).forEach(function (c) {
        if (Number(map[c]) === i && !assigned) assigned = c;
      });
      var colorOpts = "<option value=''>All colours</option>" + p.colors.map(function (c) {
        return "<option value='" + esc(c) + "'" + (assigned === c ? " selected" : "") + ">" + esc(c) + "</option>";
      }).join("");
      var imgSrc = (S && S.resolveUrl) ? S.resolveUrl(src) : src;
      return "<figure class='photo-item" + (i === 0 ? " is-main" : "") + "'>" +
        "<img src='" + esc(imgSrc) + "' alt='Photo " + (i + 1) + " of " + esc(p.name) + "' loading='lazy'/>" +
        (i === 0 ? "<figcaption>Main</figcaption>" :
          "<button type='button' class='photo-make-main' data-act='make-main' data-id='" + id + "' data-index='" + i + "'>Make main</button>") +
        "<select class='input photo-color-tag' data-act='photo-color' data-id='" + id + "' data-index='" + i + "' aria-label='Tag photo " + (i + 1) + " colour'>" + colorOpts + "</select>" +
        "<button type='button' class='x-btn photo-x' data-act='remove-photo' data-id='" + id + "' data-index='" + i + "' title='Remove photo' aria-label='Remove photo " + (i + 1) + "'>&times;</button>" +
        "</figure>";
    }).join("");
  }

  function categoryOptions(selected) {
    return B.allCategories().map(function (c) {
      return "<option value='" + esc(c.slug) + "'" + (c.slug === selected ? " selected" : "") + ">" + esc(c.name) + "</option>";
    }).join("");
  }

  function badgeOptions(selected) {
    var opts = [["", "None"], ["New", "New"], ["Best seller", "Best seller"], ["Sale", "Sale"]];
    return opts.map(function (o) {
      return "<option value='" + esc(o[0]) + "'" + ((selected || "") === o[0] ? " selected" : "") + ">" + esc(o[1]) + "</option>";
    }).join("");
  }

  function productCard(p) {
    var t = B.totalStock(p.stock);
    var id = esc(p.id);
    var head = p.sizes.map(function (s) {
      return "<th><span class='size-head'>" + esc(s) +
        " <button type='button' class='x-btn' data-act='remove-size' data-id='" + id + "' data-size='" + esc(s) +
        "' title='Remove size " + esc(s) + "' aria-label='Remove size " + esc(s) + "'>&times;</button></span></th>";
    }).join("");
    var rows = p.colors.map(function (c) {
      var cells = p.sizes.map(function (s) {
        var v = (p.stock[c] && p.stock[c][s] != null) ? Number(p.stock[c][s]) : 0;
        return "<td><input class='qty" + (v === 0 ? " is-zero" : "") + "' type='number' min='0' value='" + v +
          "' data-act='stock' data-id='" + id + "' data-color='" + esc(c) + "' data-size='" + esc(s) +
          "' aria-label='" + esc(c + ", " + s) + " stock'/></td>";
      }).join("");
      return "<tr><th scope='row'><span class='colour-name'><span class='swatch' style='background:" +
        esc(B.colorHex(c, p)) + "'></span>" + esc(c) + "</span></th>" + cells +
        "<td><button type='button' class='link-btn danger' data-act='remove-color' data-id='" + id +
        "' data-color='" + esc(c) + "'>Remove colour</button></td></tr>";
    }).join("");

    var thumbSrc = p.image ? ((S && S.resolveUrl) ? S.resolveUrl(p.image) : p.image) : "";
    return "<details class='product-card-item' data-pid='" + id + "'>" +
      "<summary>" +
        (thumbSrc ? "<img class='thumb' src='" + esc(thumbSrc) + "' alt=''/>" : "<span class='thumb thumb-empty' aria-hidden='true'>" + esc(String(p.name).charAt(0)) + "</span>") +
        "<div><div class='p-name'>" + esc(p.name) + "</div>" +
          "<div class='p-meta'>" + esc(B.categoryName(p.category)) + " &middot; " + money(p.price) +
          (p.badge ? " &middot; " + esc(p.badge) : "") +
          " &middot; " + p.colors.length + " colours &middot; " + p.sizes.length + " sizes</div></div>" +
        "<div class='p-right'><span class='p-stock'>" + t + " units</span>" +
          "<span class='pill " + stockCls(t) + "'>" + esc(stockLabel(t)) + "</span>" +
          (p.hidden ? "<span class='pill pill-muted'>Hidden</span>" : "") + "</div>" +
      "</summary>" +
      "<div class='product-body'>" +
        "<div class='body-block'><h4>Product details &amp; pricing</h4>" +
          "<div class='field-row'>" +
            "<label>Product name<input class='input' type='text' value='" + esc(p.name) + "' data-act='edit-name' data-id='" + id + "' /></label>" +
            "<label>Category<select class='input' data-act='edit-category' data-id='" + id + "'>" + categoryOptions(p.category) + "</select></label>" +
          "</div>" +
          "<label>Description<textarea class='input' rows='2' data-act='edit-desc' data-id='" + id + "'>" + esc(p.description || "") + "</textarea></label>" +
          "<div class='action-row'>" +
            "<label>Price (BDT)<input class='input price-input' type='number' min='1' value='" + p.price + "' data-act='price' data-id='" + id + "'/></label>" +
            "<label>Original price (optional)<input class='input price-input' type='number' min='0' value='" + (p.originalPrice || "") + "' placeholder='None' data-act='orig-price' data-id='" + id + "'/></label>" +
            "<label>Badge<select class='input' data-act='edit-badge' data-id='" + id + "'>" + badgeOptions(p.badge) + "</select></label>" +
          "</div>" +
          "<div class='action-row'>" +
            "<button type='button' class='btn btn-ghost' data-act='toggle' data-id='" + id + "'>" + (p.hidden ? "Publish to store" : "Unpublish / Hide") + "</button>" +
            "<button type='button' class='btn btn-ghost' data-act='duplicate' data-id='" + id + "'>Duplicate product</button>" +
            "<button type='button' class='btn btn-ghost' data-act='view-qrs' data-id='" + id + "'>View &amp; Print QR Codes</button>" +
            "<button type='button' class='btn btn-ghost' data-act='photo' data-id='" + id + "'>Replace main photo</button>" +
            "<button type='button' class='btn btn-danger' data-act='delete' data-id='" + id + "'>Delete product</button>" +
          "</div>" +
        "</div>" +
        "<div class='body-block'><h4>Photos (shoppers flip through these)</h4>" +
          "<div class='photo-strip'>" + photoThumbs(p) + "<button type='button' class='photo-add' data-act='add-photo' data-id='" + id + "' aria-label='Add photos'>+<span>Add photo</span></button></div>" +
          "<p class='stock-help'>The first photo is the main one. Use &ldquo;Make main&rdquo; to change it. You can add up to " + getAdminLimits().galleryMaxPhotos + " photos.</p>" +
        "</div>" +
        "<div class='body-block'><h4>Stock by colour and size</h4>" +
          "<p class='stock-help'>Type a number to set the stock. Red boxes are sold out.</p>" +
          "<div class='stock-grid-wrap'><table class='stock-grid'><thead><tr><th>Colour</th>" + head +
          "<th></th></tr></thead><tbody>" + rows + "</tbody></table></div>" +
          "<div class='field-row'>" +
            "<div class='add-row'><input class='input' data-add='colour' data-id='" + id + "' placeholder='New colour, e.g. Olive Moss' aria-label='New colour name'/>" +
            "<button type='button' class='btn btn-ghost' data-act='add-color' data-id='" + id + "'>Add colour</button></div>" +
            "<div class='add-row'><input class='input' data-add='size' data-id='" + id + "' placeholder='New size, e.g. XXL' aria-label='New size name'/>" +
            "<button type='button' class='btn btn-ghost' data-act='add-size' data-id='" + id + "'>Add size</button></div>" +
          "</div>" +
        "</div>" +
      "</div></details>";
  }

  function renderProducts() {
    var open = $$("#product-list details[open]").map(function (d) { return d.getAttribute("data-pid"); });
    var q = ($("#pf-search").value || "").trim().toLowerCase();
    var cat = $("#pf-category").value || "all";
    var st = $("#pf-status").value || "all";
    var all = products();
    var list = all.filter(function (p) {
      var t = B.totalStock(p.stock);
      if (q && [p.name, p.description, B.categoryName(p.category), (p.colors || []).join(" ")].join(" ").toLowerCase().indexOf(q) < 0) return false;
      if (cat !== "all" && p.category !== cat) return false;
      if (st === "live" && p.hidden) return false;
      if (st === "hidden" && !p.hidden) return false;
      if (st === "low" && t > B.CONFIG.lowStock) return false;
      return true;
    });
    $("#product-list").innerHTML = list.length
      ? list.map(productCard).join("")
      : "<div class='empty-box'>" + (all.length ? "No products match these filters." : "No products yet. Upload one to get started.") + "</div>";
    open.forEach(function (id) {
      var d = document.querySelector('#product-list details[data-pid="' + id + '"]');
      if (d) d.open = true;
    });
    fillRestockSelectors();
  }

  function persistProductPatch(id, patch, successMsg, quiet) {
    return S.request("PUT", "/api/admin/products/" + encodeURIComponent(id), patch).then(function (res) {
      if (!res || !res.ok || !res.product) {
        alertBox("danger", (res && res.error) || "Could not update product in SQL database.");
        renderProducts();
        return null;
      }
      var list = products();
      var idx = list.findIndex(function (x) { return x.id === id; });
      if (idx >= 0) list[idx] = res.product;
      saveProducts(list);
      if (successMsg) alertBox("success", successMsg);
      return S.syncAdmin().then(function () {
        if (!quiet) renderProducts();
        renderDashboard();
        renderActivity();
        return res.product;
      });
    });
  }

  function findProduct(id) { return products().filter(function (x) { return x.id === id; })[0]; }

  var addPhotoInput = document.createElement("input");
  addPhotoInput.type = "file";
  addPhotoInput.accept = "image/*";
  addPhotoInput.multiple = true;
  addPhotoInput.hidden = true;
  document.body.appendChild(addPhotoInput);
  var addPhotoTarget = null;

  addPhotoInput.addEventListener("change", function () {
    var files = Array.prototype.slice.call(addPhotoInput.files || []);
    var id = addPhotoTarget;
    addPhotoInput.value = "";
    addPhotoTarget = null;
    if (!files.length || !id) return;
    var p0 = findProduct(id);
    if (!p0) return;
    var maxGal = getAdminLimits().galleryMaxPhotos;
    var room = maxGal - B.productImages(p0).length;
    if (room <= 0) return alertBox("warning", "This product already has " + maxGal + " photos. Remove one first.");
    var chosen = files.slice(0, room);
    if (files.length > room) alertBox("warning", "Only " + room + " more photo" + (room === 1 ? "" : "s") + " can be added (" + maxGal + " maximum).");
    uploadOrProcessPhotoFiles(chosen).then(function (uploaded) {
      var p = findProduct(id);
      if (!p || !uploaded.length) return;
      var existingUrls = B.productImages(p);
      var imgs = existingUrls.concat(uploaded.map(function (u) { return u.url; }));
      var meta = existingUrls.map(function (u) { return { url: u }; }).concat(uploaded);
      return persistProductPatch(id, {
        images: imgs,
        mediaMeta: meta,
        image: imgs[0],
        activityType: "photo",
        activityNote: "Added " + uploaded.length + " photo" + (uploaded.length === 1 ? "" : "s") + " to " + p.name + "."
      }, "Photos saved for " + p.name + ".");
    }).catch(function (err) {
      alertBox("danger", err.message);
      renderProducts();
    });
  });

  $("#product-list").addEventListener("click", function (e) {
    var btn = e.target.closest("button[data-act]");
    if (!btn) return;
    var id = btn.getAttribute("data-id"), act = btn.getAttribute("data-act");
    var p = findProduct(id);
    if (!p) return;

    if (act === "photo") { replaceTarget = id; replaceInput.click(); return; }
    if (act === "add-photo") { addPhotoTarget = id; addPhotoInput.click(); return; }

    if (act === "make-main") {
      var mi = Number(btn.getAttribute("data-index"));
      var imgs = B.productImages(p).slice();
      var picked = imgs.splice(mi, 1)[0];
      var nextImgs = [picked].concat(imgs);
      var nextColorMap = Object.assign({}, p.colorImages || {});
      Object.keys(nextColorMap).forEach(function (c) {
        var oldIdx = Number(nextColorMap[c]);
        if (oldIdx === mi) nextColorMap[c] = 0;
        else if (oldIdx < mi) nextColorMap[c] = oldIdx + 1;
      });
      persistProductPatch(id, {
        images: nextImgs,
        image: picked,
        colorImages: nextColorMap,
        activityType: "photo",
        activityNote: "Changed the main photo of " + p.name + "."
      }, "Main photo changed for " + p.name + ".");
      return;
    }

    if (act === "remove-photo") {
      var ri = Number(btn.getAttribute("data-index"));
      if (B.productImages(p).length <= 1) return alertBox("danger", "A product needs at least one photo. Replace it instead.");
      if (!window.confirm("Remove this photo of " + p.name + "?")) return;
      var imgsRm = B.productImages(p).slice();
      imgsRm.splice(ri, 1);
      var colorMapRm = Object.assign({}, p.colorImages || {});
      Object.keys(colorMapRm).forEach(function (c) {
        var oldIdx = Number(colorMapRm[c]);
        if (oldIdx === ri) delete colorMapRm[c];
        else if (oldIdx > ri) colorMapRm[c] = oldIdx - 1;
      });
      persistProductPatch(id, {
        images: imgsRm,
        image: imgsRm[0],
        colorImages: colorMapRm,
        activityType: "photo",
        activityNote: "Removed a photo of " + p.name + "."
      }, "Photo removed from " + p.name + ".");
      return;
    }

    if (act === "toggle") {
      var nextHidden = !p.hidden;
      var ep = "/api/admin/products/" + encodeURIComponent(id) + "/" + (nextHidden ? "unpublish" : "publish");
      S.request("POST", ep).then(function (res) {
        if (res && res._status === 404) {
          return persistProductPatch(id, {
            hidden: nextHidden,
            activityType: "visibility",
            activityNote: (nextHidden ? "Hid " : "Published ") + p.name + "."
          }, p.name + (nextHidden ? " unpublished / hidden from the store." : " is live in the store."));
        }
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not update visibility.");
        return S.syncAdmin().then(function () {
          alertBox("success", p.name + (nextHidden ? " unpublished / hidden from the store." : " is live in the store."));
          renderProducts(); renderDashboard(); renderActivity();
        });
      });
      return;
    }

    if (act === "view-qrs") {
      openQrCodesForProduct(id);
      return;
    }

    if (act === "duplicate") {
      btn.disabled = true;
      S.request("POST", "/api/admin/products/" + encodeURIComponent(id) + "/duplicate").then(function (res) {
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not duplicate product.");
        return S.syncAdmin().then(function () {
          alertBox("success", "Duplicated " + p.name + " as a hidden draft copy.");
          renderProducts(); renderDashboard(); renderActivity();
        });
      }).finally(function () { btn.disabled = false; });
      return;
    }

    if (act === "delete") {
      if (!window.confirm("Delete " + p.name + " and all its stock? This cannot be undone.")) return;
      S.request("DELETE", "/api/admin/products/" + encodeURIComponent(id)).then(function (res) {
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Delete failed.");
        return S.syncAdmin().then(function () {
          alertBox("warning", p.name + " was deleted.");
          renderProducts(); renderDashboard(); renderActivity();
        });
      });
      return;
    }

    if (act === "remove-color") {
      var c = btn.getAttribute("data-color");
      if (p.colors.length <= 1) return alertBox("danger", "A product needs at least one colour. Delete the product instead.");
      if (!window.confirm("Remove the colour " + c + " from " + p.name + "? Its stock will be deleted.")) return;
      var nextColors = p.colors.filter(function (k) { return k !== c; });
      var nextStock = JSON.parse(JSON.stringify(p.stock || {}));
      delete nextStock[c];
      var nextColorImages = Object.assign({}, p.colorImages || {});
      delete nextColorImages[c];
      persistProductPatch(id, {
        colors: nextColors,
        stock: nextStock,
        colorImages: nextColorImages,
        activityType: "stock",
        activityNote: "Removed colour " + c + " from " + p.name + "."
      }, "Removed " + c + " from " + p.name + ".");
      return;
    }

    if (act === "remove-size") {
      var sz = btn.getAttribute("data-size");
      if (p.sizes.length <= 1) return alertBox("danger", "A product needs at least one size. Delete the product instead.");
      if (!window.confirm("Remove size " + sz + " from " + p.name + "? Its stock will be deleted in every colour.")) return;
      var nextSizes = p.sizes.filter(function (k) { return k !== sz; });
      var nextStockSz = JSON.parse(JSON.stringify(p.stock || {}));
      Object.keys(nextStockSz).forEach(function (col) { delete nextStockSz[col][sz]; });
      persistProductPatch(id, {
        sizes: nextSizes,
        stock: nextStockSz,
        activityType: "stock",
        activityNote: "Removed size " + sz + " from " + p.name + "."
      }, "Removed size " + sz + " from " + p.name + ".");
      return;
    }

    if (act === "add-color") {
      var cin = $('[data-add="colour"][data-id="' + id + '"]');
      var name = (cin.value || "").trim();
      if (!name) return alertBox("danger", "Type a colour name first.");
      if (p.colors.indexOf(name) >= 0) return alertBox("danger", name + " is already on this product.");
      var addCColors = p.colors.concat([name]);
      var addCStock = JSON.parse(JSON.stringify(p.stock || {}));
      addCStock[name] = {};
      p.sizes.forEach(function (s) { addCStock[name][s] = 0; });
      persistProductPatch(id, {
        colors: addCColors,
        stock: addCStock,
        activityType: "stock",
        activityNote: "Added colour " + name + " to " + p.name + "."
      }, "Added " + name + ". Enter the stock for each size.");
      return;
    }

    if (act === "add-size") {
      var sin = $('[data-add="size"][data-id="' + id + '"]');
      var sname = (sin.value || "").trim();
      if (!sname) return alertBox("danger", "Type a size name first.");
      if (p.sizes.indexOf(sname) >= 0) return alertBox("danger", sname + " is already on this product.");
      var addSSizes = p.sizes.concat([sname]);
      var addSStock = JSON.parse(JSON.stringify(p.stock || {}));
      p.colors.forEach(function (col) {
        addSStock[col] = addSStock[col] || {};
        addSStock[col][sname] = 0;
      });
      persistProductPatch(id, {
        sizes: addSSizes,
        stock: addSStock,
        activityType: "stock",
        activityNote: "Added size " + sname + " to " + p.name + "."
      }, "Added size " + sname + ". Enter the stock for each colour.");
    }
  });

  $("#product-list").addEventListener("change", function (e) {
    var inp = e.target;
    var act = inp.getAttribute("data-act");
    var id = inp.getAttribute("data-id");
    if (!act || !id) return;
    var p = findProduct(id);
    if (!p) return;

    if (act === "edit-name") {
      var nm = inp.value.trim();
      if (!nm) { alertBox("danger", "Name cannot be empty."); renderProducts(); return; }
      persistProductPatch(id, { name: nm, activityType: "edit", activityNote: "Renamed product " + id + " to " + nm + "." }, "Name saved.", true);
    }
    if (act === "edit-category") {
      persistProductPatch(id, {
        category: inp.value,
        categoryName: B.categoryName(inp.value),
        activityType: "edit",
        activityNote: "Updated category of " + p.name + " to " + B.categoryName(inp.value) + "."
      }, "Category updated.", true);
    }
    if (act === "photo-color") {
      var pIdx = Number(inp.getAttribute("data-index"));
      var chosenColor = inp.value || "";
      var nextMap = Object.assign({}, p.colorImages || {});
      Object.keys(nextMap).forEach(function (c) {
        if (Number(nextMap[c]) === pIdx) delete nextMap[c];
      });
      if (chosenColor) nextMap[chosenColor] = pIdx;
      persistProductPatch(id, { colorImages: nextMap }, chosenColor ? ("Tagged photo " + (pIdx + 1) + " as " + chosenColor + ".") : ("Cleared colour tag for photo " + (pIdx + 1) + "."), true);
    }
    if (act === "edit-desc") {
      persistProductPatch(id, { description: inp.value.trim(), activityType: "edit", activityNote: "Updated description of " + p.name + "." }, "Description saved.", true);
    }
    if (act === "edit-badge") {
      persistProductPatch(id, { badge: inp.value || null, activityType: "edit", activityNote: "Set badge for " + p.name + " to " + (inp.value || "None") + "." }, "Badge updated.");
    }
    if (act === "price") {
      var value = Math.floor(Number(inp.value));
      if (!(value > 0)) { alertBox("danger", "Price must be above 0."); renderProducts(); return; }
      persistProductPatch(id, { price: value, activityType: "price", activityNote: p.name + ": " + money(p.price) + " → " + money(value) + "." }, "Price updated for " + p.name + ".");
    }
    if (act === "orig-price") {
      var orig = Math.floor(Number(inp.value) || 0);
      persistProductPatch(id, { originalPrice: orig > p.price ? orig : null, activityType: "price", activityNote: "Updated compare-at price for " + p.name + "." }, "Original price updated.", true);
    }
    if (act === "stock") {
      var v = Math.floor(Number(inp.value));
      if (isNaN(v) || v < 0) { alertBox("danger", "Stock must be 0 or more."); renderProducts(); return; }
      var c = inp.getAttribute("data-color"), sz = inp.getAttribute("data-size");
      var nextSt = JSON.parse(JSON.stringify(p.stock || {}));
      nextSt[c] = nextSt[c] || {};
      nextSt[c][sz] = v;
      inp.classList.toggle("is-zero", v === 0);
      persistProductPatch(id, { stock: nextSt, activityType: "stock", activityNote: p.name + " (" + c + ", " + sz + "): stock set to " + v + "." }, null, true);
    }
  });

  function fillRestockSelectors() {
    var list = products();
    var sel = $("#rs-product");
    if (!sel) return;
    var current = sel.value;
    sel.innerHTML = list.map(function (p) { return "<option value='" + esc(p.id) + "'>" + esc(p.name) + "</option>"; }).join("");
    if (list.some(function (p) { return p.id === current; })) sel.value = current;
    refreshRestockVariants();
  }

  function refreshRestockVariants() {
    var p = products().filter(function (x) { return x.id === $("#rs-product").value; })[0];
    var colorSel = $("#rs-color"), sizeSel = $("#rs-size");
    if (!p) { colorSel.innerHTML = ""; sizeSel.innerHTML = ""; return; }
    colorSel.innerHTML = p.colors.map(function (c) { return "<option>" + esc(c) + "</option>"; }).join("");
    sizeSel.innerHTML = p.sizes.map(function (s) { return "<option>" + esc(s) + "</option>"; }).join("");
  }
  $("#rs-product").addEventListener("change", refreshRestockVariants);

  $("#rs-apply").addEventListener("click", function () {
    var amount = Math.floor(Number($("#rs-amount").value));
    if (!(amount > 0)) return alertBox("danger", "Enter an amount of at least 1.");
    var id = $("#rs-product").value, color = $("#rs-color").value, size = $("#rs-size").value;
    S.request("POST", "/api/admin/restock", { productId: id, color: color, size: size, amount: amount, reason: "Control center quick restock" })
      .then(function (res) {
        if (!res || !res.ok || !res.product) return alertBox("danger", (res && res.error) || "Could not save the restock.");
        return S.syncAdmin().then(function () {
          alertBox("success", "Added " + amount + " to " + res.product.name + " (" + color + ", " + size + ").");
          renderProducts(); renderDashboard(); renderActivity();
        });
      });
  });

  $$("[data-bulk]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var pct = Number($("#bp-percent").value);
      if (!(pct > 0 && pct < 91)) return alertBox("danger", "Enter a percentage between 1 and 90.");
      var cat = $("#bp-category").value, dir = btn.getAttribute("data-bulk");
      S.request("POST", "/api/admin/bulk-price", { category: cat, direction: dir, percent: pct }).then(function (res) {
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Bulk price update failed.");
        if (!res.count) return alertBox("warning", "No products matched.");
        return S.syncAdmin().then(function () {
          alertBox("success", "Prices updated for " + res.count + " products.");
          renderProducts(); renderDashboard(); renderActivity();
        });
      });
    });
  });

  /* ---------- Orders & delivery ---------- */
  function renderOrders() {
    var tbody = $("#order-rows");
    if (!tbody || !window.BBOrders) return;
    var status = $("#od-status").value || "all";
    var q = ($("#od-search").value || "").trim().toLowerCase();
    var list = BBOrders.read().slice().sort(function (x, y) { return (y.createdAt || y.at || "").localeCompare(x.createdAt || x.at || ""); });
    list = list.filter(function (o) {
      if (status !== "all" && o.status !== status) return false;
      if (q) {
        var hay = [o.id, o.tracking, o.customer, o.phone].join(" ").toLowerCase();
        if (hay.indexOf(q) < 0) return false;
      }
      return true;
    }).slice(0, 150);
    if (!list.length) {
      tbody.innerHTML = "<tr><td colspan='7' class='muted'>No orders match these filters.</td></tr>";
      return;
    }
    tbody.innerHTML = list.map(function (o) {
      var total = o.totals ? o.totals.total : o.total;
      var next = BBOrders.nextStatus(o);
      var pillCls = o.status === "delivered" ? "pill-ok" : o.status === "cancelled" ? "pill-out" : "pill-low";
      var courierCell = o.status === "placed" || o.status === "confirmed" || o.status === "packed" || o.status === "cancelled"
        ? "<span class='muted'>&mdash;</span>"
        : "<span class='courier-name'>" + esc(o.courier || "") + "</span>";
      var action;
      if (o.status === "cancelled") action = "<span class='muted'>Cancelled</span>";
      else if (o.status === "delivered") action = "<span class='muted'>Complete</span>";
      else {
        var courierPick = next === "shipped"
          ? "<select class='input courier-pick' data-courier-for='" + esc(o.id) + "' aria-label='Courier'>" + BBOrders.COURIERS.map(function (c) { return "<option>" + esc(c) + "</option>"; }).join("") + "</select>"
          : "";
        action = courierPick +
          "<button type='button' class='btn btn-ghost btn-sm' data-act='order-next' data-id='" + esc(o.id) + "'>Mark " + esc(BBOrders.stepLabel(next).toLowerCase()) + "</button>" +
          (BBOrders.stepIndex(o.status) < BBOrders.stepIndex("shipped")
            ? " <button type='button' class='link-btn danger' data-act='order-cancel' data-id='" + esc(o.id) + "'>Cancel</button>" : "");
      }
      return "<tr>" +
        "<td><strong>" + esc(o.id) + "</strong><div class='muted small'>" + esc(o.tracking || "") + "</div></td>" +
        "<td>" + esc(new Date(o.createdAt || o.at).toLocaleDateString("en-GB", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" })) + "</td>" +
        "<td>" + esc(o.customer || "") + "<div class='muted small'>" + esc(o.phone || "") + "</div></td>" +
        "<td class='num'>" + money(total) + "</td>" +
        "<td><span class='pill " + pillCls + "'>" + esc(BBOrders.stepLabel(o.status)) + "</span></td>" +
        "<td>" + courierCell + "</td>" +
        "<td class='order-actions'>" + action + "</td></tr>";
    }).join("");
  }

  $("#order-rows").addEventListener("click", function (e) {
    var btn = e.target.closest("button[data-act]");
    if (!btn) return;
    var id = btn.getAttribute("data-id");
    var act = btn.getAttribute("data-act");
    var o = BBOrders.read().filter(function (x) { return x.id === id; })[0];
    if (!o) return;

    if (act === "order-next") {
      var next = BBOrders.nextStatus(o);
      var pick = document.querySelector("select[data-courier-for='" + id + "']");
      var courier = pick ? pick.value : null;
      btn.disabled = true;
      S.request("PUT", "/api/admin/orders/" + encodeURIComponent(id), { action: "advance", courier: courier })
        .then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not update order status.");
          return S.syncAdmin().then(function () {
            alertBox("success", o.id + ": " + BBOrders.stepLabel(next) + ".");
            renderOrders(); renderProducts(); renderDashboard(); renderActivity();
          });
        }).finally(function () { btn.disabled = false; });
    }
    if (act === "order-cancel") {
      if (!window.confirm("Cancel order " + id + "? Its items will be returned to stock.")) return;
      btn.disabled = true;
      S.request("PUT", "/api/admin/orders/" + encodeURIComponent(id), { action: "cancel" })
        .then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not cancel order.");
          return S.syncAdmin().then(function () {
            alertBox("warning", "Order " + id + " cancelled and stock restored.");
            renderOrders(); renderProducts(); renderDashboard(); renderActivity();
          });
        }).finally(function () { btn.disabled = false; });
    }
  });
  $("#od-status").addEventListener("change", renderOrders);
  $("#od-search").addEventListener("input", renderOrders);

  /* ---------- Reviews moderation ---------- */
  function renderReviews() {
    var tbody = $("#reviews-rows");
    if (!tbody) return;
    var status = ($("#rv-status") && $("#rv-status").value) || "all";
    var q = ($("#rv-search") && $("#rv-search").value || "").trim().toLowerCase();
    var prodMap = {};
    products().forEach(function (p) { prodMap[p.id] = p.name; });

    var list = reviews().filter(function (r) {
      if (status !== "all" && r.status !== status) return false;
      if (q) {
        var hay = [r.author, r.title, r.body, prodMap[r.productId] || r.productId].join(" ").toLowerCase();
        if (hay.indexOf(q) < 0) return false;
      }
      return true;
    }).slice(0, 120);

    if (!list.length) {
      tbody.innerHTML = "<tr><td colspan='6' class='muted'>No reviews match this filter.</td></tr>";
      return;
    }

    tbody.innerHTML = list.map(function (r) {
      var pName = prodMap[r.productId] || r.productId;
      var cls = r.status === "approved" ? "pill-ok" : "pill-muted";
      return "<tr>" +
        "<td><strong>" + esc(pName) + "</strong><div class='muted small'>" + esc(r.createdAt) + "</div></td>" +
        "<td>" + esc(r.author) + "</td>" +
        "<td class='num'>" + Number(r.rating).toFixed(1) + " ★</td>" +
        "<td><strong>" + esc(r.title) + "</strong><div class='muted small'>" + esc(r.body) + "</div></td>" +
        "<td><span class='pill " + cls + "'>" + esc(r.status) + "</span></td>" +
        "<td class='order-actions'>" +
          (r.status === "approved"
            ? "<button type='button' class='btn btn-ghost btn-sm' data-rev-act='hide' data-rev-id='" + esc(r.id) + "'>Hide</button>"
            : "<button type='button' class='btn btn-ghost btn-sm' data-rev-act='approve' data-rev-id='" + esc(r.id) + "'>Approve</button>") +
          " <button type='button' class='link-btn danger' data-rev-act='delete' data-rev-id='" + esc(r.id) + "'>Delete</button>" +
        "</td></tr>";
    }).join("");
  }

  if ($("#reviews-rows")) {
    $("#reviews-rows").addEventListener("click", function (e) {
      var btn = e.target.closest("button[data-rev-act]");
      if (!btn) return;
      var act = btn.getAttribute("data-rev-act");
      var id = btn.getAttribute("data-rev-id");
      if (act === "delete") {
        if (!window.confirm("Delete this customer review?")) return;
        S.request("DELETE", "/api/admin/reviews/" + encodeURIComponent(id)).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not delete review.");
          return S.syncAdmin().then(function () {
            alertBox("warning", "Review deleted.");
            renderReviews(); renderProducts(); renderActivity();
          });
        });
      } else {
        var nextStatus = act === "approve" ? "approved" : "hidden";
        S.request("PUT", "/api/admin/reviews/" + encodeURIComponent(id), { status: nextStatus }).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not update review.");
          return S.syncAdmin().then(function () {
            alertBox("success", "Review " + nextStatus + ".");
            renderReviews(); renderProducts(); renderActivity();
          });
        });
      }
    });
    $("#rv-status").addEventListener("change", renderReviews);
    $("#rv-search").addEventListener("input", renderReviews);
  }

  /* ---------- Coupons management ---------- */
  function renderCoupons() {
    var tbody = $("#coupon-rows");
    if (!tbody) return;
    var list = coupons();
    if (!list.length) {
      tbody.innerHTML = "<tr><td colspan='6' class='muted'>No coupons configured.</td></tr>";
      return;
    }
    tbody.innerHTML = list.map(function (c) {
      var code = esc(c.code);
      return "<tr>" +
        "<td><strong class='num'>" + code + "</strong><div class='muted small'>" + esc(c.description || "") + "</div></td>" +
        "<td>" + esc(c.type === "percent" ? "Percentage (%)" : c.type === "delivery" ? "Delivery off (৳)" : "Fixed off (৳)") + "</td>" +
        "<td><input class='input qty' type='number' min='1' value='" + c.value + "' data-cp-field='value' data-cp-code='" + code + "' aria-label='" + code + " discount value' /></td>" +
        "<td><input class='input qty' type='number' min='0' value='" + c.minSpend + "' data-cp-field='minSpend' data-cp-code='" + code + "' aria-label='" + code + " minimum spend' /></td>" +
        "<td><span class='pill " + (c.enabled ? "pill-ok" : "pill-out") + "'>" + (c.enabled ? "Active" : "Disabled") + "</span></td>" +
        "<td class='order-actions'>" +
          "<button type='button' class='btn btn-ghost btn-sm' data-cp-act='toggle' data-cp-code='" + code + "'>" + (c.enabled ? "Disable" : "Enable") + "</button>" +
          " <button type='button' class='link-btn danger' data-cp-act='delete' data-cp-code='" + code + "'>Delete</button>" +
        "</td></tr>";
    }).join("");
  }

  if ($("#coupon-rows")) {
    $("#coupon-rows").addEventListener("change", function (e) {
      var inp = e.target;
      var code = inp.getAttribute("data-cp-code");
      var field = inp.getAttribute("data-cp-field");
      if (!code || !field) return;
      var val = Math.max(0, Math.floor(Number(inp.value) || 0));
      if (field === "value" && val < 1) { alertBox("danger", "Discount value must be at least 1."); renderCoupons(); return; }
      var patch = {};
      patch[field] = val;
      S.request("PUT", "/api/admin/coupons/" + encodeURIComponent(code), patch).then(function (res) {
        if (!res || !res.ok) { alertBox("danger", (res && res.error) || "Coupon update failed."); renderCoupons(); return; }
        return S.syncAdmin().then(function () {
          alertBox("success", "Coupon " + code + " updated.");
          renderCoupons(); renderActivity();
        });
      });
    });

    $("#coupon-rows").addEventListener("click", function (e) {
      var btn = e.target.closest("button[data-cp-act]");
      if (!btn) return;
      var act = btn.getAttribute("data-cp-act");
      var code = btn.getAttribute("data-cp-code");
      var target = coupons().filter(function (x) { return x.code === code; })[0];
      if (!target) return;

      if (act === "toggle") {
        S.request("PUT", "/api/admin/coupons/" + encodeURIComponent(code), { enabled: !target.enabled }).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Coupon toggle failed.");
          return S.syncAdmin().then(function () {
            alertBox("success", code + " is now " + (!target.enabled ? "active" : "disabled") + ".");
            renderCoupons(); renderActivity();
          });
        });
      }
      if (act === "delete") {
        if (!window.confirm("Delete coupon " + code + "?")) return;
        S.request("DELETE", "/api/admin/coupons/" + encodeURIComponent(code)).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not delete coupon.");
          return S.syncAdmin().then(function () {
            alertBox("warning", "Coupon " + code + " deleted.");
            renderCoupons(); renderActivity();
          });
        });
      }
    });
  }

  if ($("#coupon-create-form")) {
    $("#coupon-create-form").addEventListener("submit", function (e) {
      e.preventDefault();
      var code = ($("#cp-code").value || "").trim().toUpperCase().replace(/[^A-Z0-9_-]/g, "");
      var type = $("#cp-type").value;
      var value = Math.floor(Number($("#cp-value").value));
      var minSpend = Math.max(0, Math.floor(Number($("#cp-min").value) || 0));
      var desc = ($("#cp-desc").value || "").trim();
      if (!code || code.length < 3) return alertBox("danger", "Coupon code must be at least 3 letters/numbers.");
      if (!(value > 0)) return alertBox("danger", "Discount value must be greater than 0.");
      if (type === "percent" && value > 90) return alertBox("danger", "Percentage discount cannot exceed 90%.");

      S.request("POST", "/api/admin/coupons", {
        code: code, type: type, value: value, minSpend: minSpend, description: desc
      }).then(function (res) {
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not create coupon.");
        return S.syncAdmin().then(function () {
          alertBox("success", "Coupon " + code + " created.");
          $("#coupon-create-form").reset();
          renderCoupons(); renderActivity();
        });
      });
    });
  }

  /* ---------- Reports & CSV Exports ---------- */
  function reportRange() {
    var v = $("#report-range").value;
    if (v !== "all") return Number(v);
    var all = orders();
    if (!all.length) return 14;
    var oldest = Math.min.apply(null, all.map(function (o) { return Date.parse(o.at); }));
    return Math.min(365, Math.max(14, Math.ceil((Date.now() - oldest) / DAY) + 1));
  }

  var PIE_COLOURS = ["#1F2D4D", "#c89c68", "#205b43", "#7a4fb0", "#b42318", "#4f8fbf", "#9a6700", "#667280"];
  function drawPie(host, items) {
    var total = items.reduce(function (sum, it) { return sum + it.value; }, 0);
    if (!total) { host.innerHTML = "<p class='muted'>No sales in this period.</p>"; return; }
    var cx = 100, cy = 100, r = 92, angle = -Math.PI / 2, paths = "", legend = "";
    items.forEach(function (it, i) {
      var frac = it.value / total, color = PIE_COLOURS[i % PIE_COLOURS.length];
      if (items.length === 1) {
        paths += "<circle cx='100' cy='100' r='92' fill='" + color + "'><title>" + esc(it.label) + ": 100%</title></circle>";
      } else {
        var a2 = angle + frac * 2 * Math.PI;
        var x1 = cx + r * Math.cos(angle), y1 = cy + r * Math.sin(angle);
        var x2 = cx + r * Math.cos(a2), y2 = cy + r * Math.sin(a2);
        var large = frac > 0.5 ? 1 : 0;
        paths += "<path d='M" + cx + "," + cy + " L" + x1.toFixed(2) + "," + y1.toFixed(2) + " A" + r + "," + r + " 0 " + large + " 1 " + x2.toFixed(2) + "," + y2.toFixed(2) +
          " Z' fill='" + color + "'><title>" + esc(it.label) + ": " + (frac * 100).toFixed(1) + "%</title></path>";
        angle = a2;
      }
      legend += "<li><i style='background:" + color + "'></i><span>" + esc(it.label) + "</span><b>" + (frac * 100).toFixed(1) + "%</b></li>";
    });
    host.innerHTML = "<svg viewBox='0 0 200 200' role='img' aria-label='Pie chart of sales share by category'>" + paths + "</svg><ul class='pie-legend'>" + legend + "</ul>";
  }

  function renderReports() {
    var days = reportRange();
    var series = dailySeries(days);
    var from = startOfDay(Date.now()) - (days - 1) * DAY;
    var inRange = orders().filter(function (o) { return o.status !== "cancelled" && Date.parse(o.at) >= from; });
    var rev = series.reduce(function (s, b) { return s + b.revenue; }, 0);
    var units = series.reduce(function (s, b) { return s + b.units; }, 0);
    var count = series.reduce(function (s, b) { return s + b.orders; }, 0);

    $("#report-kpis").innerHTML = [
      kpi("Revenue", money(rev), "last " + days + " days"),
      kpi("Orders", String(count), ""),
      kpi("Units sold", String(units), ""),
      kpi("Avg order value", money(count ? rev / count : 0), "")
    ].join("");

    var byCat = {};
    inRange.forEach(function (o) {
      (o.items || []).forEach(function (i) {
        var p = products().filter(function (x) { return x.id === i.productId; })[0];
        var cat = p ? B.categoryName(p.category) : "Other";
        byCat[cat] = byCat[cat] || { units: 0, revenue: 0 };
        byCat[cat].units += Number(i.qty) || 0;
        byCat[cat].revenue += (Number(i.qty) || 0) * (Number(i.price) || 0);
      });
    });
    var cats = Object.keys(byCat).sort(function (a, b) { return byCat[b].revenue - byCat[a].revenue; });
    var maxRev = Math.max.apply(null, cats.map(function (c) { return byCat[c].revenue; }).concat([1]));
    drawPie($("#category-pie"), cats.map(function (c) { return { label: c, value: byCat[c].revenue }; }));
    $("#category-sales").innerHTML = cats.length
      ? cats.map(function (c) {
          return "<div class='bar-row'><span>" + esc(c) + "</span><div class='bar-track'><div style='width:" + ((byCat[c].revenue / maxRev) * 100).toFixed(1) + "%'></div></div><strong>" + money(byCat[c].revenue) + "</strong></div>";
        }).join("")
      : "<p class='muted'>No sales in this period.</p>";

    var spike = spikeAlerts();
    $("#spike-list").innerHTML = spike.list.length
      ? "<ul class='plain-list'>" + spike.list.map(function (a) { return "<li class='" + (a.type === "danger" ? "text-danger" : "text-warning") + "'>" + esc(a.text) + "</li>"; }).join("") + "</ul>"
      : "<p class='muted'>No unusual sales activity right now.</p>";

    $("#daily-rows").innerHTML = series.slice().reverse().map(function (b) {
      return "<tr><td>" + esc(new Date(b.start).toLocaleDateString("en-GB", { weekday: "short", day: "2-digit", month: "short", year: "numeric" })) + "</td><td class='num'>" + b.orders + "</td><td class='num'>" + b.units + "</td><td class='num'>" + money(b.revenue) + "</td></tr>";
    }).join("");
  }

  function csvCell(v) { var s = String(v == null ? "" : v); return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; }
  function download(name, rows) {
    var csv = rows.map(function (r) { return r.map(csvCell).join(","); }).join("\n");
    var blob = new Blob(["\ufeff" + csv], { type: "text/csv;charset=utf-8" });
    var a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
  }

  function exportOrdersCSV() {
    var rows = [["Order ID", "Tracking", "Date", "Customer", "Phone", "Address", "Product", "Size", "Color", "Qty", "Unit price", "Line total", "Payment", "Courier", "Status"]];
    orders().forEach(function (o) {
      (o.items || []).forEach(function (i) {
        rows.push([o.id, o.tracking || "", o.at, o.customer, o.phone || "", o.address || "", i.name, i.size, i.color, i.qty, i.price, (Number(i.qty) || 0) * (Number(i.price) || 0), o.method, o.courier || "", o.status]);
      });
    });
    download("brutbox-orders.csv", rows);
    B.logActivity("export", "Exported order history (" + (rows.length - 1) + " lines).");
    alertBox("success", "Orders CSV downloaded.");
    renderActivity();
  }

  if ($("#export-orders")) $("#export-orders").addEventListener("click", exportOrdersCSV);
  if ($("#export-orders-inline")) $("#export-orders-inline").addEventListener("click", exportOrdersCSV);

  if ($("#export-stock")) {
    $("#export-stock").addEventListener("click", function () {
      var rows = [["Product", "Product ID", "Category", "Color", "Size", "Stock", "Unit price", "Visibility"]];
      products().forEach(function (p) {
        Object.keys(p.stock).forEach(function (c) {
          Object.keys(p.stock[c]).forEach(function (s) {
            rows.push([p.name, p.id, B.categoryName(p.category), c, s, p.stock[c][s], p.price, p.hidden ? "Hidden" : "Live"]);
          });
        });
      });
      download("brutbox-stock.csv", rows);
      B.logActivity("export", "Exported stock report (" + (rows.length - 1) + " variants).");
      alertBox("success", "Stock CSV downloaded.");
      renderActivity();
    });
  }

  if ($("#report-range")) $("#report-range").addEventListener("change", renderReports);

  /* ---------- Activity ---------- */
  function renderActivity() {
    var log = B.read(B.KEY.activity, []);
    $("#activity-list").innerHTML = log.length
      ? log.slice(0, 100).map(function (l) {
          return "<li><span class='pill pill-muted'>" + esc(l.type) + "</span> " + esc(l.message) +
            " <time class='muted small'>" + new Date(l.at).toLocaleString("en-GB", { dateStyle: "medium", timeStyle: "short" }) + "</time></li>";
        }).join("")
      : "<li class='muted'>No activity yet.</li>";
  }

  /* ---------- Database Explorer (SQL Tables & Manual CRUD) ---------- */
  var dbState = {
    tables: [],
    activeTable: "products",
    columns: [],
    pk: "id",
    readOnly: false,
    rows: [],
    total: 0,
    engine: "MySQL / MariaDB",
    dbBytes: 0,
    modalMode: "edit",
    modalPk: null
  };

  function formatCellPreview(val) {
    if (val === null || val === undefined || val === "") return "<span class='muted'>NULL</span>";
    var s = String(val);
    if (s.indexOf("data:image/") === 0) return "<span class='pill pill-muted'>base64 image (" + Math.round(s.length / 1024) + " KB)</span>";
    return "<div class='db-cell-preview db-cell-mono' title='" + esc(s.slice(0, 500)) + "'>" + esc(s) + "</div>";
  }

  function renderDbTablesPills() {
    var host = $("#db-table-tabs");
    if (!host) return;
    host.innerHTML = dbState.tables.map(function (t) {
      var active = t.name === dbState.activeTable;
      return "<button type='button' role='tab' aria-selected='" + String(active) + "' class='db-pill" + (active ? " is-active" : "") + "' data-db-table='" + esc(t.name) + "'>" +
        "<span>" + esc(t.name) + "</span>" +
        "<span class='db-pill-count'>" + t.rowCount + "</span>" +
      "</button>";
    }).join("");
  }

  function loadDbTableData(tableName) {
    var target = tableName || dbState.activeTable;
    var q = ($("#db-search") ? $("#db-search").value : "").trim();
    var head = $("#db-head"), body = $("#db-rows"), metaBar = $("#db-meta-bar");
    if (body) body.innerHTML = "<tr><td class='muted'>Loading SQL rows&hellip;</td></tr>";
    return S.request("GET", "/api/admin/db/table/" + encodeURIComponent(target) + "?limit=150&q=" + encodeURIComponent(q))
      .then(function (res) {
        if (!res || !res.ok) {
          if (body) body.innerHTML = "<tr><td class='text-danger'>" + esc((res && res.error) || "Failed to load table.") + "</td></tr>";
          return;
        }
        dbState.activeTable = res.table;
        dbState.columns = res.columns || [];
        dbState.pk = res.pk || "id";
        dbState.readOnly = Boolean(res.readOnly);
        dbState.rows = res.rows || [];
        dbState.total = Number(res.total || 0);

        renderDbTablesPills();

        if ($("#db-insert-btn")) $("#db-insert-btn").disabled = dbState.readOnly;
        if (metaBar) {
          metaBar.innerHTML =
            "<span>Table: <strong>" + esc(res.table) + "</strong> (" + esc(res.label) + ")</span>" +
            "<span>Primary key: <strong>" + esc(dbState.pk) + "</strong></span>" +
            "<span>Showing: <strong>" + dbState.rows.length + "</strong> of <strong>" + dbState.total + "</strong> rows</span>" +
            "<span>Engine: <strong>" + esc(dbState.engine) + "</strong> (" + Math.max(1, Math.round(dbState.dbBytes / 1024)) + " KB)</span>" +
            (dbState.readOnly ? "<span class='pill pill-low'>Read-only table</span>" : "<span class='pill pill-ok'>Read / Write</span>");
        }

        var visibleCols = dbState.columns.slice(0, 8);
        if (head) {
          head.innerHTML = "<tr>" + visibleCols.map(function (c) {
            return "<th>" + esc(c.name) + "</th>";
          }).join("") + "<th>Actions</th></tr>";
        }
        if (body) {
          if (!dbState.rows.length) {
            body.innerHTML = "<tr><td colspan='" + (visibleCols.length + 1) + "' class='muted'>No rows matched in " + esc(res.table) + ".</td></tr>";
            return;
          }
          body.innerHTML = dbState.rows.map(function (row, idx) {
            var pkVal = String(row[dbState.pk] != null ? row[dbState.pk] : "");
            var cells = visibleCols.map(function (c) {
              return "<td>" + formatCellPreview(row[c.name]) + "</td>";
            }).join("");
            var acts = dbState.readOnly
              ? "<button type='button' class='btn btn-ghost btn-sm' data-db-act='view' data-row-idx='" + idx + "'>Inspect</button>"
              : "<button type='button' class='btn btn-ghost btn-sm' data-db-act='edit' data-row-idx='" + idx + "'>Edit</button>" +
                " <button type='button' class='link-btn danger' data-db-act='delete' data-pk='" + esc(pkVal) + "'>Delete</button>";
            return "<tr>" + cells + "<td class='order-actions'>" + acts + "</td></tr>";
          }).join("");
        }
      });
  }

  function renderDatabaseExplorer() {
    return S.request("GET", "/api/admin/db/tables").then(function (res) {
      if (!res || !res.ok) {
        alertBox("danger", (res && res.error) || "Could not inspect SQL database tables.");
        return;
      }
      dbState.tables = res.tables || [];
      dbState.engine = res.engine || dbState.engine;
      dbState.dbBytes = Number(res.dbBytes || 0);
      if (!dbState.tables.some(function (t) { return t.name === dbState.activeTable; }) && dbState.tables.length) {
        dbState.activeTable = dbState.tables[0].name;
      }
      renderDbTablesPills();
      return loadDbTableData(dbState.activeTable);
    });
  }

  function openDbModal(mode, rowObj) {
    var modal = $("#db-modal"), fieldsHost = $("#db-modal-fields"), errBox = $("#db-modal-error");
    var titleEl = $("#db-modal-title"), saveBtn = $("#db-modal-save");
    if (!modal || !fieldsHost) return;
    dbState.modalMode = mode;
    dbState.modalPk = rowObj ? String(rowObj[dbState.pk] != null ? rowObj[dbState.pk] : "") : null;
    if (errBox) { errBox.hidden = true; errBox.textContent = ""; }

    var readOnlyView = dbState.readOnly || mode === "view";
    if (titleEl) {
      titleEl.textContent = mode === "insert"
        ? ("Insert into " + dbState.activeTable)
        : (readOnlyView ? ("Inspect " + dbState.activeTable + " (" + dbState.modalPk + ")") : ("Edit " + dbState.activeTable + " · " + dbState.pk + " = " + dbState.modalPk));
    }
    if (saveBtn) {
      saveBtn.hidden = readOnlyView;
      saveBtn.textContent = mode === "insert" ? "Insert Row into SQL" : "Save Changes to SQL";
    }

    fieldsHost.innerHTML = dbState.columns.map(function (col) {
      if (mode === "insert" && dbState.activeTable === "activity_log" && col.name === "id") {
        return "";
      }
      var raw = rowObj && rowObj[col.name] !== undefined && rowObj[col.name] !== null ? rowObj[col.name] : "";
      var disabledAttr = (readOnlyView || (mode === "edit" && col.editable === false)) ? " disabled" : "";
      var reqMark = col.required ? " *" : "";
      var meta = "<span class='db-col-meta'>" + esc(col.type) + (col.name === dbState.pk ? " · PK" : "") + "</span>";
      var inputHtml;

      if (col.type === "boolean") {
        var checked = raw === 1 || raw === true || raw === "1" || raw === "true";
        inputHtml = "<select class='input' data-db-col='" + esc(col.name) + "'" + disabledAttr + ">" +
          "<option value='0'" + (!checked ? " selected" : "") + ">0 (False)</option>" +
          "<option value='1'" + (checked ? " selected" : "") + ">1 (True)</option>" +
        "</select>";
      } else if (col.type === "json" || String(raw).length > 100 || col.name === "description" || col.name === "body" || col.name === "message") {
        var pretty = String(raw);
        if (col.type === "json" && pretty) {
          try { pretty = JSON.stringify(JSON.parse(pretty), null, 2); } catch (e) {}
        }
        inputHtml = "<textarea class='input' rows='" + (col.type === "json" ? "4" : "3") + "' data-db-col='" + esc(col.name) + "'" + disabledAttr + ">" + esc(pretty) + "</textarea>";
      } else if (col.type === "number") {
        inputHtml = "<input class='input' type='number' step='any' value='" + esc(String(raw)) + "' data-db-col='" + esc(col.name) + "'" + disabledAttr + " />";
      } else {
        inputHtml = "<input class='input' type='text' value='" + esc(String(raw)) + "' data-db-col='" + esc(col.name) + "'" + disabledAttr + " />";
      }

      return "<div class='db-modal-field'><label>" + esc(col.name) + reqMark + meta + inputHtml + "</label></div>";
    }).join("");

    modal.hidden = false;
  }

  function closeDbModal() {
    var modal = $("#db-modal");
    if (modal) modal.hidden = true;
  }

  if ($("#db-table-tabs")) {
    $("#db-table-tabs").addEventListener("click", function (e) {
      var btn = e.target.closest("[data-db-table]");
      if (!btn) return;
      dbState.activeTable = btn.getAttribute("data-db-table");
      if ($("#db-search")) $("#db-search").value = "";
      loadDbTableData(dbState.activeTable);
    });
  }
  if ($("#db-search")) {
    var dbSearchTimer = null;
    $("#db-search").addEventListener("input", function () {
      clearTimeout(dbSearchTimer);
      dbSearchTimer = setTimeout(function () { loadDbTableData(dbState.activeTable); }, 180);
    });
  }
  if ($("#db-refresh-btn")) {
    $("#db-refresh-btn").addEventListener("click", function () { renderDatabaseExplorer(); });
  }
  if ($("#db-insert-btn")) {
    $("#db-insert-btn").addEventListener("click", function () {
      if (dbState.readOnly) return;
      openDbModal("insert", null);
    });
  }
  if ($("#db-export-csv")) {
    $("#db-export-csv").addEventListener("click", function () {
      if (!dbState.columns.length) return;
      var header = dbState.columns.map(function (c) { return c.name; });
      var rows = [header].concat(dbState.rows.map(function (r) {
        return header.map(function (col) { return r[col] == null ? "" : r[col]; });
      }));
      download("brutbox-table-" + dbState.activeTable + ".csv", rows);
      alertBox("success", "Exported " + dbState.rows.length + " rows from " + dbState.activeTable + ".");
    });
  }
  if ($("#db-rows")) {
    $("#db-rows").addEventListener("click", function (e) {
      var btn = e.target.closest("button[data-db-act]");
      if (!btn) return;
      var act = btn.getAttribute("data-db-act");
      if (act === "edit" || act === "view") {
        var idx = Number(btn.getAttribute("data-row-idx"));
        if (!isNaN(idx) && dbState.rows[idx]) openDbModal(act, dbState.rows[idx]);
      }
      if (act === "delete") {
        var pkVal = btn.getAttribute("data-pk");
        if (!window.confirm("Delete row (" + dbState.pk + " = " + pkVal + ") from SQL table " + dbState.activeTable + "?")) return;
        S.request("DELETE", "/api/admin/db/table/" + encodeURIComponent(dbState.activeTable) + "/" + encodeURIComponent(pkVal))
          .then(function (res) {
            if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Delete failed.");
            alertBox("warning", "Deleted row from " + dbState.activeTable + ".");
            return Promise.all([S.syncAdmin(), renderDatabaseExplorer()]).then(function () {
              renderDashboard(); renderProducts(); renderOrders(); renderReviews(); renderCoupons(); renderActivity();
            });
          });
      }
    });
  }
  if ($("#db-modal-close")) $("#db-modal-close").addEventListener("click", closeDbModal);
  if ($("#db-modal-cancel")) $("#db-modal-cancel").addEventListener("click", closeDbModal);
  if ($("#db-modal")) {
    $("#db-modal").addEventListener("click", function (e) {
      if (e.target === $("#db-modal")) closeDbModal();
    });
  }
  if ($("#db-modal-form")) {
    $("#db-modal-form").addEventListener("submit", function (e) {
      e.preventDefault();
      var errBox = $("#db-modal-error");
      if (errBox) errBox.hidden = true;
      var payload = {};
      $$("[data-db-col]", $("#db-modal-fields")).forEach(function (inp) {
        if (inp.disabled && dbState.modalMode === "edit") return;
        var colName = inp.getAttribute("data-db-col");
        var meta = dbState.columns.filter(function (c) { return c.name === colName; })[0];
        if (!meta) return;
        var raw = inp.value;
        if (meta.type === "boolean") {
          payload[colName] = raw === "1" || raw === "true" ? 1 : 0;
        } else if (meta.type === "number") {
          payload[colName] = raw === "" ? null : Number(raw);
        } else {
          payload[colName] = raw;
        }
      });

      var isInsert = dbState.modalMode === "insert";
      var endpoint = isInsert
        ? "/api/admin/db/table/" + encodeURIComponent(dbState.activeTable)
        : "/api/admin/db/table/" + encodeURIComponent(dbState.activeTable) + "/" + encodeURIComponent(dbState.modalPk);

      S.request(isInsert ? "POST" : "PUT", endpoint, payload).then(function (res) {
        if (!res || !res.ok) {
          if (errBox) {
            errBox.textContent = (res && res.error) || "SQL operation failed.";
            errBox.hidden = false;
          }
          return;
        }
        closeDbModal();
        alertBox("success", (isInsert ? "Inserted row into " : "Updated row in ") + dbState.activeTable + ".");
        return Promise.all([S.syncAdmin(), renderDatabaseExplorer()]).then(function () {
          renderDashboard(); renderProducts(); renderOrders(); renderReviews(); renderCoupons(); renderActivity();
        });
      });
    });
  }

  /* ---------- Product QR Codes & Printable Labels ---------- */
  var SBL = window.BBStoreboyLogic;
  var qrState = {
    items: [],
    selectedIds: {},
    modalItem: null,
    filterProductId: ""
  };

  function populateQrFilters() {
    fillCategories($("#qr-category"), true);
    var prodSel = $("#qr-product");
    if (prodSel) {
      var prev = qrState.filterProductId || prodSel.value || "";
      var opts = "<option value=''>All products</option>" + products().map(function (p) {
        return "<option value='" + esc(p.id) + "'>" + esc(p.name) + "</option>";
      }).join("");
      prodSel.innerHTML = opts;
      if (prev && Array.prototype.some.call(prodSel.options, function (o) { return o.value === prev; })) {
        prodSel.value = prev;
      } else {
        prodSel.value = "";
        qrState.filterProductId = "";
      }
    }
  }

  function updateQrSelectionUi() {
    var activeRows = qrState.items.filter(function (it) { return it.qrIdentifier && it.qrStatus === "active"; });
    var chosenCount = activeRows.filter(function (it) { return Boolean(qrState.selectedIds[it.variantId]); }).length;
    if ($("#qr-selected-count")) $("#qr-selected-count").textContent = String(chosenCount);
    var printBtn = $("#qr-print-selected-btn");
    if (printBtn) {
      printBtn.disabled = chosenCount === 0;
      printBtn.textContent = "Print Selected (" + chosenCount + ")";
    }
    var selectAll = $("#qr-select-all");
    if (selectAll) {
      selectAll.checked = activeRows.length > 0 && activeRows.every(function (it) { return Boolean(qrState.selectedIds[it.variantId]); });
    }
  }

  function printQrLabels(items) {
    var sheet = $("#qr-print-sheet");
    if (!sheet || !SBL) return;
    var valid = (items || []).filter(function (it) { return it && it.qrIdentifier; });
    if (!valid.length) return alertBox("warning", "Select at least one active QR code to print.");
    sheet.innerHTML = "<div class='qr-print-sheet-grid'>" + valid.map(function (item) {
      var svg = SBL.generateQrSvg(item.qrIdentifier, { size: 156, margin: 3, fg: "#111111", bg: "#ffffff" });
      return "<article class='qr-print-card'>" +
        "<div class='qr-print-card-brand'>BRUTBOX &amp; CO.</div>" +
        "<div class='qr-print-card-svg'>" + svg + "</div>" +
        "<div class='qr-print-card-id'>" + esc(item.qrIdentifier) + "</div>" +
        "<div class='qr-print-card-name'>" + esc(item.productName) + "</div>" +
        "<div class='qr-print-card-meta'>" + esc(item.color) + " &middot; " + esc(item.size) + "</div>" +
        "<div class='qr-print-card-sku'>SKU: " + esc(item.sku) + "</div>" +
      "</article>";
    }).join("") + "</div>";
    window.print();
  }

  function openQrModal(variantId) {
    var item = qrState.items.filter(function (it) { return Number(it.variantId) === Number(variantId); })[0];
    if (!item || !item.qrIdentifier) return;
    qrState.modalItem = item;
    var modal = $("#qr-modal");
    var canvas = $("#qr-modal-canvas");
    if (canvas && SBL) {
      SBL.renderQrCanvas(canvas, item.qrIdentifier, { size: 280, margin: 3, fg: "#182536", bg: "#ffffff" });
    }
    if ($("#qr-modal-code")) $("#qr-modal-code").textContent = item.qrIdentifier;
    if ($("#qr-modal-product")) $("#qr-modal-product").textContent = item.productName;
    if ($("#qr-modal-variant")) $("#qr-modal-variant").textContent = item.color + " · Size " + item.size;
    if ($("#qr-modal-sku")) $("#qr-modal-sku").textContent = "SKU: " + item.sku;
    if (modal) modal.hidden = false;
  }

  function closeQrModal() {
    var modal = $("#qr-modal");
    if (modal) modal.hidden = true;
    qrState.modalItem = null;
  }

  function renderQrCodesTable() {
    var tbody = $("#qr-rows");
    if (!tbody) return;
    var items = qrState.items;
    var activeCount = items.filter(function (it) { return it.qrStatus === "active"; }).length;
    var missingCount = items.filter(function (it) { return it.qrStatus !== "active"; }).length;
    if ($("#qr-summary-counts")) {
      $("#qr-summary-counts").textContent = items.length + " variants · " + activeCount + " active QRs · " + missingCount + " unassigned";
    }
    if (!items.length) {
      tbody.innerHTML = "<tr><td colspan='7' class='muted'>No product variants match these filters.</td></tr>";
      updateQrSelectionUi();
      return;
    }

    tbody.innerHTML = items.map(function (it) {
      var hasQr = Boolean(it.qrIdentifier && it.qrStatus === "active");
      var checked = hasQr && Boolean(qrState.selectedIds[it.variantId]);
      var qty = Number(it.stockQuantity || 0);
      var thr = Number(it.lowStockThreshold || 5);
      var stCls = qty === 0 ? "pill-out" : qty <= thr ? "pill-low" : "pill-ok";
      var qrBadge = it.qrStatus === "active"
        ? "<span class='pill pill-ok'>Active</span>"
        : it.qrStatus === "revoked"
          ? "<span class='pill pill-out'>Revoked</span>"
          : "<span class='pill pill-muted'>Unassigned</span>";
      var actions = hasQr
        ? "<button type='button' class='btn btn-ghost btn-sm' data-qr-act='preview' data-vid='" + it.variantId + "'>Preview / Label</button> " +
          "<button type='button' class='btn btn-ghost btn-sm' data-qr-act='regen' data-vid='" + it.variantId + "'>Regenerate</button> " +
          "<button type='button' class='link-btn danger' data-qr-act='revoke' data-vid='" + it.variantId + "' data-qrid='" + esc(it.qrIdentifier) + "'>Revoke</button>"
        : "<button type='button' class='btn btn-primary btn-sm' data-qr-act='generate' data-vid='" + it.variantId + "'>Generate QR</button>";

      return "<tr>" +
        "<td>" + (hasQr ? "<input type='checkbox' data-qr-pick='" + it.variantId + "'" + (checked ? " checked" : "") + " aria-label='Select " + esc(it.sku) + "'/>" : "") + "</td>" +
        "<td><strong>" + esc(it.productName) + "</strong><div class='muted small'><span class='swatch' style='background:" + esc(it.colorHex || "#4a4f57") + "'></span>" + esc(it.color) + " · Size " + esc(it.size) + "</div></td>" +
        "<td class='num'>" + esc(it.sku) + "</td>" +
        "<td><span class='pill " + stCls + "'>" + qty + " units</span></td>" +
        "<td class='num'>" + (hasQr ? "<strong>" + esc(it.qrIdentifier) + "</strong>" : "<span class='muted'>Not assigned</span>") + "</td>" +
        "<td>" + qrBadge + "</td>" +
        "<td class='order-actions'>" + actions + "</td>" +
      "</tr>";
    }).join("");

    updateQrSelectionUi();
  }

  function loadQrCodes() {
    populateQrFilters();
    var envNote = $("#qr-env-note");
    if (envNote) envNote.hidden = true;

    var q = encodeURIComponent(($("#qr-search") ? $("#qr-search").value : "").trim());
    var cat = encodeURIComponent($("#qr-category") ? $("#qr-category").value : "all");
    var pid = encodeURIComponent(qrState.filterProductId || ($("#qr-product") ? $("#qr-product").value : ""));
    var st = encodeURIComponent($("#qr-status") ? $("#qr-status").value : "all");

    return S.request("GET", "/api/v1/admin/qr-codes?search=" + q + "&category=" + cat + "&productId=" + pid + "&qrStatus=" + st)
      .then(function (res) {
        if (!res || !res.ok) {
          if (res && res._status === 404 && envNote) {
            envNote.hidden = false;
            envNote.textContent = "Product QR management APIs require the PHP 8.x + MySQL backend (XAMPP) with migration 002_storeboy_qr.sql applied.";
          } else if (res && res.error) {
            alertBox("danger", res.error);
          }
          qrState.items = [];
          renderQrCodesTable();
          return;
        }
        qrState.items = Array.isArray(res.items) ? res.items : [];
        renderQrCodesTable();
      });
  }

  function openQrCodesForProduct(productId) {
    qrState.filterProductId = productId || "";
    show("qr-codes");
  }

  /* ---------- Storeboy Staff Accounts & Audit Logs ---------- */
  var sbAdminState = {
    accounts: [],
    logs: []
  };

  function showIssuedStoreboyCredentials(storeboy, pin, titleText) {
    var box = $("#sb-credential-body");
    if (!box || !storeboy) return;
    box.innerHTML =
      "<div class='sb-cred-box'>" +
        "<strong>" + esc(titleText || "Storeboy Credentials Ready") + "</strong>" +
        "<div class='sb-cred-row'><span>Employee</span><strong>" + esc(storeboy.fullName) + "</strong></div>" +
        "<div class='sb-cred-row'><span>Storeboy ID</span><span class='sb-cred-val'>" + esc(storeboy.storeboyCode) + "</span></div>" +
        "<div class='sb-cred-row'><span>Password / PIN</span><span class='sb-cred-val'>" + esc(pin) + "</span></div>" +
        "<div class='form-actions' style='margin-top:0.25rem;'>" +
          "<button type='button' class='btn btn-ghost btn-sm' id='sb-copy-cred-btn' data-copy-cred='" + esc(storeboy.storeboyCode + " | Password: " + pin) + "'>Copy ID &amp; Password</button>" +
        "</div>" +
      "</div>";
  }

  function renderStoreboyAccounts() {
    var tbody = $("#sb-accounts-rows");
    var staffFilter = $("#sb-log-staff");
    var list = sbAdminState.accounts;
    if ($("#sb-accounts-count")) $("#sb-accounts-count").textContent = list.length + " account" + (list.length === 1 ? "" : "s");

    if (staffFilter) {
      var prev = staffFilter.value;
      staffFilter.innerHTML = "<option value=''>All Storeboys</option>" + list.map(function (a) {
        return "<option value='" + a.id + "'>" + esc(a.storeboyCode + " · " + a.fullName) + "</option>";
      }).join("");
      if (prev) staffFilter.value = prev;
    }

    if (!tbody) return;
    if (!list.length) {
      tbody.innerHTML = "<tr><td colspan='7' class='muted'>No Storeboy accounts created yet.</td></tr>";
      return;
    }
    tbody.innerHTML = list.map(function (a) {
      var stPill = a.status === "active"
        ? "<span class='pill pill-ok'>Active</span>"
        : "<span class='pill pill-out'>Disabled</span>";
      if (a.lockedUntil) stPill += " <span class='pill pill-low'>Locked</span>";
      var lastLogin = a.lastLoginAt ? new Date(a.lastLoginAt.replace(" ", "T") + "Z").toLocaleString("en-GB", { dateStyle: "short", timeStyle: "short" }) : "Never";
      var toggleLabel = a.status === "active" ? "Deactivate" : "Activate";
      var nextStatus = a.status === "active" ? "disabled" : "active";
      return "<tr>" +
        "<td class='num'><strong>" + esc(a.storeboyCode) + "</strong></td>" +
        "<td>" + esc(a.fullName) + "</td>" +
        "<td>" + stPill + "</td>" +
        "<td class='num'>" + Number(a.failedAttempts || 0) + "</td>" +
        "<td class='small muted'>" + esc(lastLogin) + "</td>" +
        "<td class='num'>" + Number(a.scanCount || 0) + "</td>" +
        "<td class='order-actions'>" +
          "<button type='button' class='btn btn-ghost btn-sm' data-sb-act='status' data-sbid='" + a.id + "' data-next='" + nextStatus + "'>" + toggleLabel + "</button> " +
          "<button type='button' class='btn btn-ghost btn-sm' data-sb-act='reset-pin' data-sbid='" + a.id + "' data-sbcode='" + esc(a.storeboyCode) + "'>Reset Password</button>" +
        "</td>" +
      "</tr>";
    }).join("");
  }

  function renderStoreboyLogs() {
    var tbody = $("#sb-logs-rows");
    var logs = sbAdminState.logs;
    if ($("#sb-logs-count")) $("#sb-logs-count").textContent = logs.length + " record" + (logs.length === 1 ? "" : "s");
    if (!tbody) return;
    if (!logs.length) {
      tbody.innerHTML = "<tr><td colspan='6' class='muted'>No Storeboy QR scans match the selected filters.</td></tr>";
      return;
    }
    tbody.innerHTML = logs.map(function (l) {
      var ts = l.scannedAt ? new Date(l.scannedAt.replace(" ", "T") + "Z").toLocaleString("en-GB", { dateStyle: "short", timeStyle: "short" }) : "-";
      var cls = l.outcome === "found" ? "pill-ok"
        : (l.outcome === "out_of_stock" || l.outcome === "revoked" || l.outcome === "rate_limited") ? "pill-out"
        : "pill-low";
      var variantInfo = l.productName
        ? "<strong>" + esc(l.productName) + "</strong><div class='muted small'>" + esc((l.color || "") + " · " + (l.size || "") + " · " + (l.sku || "")) + "</div>"
        : "<span class='muted small'>Unmatched / unknown code</span>";
      return "<tr>" +
        "<td class='small muted'>" + esc(ts) + "</td>" +
        "<td><strong>" + esc(l.storeboyCode || "-") + "</strong><div class='muted small'>" + esc(l.storeboyName || "") + "</div></td>" +
        "<td class='num'>" + esc(l.lookupCode) + "</td>" +
        "<td><span class='pill pill-muted'>" + esc(l.lookupMethod) + "</span></td>" +
        "<td>" + variantInfo + "</td>" +
        "<td><span class='pill " + cls + "'>" + esc(String(l.outcome || "").replace(/_/g, " ")) + "</span></td>" +
      "</tr>";
    }).join("");
  }

  function loadStoreboyLogs() {
    var q = encodeURIComponent(($("#sb-log-search") ? $("#sb-log-search").value : "").trim());
    var sid = encodeURIComponent($("#sb-log-staff") ? $("#sb-log-staff").value : "");
    var out = encodeURIComponent($("#sb-log-outcome") ? $("#sb-log-outcome").value : "all");
    var df = encodeURIComponent($("#sb-log-from") ? $("#sb-log-from").value : "");
    var dt = encodeURIComponent($("#sb-log-to") ? $("#sb-log-to").value : "");
    return S.request("GET", "/api/v1/admin/storeboys/logs?q=" + q + "&storeboyId=" + sid + "&outcome=" + out + "&dateFrom=" + df + "&dateTo=" + dt)
      .then(function (res) {
        if (res && res.ok) {
          sbAdminState.logs = Array.isArray(res.logs) ? res.logs : [];
          renderStoreboyLogs();
        }
      });
  }

  function loadStoreboysPanel() {
    var envNote = $("#sb-env-note");
    if (envNote) envNote.hidden = true;
    return S.request("GET", "/api/v1/admin/storeboys").then(function (res) {
      if (!res || !res.ok) {
        if (res && res._status === 404 && envNote) {
          envNote.hidden = false;
          envNote.textContent = "Storeboy staff APIs require the PHP 8.x + MySQL backend (XAMPP) with migration 002_storeboy_qr.sql applied.";
        }
        sbAdminState.accounts = [];
        renderStoreboyAccounts();
        return;
      }
      sbAdminState.accounts = Array.isArray(res.storeboys) ? res.storeboys : [];
      renderStoreboyAccounts();
      return loadStoreboyLogs();
    });
  }

  // Event wiring for QR Labels & Codes
  if ($("#qr-search")) {
    var qrTimer = null;
    $("#qr-search").addEventListener("input", function () {
      clearTimeout(qrTimer);
      qrTimer = setTimeout(loadQrCodes, 180);
    });
  }
  if ($("#qr-category")) $("#qr-category").addEventListener("change", loadQrCodes);
  if ($("#qr-product")) {
    $("#qr-product").addEventListener("change", function () {
      qrState.filterProductId = this.value;
      loadQrCodes();
    });
  }
  if ($("#qr-status")) $("#qr-status").addEventListener("change", loadQrCodes);
  if ($("#qr-refresh-btn")) $("#qr-refresh-btn").addEventListener("click", loadQrCodes);

  if ($("#qr-select-all")) {
    $("#qr-select-all").addEventListener("change", function () {
      var check = Boolean(this.checked);
      qrState.items.forEach(function (it) {
        if (it.qrIdentifier && it.qrStatus === "active") {
          if (check) qrState.selectedIds[it.variantId] = true;
          else delete qrState.selectedIds[it.variantId];
        }
      });
      renderQrCodesTable();
    });
  }

  if ($("#qr-backfill-btn")) {
    $("#qr-backfill-btn").addEventListener("click", function () {
      var btn = this;
      btn.disabled = true;
      S.request("POST", "/api/v1/admin/qr-codes/backfill", {}).then(function (res) {
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not generate missing QR codes.");
        alertBox("success", "Generated " + Number(res.created || 0) + " missing variant QR code(s).");
        return Promise.all([loadQrCodes(), S.syncAdmin()]);
      }).finally(function () { btn.disabled = false; });
    });
  }

  if ($("#qr-print-selected-btn")) {
    $("#qr-print-selected-btn").addEventListener("click", function () {
      var chosen = qrState.items.filter(function (it) {
        return it.qrIdentifier && it.qrStatus === "active" && qrState.selectedIds[it.variantId];
      });
      printQrLabels(chosen);
    });
  }

  if ($("#qr-rows")) {
    $("#qr-rows").addEventListener("change", function (e) {
      var cb = e.target.closest("[data-qr-pick]");
      if (!cb) return;
      var vid = Number(cb.getAttribute("data-qr-pick"));
      if (cb.checked) qrState.selectedIds[vid] = true;
      else delete qrState.selectedIds[vid];
      updateQrSelectionUi();
    });

    $("#qr-rows").addEventListener("click", function (e) {
      var btn = e.target.closest("button[data-qr-act]");
      if (!btn) return;
      var act = btn.getAttribute("data-qr-act");
      var vid = Number(btn.getAttribute("data-vid"));
      if (act === "preview") return openQrModal(vid);

      if (act === "generate" || act === "regen") {
        if (act === "regen" && !window.confirm("Regenerate this variant's QR code? The previous printed QR label will immediately stop working.")) {
          return;
        }
        btn.disabled = true;
        S.request("POST", "/api/v1/admin/qr-codes/generate", { variantId: vid }).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not generate QR code.");
          alertBox("success", "Active QR code " + (res.qr && res.qr.qr_identifier ? res.qr.qr_identifier + " " : "") + "generated.");
          return loadQrCodes().then(function () { openQrModal(vid); });
        }).finally(function () { btn.disabled = false; });
      }

      if (act === "revoke") {
        var qrId = btn.getAttribute("data-qrid") || "";
        if (!window.confirm("Revoke QR code " + qrId + "? Storeboys scanning it will be denied until a new QR is generated.")) return;
        btn.disabled = true;
        S.request("POST", "/api/v1/admin/qr-codes/revoke", { variantId: vid }).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Could not revoke QR code.");
          delete qrState.selectedIds[vid];
          alertBox("warning", "Revoked QR code " + qrId + ".");
          return loadQrCodes();
        }).finally(function () { btn.disabled = false; });
      }
    });
  }

  if ($("#qr-modal-close")) $("#qr-modal-close").addEventListener("click", closeQrModal);
  if ($("#qr-modal")) {
    $("#qr-modal").addEventListener("click", function (e) { if (e.target === $("#qr-modal")) closeQrModal(); });
  }
  if ($("#qr-modal-png")) {
    $("#qr-modal-png").addEventListener("click", function () {
      var canvas = $("#qr-modal-canvas");
      var item = qrState.modalItem;
      if (!canvas || !item) return;
      var a = document.createElement("a");
      a.href = canvas.toDataURL("image/png");
      a.download = "brutbox-qr-" + item.qrIdentifier + ".png";
      document.body.appendChild(a); a.click(); a.remove();
    });
  }
  if ($("#qr-modal-svg")) {
    $("#qr-modal-svg").addEventListener("click", function () {
      var item = qrState.modalItem;
      if (!item || !SBL) return;
      var svg = SBL.generateQrSvg(item.qrIdentifier, { size: 320, margin: 3, fg: "#182536", bg: "#ffffff" });
      var blob = new Blob([svg], { type: "image/svg+xml;charset=utf-8" });
      var a = document.createElement("a");
      a.href = URL.createObjectURL(blob);
      a.download = "brutbox-qr-" + item.qrIdentifier + ".svg";
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    });
  }
  if ($("#qr-modal-print")) {
    $("#qr-modal-print").addEventListener("click", function () {
      if (qrState.modalItem) printQrLabels([qrState.modalItem]);
    });
  }
  if ($("#qr-modal-regen")) {
    $("#qr-modal-regen").addEventListener("click", function () {
      var item = qrState.modalItem;
      if (!item) return;
      if (!window.confirm("Regenerate QR code for " + item.sku + "? Existing printed labels will be revoked.")) return;
      S.request("POST", "/api/v1/admin/qr-codes/generate", { variantId: item.variantId }).then(function (res) {
        if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Regeneration failed.");
        alertBox("success", "New QR generated: " + (res.qr ? res.qr.qr_identifier : ""));
        return loadQrCodes().then(function () { openQrModal(item.variantId); });
      });
    });
  }

  // Event wiring for Storeboy Management & Logs
  if ($("#sb-admin-refresh-btn")) $("#sb-admin-refresh-btn").addEventListener("click", loadStoreboysPanel);
  if ($("#sb-admin-create-form")) {
    $("#sb-admin-create-form").addEventListener("submit", function (e) {
      e.preventDefault();
      var fullName = ($("#sb-admin-name") ? $("#sb-admin-name").value : "").trim();
      var storeboyCode = ($("#sb-admin-code") ? $("#sb-admin-code").value : "").trim().toUpperCase();
      var pin = ($("#sb-admin-pin") ? $("#sb-admin-pin").value : "").trim();
      if (fullName.length < 2) return alertBox("danger", "Enter employee full name (minimum 2 characters).");
      if (pin && (pin.length < 6 || pin.length > 64 || /\s/.test(pin))) {
        return alertBox("danger", "Password or PIN must be 6–64 characters without spaces (or leave blank to auto-generate).");
      }

      var btn = $("#sb-admin-create-submit");
      if (btn) btn.disabled = true;
      S.request("POST", "/api/v1/admin/storeboys", {
        fullName: fullName,
        storeboyCode: storeboyCode || undefined,
        password: pin || undefined,
        pin: pin || undefined
      }).then(function (res) {
        if (!res || !res.ok || !res.storeboy) {
          return alertBox("danger", (res && res.error) || "Could not create Storeboy account.");
        }
        $("#sb-admin-create-form").reset();
        showIssuedStoreboyCredentials(res.storeboy, res.issuedPin, "New Storeboy Account Created");
        alertBox("success", "Created Storeboy " + res.storeboy.storeboyCode + ".");
        return loadStoreboysPanel();
      }).finally(function () { if (btn) btn.disabled = false; });
    });
  }
  if ($("#sb-credential-card")) {
    $("#sb-credential-card").addEventListener("click", function (e) {
      var btn = e.target.closest("#sb-copy-cred-btn");
      if (!btn || !navigator.clipboard) return;
      navigator.clipboard.writeText(btn.getAttribute("data-copy-cred") || "").then(function () {
        alertBox("success", "Copied Storeboy ID and password to clipboard.");
      }).catch(function () {});
    });
  }
  if ($("#sb-accounts-rows")) {
    $("#sb-accounts-rows").addEventListener("click", function (e) {
      var btn = e.target.closest("button[data-sb-act]");
      if (!btn) return;
      var act = btn.getAttribute("data-sb-act");
      var sbid = btn.getAttribute("data-sbid");
      if (act === "status") {
        var next = btn.getAttribute("data-next");
        S.request("PATCH", "/api/v1/admin/storeboys/" + encodeURIComponent(sbid), { status: next }).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Status update failed.");
          alertBox("success", "Storeboy " + res.storeboy.storeboyCode + " is now " + res.storeboy.status + ".");
          return loadStoreboysPanel();
        });
      }
      if (act === "reset-pin") {
        var sbCode = btn.getAttribute("data-sbcode") || "";
        if (!window.confirm("Generate a new PIN/password for Storeboy " + sbCode + "? Existing Storeboy sessions will be signed out immediately.")) return;
        S.request("PATCH", "/api/v1/admin/storeboys/" + encodeURIComponent(sbid), { resetPin: true }).then(function (res) {
          if (!res || !res.ok) return alertBox("danger", (res && res.error) || "Password reset failed.");
          showIssuedStoreboyCredentials(res.storeboy, res.issuedPin, "New Credentials Issued (Old Sessions Revoked)");
          alertBox("success", "Reset credentials for " + res.storeboy.storeboyCode + ".");
          return loadStoreboysPanel();
        });
      }
    });
  }
  if ($("#sb-log-search")) {
    var sbLogTimer = null;
    $("#sb-log-search").addEventListener("input", function () {
      clearTimeout(sbLogTimer);
      sbLogTimer = setTimeout(loadStoreboyLogs, 180);
    });
  }
  ["#sb-log-staff", "#sb-log-outcome", "#sb-log-from", "#sb-log-to"].forEach(function (sel) {
    if ($(sel)) $(sel).addEventListener("change", loadStoreboyLogs);
  });

  if ($("#st-open-published-qr")) {
    $("#st-open-published-qr").addEventListener("click", function () {
      var pid = this.getAttribute("data-qr-pid") || "";
      openQrCodesForProduct(pid);
    });
  }

  /* ---------- Navigation, session, refresh ---------- */
  var TITLES = {
    dashboard: "Dashboard",
    upload: "Upload product",
    products: "Products & stock",
    orders: "Orders & delivery",
    reviews: "Reviews moderation",
    coupons: "Coupons",
    reports: "Reports",
    activity: "Activity log",
    database: "Database explorer",
    "qr-codes": "QR labels & codes",
    storeboys: "Storeboy staff"
  };

  function closeSide() {
    var side = $("#admin-side");
    if (side) side.classList.remove("is-open");
    var t = $("#side-toggle");
    if (t) t.setAttribute("aria-expanded", "false");
  }
  var currentView = "dashboard";
  function show(view) {
    currentView = view;
    var title = $("#topbar-title");
    if (title) title.textContent = TITLES[view] || "Dashboard";
    closeSide();
    $$(".admin-tabs button").forEach(function (b) { b.classList.toggle("is-active", b.getAttribute("data-view") === view); });
    $$("[data-section]").forEach(function (s) { s.classList.toggle("is-visible", s.getAttribute("data-section") === view); });
    if (view === "dashboard") renderDashboard();
    if (view === "products") renderProducts();
    if (view === "orders") renderOrders();
    if (view === "reviews") renderReviews();
    if (view === "coupons") renderCoupons();
    if (view === "reports") renderReports();
    if (view === "activity") renderActivity();
    if (view === "database") renderDatabaseExplorer();
    if (view === "qr-codes") loadQrCodes();
    if (view === "storeboys") loadStoreboysPanel();
    if (view === "upload" && window.BBStudio) window.BBStudio.refresh();
    history.replaceState(null, "", "#" + view);
  }
  $$(".admin-tabs button").forEach(function (b) {
    b.addEventListener("click", function () { show(b.getAttribute("data-view")); });
  });

  function renderSeats() {
    $("#seat-badge").textContent = "Admins: " + A.activeCount() + " / " + A.maxAdmins();
  }

  $("#logout-btn").addEventListener("click", function () {
    if (window.confirm("Sign out of the admin panel?")) A.logout();
  });

  function startHeartbeat() {
    setInterval(function () {
      A.heartbeat().then(function (ok) {
        if (!ok) {
          alertBox("danger", "Your admin session has ended. Redirecting to sign in…");
          setTimeout(function () { location.replace((S && S.pageUrl) ? S.pageUrl("admin/login?reason=expired") : "/admin/login?reason=expired"); }, 1500);
          return;
        }
        renderSeats();
        if (currentView === "dashboard") renderDashboard();
      });
    }, B.CONFIG.heartbeatMs);
  }

  $("#side-close").addEventListener("click", closeSide);
  window.addEventListener("hashchange", function () {
    var v = (location.hash || "").slice(1);
    if (TITLES[v]) show(v);
  });
  $("#side-toggle").addEventListener("click", function () {
    var open = $("#admin-side").classList.toggle("is-open");
    this.setAttribute("aria-expanded", String(open));
  });
  $("#pf-search").addEventListener("input", renderProducts);
  $("#pf-category").addEventListener("change", renderProducts);
  $("#pf-status").addEventListener("change", renderProducts);
  $$("[data-goto]").forEach(function (b) {
    b.addEventListener("click", function () { show(b.getAttribute("data-goto")); });
  });

  /* ---------- Async Boot After Server Session Check ---------- */
  function bootControlCenter() {
    var gate = $("#admin-auth-gate");
    var shell = $("#admin-shell");
    if (gate) gate.hidden = true;
    if (shell) shell.hidden = false;
    if ($("#db-export-sql") && S && S.resolveUrl) {
      $("#db-export-sql").setAttribute("href", S.resolveUrl("/api/admin/db/export/sql"));
    }

    fillCategories($("#bp-category"), true);
    fillCategories($("#pf-category"), true);
    if (window.BBStudio) {
      window.BBStudio.init({
        alertBox: alertBox,
        processImage: processImage,
        fillCategories: fillCategories,
        onPublished: function () {
          fillCategories($("#bp-category"), true);
          fillCategories($("#pf-category"), true);
          renderProducts();
          renderDashboard();
          renderActivity();
        },
        onMasterChange: function () {
          fillCategories($("#bp-category"), true);
          fillCategories($("#pf-category"), true);
          renderProducts();
        }
      });
    }
    renderSeats();
    renderDashboard();
    renderProducts();
    renderReviews();
    renderCoupons();
    renderReports();
    renderActivity();
    startHeartbeat();
    var start = (location.hash || "#dashboard").slice(1);
    show(TITLES[start] ? start : "dashboard");
  }

  A.requireSession("admin" + (location.hash || "")).then(function (ok) {
    if (!ok) return;
    if (S && S.syncAdmin) {
      return S.syncAdmin().then(function (res) {
        if (!res || !res.ok) {
          alertBox("danger", (res && res.error) || "Could not sync SQL store data.");
        }
        bootControlCenter();
      });
    }
    bootControlCenter();
  });
})();
