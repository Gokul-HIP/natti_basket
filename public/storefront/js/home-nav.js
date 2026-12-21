/** Homepage header chips and the sections they scroll to. Same mapping as the React site. */

export const HOME_NAV = [
  { name: "Home", hash: "", sectionId: "home" },
  { name: "Latest Blog", hash: "", sectionId: "", href: "/blog", feature: "blog" },
  { name: "Vegetables", hash: "products", sectionId: "products" },
  { name: "Leafy Greens", hash: "leafy", sectionId: "products" },
  { name: "Seasonal", hash: "seasonal", sectionId: "seasonal" },
  { name: "Offers", hash: "baskets", sectionId: "baskets" },
];

export function categoryFromHash(hash) {
  const clean = String(hash || "").replace(/^#/, "");
  const match = HOME_NAV.find((item) => item.hash === clean);
  return match ? match.name : "Home";
}

export function categoryFromSectionId(sectionId, hash) {
  if (sectionId === "products") {
    return categoryFromHash(hash) === "Leafy Greens" ? "Leafy Greens" : "Vegetables";
  }
  const match = HOME_NAV.find((item) => item.sectionId === sectionId && item.hash !== "leafy");
  return match ? match.name : "Home";
}
