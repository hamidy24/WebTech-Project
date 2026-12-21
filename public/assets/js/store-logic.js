/* =====================================================================
   BRUTBOX & CO. — store-logic.js
   Pure, testable business logic shared by storefront, checkout,
   accounts, admin coupons, and Node.js unit tests (UMD export).
   ===================================================================== */
(function (root, factory) {
  if (typeof module === "object" && module.exports) {
    module.exports = factory();
  } else if (root && typeof root === "object") {
    root.BBLogic = factory();
  }
})(typeof globalThis !== "undefined" ? globalThis : (typeof self !== "undefined" ? self : this), function () {
  "use strict";

  var DELIVERY_FEE = 120;
  var FREE_DELIVERY_OVER = 3000;
  var VAT_RATE = 0.05;
  var LOW_STOCK_THRESHOLD = 5;
  var STORAGE_QUOTA_BYTES = 5 * 1024 * 1024; // ~5 MB standard browser localStorage quota

  var DEFAULT_COUPONS = [
    {
      code: "WELCOME10",
      type: "percent",
      value: 10,
      minSpend: 1000,
      enabled: true,
      description: "10% off orders over ৳1,000"
    },
    {
      code: "BRUT20",
      type: "fixed",
      value: 500,
      minSpend: 2500,
      enabled: true,
      description: "৳500 off orders over ৳2,500"
    },
    {
      code: "FREESHIP",
      type: "delivery",
      value: 120,
      minSpend: 500,
      enabled: true,
      description: "৳120 off delivery on orders over ৳500"
    }
  ];

  var BD_DISTRICTS = [
    "Dhaka", "Chattogram", "Sylhet", "Rajshahi", "Khulna", "Barishal",
    "Rangpur", "Mymensingh", "Gazipur", "Narayanganj", "Cumilla", "Bogura",
    "Cox's Bazar", "Jashore", "Savars / Keraniganj"
  ];

  function money(n) {
    var val = Math.round(Number(n) || 0);
    return "৳" + val.toLocaleString("en-US");
  }

  function normalizeBDPhone(phone) {
    var raw = String(phone || "").replace(/[\s\-()]/g, "");
    if (/^\+8801[3-9]\d{8}$/.test(raw)) return raw;
    if (/^8801[3-9]\d{8}$/.test(raw)) return "+" + raw;
    if (/^01[3-9]\d{8}$/.test(raw)) return raw;
    return raw;
  }

  function isValidBDPhone(phone) {
    var raw = String(phone || "").replace(/[\s\-()]/g, "");
    return /^(?:\+?88)?01[3-9]\d{8}$/.test(raw);
  }

  function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(email || "").trim());
  }

  function evaluatePassword(pw) {
    var s = String(pw || "");
    var lenOk = s.length >= 8;
    var hasUpper = /[A-Z]/.test(s);
    var hasLower = /[a-z]/.test(s);
    var hasDigit = /\d/.test(s);
    var hasSymbol = /[^A-Za-z0-9]/.test(s);
    var checks = [lenOk, hasUpper && hasLower, hasDigit, hasSymbol].filter(Boolean).length;
    var label = !s.length ? "Empty" : !lenOk ? "Too short" : checks <= 1 ? "Weak" : checks === 2 ? "Fair" : checks === 3 ? "Good" : "Strong";
    return {
      valid: lenOk && (hasDigit || hasUpper || hasSymbol),
      lengthOk: lenOk,
      score: lenOk ? checks : 0,
      label: label
    };
  }

  function normalizeCoupons(list) {
    if (!Array.isArray(list) || !list.length) {
      return DEFAULT_COUPONS.map(function (c) { return Object.assign({}, c); });
    }
    return list.map(function (c) {
      return {
        code: String(c.code || "").trim().toUpperCase(),
        type: c.type === "percent" || c.type === "delivery" ? c.type : "fixed",
        value: Math.max(0, Number(c.value) || 0),
        minSpend: Math.max(0, Number(c.minSpend) || 0),
        enabled: c.enabled !== false,
        description: String(c.description || "")
      };
    }).filter(function (c) { return !!c.code; });
  }

  function validateCoupon(code, subtotal, couponsList) {
    var clean = String(code || "").trim().toUpperCase();
    if (!clean) return { ok: false, error: "Enter a coupon code first." };
    var pool = normalizeCoupons(couponsList);
    var found = null;
    for (var i = 0; i < pool.length; i++) {
      if (pool[i].code === clean) { found = pool[i]; break; }
    }
    if (!found) return { ok: false, error: "Coupon \"" + clean + "\" is not valid." };
    if (!found.enabled) return { ok: false, error: "Coupon \"" + clean + "\" is currently disabled." };
    var sub = Math.max(0, Number(subtotal) || 0);
    if (sub < found.minSpend) {
      return {
        ok: false,
        error: "Add " + money(found.minSpend - sub) + " more to unlock " + found.code + " (minimum " + money(found.minSpend) + ")."
      };
    }
    return { ok: true, coupon: found };
  }

  function computeCartTotals(cart, couponObj) {
    var items = Array.isArray(cart) ? cart : [];
    var units = 0;
    var subtotal = 0;
    for (var i = 0; i < items.length; i++) {
      var qty = Math.max(0, Math.floor(Number(items[i].qty) || 0));
      var price = Math.max(0, Number(items[i].price) || 0);
      units += qty;
      subtotal += qty * price;
    }

    var appliedCoupon = null;
    var discount = 0;
    var deliveryDiscount = 0;

    if (couponObj && couponObj.enabled !== false && subtotal > 0 && subtotal >= (Number(couponObj.minSpend) || 0)) {
      appliedCoupon = couponObj;
      if (couponObj.type === "percent") {
        discount = Math.round(subtotal * (Number(couponObj.value) || 0) / 100);
      } else if (couponObj.type === "fixed") {
        discount = Math.min(subtotal, Math.round(Number(couponObj.value) || 0));
      } else if (couponObj.type === "delivery") {
        deliveryDiscount = Math.round(Number(couponObj.value) || 0);
      }
    }

    var baseDelivery = subtotal === 0 ? 0 : (subtotal >= FREE_DELIVERY_OVER ? 0 : DELIVERY_FEE);
    var delivery = Math.max(0, baseDelivery - deliveryDiscount);
    var taxable = Math.max(0, subtotal - discount);
    var tax = Math.round(taxable * VAT_RATE);
    var total = taxable + delivery + tax;

    return {
      units: units,
      subtotal: subtotal,
      discount: discount,
      deliveryDiscount: Math.min(baseDelivery, deliveryDiscount),
      baseDelivery: baseDelivery,
      delivery: delivery,
      taxable: taxable,
      tax: tax,
      total: total,
      coupon: appliedCoupon
    };
  }

  function variantKey(color, size) {
    return String(color || "") + "||" + String(size || "");
  }

  function stockForVariant(product, color, size) {
    if (!product) return 0;
    if (product.variants && typeof product.variants === "object") {
      var vk = variantKey(color, size);
      if (product.variants[vk] && product.variants[vk].enabled === false) {
        return 0;
      }
    }
    if (!product.stock) return 0;
    var cMap = product.stock[color];
    if (!cMap) return 0;
    if (typeof cMap[size] === "number") return Math.max(0, cMap[size]);
    var keys = Object.keys(cMap);
    return keys.length ? Math.max(0, Number(cMap[keys[0]]) || 0) : 0;
  }

  function slugifySkuToken(input, maxLen) {
    var clean = String(input || "")
      .toUpperCase()
      .replace(/[^A-Z0-9]+/g, "")
      .trim();
    var lim = maxLen || 4;
    return (clean || "GEN").slice(0, lim);
  }

  function generateProductVariants(colors, sizes, prevVariants, prevStock, opts) {
    var cList = Array.isArray(colors) ? colors.filter(Boolean) : [];
    var sList = Array.isArray(sizes) ? sizes.filter(Boolean) : [];
    var o = opts || {};
    var prefix = slugifySkuToken(o.prefix || "BB", 6);
    var catTok = slugifySkuToken(o.category || "GEN", 3);
    var defQty = Math.max(0, Math.floor(Number(o.defaultStock != null ? o.defaultStock : 10)));
    var prevV = prevVariants && typeof prevVariants === "object" ? prevVariants : {};
    var prevS = prevStock && typeof prevStock === "object" ? prevStock : {};

    var variants = {};
    var stock = {};
    var rows = [];
    var activeCount = 0;

    for (var i = 0; i < cList.length; i++) {
      var color = cList[i];
      var colTok = slugifySkuToken(color, 3);
      stock[color] = {};
      for (var j = 0; j < sList.length; j++) {
        var size = sList[j];
        var key = variantKey(color, size);
        var old = prevV[key] || {};
        var oldStock = (prevS[color] && typeof prevS[color][size] === "number")
          ? prevS[color][size]
          : (typeof old.stock === "number" ? old.stock : defQty);
        var enabled = old.enabled !== false;
        var qty = enabled ? Math.max(0, Math.floor(Number(oldStock) || 0)) : 0;
        var sku = old.sku && String(old.sku).trim()
          ? String(old.sku).trim().toUpperCase()
          : (prefix + "-" + catTok + "-" + colTok + "-" + slugifySkuToken(size, 4));
        var priceOverride = (old.priceOverride != null && Number(old.priceOverride) > 0)
          ? Math.floor(Number(old.priceOverride))
          : null;

        stock[color][size] = qty;
        variants[key] = {
          key: key,
          color: color,
          size: size,
          sku: sku,
          enabled: enabled,
          stock: qty,
          priceOverride: priceOverride
        };
        if (enabled) activeCount++;
        rows.push(variants[key]);
      }
    }

    return {
      variants: variants,
      stock: stock,
      rows: rows,
      totalCount: rows.length,
      activeCount: activeCount
    };
  }

  function applyBulkStagingUpdate(items, indices, action) {
    var list = Array.isArray(items) ? items.map(function (it) { return Object.assign({}, it); }) : [];
    var idxSet = {};
    (Array.isArray(indices) ? indices : []).forEach(function (n) {
      var k = Number(n);
      if (!isNaN(k) && k >= 0 && k < list.length) idxSet[k] = true;
    });
    var act = action || {};

    if (act.type === "assign") {
      list.forEach(function (it, i) {
        if (!idxSet[i]) return;
        if (act.color !== undefined) it.color = String(act.color || "");
        if (act.role !== undefined) it.role = String(act.role || "Gallery");
      });
      return list;
    }
    if (act.type === "cover") {
      var ci = Number(act.index);
      if (!isNaN(ci) && ci >= 0 && ci < list.length) {
        var chosen = list.splice(ci, 1)[0];
        chosen.role = "Main";
        list.unshift(chosen);
      }
      return list;
    }
    if (act.type === "move") {
      var mi = Number(act.index);
      var dir = Number(act.dir) < 0 ? -1 : 1;
      var target = mi + dir;
      if (!isNaN(mi) && mi >= 0 && mi < list.length && target >= 0 && target < list.length) {
        var tmp = list[mi];
        list[mi] = list[target];
        list[target] = tmp;
      }
      return list;
    }
    if (act.type === "remove") {
      return list.filter(function (_it, i) { return !idxSet[i]; });
    }
    return list;
  }

  function planUploadChunks(files, opts) {
    var list = Array.prototype.slice.call(files || []);
    var o = opts || {};
    var alreadyStaged = Math.max(0, Math.floor(Number(o.alreadyStaged) || 0));
    var stagingMaxBatch = Math.max(1, Math.floor(Number(o.stagingMaxBatch) || 24));
    var maxFileBytes = Math.max(1024, Math.floor(Number(o.maxFileBytes) || 15728640));
    var chunkMaxFiles = Math.max(1, Math.floor(Number(o.chunkMaxFiles) || 4));
    var maxChunkBytes = Math.max(maxFileBytes, Math.floor(Number(o.maxChunkBytes) || maxFileBytes));
    var allowedExt = Array.isArray(o.allowedExtensions) && o.allowedExtensions.length
      ? o.allowedExtensions.map(function (e) { return String(e).toLowerCase(); })
      : ["jpg", "jpeg", "png", "webp"];
    var allowedMime = ["image/jpeg", "image/jpg", "image/pjpeg", "image/png", "image/webp"];

    var room = Math.max(0, stagingMaxBatch - alreadyStaged);
    var slice = list.slice(0, room);
    var overflowCount = Math.max(0, list.length - room);
    var accepted = [];
    var rejected = [];

    slice.forEach(function (f) {
      var name = String((f && f.name) || "upload");
      var size = Number((f && f.size) || 0);
      var mime = String((f && f.type) || "").toLowerCase();
      var extMatch = name.toLowerCase().match(/\.([a-z0-9]+)$/);
      var ext = extMatch ? extMatch[1] : "";

      if (ext) {
        if (allowedExt.indexOf(ext) === -1) {
          rejected.push({ name: name, error: "Unsupported file type (allowed: JPG, PNG, WebP)." });
          return;
        }
      } else if (mime && allowedMime.indexOf(mime) === -1) {
        rejected.push({ name: name, error: "Unsupported MIME type." });
        return;
      }
      if (mime && allowedMime.indexOf(mime) === -1) {
        rejected.push({ name: name, error: "Unsupported MIME type (" + mime + ")." });
        return;
      }
      if (size <= 0 || size > maxFileBytes) {
        var mb = (maxFileBytes / (1024 * 1024)).toFixed(1).replace(/\.0$/, "");
        rejected.push({ name: name, error: size <= 0 ? "Empty file." : ("Exceeds maximum upload size (" + mb + " MB).") });
        return;
      }
      accepted.push(f);
    });

    var chunks = [];
    var cur = [];
    var curBytes = 0;
    accepted.forEach(function (f) {
      var fSize = Math.max(1, Number((f && f.size) || 0));
      var wouldExceedFiles = cur.length >= chunkMaxFiles;
      var wouldExceedBytes = cur.length > 0 && (curBytes + fSize > maxChunkBytes);
      if (wouldExceedFiles || wouldExceedBytes) {
        chunks.push(cur);
        cur = [];
        curBytes = 0;
      }
      cur.push(f);
      curBytes += fSize;
    });
    if (cur.length) chunks.push(cur);

    return {
      chunks: chunks,
      acceptedCount: accepted.length,
      rejected: rejected,
      overflowCount: overflowCount,
      room: room
    };
  }

  function validateProductStudio(draft, opts) {
    var d = draft || {};
    var o = opts || {};
    var galleryMax = Math.max(1, Math.floor(Number(o.galleryMaxPhotos) || 8));
    var name = String(d.name || "").trim();
    var category = String(d.category || "").trim();
    var price = Math.floor(Number(d.price) || 0);
    var colors = Array.isArray(d.colors) ? d.colors.filter(Boolean) : [];
    var sizes = Array.isArray(d.sizes) ? d.sizes.filter(Boolean) : [];
    var images = Array.isArray(d.images) ? d.images.filter(Boolean) : [];
    var variants = d.variants && typeof d.variants === "object" ? d.variants : null;

    var hasActiveVariant = false;
    if (variants && Object.keys(variants).length) {
      hasActiveVariant = Object.keys(variants).some(function (k) {
        return variants[k] && variants[k].enabled !== false;
      });
    } else {
      hasActiveVariant = colors.length > 0 && sizes.length > 0;
    }

    var checklist = [
      { key: "name", label: "Product name", ok: name.length > 0 },
      { key: "category", label: "Primary category", ok: category.length > 0 },
      { key: "price", label: "Selling price above 0", ok: price > 0 },
      { key: "images", label: "At least 1 staged photo", ok: images.length > 0 },
      {
        key: "galleryMax",
        label: "At most " + galleryMax + " gallery photos for publishing (currently " + images.length + ")",
        ok: images.length <= galleryMax
      },
      { key: "colors", label: "At least 1 colour", ok: colors.length > 0 },
      { key: "sizes", label: "At least 1 size", ok: sizes.length > 0 },
      { key: "variants", label: "At least 1 active colour x size variant", ok: hasActiveVariant }
    ];

    var errors = checklist.filter(function (c) { return !c.ok; }).map(function (c) {
      if (c.key === "galleryMax") {
        return "A published product can have at most " + galleryMax + " gallery photos (currently " + images.length + "). Remove extra staged photos in Step 02.";
      }
      return c.label + " is required.";
    });

    return {
      ok: errors.length === 0,
      errors: errors,
      checklist: checklist
    };
  }

  function totalProductStock(product) {
    if (!product || !product.stock) return 0;
    var sum = 0;
    var colors = Object.keys(product.stock);
    for (var i = 0; i < colors.length; i++) {
      var sizes = product.stock[colors[i]] || {};
      var sk = Object.keys(sizes);
      for (var j = 0; j < sk.length; j++) {
        sum += Math.max(0, Number(sizes[sk[j]]) || 0);
      }
    }
    return sum;
  }

  function stockStatusLabel(units) {
    var u = Math.max(0, Math.floor(Number(units) || 0));
    if (u === 0) return { state: "out", text: "Sold out" };
    if (u <= LOW_STOCK_THRESHOLD) return { state: "low", text: "Only " + u + " left" };
    return { state: "ok", text: "In stock (" + u + " available)" };
  }

  function slugifyCategory(name) {
    var clean = String(name || "")
      .toLowerCase()
      .trim()
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-+|-+$/g, "");
    return clean || "custom";
  }

  function filterAndSortProducts(list, opts) {
    var items = Array.isArray(list) ? list.slice() : [];
    var o = opts || {};
    var q = String(o.query || "").trim().toLowerCase();
    var cat = String(o.category || "all");
    var col = String(o.collection || "all");
    var sort = String(o.sort || "featured");

    var filtered = items.filter(function (p) {
      if (p.hidden) return false;
      if (cat && cat !== "all" && p.category !== cat) return false;
      if (col && col !== "all") {
        var cols = Array.isArray(p.collections) ? p.collections : [];
        if (cols.indexOf(col) === -1) return false;
      }
      if (q) {
        var specsText = Array.isArray(p.specs)
          ? p.specs.map(function (s) { return (s.label || "") + " " + (s.value || ""); }).join(" ")
          : "";
        var colorsText = Array.isArray(p.colors) ? p.colors.join(" ") : "";
        var tagsText = Array.isArray(p.tags) ? p.tags.join(" ") : "";
        var hay = [p.name, p.description, p.category, colorsText, specsText, tagsText].join(" ").toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    });

    if (sort === "price-asc") {
      filtered.sort(function (a, b) { return Number(a.price) - Number(b.price); });
    } else if (sort === "price-desc") {
      filtered.sort(function (a, b) { return Number(b.price) - Number(a.price); });
    } else if (sort === "newest") {
      filtered.sort(function (a, b) { return String(b.createdAt || "").localeCompare(String(a.createdAt || "")); });
    } else if (sort === "top-rated") {
      filtered.sort(function (a, b) {
        var diff = (Number(b.rating) || 0) - (Number(a.rating) || 0);
        return diff !== 0 ? diff : (Number(b.reviewCount) || 0) - (Number(a.reviewCount) || 0);
      });
    }
    return filtered;
  }

  function deductStockFromProducts(productsList, cartItems) {
    var updated = (productsList || []).map(function (p) {
      var copy = Object.assign({}, p, { stock: {} });
      Object.keys(p.stock || {}).forEach(function (c) {
        copy.stock[c] = Object.assign({}, p.stock[c]);
      });
      return copy;
    });
    (cartItems || []).forEach(function (item) {
      for (var i = 0; i < updated.length; i++) {
        var p = updated[i];
        if (p.id === item.id || p.id === item.productId || p.name === item.name) {
          if (p.stock && p.stock[item.color] && typeof p.stock[item.color][item.size] === "number") {
            p.stock[item.color][item.size] = Math.max(0, p.stock[item.color][item.size] - (Number(item.qty) || 0));
          }
          break;
        }
      }
    });
    return updated;
  }

  function restoreStockToProducts(productsList, orderItems) {
    var updated = (productsList || []).map(function (p) {
      var copy = Object.assign({}, p, { stock: {} });
      Object.keys(p.stock || {}).forEach(function (c) {
        copy.stock[c] = Object.assign({}, p.stock[c]);
      });
      return copy;
    });
    (orderItems || []).forEach(function (item) {
      for (var i = 0; i < updated.length; i++) {
        var p = updated[i];
        if (p.id === item.id || p.id === item.productId || p.name === item.name) {
          if (p.stock && p.stock[item.color] && typeof p.stock[item.color][item.size] === "number") {
            p.stock[item.color][item.size] += Math.max(0, Number(item.qty) || 0);
          }
          break;
        }
      }
    });
    return updated;
  }

  function estimateStorageUsage(storageObj) {
    var store = storageObj || (typeof localStorage !== "undefined" ? localStorage : null);
    if (!store) return { usedBytes: 0, quotaBytes: STORAGE_QUOTA_BYTES, percent: 0, nearFull: false };
    var bytes = 0;
    try {
      for (var i = 0; i < store.length; i++) {
        var k = store.key(i);
        var v = store.getItem(k) || "";
        bytes += (k.length + v.length) * 2; // UTF-16 code units in Web Storage
      }
    } catch (e) { /* ignore */ }
    var pct = Math.min(100, Math.round((bytes / STORAGE_QUOTA_BYTES) * 100));
    return {
      usedBytes: bytes,
      quotaBytes: STORAGE_QUOTA_BYTES,
      percent: pct,
      nearFull: pct >= 75
    };
  }

  return {
    DELIVERY_FEE: DELIVERY_FEE,
    FREE_DELIVERY_OVER: FREE_DELIVERY_OVER,
    VAT_RATE: VAT_RATE,
    LOW_STOCK_THRESHOLD: LOW_STOCK_THRESHOLD,
    DEFAULT_COUPONS: DEFAULT_COUPONS,
    BD_DISTRICTS: BD_DISTRICTS,
    money: money,
    normalizeBDPhone: normalizeBDPhone,
    isValidBDPhone: isValidBDPhone,
    isValidEmail: isValidEmail,
    evaluatePassword: evaluatePassword,
    normalizeCoupons: normalizeCoupons,
    validateCoupon: validateCoupon,
    computeCartTotals: computeCartTotals,
    variantKey: variantKey,
    stockForVariant: stockForVariant,
    slugifySkuToken: slugifySkuToken,
    generateProductVariants: generateProductVariants,
    applyBulkStagingUpdate: applyBulkStagingUpdate,
    planUploadChunks: planUploadChunks,
    validateProductStudio: validateProductStudio,
    totalProductStock: totalProductStock,
    stockStatusLabel: stockStatusLabel,
    filterAndSortProducts: filterAndSortProducts,
    slugifyCategory: slugifyCategory,
    deductStockFromProducts: deductStockFromProducts,
    restoreStockToProducts: restoreStockToProducts,
    estimateStorageUsage: estimateStorageUsage
  };
});
