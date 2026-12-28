import { addToCart, getCart } from "../cart.js";
import {
  cataloguePayload,
  escapeHtml,
  getProduct,
  packsFor,
  relatedFromCatalogue,
} from "../data/products.js";
import { formatRecipeTime, nutritionRows } from "../data/product-content.js";
import { icon } from "../icons.js";
import { renderProductAction } from "../product-card.js";
import { isProductInStock } from "../wishlist.js";
import { fillIcons } from "../icons.js";
import { mountChrome } from "../layout.js";
import { subscribeStore } from "../store.js";
import { bindLayer } from "../ui.js";
import { isInWishlist, toggleWishlist } from "../wishlist.js";

const standards = [
  { icon: "clipboard-check", title: "Freshness Checked", desc: "Carefully inspected before delivery." },
  { icon: "badge-check", title: "Quality Selected", desc: "Handpicked vegetables with attention to quality." },
  { icon: "box", title: "Safe Handling", desc: "Carefully packed to maintain freshness." },
  { icon: "tractor", title: "Farm Fresh", desc: "Sourced from trusted local farmers and suppliers." },
];

const allTabs = [
  ["love", "Why You'll Love It"],
  ["use", "How to Use"],
  ["store", "How to Store"],
  ["details", "Product Details"],
];

const payload = cataloguePayload();
const params = new URLSearchParams(window.location.search);
const product =
  payload.notFound
    ? null
    : payload.product || getProduct(params.get("id") || "") || null;

let packIdx = 0;
let qty = 1;
let img = 0;
let tab = "love";
let descExpanded = false;
let recipeId = null;

function activeHighlights(item) {
  return Array.isArray(item?.highlights) ? item.highlights.slice(0, 6) : [];
}

function visibleTabs(item) {
  const hasHighlights = activeHighlights(item).length > 0;
  return allTabs.filter(([id]) => id !== "love" || hasHighlights);
}

function formatDescriptionParagraphs(raw) {
  const text = String(raw || "").trim();
  if (!text) return "";
  return text
    .split(/\r?\n\s*\r?\n/)
    .map((para) => para.trim())
    .filter(Boolean)
    .map((para) => `<p>${escapeHtml(para).replace(/\r?\n/g, "<br>")}</p>`)
    .join("");
}

function syncDescriptionOverflow() {
  const box = document.getElementById("product-description-text");
  const btn = document.querySelector("[data-desc-toggle]");
  if (!box || !btn) return;
  if (descExpanded) {
    btn.hidden = false;
    btn.setAttribute("aria-expanded", "true");
    btn.textContent = "Show less";
    return;
  }
  const overflows = box.scrollHeight > box.clientHeight + 2;
  btn.hidden = !overflows;
  btn.setAttribute("aria-expanded", "false");
  btn.textContent = "Read more";
}

/** Same default-pack rule the cart uses to turn a storefront key into a package id. */
function defaultPackIndex(packs) {
  const inStockDefault = packs.findIndex((item) => (item.isDefault || item.id === product.defaultPackId) && item.inStock !== false);
  if (inStockDefault >= 0) return inStockDefault;
  const firstInStock = packs.findIndex((item) => item.inStock !== false);
  if (firstInStock >= 0) return firstInStock;
  const index = packs.findIndex((item) => item.isDefault || item.id === product.defaultPackId);
  return Math.max(0, index);
}

function displayName(item) {
  return item.name.startsWith("Fresh") ? item.name : `Fresh ${item.name}`;
}

function checks(item) {
  return `<p class="check-line">${icon("check-circle-2", "icon-4")} ${escapeHtml(item)}</p>`;
}

function renderNotFound() {
  document.title = `Product not found — ${window.NAATI_BRAND?.name || "Naati Fresh"}`;
  document.getElementById("main").innerHTML = `<div class="center-screen">
    <div>
      <h1 class="font-display" style="font-size:1.875rem;font-weight:500" data-testid="product-not-found">Product not found</h1>
      <a class="text-link" href="/">Back to home</a>
    </div>
  </div>`;
}

function productGallery(item) {
  if (Array.isArray(item.images) && item.images.length > 0) {
    return item.images;
  }
  return item.img ? [item.img] : [];
}

