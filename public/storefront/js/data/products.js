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

export function productsFromCatalogue() {
  const payload = readCataloguePayload();
  return Array.isArray(payload.products) ? payload.products : [];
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
