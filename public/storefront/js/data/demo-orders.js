/**
 * DEMO ORDERS. There is no orders backend. These eight records match the React catalogue.
 * Items without a productId are not sold today and are skipped when reordering.
 */

const home = {
  recipient: "Ananya Rao",
  address: "Flat 402, Banyan Grove, Shantahala Nagar",
  pin: "560001",
};
const fees = { slotFee: 0, bagDeposit: 0 };

export const demoOrders = [
  {
    id: "NB-84920",
    placedDate: "2025-05-14",
    placedTime: "06:15",
    status: "active",
    presentation: "active",
    items: [
      { productId: "tomato", name: "Naati Tomato", pack: "1kg", quantityLabel: "1 kg", price: 40, origin: "Mandya Origin" },
      { productId: "spinach", name: "Organic Palak", pack: "2 bunches", quantityLabel: "2 bunches", price: 40, origin: "Ramanagara" },
      { productId: "potato", name: "Baby Potatoes", pack: "1kg", quantityLabel: "1 kg", price: 35, origin: "Hassan Red Soil" },
      { productId: "carrot", name: "Ooty Carrot", pack: "500g", quantityLabel: "500 g", price: 30, origin: "Nilgiri Highlands" },
    ],
    delivery: { ...home, estimatedTime: "08:30" },
    payment: { method: "UPI (Google Pay)", subtotal: 290, farmDiscount: 25, ...fees, total: 265 },
    tracking: [
      { id: "placed", label: "Placed", time: "06:15", state: "done" },
      { id: "harvest-confirmed", label: "Harvest Confirmed", time: "06:45", state: "done" },
      { id: "mandi-hub", label: "Mandi Hub", time: "07:15", state: "done" },
      { id: "on-the-way", label: "On the Way", time: "08:30", state: "current" },
    ],
  },
  {
    id: "NB-79214",
    placedDate: "2025-05-11",
    placedTime: "05:40",
    status: "delivered",
    presentation: "compact",
    rating: 5,
    items: [
      { productId: "brinjal", name: "Kolar Purple Brinjal", pack: "1kg", quantityLabel: "1 kg", price: 40 },
      { productId: "drumstick", name: "Mandya Drumstick", pack: "1kg", quantityLabel: "1 kg", price: 60 },
      { name: "Ridge Gourd (Hirekayi)", quantityLabel: "500 g", price: 30 },
    ],
    delivery: {
      ...home,
      deliveredDate: "2025-05-11",
      deliveredTime: "07:45",
      deliveredNote: "Delivered to Doorstep by Partner Basavaraj (Green Fleet #04)",
    },
    payment: { method: "Cash on Delivery", subtotal: 200, farmDiscount: 15, ...fees, total: 185 },
  },
  {
    id: "NB-74092",
    placedDate: "2025-05-08",
    placedTime: "06:00",
    status: "delivered",
    presentation: "breakdown",
    items: [
      { productId: "tomato", name: "Naati Heirloom Tomatoes", pack: "1kg", quantityLabel: "1 kg", price: 68, mrp: 80, batch: "RN-284", harvestNote: "Harvested 04:30 AM" },
      { productId: "spinach", name: "Organic Palak (Spinach)", pack: "2 bunches", quantityLabel: "2 bunches", price: 70, mrp: 85, batch: "KL-119", harvestNote: "Chemical Free" },
      { productId: "potato", name: "Hassan Baby Potatoes", pack: "500g", quantityLabel: "500 g", price: 42, mrp: 50, batch: "HS-882", harvestNote: "Farm Cured" },
      { name: "Naati Coriander & Curry Leaves Bundle", quantityLabel: "1 set", price: 0, mrp: 25, harvestNote: "Complementary Farm Bonus", complimentary: true },
    ],
    delivery: { ...home, deliveredDate: "2025-05-08", deliveredTime: "07:15", sourcedFrom: "Ramanagara & Kolar Farms" },
    payment: { method: "UPI", subtotal: 240, farmDiscount: 25, ...fees, total: 215, reference: "Paid via UPI (ID: ...9201@okhdfcbank)" },
  },
  {
    id: "NB-71866",
    placedDate: "2025-05-05",
    placedTime: "05:55",
    status: "delivered",
    presentation: "compact",
    rating: 4,
    items: [
      { productId: "tomato", name: "Fresh Tomato", pack: "1kg", quantityLabel: "1 kg", price: 40 },
      { productId: "onion", name: "Onion", pack: "1kg", quantityLabel: "1 kg", price: 45 },
      { productId: "potato", name: "Potato", pack: "1kg", quantityLabel: "1 kg", price: 35 },
    ],
    delivery: { ...home, deliveredDate: "2025-05-05", deliveredTime: "07:30", deliveredNote: "Delivered to Doorstep by Partner Manjunath (Green Fleet #02)" },
    payment: { method: "UPI (PhonePe)", subtotal: 120, farmDiscount: 15, ...fees, total: 105 },
  },
  {
    id: "NB-68531",
    placedDate: "2025-05-02",
    placedTime: "06:10",
    status: "delivered",
    presentation: "compact",
    items: [
      { productId: "beans", name: "Beans", pack: "500g", quantityLabel: "500 g", price: 39 },
      { productId: "carrot", name: "Carrot", pack: "1kg", quantityLabel: "1 kg", price: 60 },
      { productId: "spinach", name: "Spinach", pack: "1 bunch", quantityLabel: "1 bunch", price: 20 },
    ],
    delivery: { ...home, deliveredDate: "2025-05-02", deliveredTime: "08:00", deliveredNote: "Delivered to Doorstep by Partner Basavaraj (Green Fleet #04)" },
    payment: { method: "UPI (Google Pay)", subtotal: 119, farmDiscount: 15, ...fees, total: 104 },
  },
  {
    id: "NB-70355",
    placedDate: "2025-04-30",
    placedTime: "06:30",
    status: "cancelled",
    presentation: "compact",
    items: [
      { productId: "spinach", name: "Spinach", pack: "3 bunches", quantityLabel: "3 bunches", price: 56 },
      { productId: "beans", name: "Beans", pack: "1kg", quantityLabel: "1 kg", price: 70 },
    ],
    delivery: { ...home },
    payment: { method: "UPI (Google Pay)", subtotal: 126, farmDiscount: 15, ...fees, total: 111 },
    cancelledDate: "2025-04-30",
    cancelledTime: "06:42",
    cancelNote: "Cancelled by you before harvest confirmation. Refund of ₹111 sent to your UPI account.",
  },
  {
    id: "NB-65207",
    placedDate: "2025-04-28",
    placedTime: "06:20",
    status: "delivered",
    presentation: "compact",
    rating: 5,
    items: [
      { productId: "cucumber", name: "Cucumber", pack: "1kg", quantityLabel: "1 kg", price: 35 },
      { productId: "ladies-finger", name: "Ladies Finger", pack: "500g", quantityLabel: "500 g", price: 28 },
      { productId: "brinjal", name: "Brinjal", pack: "500g", quantityLabel: "500 g", price: 22 },
    ],
    delivery: { ...home, deliveredDate: "2025-04-28", deliveredTime: "07:50", deliveredNote: "Delivered to Doorstep by Partner Manjunath (Green Fleet #02)" },
    payment: { method: "Cash on Delivery", subtotal: 85, farmDiscount: 15, ...fees, total: 70 },
  },
  {
    id: "NB-61942",
    placedDate: "2025-04-24",
    placedTime: "05:45",
    status: "delivered",
    presentation: "compact",
    items: [
      { productId: "drumstick", name: "Drumstick", pack: "1kg", quantityLabel: "1 kg", price: 60 },
      { productId: "onion", name: "Onion", pack: "2kg", quantityLabel: "2 kg", price: 86 },
      { productId: "potato", name: "Potato", pack: "1kg", quantityLabel: "1 kg", price: 35 },
    ],
    delivery: { ...home, deliveredDate: "2025-04-24", deliveredTime: "07:25", deliveredNote: "Delivered to Doorstep by Partner Basavaraj (Green Fleet #04)" },
    payment: { method: "UPI (Google Pay)", subtotal: 181, farmDiscount: 15, ...fees, total: 166 },
  },
];