function render() {
  const packs = packsFor(product);
  const defaultPack = defaultPackIndex(packs);
  const pack = packs[packIdx] ?? packs[0];
  const cartKey = packIdx === defaultPack ? product.name : `${product.name} (${pack.label})`;
  const gallery = productGallery(product);
  const off = pack.mrp ? Math.round((1 - pack.price / pack.mrp) * 100) : 0;
  const related = relatedFromCatalogue().filter((item) => item.id !== product.id).slice(0, 4);
  const cart = getCart();
  const saved = isInWishlist(product.id);
  const name = displayName(product);
  const highlights = activeHighlights(product);
  const tabs = visibleTabs(product);
  if (!tabs.some(([id]) => id === tab)) {
    tab = tabs[0]?.[0] || "use";
  }
  const descriptionText = product.description || product.blurb || "";
  const descriptionHtml = formatDescriptionParagraphs(descriptionText);
  const use = ["Rinse under cool running water before use", "Trim ends and cut just before cooking", "Ideal for curries, sambar, palya and salads", "Cook on medium heat to keep natural flavour"];
  const store = ["Store in a cool, dry place away from sunlight", "Refrigerate after cutting and use within 2 days", "Keep away from moisture to avoid spoilage", "Best consumed within 3–5 days of delivery"];
  const details = [];
  if (product.variety) details.push(`Variety: ${product.variety}`);
  if (product.origin) details.push(`Sourced from: ${product.origin}`);
  details.push(`Pack size: ${pack.label}`);
  if (product.shelfLife) {
    details.push(`Shelf life: ${product.shelfLife}`);
  }
  const panel = tab === "love" ? [] : ({ use, store, details }[tab] || []);
  const recipe = (product.recipes || []).find((item) => item.id === recipeId) || null;

  document.title = `${product.name} — ${window.NAATI_BRAND?.name || "Naati Fresh"}`;
  const desc = document.querySelector('meta[name="description"]');
  if (desc) desc.setAttribute("content", product.blurb);

  document.getElementById("main").innerHTML = `<div class="wrap page-pad">
    <nav class="crumbs" aria-label="Breadcrumb">
      <a href="/">Home</a>${icon("chevron-right", "icon-3")}<a href="/#products">Vegetables</a>${icon("chevron-right", "icon-3")}<span>${escapeHtml(name)}</span>
    </nav>
    <section class="split-2">
      <div>
        <div class="gallery-main">
          <img src="${escapeHtml(gallery[img])}" alt="${escapeHtml(product.name)}" width="1024" height="1024">
          <span class="gallery-tag">${icon("sprout", "icon-3")} ${escapeHtml(product.tag)}</span>
          <span class="gallery-trace">${icon("check-circle-2", "icon-4 icon-fill")} 100% Traceable • ${escapeHtml(product.farm)}</span>
          <button type="button" class="gallery-wish${saved ? " is-saved" : ""}" aria-label="${saved ? "Remove from wishlist" : "Add to wishlist"}" aria-pressed="${saved}" data-wish="${escapeHtml(product.id)}">${icon("heart", saved ? "icon-4 icon-fill" : "icon-4")}</button>
        </div>
        <div class="gallery-thumbs">
          ${gallery.map((src, index) => `<button type="button" aria-label="View image ${index + 1}" data-img="${index}" class="${img === index ? "is-active" : ""}"><img src="${escapeHtml(src)}" alt=""></button>`).join("")}
        </div>
      </div>
      <div class="buy-card">
        <p class="stock-line"><span class="product-card__dot${isProductInStock(product) ? "" : " is-out"}"></span> ${isProductInStock(product) ? "In Stock • Ready for morning dispatch" : "Out of stock"}</p>
        <h1>${escapeHtml(name)}</h1>
       
        <div class="price-band">
          <span class="price-band__now">₹${pack.price}</span>
          ${pack.mrp ? `<span class="price-band__mrp">₹${pack.mrp}</span>` : ""}
          ${off > 0 ? `<span class="price-band__off">${off}% OFF</span>` : ""}
          <span class="price-band__badge">${icon("badge-check", "icon-3")} Best Farm Price</span>
        </div>
        <div class="pack-head"><p>Select Pack Size</p><p class="muted">Standard Farm Packaging</p></div>
        <div class="pack-grid">
          ${packs.map((item, index) => {
            const packOos = item.inStock === false;
            return `<button type="button" data-pack="${index}" aria-pressed="${packIdx === index}"${packOos ? ' disabled aria-disabled="true"' : ""} class="pack-btn${packIdx === index ? " is-active" : ""}${packOos ? " is-oos" : ""}"><span>${escapeHtml(item.label)}</span><span>${packOos ? "Out of stock" : `₹${item.price}`}</span></button>`;
          }).join("")}
        </div>
        ${isProductInStock(product) && pack.inStock !== false ? `
        <div class="qty-row">
          <div>
            <p>Quantity</p>
            <div class="qty-stepper">
              <button type="button" aria-label="Decrease quantity" data-qty="-1">${icon("minus", "icon-3")}</button>
              <span data-testid="qty">${qty}</span>
              <button type="button" aria-label="Increase quantity" data-qty="1">${icon("plus", "icon-3")}</button>
            </div>
          </div>
          <div class="qty-total"><p>Total Amount</p><p>Total: ₹${pack.price * qty}</p></div>
        </div>
        <div class="buy-actions">
          <button type="button" data-add="${escapeHtml(cartKey)}">${icon("shopping-bag", "icon-4")} ${cart[cartKey] ? `Added (${cart[cartKey]})` : "Add to Cart"}</button>
          <button type="button" data-buy="${escapeHtml(cartKey)}">${icon("zap", "icon-4")} Buy Now</button>
        </div>` : `
        <p class="product-oos-note" data-testid="product-oos-note">Currently unavailable. Check back soon.</p>
        <div class="buy-actions buy-actions--oos">
          <button type="button" disabled aria-disabled="true" class="btn-oos" data-testid="product-oos-btn">Out of stock</button>
        </div>`}
        <div class="dispatch-note"><span class="dispatch-note__icon">${icon("truck", "icon-4")}</span><p>Fresh vegetables delivered to your doorstep.</p><span>Morning Slot 7 AM</span></div>
         ${descriptionHtml ? `<div class="product-desc">
          <div id="product-description-text" class="product-desc__body${descExpanded ? " is-expanded" : " is-clamped"}" data-testid="product-description">${descriptionHtml}</div>
          <button type="button" class="product-desc__toggle" data-desc-toggle data-testid="product-description-toggle" aria-expanded="${descExpanded ? "true" : "false"}" aria-controls="product-description-text" hidden>${descExpanded ? "Show less" : "Read more"}</button>
        </div>` : ""}
      </div>
    </section>
    <section class="section-block">
      <p class="eyebrow">01 / Our standard</p>
      <h2>Quality You Can Trust</h2>
      ${agronomistHtml()}
      <div class="quad-grid">${standards.map((item) => `<article class="plain-card"><span data-icon="${item.icon}" data-icon-class="icon-5"></span><h3>${item.title}</h3><p class="muted">${item.desc}</p></article>`).join("")}</div>
    </section>
    <section class="plain-card detail-tabs">
      <div class="line-tabs" role="tablist">${tabs.map(([id, label]) => `<button type="button" role="tab" id="tab-${id}" aria-controls="panel-${id}" aria-selected="${tab === id}" data-tab="${id}">${label}</button>`).join("")}</div>
      <div role="tabpanel" id="panel-${tab}" aria-labelledby="tab-${tab}" class="tab-panel">${tab === "love" ? productHighlightsHtml(highlights) : panel.map(checks).join("")}${tab === "use" ? recipesHtml(product.recipes) : ""}${tab === "details" ? nutritionHtml(product.nutrition) : ""}</div>
    </section>
    ${related.length > 0 ? `<section class="section-block" data-testid="related-products">
      <div class="section-head"><div><p class="eyebrow">02 / Fresh pairings</p><h2>You May Also Like</h2></div><a href="/#products">View All ${icon("arrow-right", "icon-4")}</a></div>
      <div class="related-grid">${related.map((item) => relatedCard(item, cart)).join("")}</div>
    </section>` : ""}
  </div>
  ${recipe ? recipeDialog(recipe) : ""}`;
  fillIcons(document.getElementById("main"));
  window.requestAnimationFrame(syncDescriptionOverflow);
  if (recipe) {
    document.body.style.overflow = "hidden";
    bindLayer(document.getElementById("recipe-dialog")).open();
  } else {
    document.body.style.overflow = "";
  }
}

