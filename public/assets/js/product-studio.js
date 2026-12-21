/* =====================================================================
   BRUTBOX & CO. — product-studio.js
   Complete SQL-backed Product Setup Studio for Admin Control Center:
   - Mode A: 6-step Product Builder Wizard + Live Storefront Preview
     (Bulk Media Staging, Colour/Role assignment, Master Colours,
      Size Groups, Dynamic Variant & Stock Matrix, Spec Templates)
   - Mode B: Master Data & Saved Drafts Manager
     (Categories, Colour Library, Size Groups, Collections,
      Category Attribute Templates, Draft Resume, JSON Import/Export)
   ===================================================================== */
(function (global) {
  "use strict";

  var B = global.Brutbox;
  var L = global.BBLogic;
  var S = global.BBServer;

  function getStudioLimits() {
    var lim = (S && typeof S.limits === "function" ? S.limits() : (S && S.state && S.state.limits)) || {};
    var maxBytes = Number(lim.uploadMaxBytes) || 15728640;
    var recW = Number(lim.recommendedWidth) || 1200;
    var recH = Number(lim.recommendedHeight) || 1200;
    return {
      stagingMaxBatch: Number(lim.stagingMaxBatch) || 24,
      galleryMaxPhotos: Number(lim.galleryMaxPhotos) || 8,
      uploadMaxBytes: maxBytes,
      uploadMaxMbLabel: (maxBytes / (1024 * 1024)).toFixed(1).replace(/\.0$/, ""),
      recommendedWidth: recW,
      recommendedHeight: recH,
      recommendedImageSize: lim.recommendedImageSize || (recW + "x" + recH),
      chunkMaxFiles: Number(lim.chunkMaxFiles) || 4
    };
  }

  function $(sel, ctx) { return (ctx || document).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
  function esc(s) { return B ? B.esc(s) : String(s == null ? "" : s); }
  function money(n) { return B ? B.money(n) : "৳" + Math.round(Number(n) || 0); }

  var hooks = {
    alertBox: function () {},
    processImage: null,
    fillCategories: null,
    onPublished: function () {},
    onMasterChange: function () {}
  };

  var bound = false;

  var state = {
    mode: "builder",
    step: 1,
    draftId: null,
    batchToken: "st-" + Date.now().toString(36),
    media: [], // [{ mediaId, url, rawUrl, kb, width, height, status, warning, isDuplicate, name, color, role, selected }]
    mediaFilter: "all",
    colors: ["Obsidian Black", "Royal Navy", "Classic Ivory"],
    colorsHex: {},
    sizes: ["S", "M", "L", "XL", "XXL"],
    sizeGroupSlug: "clothing",
    variants: {},
    stock: {},
    collections: [],
    templateValues: {},
    customSpecs: [],
    previewColor: "Obsidian Black",
    publishing: false
  };

  function studioMaster() {
    var m = (S && S.state && S.state.studioMaster) || {};
    return {
      sizeGroups: Array.isArray(m.sizeGroups) ? m.sizeGroups : [],
      attributes: Array.isArray(m.attributes) ? m.attributes : [],
      collections: Array.isArray(m.collections) ? m.collections : [],
      drafts: Array.isArray(m.drafts) ? m.drafts : []
    };
  }

  function alertMsg(kind, msg) {
    if (typeof hooks.alertBox === "function") hooks.alertBox(kind, msg);
  }

  function defaultProcessImage(file) {
    if (typeof hooks.processImage === "function") return hooks.processImage(file);
    var lim = getStudioLimits();
    return new Promise(function (resolve, reject) {
      if (!file || !/^image\/(jpeg|jpg|pjpeg|png|webp)$/i.test(file.type || "")) {
        return reject(new Error("Please choose a JPG, PNG, or WebP image file."));
      }
      if (file.size > lim.uploadMaxBytes) {
        return reject(new Error("That image exceeds the " + lim.uploadMaxMbLabel + " MB limit."));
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

  function resolvedCategorySlug() {
    var sel = $("#up-category") ? $("#up-category").value : "underwear";
    if (sel === "__custom__") {
      var customName = $("#up-custom-cat") ? $("#up-custom-cat").value.trim() : "";
      return L ? L.slugifyCategory(customName || "custom") : "custom";
    }
    return sel || "underwear";
  }

  function resolvedCategoryName() {
    var sel = $("#up-category") ? $("#up-category").value : "underwear";
    if (sel === "__custom__") {
      var customName = $("#up-custom-cat") ? $("#up-custom-cat").value.trim() : "";
      return customName || "Custom Category";
    }
    return B ? B.categoryName(sel) : sel;
  }

  function fillCategorySelects() {
    if (typeof hooks.fillCategories === "function") {
      hooks.fillCategories($("#up-category"), false, true);
    }
    var attrCat = $("#md-attr-cat");
    if (attrCat && B) {
      var prev = attrCat.value || "all";
      var cats = B.allCategories();
      attrCat.innerHTML = "<option value='all'>All categories (Global)</option>" +
        cats.map(function (c) { return "<option value='" + esc(c.slug) + "'>" + esc(c.name) + "</option>"; }).join("");
      attrCat.value = Array.prototype.some.call(attrCat.options, function (o) { return o.value === prev; }) ? prev : "all";
    }
  }

  function populateSizeGroupDropdown() {
    var sel = $("#st-size-group");
    if (!sel) return;
    var groups = studioMaster().sizeGroups;
    var html = groups.map(function (g) {
      return "<option value='" + esc(g.slug) + "'>" + esc(g.name) + " (" + g.sizes.join(", ") + ")</option>";
    }).join("") + "<option value='__custom__'>Custom / Manual sizes</option>";
    sel.innerHTML = html;
    var exists = groups.some(function (g) { return g.slug === state.sizeGroupSlug; });
    sel.value = exists ? state.sizeGroupSlug : "__custom__";
  }

  function syncVariants(forceRegenSkus) {
    if (!L) return;
    var prefixEl = $("#st-sku-prefix");
    var fillEl = $("#up-stock-all");
    var prevV = state.variants || {};
    if (forceRegenSkus) {
      var stripped = {};
      Object.keys(prevV).forEach(function (k) {
        stripped[k] = Object.assign({}, prevV[k], { sku: "" });
      });
      prevV = stripped;
    }
    var out = L.generateProductVariants(
      state.colors,
      state.sizes,
      prevV,
      state.stock,
      {
        prefix: prefixEl ? prefixEl.value : "BB",
        category: resolvedCategorySlug(),
        defaultStock: fillEl ? Math.max(0, Math.floor(Number(fillEl.value) || 10)) : 10
      }
    );
    state.variants = out.variants;
    state.stock = out.stock;
    renderVariantTable();
    renderLivePreview();
    renderChecklist();
  }

  function getFilteredMediaIndices() {
    var out = [];
    state.media.forEach(function (item, idx) {
      if (state.mediaFilter === "unassigned" && item.color) return;
      if (state.mediaFilter === "assigned" && !item.color) return;
      out.push(idx);
    });
    return out;
  }

  function renderBulkControls() {
    var bulkColor = $("#st-bulk-color");
    if (bulkColor) {
      var prev = bulkColor.value;
      bulkColor.innerHTML = "<option value='__keep__'>Keep colour</option>" +
        "<option value=''>All / General (unassign)</option>" +
        state.colors.map(function (c) {
          return "<option value='" + esc(c) + "'>" + esc(c) + "</option>";
        }).join("");
      if (prev && Array.prototype.some.call(bulkColor.options, function (o) { return o.value === prev; })) {
        bulkColor.value = prev;
      }
    }
    var vis = getFilteredMediaIndices();
    var selectedCount = state.media.filter(function (m) { return m.selected; }).length;
    var visSelected = vis.length > 0 && vis.every(function (i) { return state.media[i] && state.media[i].selected; });
    if ($("#st-selected-count")) $("#st-selected-count").textContent = String(selectedCount);
    if ($("#st-select-all-media")) $("#st-select-all-media").checked = visSelected;
    if ($("#st-media-bulk-bar")) $("#st-media-bulk-bar").hidden = state.media.length === 0;
  }

  function syncMediaLimitCopy() {
    var lim = getStudioLimits();
    var countEl = $("#upload-photo-count");
    if (countEl) countEl.textContent = state.media.length + " / " + lim.stagingMaxBatch;
    var guideEl = $("#st-media-guide");
    if (guideEl) {
      guideEl.textContent = "Stage up to " + lim.stagingMaxBatch + " photos in chunked batches (max " + lim.galleryMaxPhotos + " photos per published product; recommended " + lim.recommendedWidth + " × " + lim.recommendedHeight + " px).";
    }
    var dropGuide = $("#st-drop-guide");
    if (dropGuide) {
      dropGuide.textContent = "or click to choose JPG, PNG, or WebP files (up to " + lim.stagingMaxBatch + " staged, max " + lim.uploadMaxMbLabel + " MB each, " + lim.recommendedWidth + "×" + lim.recommendedHeight + " px recommended)";
    }
  }

  function renderMediaGallery() {
    syncMediaLimitCopy();
    var hasPhotos = state.media.length > 0;
    var dropZone = $("#drop-zone");
    if (dropZone) dropZone.classList.toggle("has-file", hasPhotos);
    if ($("#upload-bar")) $("#upload-bar").hidden = !hasPhotos;

    $$("#st-media-filters [data-media-filter]").forEach(function (btn) {
      btn.classList.toggle("is-used", btn.getAttribute("data-media-filter") === state.mediaFilter);
    });

    renderBulkControls();

    var gal = $("#upload-gallery");
    if (!gal) return;
    gal.hidden = !hasPhotos;
    if (!hasPhotos) {
      gal.innerHTML = "";
      renderLivePreview();
      renderChecklist();
      return;
    }

    var visIndices = getFilteredMediaIndices();
    if (!visIndices.length) {
      gal.innerHTML = "<div class='empty-box' style='grid-column:1 / -1;padding:1rem;'>No images match this filter (" + esc(state.mediaFilter) + "). Switch to All to view queued photos.</div>";
      return;
    }

    var roles = ["Front", "Back", "Side", "Detail", "Lifestyle", "Gallery", "Main"];
    gal.innerHTML = visIndices.map(function (idx) {
      var item = state.media[idx];
      var colorOpts = "<option value=''>All / General</option>" + state.colors.map(function (c) {
        return "<option value='" + esc(c) + "'" + (item.color === c ? " selected" : "") + ">" + esc(c) + "</option>";
      }).join("");
      var roleOpts = roles.map(function (r) {
        return "<option value='" + esc(r) + "'" + ((item.role || "Gallery") === r ? " selected" : "") + ">" + esc(r) + "</option>";
      }).join("");
      var imgSrc = S && S.resolveUrl ? S.resolveUrl(item.url) : item.url;
      var statusBadge = item.isDuplicate
        ? "<span class='pill pill-low' style='font-size:0.65rem;padding:0.08rem 0.35rem;'>Duplicate</span>"
        : item.color
          ? "<span class='pill pill-ok' style='font-size:0.65rem;padding:0.08rem 0.35rem;'>Assigned</span>"
          : "<span class='pill pill-muted' style='font-size:0.65rem;padding:0.08rem 0.35rem;'>Staged</span>";
      var dimText = (item.width && item.height) ? (" · " + item.width + "×" + item.height) : "";
      var warnHtml = item.warning
        ? "<div class='small' style='color:#9a6700;font-size:0.7rem;margin-top:0.2rem;line-height:1.25;'>" + esc(item.warning) + "</div>"
        : "";
      return "<div class='up-photo-card" + (idx === 0 ? " is-main" : "") + (item.selected ? " is-selected" : "") + "' data-media-idx='" + idx + "'>" +
        "<div class='up-photo-thumb'>" +
          "<img src='" + esc(imgSrc) + "' alt='Staged product photo " + (idx + 1) + "' />" +
          "<label class='up-photo-check' title='Select for bulk action'><input type='checkbox' data-media-check='" + idx + "'" + (item.selected ? " checked" : "") + " aria-label='Select photo " + (idx + 1) + "' /></label>" +
          (idx === 0 ? "<span class='up-photo-badge'>Main</span>" : "") +
          "<button type='button' class='x-btn up-photo-remove' data-up-photo='remove' data-idx='" + idx + "' aria-label='Remove photo " + (idx + 1) + "'>&times;</button>" +
        "</div>" +
        "<div class='up-photo-actions'>" +
          "<span class='up-photo-meta'>" + item.kb + " KB" + esc(dimText) + "</span>" +
          "<div class='up-photo-move'>" +
            "<button type='button' class='link-btn' data-up-photo='left' data-idx='" + idx + "' title='Move earlier'" + (idx === 0 ? " disabled" : "") + ">&larr;</button>" +
            "<button type='button' class='link-btn' data-up-photo='right' data-idx='" + idx + "' title='Move later'" + (idx === state.media.length - 1 ? " disabled" : "") + ">&rarr;</button>" +
            (idx === 0
              ? "<span class='small muted'>Cover</span>"
              : "<button type='button' class='link-btn' data-up-photo='main' data-idx='" + idx + "'>Main</button>") +
          "</div>" +
        "</div>" +
        "<div style='display:flex;justify-content:space-between;align-items:center;gap:0.25rem;margin-bottom:0.25rem;'>" +
          "<span class='muted small' style='overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:110px;' title='" + esc(item.name || "") + "'>" + esc(item.name || "photo") + "</span>" +
          statusBadge +
        "</div>" +
        "<select class='input up-photo-color' data-up-photo-color='" + idx + "' aria-label='Assign colour to photo " + (idx + 1) + "'>" + colorOpts + "</select>" +
        "<select class='input up-photo-color' data-up-photo-role='" + idx + "' aria-label='Assign role to photo " + (idx + 1) + "'>" + roleOpts + "</select>" +
        warnHtml +
      "</div>";
    }).join("");

    renderLivePreview();
    renderChecklist();
  }

  function processFilesLocally(chosen) {
    var lim = getStudioLimits();
    return chosen.reduce(function (chain, file) {
      return chain.then(function () { return defaultProcessImage(file); }).then(function (url) {
        state.media.push({
          url: url,
          rawUrl: url,
          kb: Math.round((url.length * 0.75) / 1024),
          width: lim.recommendedWidth,
          height: lim.recommendedHeight,
          status: "staged",
          warning: "",
          isDuplicate: false,
          name: file.name || "photo.webp",
          color: "",
          role: state.media.length === 0 ? "Front" : "Gallery",
          selected: false
        });
      });
    }, Promise.resolve());
  }

  function setUploadProgress(text) {
    var el = $("#st-upload-progress");
    if (!el) return;
    if (!text) {
      el.hidden = true;
      el.textContent = "";
    } else {
      el.hidden = false;
      el.textContent = text;
    }
  }

  function addMediaFiles(fileList) {
    var files = Array.prototype.slice.call(fileList || []);
    if (!files.length) return;
    var lim = getStudioLimits();
    var plan = L && typeof L.planUploadChunks === "function"
      ? L.planUploadChunks(files, {
          alreadyStaged: state.media.length,
          stagingMaxBatch: lim.stagingMaxBatch,
          maxFileBytes: lim.uploadMaxBytes,
          chunkMaxFiles: lim.chunkMaxFiles,
          maxChunkBytes: lim.uploadMaxBytes
        })
      : { chunks: [files.slice(0, Math.max(0, lim.stagingMaxBatch - state.media.length))], rejected: [], overflowCount: 0, room: Math.max(0, lim.stagingMaxBatch - state.media.length) };

    if (plan.room <= 0) {
      return alertMsg("warning", "Maximum of " + lim.stagingMaxBatch + " photos reached in staging queue.");
    }
    if (plan.overflowCount > 0) {
      alertMsg("warning", "Only " + plan.room + " more photo" + (plan.room === 1 ? "" : "s") + " can be staged (" + lim.stagingMaxBatch + " max).");
    }
    if (plan.rejected && plan.rejected.length) {
      alertMsg("warning", "Skipped invalid files: " + plan.rejected.map(function (r) { return r.name + " (" + r.error + ")"; }).join("; "));
    }
    if (!plan.chunks.length) {
      renderMediaGallery();
      return;
    }

    if (S && typeof S.upload === "function") {
      var totalChunks = plan.chunks.length;
      var serverErrors = [];

      plan.chunks.reduce(function (chain, chunk, chunkIndex) {
        return chain.then(function () {
          setUploadProgress("Uploading batch " + (chunkIndex + 1) + " of " + totalChunks + " (" + chunk.length + " file" + (chunk.length === 1 ? "" : "s") + ")…");
          var fd = new FormData();
          fd.append("batchToken", state.batchToken);
          chunk.forEach(function (file) { fd.append("files[]", file, file.name || "photo.jpg"); });
          return S.upload("/api/media/upload", fd).then(function (res) {
            if (res && res.ok && Array.isArray(res.uploaded)) {
              res.uploaded.forEach(function (u) {
                state.media.push({
                  mediaId: u.id,
                  url: S.resolveUrl(u.url),
                  rawUrl: u.url,
                  kb: Number(u.kb || 0),
                  width: Number(u.width || 0),
                  height: Number(u.height || 0),
                  status: u.status || "staged",
                  warning: u.warning || "",
                  isDuplicate: Boolean(u.isDuplicate),
                  name: u.name || "photo",
                  color: u.color || "",
                  role: u.role || (state.media.length === 0 ? "Front" : "Gallery"),
                  selected: false
                });
              });
              if (Array.isArray(res.failed) && res.failed.length) {
                res.failed.forEach(function (f) { serverErrors.push(f.name + " (" + f.error + ")"); });
              }
              renderMediaGallery();
              return;
            }
            if (res && (res._status === 404 || res._status === 405 || res._status === 501)) {
              return processFilesLocally(chunk).then(function () { renderMediaGallery(); });
            }
            serverErrors.push((res && res.error) || "Chunk upload failed.");
          });
        });
      }, Promise.resolve()).then(function () {
        setUploadProgress("");
        if (serverErrors.length) {
          alertMsg("warning", "Some files could not be staged: " + serverErrors.join("; "));
        }
        if (state.media.length > lim.galleryMaxPhotos) {
          alertMsg("warning", state.media.length + " photos staged. Keep at most " + lim.galleryMaxPhotos + " photos when publishing a product.");
        }
        renderMediaGallery();
      }).catch(function (err) {
        setUploadProgress("");
        alertMsg("danger", err && err.message ? err.message : "Could not process image.");
        renderMediaGallery();
      });
      return;
    }

    var allAccepted = plan.chunks.reduce(function (acc, c) { return acc.concat(c); }, []);
    processFilesLocally(allAccepted).then(function () {
      renderMediaGallery();
    }).catch(function (err) {
      alertMsg("danger", err && err.message ? err.message : "Could not process image.");
      renderMediaGallery();
    });
  }

  function masterColorPool() {
    var pool = {};
    if (B && B.COLOR_HEX) {
      Object.keys(B.COLOR_HEX).forEach(function (k) { pool[k] = B.COLOR_HEX[k]; });
    }
    Object.keys(state.colorsHex).forEach(function (k) { pool[k] = state.colorsHex[k]; });
    return pool;
  }

  function getHex(name) {
    if (state.colorsHex[name]) return state.colorsHex[name];
    return B ? B.colorHex(name) : "#667280";
  }

  function renderColorsStep() {
    var masterHost = $("#st-master-colors");
    var pool = masterColorPool();
    if (masterHost) {
      masterHost.innerHTML = Object.keys(pool).map(function (cName) {
        var used = state.colors.indexOf(cName) >= 0;
        var hex = pool[cName];
        return "<button type='button' class='quick-chip" + (used ? " is-used" : "") + "' data-master-color='" + esc(cName) + "' data-master-hex='" + esc(hex) + "'>" +
          "<i style='background:" + esc(hex) + "'></i>" + esc(cName) +
        "</button>";
      }).join("");
    }

    var chipsHost = $("#up-color-chips");
    if (chipsHost) {
      chipsHost.innerHTML = state.colors.length
        ? state.colors.map(function (c) {
            return "<span class='v-chip'>" +
              "<span class='swatch' style='background:" + esc(getHex(c)) + "'></span>" +
              "<span>" + esc(c) + "</span>" +
              "<button type='button' class='v-chip-x' data-rm-color='" + esc(c) + "' aria-label='Remove colour " + esc(c) + "'>&times;</button>" +
            "</span>";
          }).join("")
        : "<span class='muted small'>Select at least one colour from the library above or add a custom shade.</span>";
    }

    if (state.colors.length && state.colors.indexOf(state.previewColor) === -1) {
      state.previewColor = state.colors[0];
    }
    state.media.forEach(function (m) {
      if (m.color && state.colors.indexOf(m.color) === -1) m.color = "";
    });

    renderMediaGallery();
  }

  function renderSizesStep() {
    populateSizeGroupDropdown();
    var host = $("#up-size-chips");
    if (host) {
      host.innerHTML = state.sizes.length
        ? state.sizes.map(function (s) {
            return "<span class='v-chip'><span>" + esc(s) + "</span>" +
              "<button type='button' class='v-chip-x' data-rm-size='" + esc(s) + "' aria-label='Remove size " + esc(s) + "'>&times;</button></span>";
          }).join("")
        : "<span class='muted small'>Select a Size Group or add custom sizes below.</span>";
    }
  }

  function addStudioColor(name, hex) {
    var clean = String(name || "").trim();
    if (!clean) return;
    var chosenHex = hex || getHex(clean);
    if (state.colors.some(function (c) { return c.toLowerCase() === clean.toLowerCase(); })) {
      return alertMsg("warning", clean + " is already selected.");
    }
    state.colors.push(clean);
    state.colorsHex[clean] = chosenHex;
    if (B) B.registerCustomColor(clean, chosenHex);
    if (S) {
      S.request("POST", "/api/admin/colors", { name: clean, hex: chosenHex }).then(function () {
        renderMasterColorsList();
      });
    }
    renderColorsStep();
    syncVariants(false);
  }

  function addStudioSize(name) {
    var clean = String(name || "").trim();
    if (!clean) return;
    if (state.sizes.some(function (s) { return s.toLowerCase() === clean.toLowerCase(); })) {
      return alertMsg("warning", clean + " is already in your sizes list.");
    }
    state.sizes.push(clean);
    state.sizeGroupSlug = "__custom__";
    renderSizesStep();
    syncVariants(false);
  }

  function renderVariantTable() {
    var tbody = $("#st-variant-rows");
    var summary = $("#st-variant-summary");
    if (!tbody || !L) return;
    var keys = [];
    state.colors.forEach(function (c) {
      state.sizes.forEach(function (s) {
        keys.push(L.variantKey(c, s));
      });
    });

    if (!keys.length) {
      tbody.innerHTML = "<tr><td colspan='6' class='muted'>Add at least one colour and one size in Step 03 to generate variants.</td></tr>";
      if (summary) summary.textContent = "0 variants";
      return;
    }

    var active = 0;
    var totalUnits = 0;
    tbody.innerHTML = keys.map(function (k) {
      var v = state.variants[k];
      if (!v) return "";
      if (v.enabled !== false) {
        active++;
        totalUnits += Math.max(0, Number(v.stock) || 0);
      }
      var dis = v.enabled === false;
      return "<tr class='" + (dis ? "is-disabled-variant" : "") + "' data-vkey='" + esc(k) + "'>" +
        "<td><input type='checkbox' class='v-enable-chk' data-vact='toggle'" + (dis ? "" : " checked") + " aria-label='Enable " + esc(v.color + " " + v.size) + "' /></td>" +
        "<td><span class='colour-name'><span class='swatch' style='background:" + esc(getHex(v.color)) + "'></span>" + esc(v.color) + "</span></td>" +
        "<td><strong>" + esc(v.size) + "</strong></td>" +
        "<td><input type='text' class='input v-sku-inp' data-vact='sku' value='" + esc(v.sku) + "'" + (dis ? " disabled" : "") + " aria-label='SKU for " + esc(v.color + " " + v.size) + "' /></td>" +
        "<td><input type='number' min='0' class='input v-stock-inp' data-vact='stock' value='" + (dis ? 0 : v.stock) + "'" + (dis ? " disabled" : "") + " aria-label='Stock for " + esc(v.color + " " + v.size) + "' /></td>" +
        "<td><input type='number' min='0' class='input v-price-inp' data-vact='price' value='" + (v.priceOverride ? v.priceOverride : "") + "' placeholder='Base'" + (dis ? " disabled" : "") + " aria-label='Price override for " + esc(v.color + " " + v.size) + "' /></td>" +
      "</tr>";
    }).join("");

    if (summary) {
      summary.textContent = active + " / " + keys.length + " active variants · " + totalUnits + " total units";
    }
  }

  function renderCollectionsStep() {
    var host = $("#st-collections-wrap");
    if (!host) return;
    var cols = studioMaster().collections.filter(function (c) { return c.enabled !== false; });
    if (!cols.length) {
      host.innerHTML = "<span class='muted small'>No collections defined yet. Add some in Master Data &amp; Drafts.</span>";
      return;
    }
    host.innerHTML = cols.map(function (c) {
      var on = state.collections.indexOf(c.slug) >= 0;
      return "<button type='button' class='quick-chip" + (on ? " is-used" : "") + "' data-studio-col='" + esc(c.slug) + "' title='" + esc(c.description || "") + "'>" +
        esc(c.name) +
      "</button>";
    }).join("");
  }

  function activeTemplateAttributes() {
    var slug = resolvedCategorySlug();
    return studioMaster().attributes.filter(function (a) {
      return a.categorySlug === slug || a.categorySlug === "all";
    });
  }

  function renderTemplateSpecs() {
    var host = $("#st-template-specs");
    var lbl = $("#st-attr-cat-label");
    if (lbl) lbl.textContent = "Fields for " + resolvedCategoryName() + " + Global specs";
    if (!host) return;

    var attrs = activeTemplateAttributes();
    if (!attrs.length) {
      host.innerHTML = "<p class='muted small' style='margin:0;'>No predefined template fields for this category yet.</p>";
      return;
    }

    host.innerHTML = attrs.map(function (a) {
      var val = state.templateValues[a.id] != null ? String(state.templateValues[a.id]) : "";
      var ctrl = "";
      if (a.inputType === "select") {
        ctrl = "<select class='input' data-tpl-attr='" + esc(a.id) + "'>" +
          "<option value=''>-- Select --</option>" +
          (a.options || []).map(function (opt) {
            return "<option value='" + esc(opt) + "'" + (val === opt ? " selected" : "") + ">" + esc(opt) + "</option>";
          }).join("") +
        "</select>";
      } else if (a.inputType === "boolean") {
        ctrl = "<select class='input' data-tpl-attr='" + esc(a.id) + "'>" +
          "<option value=''>Unspecified</option>" +
          "<option value='Yes'" + (val === "Yes" ? " selected" : "") + ">Yes</option>" +
          "<option value='No'" + (val === "No" ? " selected" : "") + ">No</option>" +
        "</select>";
      } else if (a.inputType === "number") {
        ctrl = "<input type='number' class='input' data-tpl-attr='" + esc(a.id) + "' value='" + esc(val) + "' placeholder='" + esc(a.placeholder || "") + "' />";
      } else {
        ctrl = "<input type='text' class='input' data-tpl-attr='" + esc(a.id) + "' value='" + esc(val) + "' placeholder='" + esc(a.placeholder || "") + "' />";
      }
      return "<label style='margin:0;'>" + esc(a.label) + ctrl + "</label>";
    }).join("");
  }

  function renderCustomSpecs() {
    var host = $("#up-specs-list");
    if (!host) return;
    host.innerHTML = state.customSpecs.length
      ? state.customSpecs.map(function (sp, idx) {
          return "<div class='spec-row'>" +
            "<input class='input' type='text' value='" + esc(sp.label) + "' placeholder='Criterion (e.g. Box Packaging)' data-spec-field='label' data-idx='" + idx + "' />" +
            "<input class='input' type='text' value='" + esc(sp.value) + "' placeholder='Value (e.g. Signature Gift Box Included)' data-spec-field='value' data-idx='" + idx + "' />" +
            "<button type='button' class='x-btn' data-spec-remove='" + idx + "' aria-label='Remove criterion " + (idx + 1) + "'>&times;</button>" +
          "</div>";
        }).join("")
      : "<span class='muted small'>Optional: add extra bespoke product criteria beyond the category template.</span>";
  }

  function compileSpecsList() {
    var out = [];
    activeTemplateAttributes().forEach(function (a) {
      var val = String(state.templateValues[a.id] || "").trim();
      if (val) out.push({ label: a.label, value: val });
    });
    state.customSpecs.forEach(function (sp) {
      var l = String(sp.label || "").trim();
      var v = String(sp.value || "").trim();
      if (l && v) out.push({ label: l, value: v });
    });
    return out;
  }

  function gatherStudioPayload() {
    var name = $("#up-name") ? $("#up-name").value.trim() : "";
    var price = $("#up-price") ? Math.floor(Number($("#up-price").value) || 0) : 0;
    var orig = $("#up-original-price") ? Math.floor(Number($("#up-original-price").value) || 0) : 0;
    var cost = $("#st-cost-price") ? Math.floor(Number($("#st-cost-price").value) || 0) : 0;
    var skuPrefix = $("#st-sku-prefix") ? $("#st-sku-prefix").value.trim().toUpperCase() : "BB";
    var badge = $("#up-badge") ? $("#up-badge").value : "";
    var tagsRaw = $("#st-tags") ? $("#st-tags").value : "";
    var tags = tagsRaw.split(",").map(function (t) { return t.trim(); }).filter(Boolean);
    var desc = ($("#up-desc") ? $("#up-desc").value.trim() : "") || "Crafted to BRUTBOX & CO. everyday tailoring standards.";

    var colorImages = {};
    state.media.forEach(function (item, idx) {
      if (item.color && state.colors.indexOf(item.color) >= 0 && colorImages[item.color] == null) {
        colorImages[item.color] = idx;
      }
    });

    var colorsHex = {};
    state.colors.forEach(function (c) { colorsHex[c] = getHex(c); });

    return {
      draftId: state.draftId,
      name: name,
      categorySel: $("#up-category") ? $("#up-category").value : "underwear",
      customCategoryName: $("#up-custom-cat") ? $("#up-custom-cat").value.trim() : "",
      category: resolvedCategorySlug(),
      categoryName: resolvedCategoryName(),
      price: price,
      originalPrice: orig > price ? orig : null,
      costPrice: cost > 0 ? cost : null,
      skuPrefix: skuPrefix,
      badge: badge || null,
      tags: tags,
      description: desc,
      colors: state.colors.slice(),
      colorsHex: colorsHex,
      sizes: state.sizes.slice(),
      sizeGroupSlug: state.sizeGroupSlug,
      variants: state.variants,
      stock: state.stock,
      collections: state.collections.slice(),
      templateValues: Object.assign({}, state.templateValues),
      customSpecs: state.customSpecs.slice(),
      specs: compileSpecsList(),
      images: state.media.map(function (m) { return m.rawUrl || m.url; }),
      mediaMeta: state.media.map(function (m) {
        return {
          mediaId: m.mediaId || undefined,
          url: m.rawUrl || m.url,
          kb: m.kb,
          name: m.name,
          color: m.color,
          role: m.role
        };
      }),
      colorImages: colorImages,
      hidden: Boolean($("#st-publish-hidden") && $("#st-publish-hidden").checked)
    };
  }

  function renderChecklist() {
    var host = $("#st-checklist");
    if (!host || !L) return;
    var p = gatherStudioPayload();
    var lim = getStudioLimits();
    var check = L.validateProductStudio(p, { galleryMaxPhotos: lim.galleryMaxPhotos });
    var stepForKey = {
      name: 1, category: 1, price: 1,
      images: 2, galleryMax: 2,
      colors: 3, sizes: 3,
      variants: 4
    };
    host.innerHTML = check.checklist.map(function (item) {
      return "<li class='" + (item.ok ? "is-pass" : "is-fail") + "'>" +
        "<span><strong>" + (item.ok ? "✓" : "!") + "</strong> " + esc(item.label) + "</span>" +
        (item.ok
          ? "<span class='pill pill-ok'>Ready</span>"
          : "<button type='button' class='link-btn' data-jump-step='" + (stepForKey[item.key] || 1) + "'>Go to Step 0" + (stepForKey[item.key] || 1) + "</button>") +
      "</li>";
    }).join("");
  }

  function renderLivePreview() {
    var host = $("#st-live-preview");
    if (!host) return;
    var p = gatherStudioPayload();
    var selColor = (p.colors.indexOf(state.previewColor) >= 0) ? state.previewColor : (p.colors[0] || "");
    var colImgIdx = (selColor && p.colorImages[selColor] != null) ? p.colorImages[selColor] : 0;
    var mainImg = p.images[colImgIdx] || p.images[0] || "";
    var mainImgSrc = mainImg && S && S.resolveUrl ? S.resolveUrl(mainImg) : mainImg;
    var total = B ? B.totalStock(p.stock) : 0;
    var specs = p.specs.slice(0, 4);

    var badgeText = total === 0 && p.colors.length && p.sizes.length ? "Sold out"
      : (total > 0 && total <= 5) ? ("Only " + total + " left")
      : (p.badge || "");
    var marginHtml = "";
    if (p.costPrice && p.price > 0) {
      var profit = p.price - p.costPrice;
      var pct = Math.round((profit / p.price) * 100);
      marginHtml = "<div class='st-preview-margin'>Admin margin: <strong>" + esc(money(profit)) + "</strong> (" + pct + "%)</div>";
    }

    host.innerHTML =
      "<div class='st-preview-card'>" +
        "<div class='st-preview-media'>" +
          (mainImgSrc
            ? "<img src='" + esc(mainImgSrc) + "' alt='Live product preview' />"
            : "<div class='st-preview-empty'><span>Image coming soon</span><small>Stage photos in Step 02</small></div>") +
          (badgeText ? "<span class='st-preview-badge'>" + esc(badgeText) + "</span>" : "") +
          "<span class='st-preview-count'>" + p.images.length + " photos</span>" +
        "</div>" +
        "<div class='st-preview-body'>" +
          "<div class='st-preview-cat'>" + esc(p.categoryName) + (p.collections.length ? " &middot; " + esc(p.collections.slice(0, 2).join(", ")) : "") + "</div>" +
          "<h3>" + esc(p.name || "Untitled Brutbox Product") + "</h3>" +
          "<div class='st-preview-price'>" +
            "<strong class='num'>" + esc(p.price > 0 ? money(p.price) : "৳0") + "</strong>" +
            (p.originalPrice ? " <s class='muted small'>" + esc(money(p.originalPrice)) + "</s>" : "") +
          "</div>" +
          marginHtml +
          "<p class='muted small' style='margin:0.35rem 0 0.6rem;'>" + esc(p.description.slice(0, 120)) + (p.description.length > 120 ? "…" : "") + "</p>" +
          "<div class='st-preview-swatches'>" +
            p.colors.map(function (c) {
              var on = c === selColor;
              return "<button type='button' class='st-pv-swatch" + (on ? " is-active" : "") + "' data-pv-color='" + esc(c) + "' title='" + esc(c) + "'>" +
                "<i style='background:" + esc(getHex(c)) + "'></i><span>" + esc(c) + "</span>" +
              "</button>";
            }).join("") +
          "</div>" +
          "<div class='st-preview-sizes'>" +
            p.sizes.map(function (s) {
              var k = L ? L.variantKey(selColor, s) : (selColor + "||" + s);
              var v = p.variants[k];
              var off = v && v.enabled === false;
              return "<span class='st-pv-size" + (off ? " is-off" : "") + "'>" + esc(s) + (off ? " ×" : "") + "</span>";
            }).join("") +
          "</div>" +
          (specs.length
            ? "<dl class='st-preview-specs'>" + specs.map(function (sp) {
                return "<div><dt>" + esc(sp.label) + "</dt><dd>" + esc(sp.value) + "</dd></div>";
              }).join("") + "</dl>"
            : "") +
        "</div>" +
      "</div>";
  }

  function setStep(next) {
    var s = Math.max(1, Math.min(6, Number(next) || 1));
    state.step = s;
    $$("#studio-steps .studio-step-btn").forEach(function (b) {
      b.classList.toggle("is-active", Number(b.getAttribute("data-step")) === s);
    });
    $$("[data-studio-pane]").forEach(function (pane) {
      var match = Number(pane.getAttribute("data-studio-pane")) === s;
      pane.hidden = !match;
      pane.classList.toggle("is-active", match);
    });
    if ($("#st-prev-step")) $("#st-prev-step").disabled = s <= 1;
    if ($("#st-next-step")) $("#st-next-step").hidden = s >= 6;
    if ($("#st-step-pos")) $("#st-step-pos").textContent = "Step " + s + " of 6";
    if (s === 4) renderVariantTable();
    if (s === 5) { renderCollectionsStep(); renderTemplateSpecs(); renderCustomSpecs(); }
    if (s === 6) renderChecklist();
    renderLivePreview();
  }

  function setMode(mode) {
    state.mode = mode === "master" ? "master" : "builder";
    var isMaster = state.mode === "master";
    if ($("#studio-builder-panel")) $("#studio-builder-panel").hidden = isMaster;
    if ($("#studio-master-panel")) $("#studio-master-panel").hidden = !isMaster;
    if ($("#studio-tab-builder")) {
      $("#studio-tab-builder").className = "btn btn-sm " + (!isMaster ? "btn-primary" : "btn-ghost");
      $("#studio-tab-builder").setAttribute("aria-selected", String(!isMaster));
    }
    if ($("#studio-tab-master")) {
      $("#studio-tab-master").className = "btn btn-sm " + (isMaster ? "btn-primary" : "btn-ghost");
      $("#studio-tab-master").setAttribute("aria-selected", String(isMaster));
    }
    if (isMaster) renderMasterDataPanels();
  }

  function resetBuilder(keepAlert) {
    if ($("#upload-form")) $("#upload-form").reset();
    state.draftId = null;
    state.batchToken = "st-" + Date.now().toString(36);
    if ($("#st-draft-indicator")) $("#st-draft-indicator").textContent = "New product";
    state.media = [];
    state.mediaFilter = "all";
    if ($("#file-input")) $("#file-input").value = "";
    fillCategorySelects();
    if ($("#up-custom-cat-wrap")) $("#up-custom-cat-wrap").hidden = true;
    if ($("#up-custom-cat")) $("#up-custom-cat").value = "";
    if ($("#st-sku-prefix")) $("#st-sku-prefix").value = "BB";
    if ($("#up-stock-all")) $("#up-stock-all").value = "10";
    if ($("#st-publish-hidden")) $("#st-publish-hidden").checked = false;

    state.colors = ["Obsidian Black", "Royal Navy", "Classic Ivory"];
    state.colorsHex = {
      "Obsidian Black": getHex("Obsidian Black"),
      "Royal Navy": getHex("Royal Navy"),
      "Classic Ivory": getHex("Classic Ivory")
    };
    state.previewColor = "Obsidian Black";
    var firstCat = B ? B.allCategories()[0] : null;
    state.sizes = firstCat && firstCat.sizes ? firstCat.sizes.slice() : ["S", "M", "L", "XL", "XXL"];
    state.sizeGroupSlug = "clothing";
    state.variants = {};
    state.stock = {};
    state.collections = [];
    state.templateValues = {};
    state.customSpecs = [];

    renderColorsStep();
    renderSizesStep();
    syncVariants(false);
    renderCollectionsStep();
    renderTemplateSpecs();
    renderCustomSpecs();
    setStep(1);
    if (!keepAlert) {
      // clean silent reset
    }
  }

  function hydrateFromSnapshot(snap, draftId) {
    if (!snap || typeof snap !== "object") return;
    fillCategorySelects();
    state.draftId = draftId || snap.draftId || null;
    if ($("#st-draft-indicator")) {
      $("#st-draft-indicator").textContent = state.draftId ? ("Editing Draft · " + state.draftId) : "Imported JSON";
    }
    if ($("#up-name")) $("#up-name").value = snap.name || "";
    if ($("#up-category")) {
      var catVal = snap.category || "underwear";
      if (Array.prototype.some.call($("#up-category").options, function (o) { return o.value === catVal; })) {
        $("#up-category").value = catVal;
        if ($("#up-custom-cat-wrap")) $("#up-custom-cat-wrap").hidden = true;
      } else if (snap.categoryName) {
        $("#up-category").value = "__custom__";
        if ($("#up-custom-cat-wrap")) $("#up-custom-cat-wrap").hidden = false;
        if ($("#up-custom-cat")) $("#up-custom-cat").value = snap.categoryName;
      }
    }
    if ($("#up-price")) $("#up-price").value = snap.price || "";
    if ($("#up-original-price")) $("#up-original-price").value = snap.originalPrice || "";
    if ($("#st-cost-price")) $("#st-cost-price").value = snap.costPrice || "";
    if ($("#st-sku-prefix")) $("#st-sku-prefix").value = snap.skuPrefix || "BB";
    if ($("#up-badge")) $("#up-badge").value = snap.badge || "";
    if ($("#st-tags")) $("#st-tags").value = Array.isArray(snap.tags) ? snap.tags.join(", ") : "";
    if ($("#up-desc")) $("#up-desc").value = snap.description || "";
    if ($("#st-publish-hidden")) $("#st-publish-hidden").checked = Boolean(snap.hidden);

    if (Array.isArray(snap.mediaMeta) && snap.mediaMeta.length) {
      state.media = snap.mediaMeta.map(function (m) {
        return {
          url: m.url,
          kb: m.kb || Math.round(((m.url || "").length * 0.75) / 1024),
          name: m.name || "photo.webp",
          color: m.color || "",
          role: m.role || "Gallery",
          selected: false
        };
      });
    } else if (Array.isArray(snap.images)) {
      state.media = snap.images.map(function (u, i) {
        return { url: u, kb: Math.round((u.length * 0.75) / 1024), name: "photo-" + (i + 1), color: "", role: i === 0 ? "Front" : "Gallery", selected: false };
      });
    } else {
      state.media = [];
    }

    state.colors = Array.isArray(snap.colors) && snap.colors.length ? snap.colors.slice() : ["Obsidian Black"];
    state.colorsHex = Object.assign({}, snap.colorsHex || {});
    state.sizes = Array.isArray(snap.sizes) && snap.sizes.length ? snap.sizes.slice() : ["One Size"];
    state.sizeGroupSlug = snap.sizeGroupSlug || "__custom__";
    state.variants = snap.variants && typeof snap.variants === "object" ? Object.assign({}, snap.variants) : {};
    state.stock = snap.stock && typeof snap.stock === "object" ? Object.assign({}, snap.stock) : {};
    state.collections = Array.isArray(snap.collections) ? snap.collections.slice() : [];
    state.templateValues = snap.templateValues && typeof snap.templateValues === "object" ? Object.assign({}, snap.templateValues) : {};
    state.customSpecs = Array.isArray(snap.customSpecs) ? snap.customSpecs.slice() : [];
    state.previewColor = state.colors[0] || "";

    renderColorsStep();
    renderSizesStep();
    syncVariants(false);
    renderCollectionsStep();
    renderTemplateSpecs();
    renderCustomSpecs();
    setMode("builder");
    setStep(1);
  }

  function saveDraft() {
    if (!S) return;
    var payload = gatherStudioPayload();
    if (!payload.name) payload.name = "Untitled Draft (" + new Date().toLocaleTimeString() + ")";
    return S.request("POST", "/api/admin/drafts", {
      id: state.draftId || undefined,
      name: payload.name,
      category: payload.category,
      payload: payload
    }).then(function (res) {
      if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Could not save draft.");
      state.draftId = res.id;
      if (res.studioMaster) S.state.studioMaster = res.studioMaster;
      if ($("#st-draft-indicator")) $("#st-draft-indicator").textContent = "Saved Draft · " + state.draftId;
      renderMasterDraftsList();
      alertMsg("success", "Saved draft \"" + payload.name + "\" to SQL database.");
    });
  }

  /* ---------- Mode B: Master Data Renderers ---------- */
  function renderMasterCategoriesList() {
    var host = $("#md-categories-list");
    if (!host || !B) return;
    var cats = B.allCategories();
    host.innerHTML = cats.map(function (c) {
      return "<div class='md-row'>" +
        "<div><strong>" + esc(c.name) + "</strong> <code class='small muted'>" + esc(c.slug) + "</code><div class='muted small'>Sizes: " + esc((c.sizes || []).join(", ")) + "</div></div>" +
        "<button type='button' class='btn btn-danger btn-sm' data-md-del-cat='" + esc(c.slug) + "'>Delete</button>" +
      "</div>";
    }).join("");
  }

  function renderMasterColorsList() {
    var host = $("#md-colors-list");
    if (!host) return;
    var pool = masterColorPool();
    host.innerHTML = Object.keys(pool).map(function (name) {
      var hex = pool[name];
      return "<div class='md-row'>" +
        "<span class='colour-name'><span class='swatch' style='background:" + esc(hex) + "'></span><strong>" + esc(name) + "</strong> <code class='small muted'>" + esc(hex) + "</code></span>" +
        "<button type='button' class='link-btn danger' data-md-del-color='" + esc(name) + "'>Remove</button>" +
      "</div>";
    }).join("");
  }

  function renderMasterSizeGroupsList() {
    var host = $("#md-size-groups-list");
    if (!host) return;
    var groups = studioMaster().sizeGroups;
    host.innerHTML = groups.map(function (g) {
      return "<div class='md-row'>" +
        "<div><strong>" + esc(g.name) + "</strong> <span class='pill pill-muted'>" + esc(g.unit) + "</span><div class='muted small'>" + esc(g.sizes.join(", ")) + "</div></div>" +
        "<div style='display:flex;gap:0.4rem;'>" +
          "<button type='button' class='btn btn-ghost btn-sm' data-md-use-sg='" + esc(g.slug) + "'>Use in Wizard</button>" +
          "<button type='button' class='btn btn-danger btn-sm' data-md-del-sg='" + esc(g.slug) + "'>Delete</button>" +
        "</div>" +
      "</div>";
    }).join("");
  }

  function renderMasterCollectionsList() {
    var host = $("#md-collections-list");
    if (!host) return;
    var cols = studioMaster().collections;
    host.innerHTML = cols.length
      ? cols.map(function (c) {
          return "<div class='md-row'>" +
            "<div><strong>" + esc(c.name) + "</strong><div class='muted small'>" + esc(c.description || c.slug) + "</div></div>" +
            "<button type='button' class='btn btn-danger btn-sm' data-md-del-col='" + esc(c.slug) + "'>Delete</button>" +
          "</div>";
        }).join("")
      : "<div class='muted small'>No collections yet.</div>";
  }

  function renderMasterAttrsList() {
    var host = $("#md-attrs-list");
    if (!host) return;
    var attrs = studioMaster().attributes;
    host.innerHTML = attrs.length
      ? attrs.map(function (a) {
          return "<div class='md-row'>" +
            "<div><strong>" + esc(a.label) + "</strong> <span class='pill pill-muted'>" + esc(a.categorySlug) + " · " + esc(a.inputType) + "</span>" +
              (a.options && a.options.length ? "<div class='muted small'>Options: " + esc(a.options.join(", ")) + "</div>" : "") +
            "</div>" +
            "<button type='button' class='link-btn danger' data-md-del-attr='" + esc(a.id) + "'>Delete</button>" +
          "</div>";
        }).join("")
      : "<div class='muted small'>No attribute templates yet.</div>";
  }

  function renderMasterDraftsList() {
    var host = $("#md-drafts-list");
    if (!host) return;
    var drafts = studioMaster().drafts;
    host.innerHTML = drafts.length
      ? drafts.map(function (d) {
          var p = d.payload || {};
          var imgs = Array.isArray(p.images) ? p.images.length : 0;
          var dt = d.updatedAt ? d.updatedAt.slice(0, 16).replace("T", " ") : "";
          return "<div class='md-row'>" +
            "<div><strong>" + esc(d.name) + "</strong><div class='muted small'>" + esc(d.category || "uncategorized") + " · " + imgs + " photos · Updated " + esc(dt) + "</div></div>" +
            "<div style='display:flex;gap:0.4rem;'>" +
              "<button type='button' class='btn btn-primary btn-sm' data-md-resume-draft='" + esc(d.id) + "'>Resume</button>" +
              "<button type='button' class='btn btn-danger btn-sm' data-md-del-draft='" + esc(d.id) + "'>Delete</button>" +
            "</div>" +
          "</div>";
        }).join("")
      : "<div class='muted small'>No saved drafts yet. Click Save draft in the Wizard anytime.</div>";
  }

  function renderMasterDataPanels() {
    fillCategorySelects();
    renderMasterCategoriesList();
    renderMasterColorsList();
    renderMasterSizeGroupsList();
    renderMasterCollectionsList();
    renderMasterAttrsList();
    renderMasterDraftsList();
  }

  function refreshFromServerMaster(res) {
    if (res && res.studioMaster && S) S.state.studioMaster = res.studioMaster;
    return (S ? S.syncAdmin() : Promise.resolve()).then(function () {
      fillCategorySelects();
      populateSizeGroupDropdown();
      renderMasterDataPanels();
      renderColorsStep();
      renderCollectionsStep();
      renderTemplateSpecs();
      hooks.onMasterChange();
    });
  }

  function bindEvents() {
    if (bound) return;
    bound = true;

    // Mode switch
    $$("[data-studio-mode]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        setMode(btn.getAttribute("data-studio-mode"));
      });
    });

    // Stepper navigation
    $$("#studio-steps [data-step]").forEach(function (btn) {
      btn.addEventListener("click", function () { setStep(btn.getAttribute("data-step")); });
    });
    if ($("#st-prev-step")) $("#st-prev-step").addEventListener("click", function () { setStep(state.step - 1); });
    if ($("#st-next-step")) $("#st-next-step").addEventListener("click", function () { setStep(state.step + 1); });

    // Live inputs on Step 1
    ["#up-name", "#up-price", "#up-original-price", "#st-cost-price", "#up-badge", "#st-tags", "#up-desc", "#up-custom-cat"].forEach(function (sel) {
      var el = $(sel);
      if (el) el.addEventListener("input", function () { renderLivePreview(); renderChecklist(); });
    });
    if ($("#st-sku-prefix")) {
      $("#st-sku-prefix").addEventListener("input", function () { syncVariants(true); });
    }
    if ($("#up-category")) {
      $("#up-category").addEventListener("change", function () {
        var val = $("#up-category").value;
        var wrap = $("#up-custom-cat-wrap");
        if (val === "__custom__") {
          if (wrap) wrap.hidden = false;
          if ($("#up-custom-cat")) $("#up-custom-cat").focus();
        } else {
          if (wrap) wrap.hidden = true;
          var cat = B ? B.allCategories().filter(function (c) { return c.slug === val; })[0] : null;
          if (cat && Array.isArray(cat.sizes) && cat.sizes.length) {
            state.sizes = cat.sizes.slice();
            var matchedSg = studioMaster().sizeGroups.filter(function (g) {
              return JSON.stringify(g.sizes) === JSON.stringify(cat.sizes);
            })[0];
            state.sizeGroupSlug = matchedSg ? matchedSg.slug : "__custom__";
            renderSizesStep();
            syncVariants(true);
          }
        }
        renderTemplateSpecs();
        renderLivePreview();
        renderChecklist();
      });
    }

    // Step 2: Bulk Media Drag/Drop + Staging Queue
    var dropZone = $("#drop-zone");
    var fileInput = $("#file-input");
    if (dropZone && fileInput) {
      dropZone.addEventListener("click", function () { fileInput.click(); });
      dropZone.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") { e.preventDefault(); fileInput.click(); }
      });
      fileInput.addEventListener("change", function () {
        if (fileInput.files && fileInput.files.length) addMediaFiles(fileInput.files);
        fileInput.value = "";
      });
      ["dragenter", "dragover"].forEach(function (ev) {
        dropZone.addEventListener(ev, function (e) { e.preventDefault(); dropZone.classList.add("is-over"); });
      });
      ["dragleave", "drop"].forEach(function (ev) {
        dropZone.addEventListener(ev, function (e) { e.preventDefault(); dropZone.classList.remove("is-over"); });
      });
      dropZone.addEventListener("drop", function (e) {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) addMediaFiles(e.dataTransfer.files);
      });
    }
    if ($("#up-add-more-photos") && fileInput) {
      $("#up-add-more-photos").addEventListener("click", function () { fileInput.click(); });
    }
    if ($("#up-clear-photos")) {
      $("#up-clear-photos").addEventListener("click", function () {
        state.media.forEach(function (m) {
          if (m.mediaId && S) S.request("DELETE", "/api/media/staged/" + encodeURIComponent(m.mediaId));
        });
        state.media = [];
        renderMediaGallery();
      });
    }
    if ($("#st-media-filters")) {
      $("#st-media-filters").addEventListener("click", function (e) {
        var b = e.target.closest("[data-media-filter]");
        if (!b) return;
        state.mediaFilter = b.getAttribute("data-media-filter") || "all";
        renderMediaGallery();
      });
    }
    if ($("#st-select-all-media")) {
      $("#st-select-all-media").addEventListener("change", function () {
        var check = Boolean(this.checked);
        getFilteredMediaIndices().forEach(function (idx) {
          if (state.media[idx]) state.media[idx].selected = check;
        });
        renderMediaGallery();
      });
    }
    if ($("#st-bulk-apply")) {
      $("#st-bulk-apply").addEventListener("click", function () {
        if (!L) return;
        var selIdx = [];
        state.media.forEach(function (m, i) { if (m.selected) selIdx.push(i); });
        if (!selIdx.length) return alertMsg("warning", "Select at least one photo checkbox first.");
        var colVal = $("#st-bulk-color") ? $("#st-bulk-color").value : "__keep__";
        var roleVal = $("#st-bulk-role") ? $("#st-bulk-role").value : "";
        var act = { type: "assign" };
        if (colVal !== "__keep__") act.color = colVal;
        if (roleVal) act.role = roleVal;
        state.media = L.applyBulkStagingUpdate(state.media, selIdx, act);
        selIdx.forEach(function (idx) {
          var item = state.media[idx];
          if (item && item.mediaId && S) {
            S.request("PATCH", "/api/media/staged/" + encodeURIComponent(item.mediaId), {
              color: item.color || "",
              role: item.role || "Gallery",
              sortOrder: idx
            });
          }
        });
        renderMediaGallery();
        alertMsg("success", "Updated " + selIdx.length + " staged photo(s).");
      });
    }
    if ($("#st-bulk-remove")) {
      $("#st-bulk-remove").addEventListener("click", function () {
        if (!L) return;
        var selIdx = [];
        state.media.forEach(function (m, i) { if (m.selected) selIdx.push(i); });
        if (!selIdx.length) return alertMsg("warning", "Select at least one photo checkbox first.");
        selIdx.forEach(function (idx) {
          var item = state.media[idx];
          if (item && item.mediaId && S) {
            S.request("DELETE", "/api/media/staged/" + encodeURIComponent(item.mediaId));
          }
        });
        state.media = L.applyBulkStagingUpdate(state.media, selIdx, { type: "remove" });
        renderMediaGallery();
      });
    }
    if ($("#upload-gallery")) {
      $("#upload-gallery").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-up-photo]");
        if (!btn || !L) return;
        var act = btn.getAttribute("data-up-photo");
        var idx = Number(btn.getAttribute("data-idx"));
        if (act === "remove") {
          var remItem = state.media[idx];
          if (remItem && remItem.mediaId && S) {
            S.request("DELETE", "/api/media/staged/" + encodeURIComponent(remItem.mediaId));
          }
          state.media = L.applyBulkStagingUpdate(state.media, [idx], { type: "remove" });
        } else if (act === "main") {
          state.media = L.applyBulkStagingUpdate(state.media, [], { type: "cover", index: idx });
        } else if (act === "left") {
          state.media = L.applyBulkStagingUpdate(state.media, [], { type: "move", index: idx, dir: -1 });
        } else if (act === "right") {
          state.media = L.applyBulkStagingUpdate(state.media, [], { type: "move", index: idx, dir: 1 });
        }
        renderMediaGallery();
      });
      $("#upload-gallery").addEventListener("change", function (e) {
        var chk = e.target.closest("[data-media-check]");
        if (chk) {
          var ci = Number(chk.getAttribute("data-media-check"));
          if (state.media[ci]) state.media[ci].selected = chk.checked;
          renderBulkControls();
          return;
        }
        var cSel = e.target.closest("[data-up-photo-color]");
        if (cSel) {
          var cIdx = Number(cSel.getAttribute("data-up-photo-color"));
          if (state.media[cIdx]) {
            state.media[cIdx].color = cSel.value || "";
            if (state.media[cIdx].mediaId && S) {
              S.request("PATCH", "/api/media/staged/" + encodeURIComponent(state.media[cIdx].mediaId), {
                color: state.media[cIdx].color,
                role: state.media[cIdx].role || "Gallery"
              });
            }
          }
          renderMediaGallery();
          return;
        }
        var rSel = e.target.closest("[data-up-photo-role]");
        if (rSel) {
          var rIdx = Number(rSel.getAttribute("data-up-photo-role"));
          if (state.media[rIdx]) {
            state.media[rIdx].role = rSel.value || "Gallery";
            if (state.media[rIdx].mediaId && S) {
              S.request("PATCH", "/api/media/staged/" + encodeURIComponent(state.media[rIdx].mediaId), {
                color: state.media[rIdx].color || "",
                role: state.media[rIdx].role
              });
            }
          }
        }
      });
    }

    // Step 3: Master Colours & Size Group
    if ($("#st-master-colors")) {
      $("#st-master-colors").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-master-color]");
        if (!btn) return;
        var name = btn.getAttribute("data-master-color");
        var hex = btn.getAttribute("data-master-hex");
        if (state.colors.indexOf(name) >= 0) {
          state.colors = state.colors.filter(function (c) { return c !== name; });
          renderColorsStep();
          syncVariants(false);
        } else {
          addStudioColor(name, hex);
        }
      });
    }
    if ($("#up-color-add")) {
      $("#up-color-add").addEventListener("click", function () {
        var inp = $("#up-color-name"), hexInp = $("#up-color-hex");
        if (!inp || !inp.value.trim()) return alertMsg("danger", "Type a colour name first.");
        addStudioColor(inp.value, hexInp ? hexInp.value : "#1f2d4d");
        inp.value = "";
        inp.focus();
      });
    }
    if ($("#up-color-name")) {
      $("#up-color-name").addEventListener("keydown", function (e) {
        if (e.key === "Enter") { e.preventDefault(); $("#up-color-add").click(); }
      });
    }
    if ($("#up-color-chips")) {
      $("#up-color-chips").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-rm-color]");
        if (!btn) return;
        var target = btn.getAttribute("data-rm-color");
        state.colors = state.colors.filter(function (c) { return c !== target; });
        renderColorsStep();
        syncVariants(false);
      });
    }
    if ($("#st-size-group")) {
      $("#st-size-group").addEventListener("change", function () {
        var slug = this.value;
        state.sizeGroupSlug = slug;
        if (slug !== "__custom__") {
          var sg = studioMaster().sizeGroups.filter(function (g) { return g.slug === slug; })[0];
          if (sg && Array.isArray(sg.sizes)) {
            state.sizes = sg.sizes.slice();
            renderSizesStep();
            syncVariants(false);
          }
        }
      });
    }
    if ($("#up-size-add")) {
      $("#up-size-add").addEventListener("click", function () {
        var inp = $("#up-size-name");
        if (!inp || !inp.value.trim()) return alertMsg("danger", "Type a size label first.");
        addStudioSize(inp.value);
        inp.value = "";
        inp.focus();
      });
    }
    if ($("#up-size-name")) {
      $("#up-size-name").addEventListener("keydown", function (e) {
        if (e.key === "Enter") { e.preventDefault(); $("#up-size-add").click(); }
      });
    }
    if ($("#up-size-chips")) {
      $("#up-size-chips").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-rm-size]");
        if (!btn) return;
        var target = btn.getAttribute("data-rm-size");
        state.sizes = state.sizes.filter(function (s) { return s !== target; });
        state.sizeGroupSlug = "__custom__";
        renderSizesStep();
        syncVariants(false);
      });
    }

    // Step 4: Variant Matrix Interactions
    if ($("#up-stock-apply")) {
      $("#up-stock-apply").addEventListener("click", function () {
        var qty = Math.max(0, Math.floor(Number($("#up-stock-all").value) || 0));
        Object.keys(state.variants).forEach(function (k) {
          var v = state.variants[k];
          if (!v || v.enabled === false) return;
          v.stock = qty;
          state.stock[v.color] = state.stock[v.color] || {};
          state.stock[v.color][v.size] = qty;
        });
        renderVariantTable();
        renderLivePreview();
        alertMsg("success", "Set all active variants to " + qty + " units.");
      });
    }
    if ($("#st-regen-skus")) {
      $("#st-regen-skus").addEventListener("click", function () {
        syncVariants(true);
        alertMsg("success", "Variant SKUs regenerated from SKU prefix, category, colour & size.");
      });
    }
    if ($("#st-variant-rows")) {
      $("#st-variant-rows").addEventListener("change", function (e) {
        var tr = e.target.closest("tr[data-vkey]");
        if (!tr) return;
        var k = tr.getAttribute("data-vkey");
        var v = state.variants[k];
        if (!v) return;
        var act = e.target.getAttribute("data-vact");
        if (act === "toggle") {
          v.enabled = Boolean(e.target.checked);
          if (!v.enabled) {
            v.stock = 0;
            if (state.stock[v.color]) state.stock[v.color][v.size] = 0;
          } else {
            var defQty = Math.max(0, Math.floor(Number($("#up-stock-all") ? $("#up-stock-all").value : 10) || 10));
            v.stock = v.stock > 0 ? v.stock : defQty;
            state.stock[v.color] = state.stock[v.color] || {};
            state.stock[v.color][v.size] = v.stock;
          }
          renderVariantTable();
          renderLivePreview();
          renderChecklist();
        }
      });
      $("#st-variant-rows").addEventListener("input", function (e) {
        var tr = e.target.closest("tr[data-vkey]");
        if (!tr) return;
        var k = tr.getAttribute("data-vkey");
        var v = state.variants[k];
        if (!v) return;
        var act = e.target.getAttribute("data-vact");
        if (act === "sku") {
          v.sku = e.target.value.toUpperCase();
        } else if (act === "stock") {
          var q = Math.max(0, Math.floor(Number(e.target.value) || 0));
          v.stock = q;
          state.stock[v.color] = state.stock[v.color] || {};
          state.stock[v.color][v.size] = q;
          renderLivePreview();
          var summary = $("#st-variant-summary");
          if (summary) {
            var keys = Object.keys(state.variants);
            var active = keys.filter(function (x) { return state.variants[x].enabled !== false; }).length;
            var totalUnits = keys.reduce(function (s, x) { return s + (state.variants[x].enabled !== false ? Number(state.variants[x].stock || 0) : 0); }, 0);
            summary.textContent = active + " / " + keys.length + " active variants · " + totalUnits + " total units";
          }
        } else if (act === "price") {
          var pOv = Math.floor(Number(e.target.value) || 0);
          v.priceOverride = pOv > 0 ? pOv : null;
        }
      });
    }

    // Step 5: Collections & Specs
    if ($("#st-collections-wrap")) {
      $("#st-collections-wrap").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-studio-col]");
        if (!btn) return;
        var slug = btn.getAttribute("data-studio-col");
        var idx = state.collections.indexOf(slug);
        if (idx >= 0) state.collections.splice(idx, 1);
        else state.collections.push(slug);
        renderCollectionsStep();
        renderLivePreview();
      });
    }
    if ($("#st-template-specs")) {
      $("#st-template-specs").addEventListener("input", function (e) {
        var el = e.target.closest("[data-tpl-attr]");
        if (!el) return;
        state.templateValues[el.getAttribute("data-tpl-attr")] = el.value;
        renderLivePreview();
      });
      $("#st-template-specs").addEventListener("change", function (e) {
        var el = e.target.closest("[data-tpl-attr]");
        if (!el) return;
        state.templateValues[el.getAttribute("data-tpl-attr")] = el.value;
        renderLivePreview();
      });
    }
    if ($("#up-spec-add")) {
      $("#up-spec-add").addEventListener("click", function () {
        state.customSpecs.push({ label: "", value: "" });
        renderCustomSpecs();
      });
    }
    if ($("#up-specs-list")) {
      $("#up-specs-list").addEventListener("input", function (e) {
        var inp = e.target.closest("[data-spec-field]");
        if (!inp) return;
        var idx = Number(inp.getAttribute("data-idx"));
        if (state.customSpecs[idx]) state.customSpecs[idx][inp.getAttribute("data-spec-field")] = inp.value;
        renderLivePreview();
      });
      $("#up-specs-list").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-spec-remove]");
        if (!btn) return;
        state.customSpecs.splice(Number(btn.getAttribute("data-spec-remove")), 1);
        renderCustomSpecs();
        renderLivePreview();
      });
    }

    // Step 6: Checklist jump + Reset + Drafts + JSON + Publish
    if ($("#st-checklist")) {
      $("#st-checklist").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-jump-step]");
        if (!btn) return;
        setStep(btn.getAttribute("data-jump-step"));
      });
    }
    if ($("#st-live-preview")) {
      $("#st-live-preview").addEventListener("click", function (e) {
        var btn = e.target.closest("[data-pv-color]");
        if (!btn) return;
        state.previewColor = btn.getAttribute("data-pv-color");
        renderLivePreview();
      });
    }
    if ($("#up-reset")) {
      $("#up-reset").addEventListener("click", function () {
        resetBuilder();
        alertMsg("success", "Product Setup Studio reset.");
      });
    }
    if ($("#st-save-draft-top")) $("#st-save-draft-top").addEventListener("click", saveDraft);
    if ($("#st-save-draft-btn")) $("#st-save-draft-btn").addEventListener("click", saveDraft);

    if ($("#st-export-json")) {
      $("#st-export-json").addEventListener("click", function () {
        var payload = gatherStudioPayload();
        var slug = (L ? L.slugifyCategory(payload.name || "draft") : "draft");
        var blob = new Blob([JSON.stringify(payload, null, 2)], { type: "application/json" });
        var a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = "brutbox-studio-" + slug + ".json";
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
        alertMsg("success", "Exported Studio JSON snapshot.");
      });
    }
    if ($("#st-import-json-btn") && $("#st-import-json-file")) {
      $("#st-import-json-btn").addEventListener("click", function () { $("#st-import-json-file").click(); });
      $("#st-import-json-file").addEventListener("change", function () {
        var file = this.files && this.files[0];
        this.value = "";
        if (!file) return;
        var reader = new FileReader();
        reader.onload = function () {
          try {
            var data = JSON.parse(String(reader.result || "{}"));
            hydrateFromSnapshot(data, null);
            alertMsg("success", "Imported product setup JSON into Builder.");
          } catch (err) {
            alertMsg("danger", "Invalid JSON file.");
          }
        };
        reader.readAsText(file);
      });
    }

    if ($("#upload-form")) {
      $("#upload-form").addEventListener("submit", function (e) {
        e.preventDefault();
        if (state.publishing) return;
        var p = gatherStudioPayload();
        if (p.categorySel === "__custom__" && !p.customCategoryName) {
          setStep(1);
          return alertMsg("danger", "Enter a custom category name in Step 01.");
        }
        var lim = getStudioLimits();
        var check = L ? L.validateProductStudio(p, { galleryMaxPhotos: lim.galleryMaxPhotos }) : { ok: true, errors: [] };
        if (!check.ok) {
          setStep(6);
          return alertMsg("danger", check.errors[0] || "Complete all required fields.");
        }
        state.publishing = true;
        var submitBtn = $("#st-publish-btn");
        if (submitBtn) submitBtn.disabled = true;

        var catPromise = Promise.resolve({ slug: p.category, name: p.categoryName });
        if (p.categorySel === "__custom__") {
          catPromise = S.request("POST", "/api/admin/categories", {
            name: p.customCategoryName,
            sizes: p.sizes
          }).then(function (res) {
            if (!res || !res.ok || !res.category) {
              throw new Error((res && res.error) || "Could not create custom category.");
            }
            return res.category;
          });
        }

        catPromise.then(function (catObj) {
          return S.request("POST", "/api/admin/products", {
            id: "p-" + Date.now().toString(36),
            draftId: state.draftId || undefined,
            name: p.name,
            category: catObj.slug,
            categoryName: catObj.name,
            description: p.description,
            price: p.price,
            originalPrice: p.originalPrice,
            costPrice: p.costPrice,
            skuPrefix: p.skuPrefix,
            badge: p.badge,
            tags: p.tags,
            collections: p.collections,
            colors: p.colors,
            colorsHex: p.colorsHex,
            sizes: p.sizes,
            variants: p.variants,
            specs: p.specs,
            stock: p.stock,
            images: p.images,
            mediaMeta: p.mediaMeta,
            colorImages: p.colorImages,
            hidden: p.hidden,
            createdAt: new Date().toISOString().slice(0, 10)
          });
        }).then(function (res) {
          if (!res || !res.ok) throw new Error((res && res.error) || "Failed to publish product.");
          var publishedProduct = res.product || { id: "", name: p.name };
          return S.syncAdmin().then(function () {
            alertMsg("success", p.name + " published live to the SQL database.");
            resetBuilder(true);
            var qrBanner = $("#st-post-publish-qr");
            var qrMsg = $("#st-post-publish-msg");
            var qrBtn = $("#st-open-published-qr");
            if (qrBanner && qrMsg && qrBtn) {
              qrBanner.hidden = false;
              qrMsg.textContent = "\"" + (publishedProduct.name || p.name) + "\" is saved with active variant QR codes ready for warehouse printing.";
              qrBtn.setAttribute("data-qr-pid", publishedProduct.id || "");
            }
            hooks.onPublished(publishedProduct);
          });
        }).catch(function (err) {
          alertMsg("danger", err && err.message ? err.message : "Failed to publish product.");
        }).finally(function () {
          state.publishing = false;
          if (submitBtn) submitBtn.disabled = false;
        });
      });
    }

    // Mode B: Master Data Actions
    if ($("#md-cat-add")) {
      $("#md-cat-add").addEventListener("click", function () {
        var name = ($("#md-cat-name") ? $("#md-cat-name").value : "").trim();
        var sizesRaw = ($("#md-cat-sizes") ? $("#md-cat-sizes").value : "One Size");
        var sizes = sizesRaw.split(",").map(function (s) { return s.trim(); }).filter(Boolean);
        if (!name) return alertMsg("danger", "Enter a category name.");
        S.request("POST", "/api/admin/categories", { name: name, sizes: sizes.length ? sizes : ["One Size"] }).then(function (res) {
          if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Could not create category.");
          if ($("#md-cat-name")) $("#md-cat-name").value = "";
          refreshFromServerMaster(res).then(function () { alertMsg("success", "Category \"" + name + "\" saved."); });
        });
      });
    }
    if ($("#md-color-add")) {
      $("#md-color-add").addEventListener("click", function () {
        var name = ($("#md-color-name") ? $("#md-color-name").value : "").trim();
        var hex = ($("#md-color-hex") ? $("#md-color-hex").value : "#1f2d4d");
        if (!name) return alertMsg("danger", "Enter a colour name.");
        S.request("POST", "/api/admin/colors", { name: name, hex: hex }).then(function (res) {
          if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Could not save colour.");
          if (B) B.registerCustomColor(name, hex);
          if ($("#md-color-name")) $("#md-color-name").value = "";
          refreshFromServerMaster(res).then(function () { alertMsg("success", "Colour \"" + name + "\" added to library."); });
        });
      });
    }
    if ($("#md-sg-add")) {
      $("#md-sg-add").addEventListener("click", function () {
        var name = ($("#md-sg-name") ? $("#md-sg-name").value : "").trim();
        var unit = ($("#md-sg-unit") ? $("#md-sg-unit").value : "Standard").trim() || "Standard";
        var sizes = ($("#md-sg-sizes") ? $("#md-sg-sizes").value : "").split(",").map(function (s) { return s.trim(); }).filter(Boolean);
        if (!name || !sizes.length) return alertMsg("danger", "Enter a size group name and comma-separated sizes.");
        S.request("POST", "/api/admin/master/size-groups", { name: name, unit: unit, sizes: sizes }).then(function (res) {
          if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Could not add size group.");
          if ($("#md-sg-name")) $("#md-sg-name").value = "";
          if ($("#md-sg-sizes")) $("#md-sg-sizes").value = "";
          refreshFromServerMaster(res).then(function () { alertMsg("success", "Size group \"" + name + "\" saved."); });
        });
      });
    }
    if ($("#md-col-add")) {
      $("#md-col-add").addEventListener("click", function () {
        var name = ($("#md-col-name") ? $("#md-col-name").value : "").trim();
        var desc = ($("#md-col-desc") ? $("#md-col-desc").value : "").trim();
        if (!name) return alertMsg("danger", "Enter a collection name.");
        S.request("POST", "/api/admin/master/collections", { name: name, description: desc }).then(function (res) {
          if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Could not add collection.");
          if ($("#md-col-name")) $("#md-col-name").value = "";
          if ($("#md-col-desc")) $("#md-col-desc").value = "";
          refreshFromServerMaster(res).then(function () { alertMsg("success", "Collection \"" + name + "\" saved."); });
        });
      });
    }
    if ($("#md-attr-add")) {
      $("#md-attr-add").addEventListener("click", function () {
        var categorySlug = $("#md-attr-cat") ? $("#md-attr-cat").value : "all";
        var label = ($("#md-attr-label") ? $("#md-attr-label").value : "").trim();
        var inputType = $("#md-attr-type") ? $("#md-attr-type").value : "text";
        var options = ($("#md-attr-opts") ? $("#md-attr-opts").value : "").split(",").map(function (s) { return s.trim(); }).filter(Boolean);
        if (!label) return alertMsg("danger", "Enter an attribute label.");
        S.request("POST", "/api/admin/master/attributes", {
          categorySlug: categorySlug,
          label: label,
          inputType: inputType,
          options: options
        }).then(function (res) {
          if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Could not save attribute.");
          if ($("#md-attr-label")) $("#md-attr-label").value = "";
          if ($("#md-attr-opts")) $("#md-attr-opts").value = "";
          refreshFromServerMaster(res).then(function () { alertMsg("success", "Specification field \"" + label + "\" saved."); });
        });
      });
    }

    var masterPanel = $("#studio-master-panel");
    if (masterPanel) {
      masterPanel.addEventListener("click", function (e) {
        var delCat = e.target.closest("[data-md-del-cat]");
        if (delCat) {
          var slug = delCat.getAttribute("data-md-del-cat");
          return S.request("DELETE", "/api/admin/categories/" + encodeURIComponent(slug)).then(function (res) {
            if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Cannot delete category.");
            refreshFromServerMaster(res).then(function () { alertMsg("success", "Deleted category " + slug + "."); });
          });
        }
        var delColr = e.target.closest("[data-md-del-color]");
        if (delColr) {
          var cname = delColr.getAttribute("data-md-del-color");
          return S.request("DELETE", "/api/admin/colors/" + encodeURIComponent(cname)).then(function (res) {
            if (!res || !res.ok) return alertMsg("danger", (res && res.error) || "Cannot delete colour.");
            if (B && B.COLOR_HEX) delete B.COLOR_HEX[cname];
            refreshFromServerMaster(res).then(function () { alertMsg("success", "Removed colour " + cname + "."); });
          });
        }
        var useSg = e.target.closest("[data-md-use-sg]");
        if (useSg) {
          var sgSlug = useSg.getAttribute("data-md-use-sg");
          var sg = studioMaster().sizeGroups.filter(function (g) { return g.slug === sgSlug; })[0];
          if (sg) {
            state.sizes = sg.sizes.slice();
            state.sizeGroupSlug = sg.slug;
            renderSizesStep();
            syncVariants(false);
            setMode("builder");
            setStep(3);
          }
          return;
        }
        var delSg = e.target.closest("[data-md-del-sg]");
        if (delSg) {
          var sgs = delSg.getAttribute("data-md-del-sg");
          return S.request("DELETE", "/api/admin/master/size-groups/" + encodeURIComponent(sgs)).then(function (res) {
            if (!res || !res.ok) return alertMsg("danger", "Cannot delete size group.");
            refreshFromServerMaster(res).then(function () { alertMsg("success", "Deleted size group."); });
          });
        }
        var delCol = e.target.closest("[data-md-del-col]");
        if (delCol) {
          var cslug = delCol.getAttribute("data-md-del-col");
          return S.request("DELETE", "/api/admin/master/collections/" + encodeURIComponent(cslug)).then(function (res) {
            if (!res || !res.ok) return alertMsg("danger", "Cannot delete collection.");
            refreshFromServerMaster(res).then(function () { alertMsg("success", "Deleted collection."); });
          });
        }
        var delAttr = e.target.closest("[data-md-del-attr]");
        if (delAttr) {
          var aid = delAttr.getAttribute("data-md-del-attr");
          return S.request("DELETE", "/api/admin/master/attributes/" + encodeURIComponent(aid)).then(function (res) {
            if (!res || !res.ok) return alertMsg("danger", "Cannot delete attribute.");
            refreshFromServerMaster(res).then(function () { alertMsg("success", "Deleted specification field."); });
          });
        }
        var resumeDraft = e.target.closest("[data-md-resume-draft]");
        if (resumeDraft) {
          var did = resumeDraft.getAttribute("data-md-resume-draft");
          var found = studioMaster().drafts.filter(function (d) { return d.id === did; })[0];
          if (found) {
            hydrateFromSnapshot(found.payload, found.id);
            alertMsg("success", "Loaded draft \"" + found.name + "\" into Wizard.");
          }
          return;
        }
        var delDraft = e.target.closest("[data-md-del-draft]");
        if (delDraft) {
          var remId = delDraft.getAttribute("data-md-del-draft");
          return S.request("DELETE", "/api/admin/drafts/" + encodeURIComponent(remId)).then(function (res) {
            if (!res || !res.ok) return alertMsg("danger", "Cannot delete draft.");
            if (state.draftId === remId) state.draftId = null;
            refreshFromServerMaster(res).then(function () { alertMsg("success", "Deleted draft."); });
          });
        }
      });
    }
  }

  function init(cfg) {
    if (cfg) {
      if (cfg.alertBox) hooks.alertBox = cfg.alertBox;
      if (cfg.processImage) hooks.processImage = cfg.processImage;
      if (cfg.fillCategories) hooks.fillCategories = cfg.fillCategories;
      if (cfg.onPublished) hooks.onPublished = cfg.onPublished;
      if (cfg.onMasterChange) hooks.onMasterChange = cfg.onMasterChange;
    }
    bindEvents();
    resetBuilder(true);
    renderMasterDataPanels();
  }

  function refresh() {
    fillCategorySelects();
    populateSizeGroupDropdown();
    renderColorsStep();
    renderSizesStep();
    renderCollectionsStep();
    renderTemplateSpecs();
    renderMasterDataPanels();
    renderLivePreview();
    renderChecklist();
  }

  global.BBStudio = {
    init: init,
    refresh: refresh,
    resetBuilder: resetBuilder,
    setMode: setMode,
    setStep: setStep
  };
})(window);
