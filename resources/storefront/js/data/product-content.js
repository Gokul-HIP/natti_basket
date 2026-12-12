/**
 * Farm notes, recipes, and demo nutrition for the product details page.
 * Nutrition values are illustrative placeholders, not lab results.
 * Recipe photos are the same files the React catalogue uses.
 */

const img = {
  tomato: "/storefront/assets/images/tomato.jpg",
  potato: "/storefront/assets/images/potato.jpg",
  carrot: "/storefront/assets/images/carrot.jpg",
  beans: "/storefront/assets/images/greens-beans.jpg",
  spinach: "/storefront/assets/images/spinach.jpg",
};

function nutrition(partial) {
  return {
    isDemo: true,
    basis: partial.basis ?? "per 100 g (demo estimate)",
    ...partial,
  };
}

export const AGRONOMIST = {
  photo: "/storefront/assets/agronomist/agronomist.jpg",
  photoAlt: "Quality agronomist",
  name: "Dr. Ananya Rao",
  designation: "Agricultural Quality Specialist",
  qualification: "M.Sc. in Agricultural Science",
  message:
    "Every batch of fresh produce is carefully inspected for freshness, appearance, cleanliness and overall quality before dispatch. Our focus is to ensure that customers receive carefully selected, high-quality farm produce.",
  verificationLabel: "Verified by Dr. Ananya Rao",
  isPlaceholder: true,
};