function productHighlightsHtml(highlights) {
  if (!Array.isArray(highlights) || highlights.length === 0) return "";
  const list = highlights.slice(0, 6);
  const items = list.map((item) => {
    const desc = item.description || item.body || "";
    const iconHtml = item.icon_url
      ? `<img src="${escapeHtml(item.icon_url)}" alt="" width="20" height="20" loading="lazy" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex';"><span class="product-highlights__fallback" style="display:none">${icon("leaf", "icon-4")}</span>`
      : `<span class="product-highlights__fallback">${icon("leaf", "icon-4")}</span>`;
    return `<article class="product-highlights__item">
      <span class="product-highlights__icon" aria-hidden="true">${iconHtml}</span>
      <div class="product-highlights__copy">
        <p class="product-highlights__title">${escapeHtml(item.title || "")}</p>
        ${desc ? `<p class="product-highlights__desc">${escapeHtml(desc)}</p>` : ""}
      </div>
    </article>`;
  }).join("");

  return `<section class="product-highlights" aria-label="Product highlights" data-testid="product-highlights">
    ${items}
  </section>`;
}

/**
 * Agronomist card. The server only sends `product.agronomist` for an approved, current,
 * product-level verification by an active agronomist (Phase 9); otherwise nothing is rendered.
 */
