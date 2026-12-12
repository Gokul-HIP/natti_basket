/**
 * Demo catalogue copied from the React site.
 * Photos are the files shipped with the React app. Several products share a photo there.
 * Farm notes, recipes, and nutrition are attached from product-content.js.
 */

import { contentById } from "./product-content.js";

const img = {
  tomato: "/storefront/assets/images/tomato.jpg",
  potato: "/storefront/assets/images/potato.jpg",
  onion: "/storefront/assets/images/onion.jpg",
  carrot: "/storefront/assets/images/carrot.jpg",
  beans: "/storefront/assets/images/greens-beans.jpg",
  spinach: "/storefront/assets/images/spinach.jpg",
  hero: "/storefront/assets/images/hero-basket.jpg",
  seasonal: "/storefront/assets/images/seasonal.jpg",
};

export const products = [
  {
    id: "tomato",
    name: "Fresh Tomato",
    meta: "Naati Desi • 1 kg",
    price: 40,
    unit: "kg",
    tag: "Harvested Today",
    img: img.tomato,
    group: ["naati", "under50"],
  },
  {
    id: "potato",
    name: "Potato",
    meta: "Hassan Farm • 1 kg",
    price: 35,
    unit: "kg",
    tag: "Farm Fresh",
    img: img.potato,
    group: ["under50"],
  },
  {
    id: "onion",
    name: "Onion",
    meta: "Nashik Red • 1 kg",
    price: 45,
    mrp: 50,
    unit: "kg",
    tag: "10% Off",
    img: img.onion,
    group: ["under50"],
  },
  {
    id: "carrot",
    name: "Carrot",
    meta: "Ooty Sweet • 1 kg",
    price: 60,
    mrp: 72,
    unit: "kg",
    tag: "Harvested Today",
    img: img.carrot,
    group: [],
  },
  {
    id: "beans",
    name: "Beans",
    meta: "Chikkaballapur • 1 kg",
    price: 70,
    unit: "kg",
    tag: "Crisp & Tender",
    img: img.beans,
    group: [],
  },
  {
    id: "brinjal",
    name: "Brinjal",
    meta: "Kolar Purple • 1 kg",
    price: 40,
    mrp: 48,
    unit: "kg",
    tag: "Naati Variety",
    img: img.spinach,
    group: ["naati", "under50"],
  },
  {
    id: "cucumber",
    name: "Cucumber",
    meta: "Desi Green • 1 kg",
    price: 35,
    unit: "kg",
    tag: "Farm Fresh",
    img: img.spinach,
    group: ["under50"],
  },
  {
    id: "ladies-finger",
    name: "Ladies Finger",
    meta: "Tender Bhindi • 1 kg",
    price: 50,
    mrp: 60,
    unit: "kg",
    tag: "Harvested Today",
    img: img.beans,
    group: [],
  },
  {
    id: "spinach",
    name: "Spinach",
    meta: "Organic Palak • 1 bunch",
    price: 20,
    unit: "bunch",
    tag: "Picked at Dawn",
    img: img.spinach,
    group: ["naati", "under50", "leafy"],
  },
  {
    id: "drumstick",
    name: "Drumstick",
    meta: "Mandya Moringa • 1 kg",
    price: 60,
    mrp: 70,
    unit: "kg",
    tag: "Naati Variety",
    img: img.beans,
    group: ["naati"],
  },
];

for (const product of products) {
  Object.assign(product, contentById[product.id] || { farm: "", blurb: "" });
}

export function getProduct(id) {
  return products.find((product) => product.id === id) || null;
}

/** Pack sizes on the details page. 1 unit is the listed price. Factors match the React site. */
export function packsFor(product) {
  const at = (factor) => ({
    price: Math.round(product.price * factor),
    mrp: product.mrp ? Math.round(product.mrp * factor) : undefined,
  });
  if (product.unit === "kg") {
    return [
      { label: "250g", ...at(0.3) },
      { label: "500g", ...at(0.55) },
      { label: "1kg", ...at(1) },
      { label: "2kg", ...at(1.9) },
    ];
  }
  return [
    { label: "1 bunch", ...at(1) },
    { label: "2 bunches", ...at(1.9) },
    { label: "3 bunches", ...at(2.8) },
  ];
}

export function escapeHtml(value) {
  return String(value)
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
}
