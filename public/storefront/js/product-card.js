import { escapeHtml } from "./data/products.js";
import { icon } from "./icons.js";
import { isProductInStock } from "./wishlist.js";

/**
 * Homepage and wishlist tile. Cart quantity uses the product name, matching the React card.
 * Links point at /product for the details stage. That page is still a shell.
 */
export function renderProductAction(key, qty, inStock = true, addLabel = "Add", attrName = "data-add", extraAttrs = "") {
  if (!inStock) {
    return `<button type="button" disabled class="product-card__stock">Out of Stock</button>`;
  }
  const safeKey = escapeHtml(String(key));
  if (qty > 0) {
    return `<div class="product-card__stepper">
      <button type="button" aria-label="Remove one" ${attrName}="${safeKey}" data-delta="-1">${icon("minus", "icon-3")}</button>
      <span aria-live="polite">${qty}</span>
      <button type="button" aria-label="Add one" ${attrName}="${safeKey}" data-delta="1">${icon("plus", "icon-3")}</button>
    </div>`;
  }
  return `<button type="button" class="product-card__add" ${attrName}="${safeKey}" data-delta="1"${extraAttrs ? ` ${extraAttrs}` : ""}>${escapeHtml(addLabel)}</button>`;
}

export function renderProductCard(product, cart, saved) {
  const qty = cart[product.name] ?? 0;
  const inStock = isProductInStock(product);
  const name = escapeHtml(product.name);
  const href = `/product?id=${encodeURIComponent(product.id)}`;
  const wishLabel = saved ? "Remove from wishlist" : "Add to wishlist";
  const heart = icon("heart", saved ? "icon-4 icon-fill" : "icon-4");
  const action = renderProductAction(product.name, qty, inStock);

  const mrp = product.mrp
    ? `<p class="product-card__mrp">₹${product.mrp}</p>`
    : "";
  const sizesLabel = product.availableSizesLabel
    || (Array.isArray(product.availableSizes) && product.availableSizes.length > 0
      ? `Available: ${product.availableSizes.join(", ")}`
      : "");
  const sizes = sizesLabel
    ? `<p class="product-card__sizes">${escapeHtml(sizesLabel)}</p>`
    : "";

  return `<article class="product-card" data-testid="product-card-${escapeHtml(product.id)}">
    <div class="product-card__media">
      <a href="${href}"><img src="${escapeHtml(product.img)}" alt="${name}" loading="lazy" width="640" height="480"></a>
      <span class="product-card__tag">${escapeHtml(product.tag)}</span>
      <button type="button" class="product-card__wish${saved ? " is-saved" : ""}" aria-label="${wishLabel}" aria-pressed="${saved ? "true" : "false"}" data-wish="${escapeHtml(product.id)}">${heart}</button>
    </div>
    <p class="product-card__stock-line"><span class="product-card__dot${inStock ? "" : " is-out"}"></span> ${inStock ? "In Stock" : "Out of Stock"}</p>
    <h3><a href="${href}">${name}</a></h3>
    <p class="product-card__meta">${escapeHtml(product.meta)}</p>
    ${sizes}
    <div class="product-card__row">
      <div>
        <b>₹${product.price}</b><span class="product-card__unit">/${escapeHtml(product.unit)}</span>
        ${mrp}
      </div>
      ${action}
    </div>
  </article>`;
}