function agronomistHtml() {
  const agronomist = product.agronomist;
  if (!agronomist || !agronomist.name) return "";

  const photo = agronomist.photo
    ? `<div class="agronomist__photo"><img src="${escapeHtml(agronomist.photo)}" alt="${escapeHtml(agronomist.name)}" width="160" height="160" data-testid="agronomist-photo"><span class="agronomist__badge" aria-hidden="true">${icon("shield-check", "icon-5")}</span></div>`
    : "";
  const verifiedOn = agronomist.verifiedOn ? ` • ${escapeHtml(agronomist.verifiedOn)}` : "";

  return `<section class="agronomist" aria-labelledby="agronomist-heading" data-testid="agronomist-section">
    ${photo}
    <div class="agronomist__body">
      <p class="eyebrow">Quality verification</p>
      <h2 id="agronomist-heading">Checked by a Quality Agronomist</h2>
      <p class="agronomist__name" data-testid="agronomist-name">${escapeHtml(agronomist.name)}</p>
      ${agronomist.credentials ? `<p class="muted" data-testid="agronomist-designation">${escapeHtml(agronomist.credentials)}</p>` : ""}
      ${agronomist.qualification ? `<p class="muted" data-testid="agronomist-qualification">${escapeHtml(agronomist.qualification)}</p>` : ""}
      ${agronomist.message ? `<p class="agronomist__msg">${escapeHtml(agronomist.message)}</p>` : ""}
      <div class="agronomist__pills"><span>${icon("shield-check", "icon-3")} Verified by ${escapeHtml(agronomist.name)}${verifiedOn}</span></div>
    </div>
  </section>`;
}

function recipeMediaHtml(recipe, variant = "card") {
  if (!recipe.image) return "";
  const imgCls = variant === "hero" ? "recipe-hero" : "";
  const clsAttr = imgCls ? ` class="${imgCls}"` : "";
  const altAttr = variant === "hero" ? escapeHtml(recipe.name) : "";
  return `<img${clsAttr} src="${escapeHtml(recipe.image)}" alt="${altAttr}" data-image-source="${escapeHtml(recipe.image_source || "recipe")}" loading="lazy" onerror="this.remove();">`;
}

function recipesHtml(recipes) {
  if (!recipes || recipes.length === 0) {
    return `<div class="coming" data-testid="recipes-empty">Recipes for this product are coming soon.</div>`;
  }
  return `<div data-testid="recipes-section" class="recipe-block">
    <h3>Recipes with ${escapeHtml(product.name)}</h3>
    <p class="muted">Simple farm-to-table ideas using ${escapeHtml(product.name)}.</p>
    <div class="recipe-grid">${recipes.map((recipe) => {
      const meta = [];
      if (recipe.prepMinutes !== undefined && recipe.prepMinutes !== null) {
        meta.push(`<span>${icon("clock", "icon-3")} Prep ${formatRecipeTime(recipe.prepMinutes)}</span>`);
      }
      if (recipe.cookMinutes !== undefined && recipe.cookMinutes !== null) {
        meta.push(`<span>${icon("flame", "icon-3")} Cook ${formatRecipeTime(recipe.cookMinutes)}</span>`);
      }
      if (recipe.servings) {
        meta.push(`<span>${icon("users", "icon-3")} Serves ${escapeHtml(String(recipe.servings))}</span>`);
      }
      if (recipe.difficulty) {
        meta.push(`<span class="recipe-card__level">${escapeHtml(recipe.difficulty)}</span>`);
      }
      return `<button type="button" class="recipe-card" data-recipe="${escapeHtml(recipe.id)}" data-testid="recipe-card-${escapeHtml(recipe.id)}">${recipeMediaHtml(recipe, "card")}<span class="recipe-card__body"><span class="recipe-card__name">${escapeHtml(recipe.name)}</span>${recipe.description ? `<span class="recipe-card__desc">${escapeHtml(recipe.description)}</span>` : ""}<span class="recipe-card__meta">${meta.join("")}</span></span></button>`;
    }).join("")}</div>
  </div>`;
}