export const contentById = {
  tomato: {
    farm: "Mandya Farms",
    blurb:
      "Naturally ripened, farm-fresh desi tomatoes sourced directly from local Karnataka farmers.",
    recipes: [
      {
        id: "tomato-rasam",
        name: "Classic Tomato Rasam",
        description: "A comforting South Indian rasam with ripe naati tomatoes and pepper.",
        image: img.tomato,
        prepMinutes: 10,
        cookMinutes: 20,
        difficulty: "Easy",
        servings: 4,
        ingredients: [
          { item: "Fresh tomatoes", quantity: "3 medium" },
          { item: "Tamarind", quantity: "small lemon-sized ball" },
          { item: "Rasam powder", quantity: "2 tsp" },
          { item: "Mustard & curry leaves", quantity: "for tempering" },
        ],
        steps: [
          "Boil chopped tomatoes with tamarind water until soft.",
          "Mash lightly, add rasam powder and simmer for 8–10 minutes.",
          "Temper mustard seeds and curry leaves in ghee; pour over the rasam.",
          "Finish with coriander and serve hot with rice.",
        ],
      },
      {
        id: "tomato-salad",
        name: "Cucumber Tomato Salad",
        description: "A quick, refreshing chopped salad for everyday meals.",
        image: img.spinach,
        prepMinutes: 15,
        difficulty: "Easy",
        servings: 2,
        ingredients: [
          { item: "Fresh tomatoes", quantity: "2" },
          { item: "Cucumber", quantity: "1" },
          { item: "Onion", quantity: "½ small" },
          { item: "Lemon juice & salt", quantity: "to taste" },
        ],
        steps: [
          "Dice tomatoes, cucumber and onion into even pieces.",
          "Toss with lemon juice, salt and a pinch of chilli powder.",
          "Serve immediately as a side.",
        ],
      },
    ],
    nutrition: nutrition({
      energyKcal: 18,
      proteinG: 0.9,
      carbohydratesG: 3.9,
      fibreG: 1.2,
      fatG: 0.2,
      saturatedFatG: 0,
      sugarG: 2.6,
      sodiumMg: 5,
    }),
  },
  potato: {
    farm: "Hassan Farms",
    blurb: "Firm, starchy potatoes from Hassan farms, perfect for curries, palya and fries.",
    recipes: [
      {
        id: "potato-palya",
        name: "Hassan Potato Palya",
        description: "A simple dry palya with mustard tempering — ideal with chapati or rice.",
        image: img.potato,
        prepMinutes: 15,
        cookMinutes: 25,
        difficulty: "Easy",
        servings: 3,
        ingredients: [
          { item: "Potatoes", quantity: "4 medium" },
          { item: "Onion", quantity: "1" },
          { item: "Mustard, urad dal, curry leaves", quantity: "for tempering" },
          { item: "Turmeric & chilli powder", quantity: "½ tsp each" },
        ],
        steps: [
          "Boil potatoes until just tender; peel and cube.",
          "Temper mustard, dal and curry leaves; sauté onion.",
          "Add spices and potatoes; toss until coated.",
          "Finish with coriander and serve warm.",
        ],
      },
    ],
    nutrition: nutrition({
      energyKcal: 77,
      proteinG: 2,
      carbohydratesG: 17,
      fibreG: 2.2,
      fatG: 0.1,
      saturatedFatG: 0,
      sugarG: 0.8,
      sodiumMg: 6,
    }),
  },
  onion: {
    farm: "Nashik Farms",
    blurb: "Pungent Nashik red onions with crisp layers and long shelf life.",
    nutrition: nutrition({
      energyKcal: 40,
      proteinG: 1.1,
      carbohydratesG: 9.3,
      fibreG: 1.7,
      fatG: 0.1,
      sugarG: 4.2,
      sodiumMg: 4,
    }),
  },
  carrot: {
    farm: "Ooty Farms",
    blurb: "Sweet, crunchy Ooty carrots harvested in the cool Nilgiri hills.",
    recipes: [
      {
        id: "carrot-halwa",
        name: "Ooty Carrot Halwa",
        description: "A festive sweet made with grated Ooty carrots, milk and ghee.",
        image: img.carrot,
        prepMinutes: 20,
        cookMinutes: 40,
        difficulty: "Medium",
        servings: 6,
        ingredients: [
          { item: "Carrots", quantity: "500 g, grated" },
          { item: "Full-cream milk", quantity: "500 ml" },
          { item: "Sugar", quantity: "100 g" },
          { item: "Ghee & cardamom", quantity: "2 tbsp / ½ tsp" },
        ],
        steps: [
          "Cook grated carrots in milk on medium heat until soft and reduced.",
          "Add sugar and continue stirring until thick.",
          "Finish with ghee, cardamom and optional nuts.",
          "Serve warm or chilled.",
        ],
      },
      {
        id: "carrot-poriyal",
        name: "Carrot Poriyal",
        description: "Lightly tempered carrot stir-fry with coconut.",
        image: img.carrot,
        prepMinutes: 10,
        cookMinutes: 15,
        difficulty: "Easy",
        servings: 3,
        ingredients: [
          { item: "Carrots", quantity: "3, grated" },
          { item: "Grated coconut", quantity: "2 tbsp" },
          { item: "Mustard & curry leaves", quantity: "for tempering" },
        ],
        steps: [
          "Temper mustard and curry leaves in oil.",
          "Add carrots with a pinch of salt and turmeric; cover and steam briefly.",
          "Stir in coconut and serve.",
        ],
      },
    ],
    nutrition: nutrition({
      energyKcal: 41,
      proteinG: 0.9,
      carbohydratesG: 10,
      fibreG: 2.8,
      fatG: 0.2,
      sugarG: 4.7,
      sodiumMg: 69,
    }),
  },
  beans: {
    farm: "Chikkaballapur Farms",
    blurb: "Tender, stringless beans picked young for the best snap.",
    recipes: [
      {
        id: "beans-palya",
        name: "Tender Beans Palya",
        description: "Crisp beans sautéed with coconut — a Karnataka classic.",
        image: img.beans,
        prepMinutes: 15,
        cookMinutes: 15,
        difficulty: "Easy",
        servings: 3,
        ingredients: [
          { item: "Beans", quantity: "250 g, chopped" },
          { item: "Grated coconut", quantity: "3 tbsp" },
          { item: "Mustard, chillies, curry leaves", quantity: "for tempering" },
        ],
        steps: [
          "Temper spices; add beans with a splash of water.",
          "Cook covered until tender-crisp.",
          "Mix in coconut and serve.",
        ],
      },
    ],
    nutrition: nutrition({
      energyKcal: 31,
      proteinG: 1.8,
      carbohydratesG: 7,
      fibreG: 2.7,
      fatG: 0.1,
      sugarG: 1.4,
      sodiumMg: 6,
    }),
  },
  brinjal: {
    farm: "Kolar Farms",
    blurb: "Glossy naati brinjals from Kolar that cook evenly and soak up masala.",
    nutrition: nutrition({
      energyKcal: 25,
      proteinG: 1,
      carbohydratesG: 6,
      fibreG: 3,
      fatG: 0.2,
      sugarG: 3.5,
      sodiumMg: 2,
    }),
  },
  cucumber: {
    farm: "Local Farms",
    blurb: "Cool, juicy desi cucumbers for salads and raita.",
  },
  "ladies-finger": {
    farm: "Local Farms",
    blurb: "Tender bhindi, picked small for a non-slimy, crisp fry.",
    recipes: [
      {
        id: "bhindi-fry",
        name: "Crispy Bhindi Fry",
        description: "Dry-roasted ladies finger with spices — best with roti.",
        image: img.beans,
        prepMinutes: 15,
        cookMinutes: 20,
        difficulty: "Medium",
        servings: 3,
        ingredients: [
          { item: "Ladies finger", quantity: "300 g" },
          { item: "Onion", quantity: "1" },
          { item: "Chilli powder & amchur", quantity: "1 tsp / ½ tsp" },
        ],
        steps: [
          "Pat bhindi dry and slice into even pieces.",
          "Sauté onion, add bhindi and cook uncovered on medium heat.",
          "Season and roast until crisp; serve hot.",
        ],
      },
    ],
  },
  spinach: {
    farm: "Organic Farms",
    blurb: "Organic palak bunches picked at dawn, full of iron and flavour.",
    recipes: [
      {
        id: "palak-dal",
        name: "Palak Dal",
        description: "Comforting toor dal simmered with fresh organic spinach.",
        image: img.spinach,
        prepMinutes: 15,
        cookMinutes: 30,
        difficulty: "Easy",
        servings: 4,
        ingredients: [
          { item: "Spinach", quantity: "1 bunch" },
          { item: "Toor dal", quantity: "1 cup" },
          { item: "Tomato & garlic", quantity: "1 / 3 cloves" },
          { item: "Tempering spices", quantity: "mustard, jeera, chilli" },
        ],
        steps: [
          "Cook dal until soft; mash lightly.",
          "Sauté garlic and tomato; add chopped spinach until wilted.",
          "Combine with dal, simmer, and temper before serving.",
        ],
      },
      {
        id: "palak-paratha",
        name: "Spinach Paratha",
        description: "Whole-wheat flatbreads kneaded with blanched spinach puree.",
        image: img.spinach,
        prepMinutes: 25,
        cookMinutes: 20,
        difficulty: "Medium",
        servings: 4,
        ingredients: [
          { item: "Spinach puree", quantity: "1 cup" },
          { item: "Whole-wheat flour", quantity: "2 cups" },
          { item: "Ajwain & salt", quantity: "to taste" },
        ],
        steps: [
          "Knead flour with spinach puree into a soft dough.",
          "Roll into parathas and cook on a hot tawa with a little ghee.",
          "Serve with curd or pickle.",
        ],
      },
    ],
    nutrition: nutrition({
      basis: "per 100 g raw leaves (demo estimate)",
      energyKcal: 23,
      proteinG: 2.9,
      carbohydratesG: 3.6,
      fibreG: 2.2,
      fatG: 0.4,
      sugarG: 0.4,
      sodiumMg: 79,
    }),
  },
  drumstick: {
    farm: "Mandya Farms",
    blurb: "Fleshy Mandya moringa drumsticks for sambar and saaru.",
    recipes: [
      {
        id: "drumstick-sambar",
        name: "Drumstick Sambar",
        description: "Everyday sambar enriched with fleshy Mandya drumsticks.",
        image: img.beans,
        prepMinutes: 20,
        cookMinutes: 35,
        difficulty: "Medium",
        servings: 5,
        ingredients: [
          { item: "Drumsticks", quantity: "3, cut into pieces" },
          { item: "Toor dal", quantity: "¾ cup" },
          { item: "Sambar powder & tamarind", quantity: "2 tsp / small ball" },
        ],
        steps: [
          "Cook dal and drumsticks until tender.",
          "Add tamarind water and sambar powder; simmer.",
          "Temper and serve with rice or idli.",
        ],
      },
    ],
    nutrition: nutrition({
      energyKcal: 37,
      proteinG: 2.1,
      carbohydratesG: 8.5,
      fibreG: 3.2,
      fatG: 0.2,
      sugarG: 1.1,
      sodiumMg: 42,
    }),
  },
};

export function nutritionRows(info) {
  if (!info) return [];
  const rows = [];
  const add = (label, value, unit) => {
    if (value !== undefined) rows.push({ label, value: `${value} ${unit}` });
  };
  add("Energy", info.energyKcal, "kcal");
  add("Protein", info.proteinG, "g");
  add("Carbohydrates", info.carbohydratesG, "g");
  add("Dietary Fibre", info.fibreG, "g");
  add("Total Fat", info.fatG, "g");
  add("Saturated Fat", info.saturatedFatG, "g");
  add("Sugar", info.sugarG, "g");
  add("Sodium", info.sodiumMg, "mg");
  return rows;
}

export function formatRecipeTime(minutes) {
  if (minutes < 60) return `${minutes} min`;
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return rest === 0 ? `${hours} hr` : `${hours} hr ${rest} min`;
}
