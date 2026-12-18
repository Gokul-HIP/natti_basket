/**
 * Catalogue helpers. Product rows come from server JSON (#naati-catalogue-data),
 * not this file. Packs are only invented when the payload omits them (legacy demo).
 */

function readCataloguePayload() {
  const node = document.getElementById("naati-catalogue-data");
  if (!node) return { products: [], product: null, notFound: false, meta: {} };
  try {
    return JSON.parse(node.textContent || "{}");
  } catch {
    return { products: [], product: null, notFound: false, meta: {} };
  }
}

export function cataloguePayload() {
  return readCataloguePayload();
}

/**
 * Every product the page knows about. Listing pages send `products`; the product detail page
 * sends the viewed `product` plus server-chosen `related` cards. Cart keys resolve against all
 * of them, otherwise adding from a detail page cannot find its product/package ids.
 */
export function productsFromCatalogue() {
  const payload = readCataloguePayload();
  const known = [];
  const seen = new Set();
  const push = (item) => {
    if (!item || typeof item !== "object") return;
    const key = item.productId ?? item.id;
    if (seen.has(key)) return;
    seen.add(key);
    known.push(item);
  };

  if (Array.isArray(payload.products)) payload.products.forEach(push);
  push(payload.product);
  if (Array.isArray(payload.related)) payload.related.forEach(push);
  return known;
}

/** Server-selected recommendations for the product detail page. */
export function relatedFromCatalogue() {
  const payload = readCataloguePayload();
  return Array.isArray(payload.related) ? payload.related : [];
}

/** @deprecated Demo array removed — use productsFromCatalogue(). */
export const products = [];

export function getProduct(id) {
  const payload = readCataloguePayload();
  if (payload.product && (payload.product.id === id || payload.product.slug === id)) {
    return payload.product;
  }
  return productsFromCatalogue().find((product) => product.id === id || product.slug === id) || null;
}

/**
 * Prefer server-provided packs (canonical unit). Fall back only when missing.
 */
export function packsFor(product) {
  if (Array.isArray(product.packs) && product.packs.length > 0) {
    return product.packs;
  }
  return [
    {
      label: product.unitLabel || product.unit || "1 unit",
      price: product.price,
      mrp: product.mrp,
    },
  ];
}

export function escapeHtml(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}