function nutritionHtml(nutrition) {
  if (!nutrition) return `<div class="coming" data-testid="nutrition-unavailable">Nutrition information coming soon.</div>`;
  const rows = Array.isArray(nutrition.items) && nutrition.items.length > 0
    ? nutrition.items
    : nutritionRows(nutrition);
  if (!rows.length) return `<div class="coming" data-testid="nutrition-unavailable">Nutrition information coming soon.</div>`;
  return `<div data-testid="nutrition-section" class="nutrition-block">
    <h3>Nutrition Information</h3>
    <p class="muted">${escapeHtml(nutrition.basis)}</p>
    ${nutrition.isDemo ? `<p class="demo-note">${icon("info", "icon-4")} Demo placeholder values for layout — not verified lab nutrition facts.</p>` : ""}
    <div class="nutrition-table"><table><thead><tr><th>Nutrient</th><th>Amount</th></tr></thead><tbody>${rows.map((row) => `<tr><td>${escapeHtml(row.label)}</td><td>${escapeHtml(row.value)}</td></tr>`).join("")}</tbody></table></div>
  </div>`;
}

function relatedCard(item, cart) {
  const saved = isInWishlist(item.id);
  const qtyInCart = cart[item.name] ?? 0;
  const itemPacks = packsFor(item);
  const itemPack = itemPacks[defaultPackIndex(itemPacks)] ?? itemPacks[0];
  const unitLabel = itemPack?.label || item.unit;
  const action = renderProductAction(item.name, qtyInCart, isProductInStock(item), "Add", "data-add");
  return `<article class="related-card">
    <div class="related-card__media"><a href="/product?id=${encodeURIComponent(item.id)}"><img src="${escapeHtml(item.img)}" alt="${escapeHtml(item.name)}"></a><span>${escapeHtml(item.tag)}</span><button type="button" aria-label="${saved ? "Remove from wishlist" : "Add to wishlist"}" aria-pressed="${saved}" data-wish="${escapeHtml(item.id)}">${icon("heart", saved ? "icon-4 icon-fill" : "icon-4")}</button></div>
    <div class="related-card__body"><p class="stock-line"><span class="product-card__dot"></span> In Stock</p><h3><a href="/product?id=${encodeURIComponent(item.id)}">${escapeHtml(item.name)}</a></h3><p class="muted">${escapeHtml(item.meta)}</p>
    <div class="related-card__buy"><div><b>₹${item.price}</b><span class="muted"> · ${escapeHtml(unitLabel)}</span>${item.mrp ? `<span class="muted strike related-card__mrp">₹${item.mrp}</span>` : ""}</div>${action}</div></div>
  </article>`;
}

function recipeDialog(recipe) {
  const chips = [];
  if (recipe.prepMinutes !== undefined && recipe.prepMinutes !== null) {
    chips.push(`<span>${icon("clock", "icon-3")} Prep ${escapeHtml(formatRecipeTime(recipe.prepMinutes))}</span>`);
  }
  if (recipe.cookMinutes !== undefined && recipe.cookMinutes !== null && recipe.cookMinutes > 0) {
    chips.push(`<span>${icon("flame", "icon-3")} Cook ${escapeHtml(formatRecipeTime(recipe.cookMinutes))}</span>`);
  }
  if (recipe.servings) {
    chips.push(`<span>${icon("users", "icon-3")} Serves ${escapeHtml(String(recipe.servings))}</span>`);
  }
  if (recipe.difficulty) {
    chips.push(`<span class="recipe-modal__level">${escapeHtml(recipe.difficulty)}</span>`);
  }
  const ingredientsHtml = (recipe.ingredients || []).map((item) => {
    if (typeof item === "string") return `<li>${icon("check", "icon-3")}<span>${escapeHtml(item)}</span></li>`;
    const qty = item.quantity ? `<b>${escapeHtml(item.quantity)}</b> ` : "";
    return `<li>${icon("check", "icon-3")}<span>${qty}${escapeHtml(item.item || "")}</span></li>`;
  }).join("");
  const media = recipeMediaHtml(recipe, "hero");
  return `<div class="dialog dialog--recipe" id="recipe-dialog">
    <button type="button" class="dialog__overlay" data-close aria-label="Close recipe"></button>
    <div class="dialog__panel dialog__panel--wide recipe-modal__panel${media ? " recipe-modal__panel--has-media" : ""}" role="dialog" aria-modal="true" aria-labelledby="recipe-title">
      <span class="recipe-modal__handle" aria-hidden="true"></span>
      <button type="button" class="recipe-modal__close" data-close aria-label="Close">${icon("x", "icon-4")}</button>
      <div class="recipe-modal__scroll">
        ${media ? `<div class="recipe-modal__hero">${media}</div>` : ""}
        <div class="recipe-modal__content">
          <h2 class="dialog__title" id="recipe-title">${escapeHtml(recipe.name)}</h2>
          ${recipe.description ? `<p class="dialog__desc">${escapeHtml(recipe.description)}</p>` : ""}
          ${chips.length ? `<div class="recipe-modal__chips">${chips.join("")}</div>` : ""}
          ${ingredientsHtml ? `<section class="recipe-modal__section"><h3>Ingredients</h3><ul class="recipe-modal__ingredients">${ingredientsHtml}</ul></section>` : ""}
          ${(recipe.steps || []).length ? `<section class="recipe-modal__section"><h3>Method</h3><ol class="recipe-modal__steps">${recipe.steps.map((step, i) => `<li><span class="recipe-modal__step-num" aria-hidden="true">${i + 1}</span><span>${escapeHtml(step)}</span></li>`).join("")}</ol></section>` : ""}
        </div>
      </div>
    </div>
  </div>`;
}

