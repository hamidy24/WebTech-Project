/* =====================================================================
   BRUTBOX & CO. — admin-core.js
   Shared data layer + SQL backend sync client (BBServer) used by the
   storefront, customer accounts, tracking, and Admin Control Center.
   ===================================================================== */
(function (global) {
  "use strict";

  var KEY = {
    products: "bb_products",
    orders: "bb_orders",
    reviews: "bb_reviews",
    coupons: "bb_coupons",
    users: "bb_users",
    userSession: "bb_user_session",
    wishlist: "bb_wishlist",
    recent: "bb_recently_viewed",
    messages: "bb_messages",
    activity: "bb_activity",
    lastOrder: "brutbox_last_order",
    customCategories: "bb_custom_categories",
    customColors: "bb_custom_colors",
    seed: "bb_seed_version"
  };
  var SEED_VERSION = "bb-v12";

  var CONFIG = {
    maxAdmins: null,
    sessionTtlMs: null,
    heartbeatMs: 25 * 1000,
    spikeMultiple: 2,
    spikeMinRevenue: 1000,
    lowStock: 5
  };

  var CATEGORIES = (global.BRUTBOX_CATALOG && global.BRUTBOX_CATALOG.categories || []).map(function (c) {
    return { slug: c.slug, name: c.name, sizes: c.sizes.slice(), image: c.image, description: c.description || "" };
  });

  var COLOR_HEX = Object.assign({}, (global.BRUTBOX_CATALOG && global.BRUTBOX_CATALOG.colourHex) || {
    "Obsidian Black": "#16191f", "Royal Navy": "#1f2d4d", "Classic Ivory": "#f2efe6",
    "Crimson Burgundy": "#6d1f2b", "Cognac Tan": "#9a6a3a", "Forest Emerald": "#1e6b52",
    "Champagne Silk": "#e8d8b5", "Charcoal Slate": "#4a4f57", "Cobalt Sapphire": "#1f4fa0",
    "Imperial Gold": "#c89c3a", "Plum Aubergine": "#5b2a52", "Espresso Brown": "#3b2a1f",
    "Heather Grey": "#9aa0a6", "Olive Moss": "#6b6b3a", "Terracotta Rust": "#b5532f",
    "Titanium Silver": "#a7adb3", "Black": "#16191f", "Navy": "#1f2d4d"
  });

  function read(k, fallback) {
    try {
      var r = localStorage.getItem(k);
      return r === null ? fallback : JSON.parse(r);
    } catch (e) {
      return fallback;
    }
  }
  function write(k, v) {
    try {
      localStorage.setItem(k, JSON.stringify(v));
      return true;
    } catch (e) {
      return false;
    }
  }
  function money(n) { return "৳" + Math.round(Number(n) || 0).toLocaleString("en-US"); }
  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function titleFromSlug(slug) {
    return String(slug || "")
      .replace(/[-_]+/g, " ")
      .replace(/\b\w/g, function (m) { return m.toUpperCase(); });
  }

  function allCategories() {
    var serverCats = read(KEY.customCategories, null);
    var base = [];
    var seen = {};
    if (Array.isArray(serverCats) && serverCats.length) {
      serverCats.forEach(function (c) {
        if (c && c.slug && !seen[c.slug]) {
          seen[c.slug] = true;
          base.push({
            slug: c.slug,
            name: c.name || titleFromSlug(c.slug),
            sizes: Array.isArray(c.sizes) && c.sizes.length ? c.sizes.slice() : ["One Size"],
            image: c.image || "",
            description: c.description || ""
          });
        }
      });
    }
    CATEGORIES.forEach(function (c) {
      if (c && c.slug && !seen[c.slug]) {
        seen[c.slug] = true;
        base.push(Object.assign({}, c));
      }
    });
    var prods = read(KEY.products, []);
    if (Array.isArray(prods)) {
      prods.forEach(function (p) {
        if (p && p.category && !seen[p.category]) {
          seen[p.category] = true;
          base.push({
            slug: p.category,
            name: p.categoryName || titleFromSlug(p.category),
            sizes: Array.isArray(p.sizes) && p.sizes.length ? p.sizes.slice() : ["One Size"],
            image: p.image || "",
            description: "Curated custom collection."
          });
        }
      });
    }
    return base;
  }

  function registerCustomCategory(name, sizes) {
    var cleanName = String(name || "").trim();
    if (!cleanName) return null;
    var existing = allCategories();
    var matchByName = existing.filter(function (c) {
      return c.name.toLowerCase() === cleanName.toLowerCase();
    })[0];
    if (matchByName) return matchByName;
    var slug = (global.BBLogic && global.BBLogic.slugifyCategory)
      ? global.BBLogic.slugifyCategory(cleanName)
      : cleanName.toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "") || ("cat-" + Date.now().toString(36));
    var baseSlug = slug, idx = 2;
    while (existing.some(function (c) { return c.slug === slug; })) {
      slug = baseSlug + "-" + (idx++);
    }
    var catObj = {
      slug: slug,
      name: cleanName,
      sizes: Array.isArray(sizes) && sizes.length ? sizes.slice() : ["One Size"],
      description: "Custom category added via Admin Control Center."
    };
    var saved = read(KEY.customCategories, []);
    if (!Array.isArray(saved)) saved = [];
    saved.push(catObj);
    write(KEY.customCategories, saved);
    return catObj;
  }

  function registerCustomColor(name, hex) {
    var clean = String(name || "").trim();
    if (!clean || !/^#[0-9a-f]{3,8}$/i.test(String(hex || "").trim())) return;
    COLOR_HEX[clean] = hex;
    var map = read(KEY.customColors, {});
    if (!map || typeof map !== "object") map = {};
    map[clean] = hex;
    write(KEY.customColors, map);
  }

  function colorHex(name, product) {
    if (product && product.colorsHex && product.colorsHex[name]) return product.colorsHex[name];
    if (COLOR_HEX[name]) return COLOR_HEX[name];
    var saved = read(KEY.customColors, {});
    if (saved && saved[name]) return saved[name];
    return "#667280";
  }

  function categoryName(slug) {
    var list = allCategories();
    var c = list.filter(function (x) { return x.slug === slug; })[0];
    return c ? c.name : titleFromSlug(slug);
  }

  function totalStock(stock) {
    return Object.keys(stock || {}).reduce(function (sum, color) {
      return sum + Object.keys(stock[color] || {}).reduce(function (s, size) {
        return s + Number(stock[color][size] || 0);
      }, 0);
    }, 0);
  }

  function productImages(p) {
    if (p && Array.isArray(p.images) && p.images.length) return p.images;
    if (p && p.image) return [p.image];
    return [];
  }

  function buildSample() {
    var catalog = (global.BRUTBOX_CATALOG && global.BRUTBOX_CATALOG.products) || [];
    var products = catalog.map(function (d) {
      var stock = {};
      Object.keys(d.stock || {}).forEach(function (color) {
        stock[color] = Object.assign({}, d.stock[color]);
      });
      return {
        id: d.id,
        name: d.name,
        category: d.category,
        description: d.description || "",
        price: d.price,
        originalPrice: d.originalPrice || null,
        colors: d.colors.slice(),
        sizes: d.sizes.slice(),
        stock: stock,
        image: d.image,
        images: (d.images || [d.image]).slice(),
        photoCount: d.photoCount || 0,
        rating: d.rating || 4.8,
        reviewCount: d.reviewCount || 0,
        hidden: false,
        source: "seed",
        createdAt: d.createdAt,
        badge: d.badge || null
      };
    });

    var reviews = ((global.BRUTBOX_CATALOG && global.BRUTBOX_CATALOG.reviews) || []).map(function (r) {
      return Object.assign({}, r);
    });
    var coupons = (global.BBLogic && global.BBLogic.DEFAULT_COUPONS)
      ? global.BBLogic.DEFAULT_COUPONS.map(function (c) { return Object.assign({}, c); })
      : [];

    return { products: products, orders: [], reviews: reviews, coupons: coupons };
  }

  function seedData() {
    if (read(KEY.seed, null) === SEED_VERSION && Array.isArray(read(KEY.products, null))) return;
    var existingProds = read(KEY.products, null);
    if (!Array.isArray(existingProds) || !existingProds.length) {
      var fresh = buildSample();
      write(KEY.products, fresh.products);
      write(KEY.reviews, fresh.reviews);
      write(KEY.coupons, fresh.coupons);
      if (!read(KEY.orders, null)) write(KEY.orders, []);
    }
    if (!read(KEY.wishlist, null)) write(KEY.wishlist, []);
    if (!read(KEY.recent, null)) write(KEY.recent, []);
    if (!read(KEY.activity, null)) write(KEY.activity, []);
    write(KEY.seed, SEED_VERSION);
  }

  function getProducts(includeHidden) {
    seedData();
    var list = read(KEY.products, []);
    return includeHidden ? list : list.filter(function (p) { return !p.hidden; });
  }

  function getProductById(id) {
    seedData();
    var clean = String(id || "").trim();
    var legacy = (global.BRUTBOX_CATALOG && global.BRUTBOX_CATALOG.legacyIds) || {};
    var mapped = legacy[clean] || clean;
    var list = read(KEY.products, []);
    return list.filter(function (p) { return p.id === mapped; })[0] || null;
  }

  function getCoupons() {
    seedData();
    return read(KEY.coupons, []);
  }

  function getReviews(productId, includeHidden) {
    seedData();
    var all = read(KEY.reviews, []);
    return all.filter(function (r) {
      if (productId && r.productId !== productId) return false;
      if (!includeHidden && r.status !== "approved") return false;
      return true;
    });
  }

  function importStorefrontOrders() {
    // Orders are persisted directly in SQLite / MySQL via /api/orders
  }

  function logActivity(type, message) {
    var log = read(KEY.activity, []);
    log.unshift({ type: type, message: message, at: new Date().toISOString() });
    write(KEY.activity, log.slice(0, 300));
  }

  /* ---------- SQL Backend REST Client (BBServer) ---------- */
  var APP_BASE = (function () {
    function extractBase(src) {
      if (!src) return null;
      var i1 = src.indexOf("/assets/js/admin-core.js");
      if (i1 > -1) return src.slice(0, i1);
      var i2 = src.indexOf("/js/admin-core.js");
      if (i2 > -1) return src.slice(0, i2);
      return null;
    }
    try {
      var cur = document.currentScript;
      var b0 = cur ? extractBase(cur.src) : null;
      if (b0 !== null) return b0;
      var scripts = document.getElementsByTagName("script");
      for (var i = 0; i < scripts.length; i++) {
        var b = extractBase(scripts[i].src || "");
        if (b !== null) return b;
      }
    } catch (e) {}
    return "";
  })();

  function normalizeAssetUrl(u) {
    if (/^(images|css|js)\//i.test(u)) return "assets/" + u;
    if (/^\/(images|css|js)\//i.test(u)) return "/assets" + u;
    return u;
  }

  function resolveUrl(url) {
    var u = String(url || "");
    if (!u || /^(https?:|data:|blob:)/i.test(u)) return u;
    u = normalizeAssetUrl(u);
    if (APP_BASE) {
      if (u.charAt(0) === "/") return APP_BASE + u;
      return APP_BASE + "/" + u;
    }
    return u.charAt(0) === "/" ? u : ("/" + u);
  }

  function pageUrl(path) {
    var p = String(path || "").replace(/^\/+/, "");
    if (APP_BASE) return p ? (APP_BASE + "/" + p) : (APP_BASE + "/");
    return "/" + p;
  }

  var serverState = {
    synced: false,
    csrfToken: "",
    user: null,
    userOrders: [],
    adminStatus: { authenticated: false, adminId: null, activeCount: 0, maxAdmins: null, needsSetup: false },
    limits: null,
    dbStats: null
  };

  function captureCsrf(data) {
    if (data && typeof data.csrfToken === "string" && data.csrfToken) {
      serverState.csrfToken = data.csrfToken;
    }
  }

  function parseApiResponse(res) {
    return res.text().then(function (txt) {
      var data = {};
      try { data = txt ? JSON.parse(txt) : {}; }
      catch (e) { data = { ok: false, error: txt || ("HTTP " + res.status) }; }
      data._status = res.status;
      if (typeof data.ok !== "boolean") {
        data.ok = typeof data.success === "boolean" ? data.success : res.ok;
      }
      captureCsrf(data);
      return data;
    });
  }

  function request(method, url, body) {
    var upper = String(method || "GET").toUpperCase();
    var headers = {
      "X-Requested-With": "XMLHttpRequest"
    };
    if (upper !== "GET" && upper !== "HEAD" && serverState.csrfToken) {
      headers["X-CSRF-Token"] = serverState.csrfToken;
    }
    var opts = {
      method: upper,
      credentials: "include",
      headers: headers
    };
    if (body !== undefined) {
      headers["Content-Type"] = "application/json";
      opts.body = JSON.stringify(body);
    }
    return fetch(resolveUrl(url), opts).then(parseApiResponse).catch(function (err) {
      return { ok: false, error: err && err.message ? err.message : "Network error" };
    });
  }

  function upload(url, formData) {
    var headers = {
      "X-Requested-With": "XMLHttpRequest"
    };
    if (serverState.csrfToken) {
      headers["X-CSRF-Token"] = serverState.csrfToken;
    }
    return fetch(resolveUrl(url), {
      method: "POST",
      credentials: "include",
      headers: headers,
      body: formData
    }).then(parseApiResponse).catch(function (err) {
      return { ok: false, error: err && err.message ? err.message : "Upload failed" };
    });
  }

  function applyHydratedCatalog(data) {
    if (!data || !data.ok) return;
    if (Array.isArray(data.categories)) {
      write(KEY.customCategories, data.categories);
    }
    if (data.colorHex && typeof data.colorHex === "object") {
      Object.assign(COLOR_HEX, data.colorHex);
      write(KEY.customColors, data.colorHex);
    }
    if (Array.isArray(data.products)) {
      write(KEY.products, data.products);
    }
    if (Array.isArray(data.reviews)) {
      write(KEY.reviews, data.reviews);
    }
    if (Array.isArray(data.coupons)) {
      write(KEY.coupons, data.coupons);
    }
    if (Array.isArray(data.orders)) {
      write(KEY.orders, data.orders);
    }
    if (Array.isArray(data.activity)) {
      write(KEY.activity, data.activity);
    }
    if (Array.isArray(data.messages)) {
      write(KEY.messages, data.messages);
    }
    if (data.dbStats) {
      serverState.dbStats = data.dbStats;
      if (Number(data.dbStats.maxAdmins) > 0) CONFIG.maxAdmins = Number(data.dbStats.maxAdmins);
    }
    if (data.limits && typeof data.limits === "object") {
      serverState.limits = data.limits;
      if (Number(data.limits.adminMaxSessions) > 0) CONFIG.maxAdmins = Number(data.limits.adminMaxSessions);
      if (Number(data.limits.adminSessionTtl) > 0) CONFIG.sessionTtlMs = Number(data.limits.adminSessionTtl) * 1000;
    }
    if (data.studioMaster) {
      serverState.studioMaster = data.studioMaster;
    }
    write(KEY.seed, SEED_VERSION);
  }

  function applyAuthMe(meRes) {
    if (!meRes || !meRes.ok) return;
    captureCsrf(meRes);
    if (meRes.authenticated && meRes.user) {
      serverState.user = meRes.user;
      serverState.userOrders = Array.isArray(meRes.orders) ? meRes.orders : [];
      write(KEY.userSession, { id: meRes.user.id, name: meRes.user.name, email: meRes.user.email });
      if (Array.isArray(meRes.user.wishlist) && meRes.user.wishlist.length) {
        var localW = read(KEY.wishlist, []);
        var merged = Array.from(new Set(meRes.user.wishlist.concat(Array.isArray(localW) ? localW : [])));
        write(KEY.wishlist, merged);
      }
    } else {
      serverState.user = null;
      serverState.userOrders = [];
      try { localStorage.removeItem(KEY.userSession); } catch (e) {}
    }
  }

  function syncPublic() {
    return Promise.all([
      request("GET", "/api/bootstrap"),
      request("GET", "/api/auth/me"),
      request("GET", "/api/admin/auth/status")
    ]).then(function (results) {
      var boot = results[0];
      var me = results[1];
      var adm = results[2];
      applyHydratedCatalog(boot);
      applyAuthMe(me);
      if (adm && adm.ok) {
        serverState.adminStatus = adm;
        if (Number(adm.maxAdmins) > 0) CONFIG.maxAdmins = Number(adm.maxAdmins);
        if (Number(adm.idleTtlSeconds) > 0) CONFIG.sessionTtlMs = Number(adm.idleTtlSeconds) * 1000;
      }
      serverState.synced = true;
      global.dispatchEvent(new CustomEvent("bb:synced", { detail: { boot: boot, me: me, admin: adm } }));
      return { boot: boot, me: me, admin: adm };
    });
  }

  function syncAdmin() {
    return request("GET", "/api/admin/state").then(function (res) {
      if (res && res.ok) {
        applyHydratedCatalog(res);
        serverState.synced = true;
        global.dispatchEvent(new CustomEvent("bb:admin-synced", { detail: res }));
      }
      return res;
    });
  }

  function getLimits() {
    return serverState.limits || {};
  }

  var isAdminPage = /(\/(admin(\/(login|inventory))?|storeboy(\/login)?)|(admin|admin-login|inventory)\.html|storeboy(-login)?\.php)(\/|$)/i.test(String(global.location && global.location.pathname || ""));
  var readyPromise = isAdminPage ? Promise.resolve(null) : syncPublic();

  global.BBServer = {
    state: serverState,
    ready: readyPromise,
    resolveUrl: resolveUrl,
    pageUrl: pageUrl,
    request: request,
    upload: upload,
    limits: getLimits,
    syncPublic: syncPublic,
    syncAdmin: syncAdmin,
    applyAuthMe: applyAuthMe,
    applyHydratedCatalog: applyHydratedCatalog
  };

  global.Brutbox = {
    KEY: KEY,
    CONFIG: CONFIG,
    CATEGORIES: CATEGORIES,
    allCategories: allCategories,
    registerCustomCategory: registerCustomCategory,
    COLOR_HEX: COLOR_HEX,
    registerCustomColor: registerCustomColor,
    colorHex: colorHex,
    productImages: productImages,
    read: read,
    write: write,
    money: money,
    esc: esc,
    categoryName: categoryName,
    totalStock: totalStock,
    seedData: seedData,
    getProducts: getProducts,
    getProductById: getProductById,
    getCoupons: getCoupons,
    getReviews: getReviews,
    importStorefrontOrders: importStorefrontOrders,
    logActivity: logActivity
  };
})(window);
