/**
 * Storefront URL helpers.
 * Keep in sync with named routes in routes/web.php (storefront.*).
 * Do not embed Blade in this file — use plain paths so ES modules stay static.
 */

export const paths = {
  home: '/',
  homeHash(hash = '') {
    const clean = String(hash).replace(/^#/, '');

    return clean ? `/#${clean}` : '/';
  },
  product(id) {
    if (id == null || id === '') {
      return '/product';
    }

    return `/product?id=${encodeURIComponent(id)}`;
  },
  cart: '/cart',
  checkout: '/checkout',
  orderConfirmation(id) {
    if (id == null || id === '') {
      return '/order-confirmation';
    }

    return `/order-confirmation?id=${encodeURIComponent(id)}`;
  },
  wishlist: '/wishlist',
  address: '/address',
  addressQuery(params = {}) {
    const query = new URLSearchParams(params).toString();

    return query ? `/address?${query}` : '/address';
  },
  profile: '/profile',
  orders: '/orders',
  wallet: '/wallet',
  referral: '/referral',
  login: '/storefront/login',
  register: '/register',
  registerWithRef(ref) {
    return `/register?ref=${encodeURIComponent(ref)}`;
  },
  notFound: '/storefront/404',
  error: '/storefront/error',
};

/**
 * @param {string} relative Path under public/storefront/assets (accepts legacy "assets/..." prefixes).
 */
export function assetUrl(relative) {
  const cleaned = String(relative)
    .replace(/^\/+/, '')
    .replace(/^assets\//, '');

  return `/storefront/assets/${cleaned}`;
}