function init() {
  if (!product) {
    document.getElementById("site-header")?.remove();
    document.getElementById("site-footer")?.remove();
    renderNotFound();
    return;
  }
  mountChrome({ home: false });
  const packs = packsFor(product);
  packIdx = defaultPackIndex(packs);
  const initialTabs = visibleTabs(product);
  tab = initialTabs[0]?.[0] || "use";
  render();
  window.addEventListener("resize", syncDescriptionOverflow, { passive: true });
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(syncDescriptionOverflow);
  }
  document.getElementById("main").addEventListener("click", (event) => {
    const descToggle = event.target.closest("[data-desc-toggle]");
    if (descToggle) {
      descExpanded = !descExpanded;
      const box = document.getElementById("product-description-text");
      if (box) {
        box.classList.toggle("is-expanded", descExpanded);
        box.classList.toggle("is-clamped", !descExpanded);
        if (!descExpanded) {
          const rect = box.getBoundingClientRect();
          if (rect.top < 0) {
            const reduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            box.scrollIntoView({ block: "nearest", behavior: reduced ? "auto" : "smooth" });
          }
        }
      }
      descToggle.setAttribute("aria-expanded", descExpanded ? "true" : "false");
      descToggle.textContent = descExpanded ? "Show less" : "Read more";
      return;
    }
    const wish = event.target.closest("[data-wish]");
    const image = event.target.closest("[data-img]");
    const pack = event.target.closest("[data-pack]");
    const step = event.target.closest("[data-qty]");
    const add = event.target.closest("[data-add], [data-buy], [data-add-name]");
    const nextTab = event.target.closest("[data-tab]");
    const recipe = event.target.closest("[data-recipe]");
    const close = event.target.closest("[data-close]");
    if (wish) {
      void toggleWishlist(wish.dataset.wish).then(() => render());
      return;
    }
    if (image) img = Number(image.dataset.img);
    if (pack) packIdx = Number(pack.dataset.pack);
    if (step) qty = Math.max(1, qty + Number(step.dataset.qty));
    if (add) {
      const key = add.dataset.add || add.dataset.buy || add.dataset.addName;
      const delta = add.dataset.buy ? qty : Number(add.dataset.delta || 1);
      addToCart(key, add.dataset.add && !add.dataset.delta ? qty : delta);
    }
    if (nextTab) tab = nextTab.dataset.tab;
    if (recipe) {
      recipeId = recipe.dataset.recipe;
      render();
      return;
    }
    if (close) {
      const returnTo = recipeId;
      recipeId = null;
      render();
      if (returnTo) {
        document.querySelector(`[data-recipe="${CSS.escape(returnTo)}"]`)?.focus();
      }
      return;
    }
    if (image || pack || step || add || nextTab) render();
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && recipeId) {
      const returnTo = recipeId;
      recipeId = null;
      render();
      document.querySelector(`[data-recipe="${CSS.escape(returnTo)}"]`)?.focus();
    }
  });
  subscribeStore(render);
}

init();
