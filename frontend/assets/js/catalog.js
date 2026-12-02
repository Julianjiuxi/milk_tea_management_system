// Shared static catalogue. Only catalogue edits are saved locally; stock is a
// read-only snapshot. Authentication and all stock movements belong to PHP later.
const Catalog = (() => {
  const KEY = "coffeeciaga.catalog.v1";
  const stores = [
    { id: 1, name: "Coffeeciaga · Central Plaza", location: "88 Zhongshan Rd, Zhuhai", avgOrders: 5 },
    { id: 2, name: "Coffeeciaga · Harbor View", location: "12 Coastal Ave, Zhuhai", avgOrders: 5 },
    { id: 3, name: "Coffeeciaga · University Town", location: "9 Jinfeng Rd, Zhuhai", avgOrders: 0 },
  ];
  const categories = ["Milk Tea", "Fruit Tea", "Coffee", "Milkshake", "Ice Cream"];
  const ingredients = [
    { id: "milk", name: "Milk", unit: "L", onHand: 60, capacity: 100, reserve: 40, reorder: 20 },
    { id: "tea", name: "Tea Base", unit: "L", onHand: 30, capacity: 80, reserve: 30, reorder: 15 },
    { id: "pearl", name: "Pearl", unit: "kg", onHand: 12, capacity: 40, reserve: 15, reorder: 8 },
    { id: "sugar", name: "Sugar Syrup", unit: "L", onHand: 22, capacity: 50, reserve: 20, reorder: 10 },
    { id: "coffee", name: "Coffee Bean", unit: "kg", onHand: 8, capacity: 30, reserve: 12, reorder: 6 },
    { id: "taro", name: "Taro Powder", unit: "kg", onHand: 5, capacity: 25, reserve: 10, reorder: 5 },
    { id: "fruit", name: "Fruit Base", unit: "L", onHand: 18, capacity: 45, reserve: 18, reorder: 9 },
    { id: "icecream", name: "Ice Cream Mix", unit: "L", onHand: 26, capacity: 40, reserve: 15, reorder: 8 },
  ];
  const rows = [
    [101, "Milk Tea", "Pearl Milk Tea", 15], [102, "Milk Tea", "Brown Sugar Milk Tea", 18],
    [103, "Milk Tea", "Taro Milk Tea", 17], [201, "Fruit Tea", "Passion Fruit Tea", 16],
    [202, "Fruit Tea", "Grapefruit Oolong", 19], [203, "Fruit Tea", "Lemon Green Tea", 14],
    [301, "Coffee", "Caffe Latte", 22], [302, "Coffee", "Americano", 18],
    [303, "Coffee", "Cappuccino", 23], [401, "Milkshake", "Vanilla Milkshake", 21],
    [402, "Milkshake", "Chocolate Milkshake", 22], [501, "Ice Cream", "Vanilla Cone", 8],
    [502, "Ice Cream", "Matcha Sundae", 12],
  ];
  const recipes = {
    101: [{ ing: "milk", qty: 0.2 }, { ing: "tea", qty: 0.15 }, { ing: "pearl", qty: 0.05 }],
    102: [{ ing: "milk", qty: 0.2 }, { ing: "tea", qty: 0.15 }, { ing: "sugar", qty: 0.03 }],
    103: [{ ing: "milk", qty: 0.2 }, { ing: "tea", qty: 0.15 }, { ing: "taro", qty: 0.03 }],
    201: [{ ing: "tea", qty: 0.3 }, { ing: "fruit", qty: 0.08 }],
    202: [{ ing: "tea", qty: 0.3 }, { ing: "fruit", qty: 0.08 }, { ing: "sugar", qty: 0.02 }],
    203: [{ ing: "tea", qty: 0.3 }, { ing: "sugar", qty: 0.02 }],
    301: [{ ing: "coffee", qty: 0.018 }, { ing: "milk", qty: 0.2 }],
    302: [{ ing: "coffee", qty: 0.018 }],
    303: [{ ing: "coffee", qty: 0.018 }, { ing: "milk", qty: 0.15 }],
    401: [{ ing: "milk", qty: 0.2 }, { ing: "icecream", qty: 0.15 }],
    402: [{ ing: "milk", qty: 0.2 }, { ing: "icecream", qty: 0.15 }, { ing: "sugar", qty: 0.02 }],
    501: [{ ing: "icecream", qty: 0.1 }],
    502: [{ ing: "icecream", qty: 0.15 }, { ing: "sugar", qty: 0.02 }],
  };
  const defaults = {
    version: 1,
    drinks: rows.map(([id, cat, name]) => ({ id, cat, name, description: "" })),
    recipes,
    menus: Object.fromEntries(stores.map(s => [s.id, Object.fromEntries(rows.map(([id, , , price]) =>
      [id, { price, isAvailable: ![103, 303].includes(id) }]))])),
    employees: stores.flatMap((s, i) => [
      { id: i * 4 + 1, storeId: s.id, name: ["Alice Chen", "Ella Liu", "Iris Sun"][i], loginName: `manager${s.id}`, role: "Store Manager", categories: ["Milk Tea", "Fruit Tea"] },
      { id: i * 4 + 2, storeId: s.id, name: ["Bob Lin", "Frank Wang", "Jack He"][i], loginName: `barista${s.id}`, role: "Barista", categories: ["Coffee", "Milk Tea"] },
      { id: i * 4 + 3, storeId: s.id, name: ["Cindy Wu", "Grace Li", "Kelly Hu"][i], loginName: `crew${s.id}a`, role: "Crew", categories: ["Fruit Tea", "Milkshake"] },
      { id: i * 4 + 4, storeId: s.id, name: ["David Zhao", "Henry Xu", "Leo Guo"][i], loginName: `crew${s.id}b`, role: "Crew", categories: ["Ice Cream", "Milkshake"] },
    ]),
  };
  const clone = value => JSON.parse(JSON.stringify(value));
  let state = clone(defaults);
  function refresh() {
    try {
      const saved = JSON.parse(localStorage.getItem(KEY));
      if (saved?.version === 1 && Array.isArray(saved.drinks) && saved.drinks.length &&
          saved.recipes && saved.menus && Array.isArray(saved.employees) &&
          stores.every(s => saved.menus[s.id])) state = saved;
    } catch { /* A blocked or malformed local store falls back to the seed. */ }
  }
  refresh();
  function commit(next) {
    // Do not report success when local saving fails (for example storage full).
    localStorage.setItem(KEY, JSON.stringify(next));
    state = next;
  }
  function resolveStore(params = new URLSearchParams(window.location.search)) {
    return stores.find(s => String(s.id) === params.get("store_id")) ||
      stores.find(s => s.name === params.get("store")) || stores[0];
  }
  function menuFor(storeId) {
    const menu = state.menus[storeId] || {};
    return state.drinks.filter(d => menu[d.id]).map(d => ({ ...clone(d), ...clone(menu[d.id]) }));
  }
  function inventoryFor(storeId) {
    return stores.some(s => s.id === Number(storeId)) ? clone(ingredients) : [];
  }
  function checkCart(storeId, cart) {
    refresh();
    const menu = menuFor(storeId);
    const inventory = inventoryFor(storeId);
    const demand = new Map();
    const errors = [];
    const items = [];
    const entries = Object.entries(cart);
    if (!entries.length) errors.push({ reason: "empty", name: "" });
    for (const [id, quantity] of entries) {
      const drink = menu.find(d => d.id === Number(id));
      if (!drink || !drink.isAvailable) {
        errors.push({ reason: "unavailable", name: drink?.name || id });
        continue;
      }
      if (!Number.isSafeInteger(quantity) || quantity <= 0 || quantity > 9999) {
        errors.push({ reason: "quantity", name: drink.name });
        continue;
      }
      const recipe = state.recipes[id];
      if (!recipe?.length || recipe.some(r => !inventory.some(i => i.id === r.ing) ||
          !Number.isFinite(r.qty) || r.qty < 0.001)) {
        errors.push({ reason: "recipe", name: drink.name });
        continue;
      }
      items.push({ id: drink.id, name: drink.name, qty: quantity, price: drink.price });
      for (const row of recipe) {
        // The editor uses 0.001 units. Integer arithmetic avoids decimal boundary errors.
        demand.set(row.ing, (demand.get(row.ing) || 0) + Math.round(row.qty * 1000) * quantity);
      }
    }
    const shortages = [...demand].flatMap(([id, need]) => {
      const ingredient = inventory.find(i => i.id === id);
      const stock = Math.round(ingredient.onHand * 1000);
      return need > stock ? [{ ...ingredient, need: need / 1000, stock: stock / 1000 }] : [];
    });
    return { ok: !errors.length && !shortages.length, errors, shortages, items,
      total: items.reduce((sum, item) => sum + Math.round(item.price * 100) * item.qty, 0) / 100 };
  }
  function saveDrink(storeId, input) {
    refresh();
    const next = clone(state);
    if (!stores.some(s => s.id === Number(storeId)) || !input.name.trim() ||
        !categories.includes(input.cat) || !Number.isFinite(input.price) || input.price <= 0 ||
        input.price > 99999.99) throw new Error("invalid_drink");
    if (!input.recipe.length || input.recipe.some(r => !ingredients.some(i => i.id === r.ing) ||
        !Number.isFinite(r.qty) || r.qty < 0.001 || r.qty > 1000) ||
        new Set(input.recipe.map(r => r.ing)).size !== input.recipe.length) throw new Error("invalid_recipe");
    const id = input.id || Math.max(...next.drinks.map(d => d.id)) + 1;
    const record = { id, name: input.name.trim(), cat: input.cat, description: input.description.trim() };
    const index = next.drinks.findIndex(d => d.id === id);
    if (index >= 0) next.drinks[index] = record;
    else next.drinks.push(record);
    next.recipes[id] = input.recipe.map(r => ({ ing: r.ing, qty: Math.round(r.qty * 1000) / 1000 }));
    next.menus[storeId][id] = { price: Math.round(input.price * 100) / 100, isAvailable: !!input.isAvailable };
    commit(next);
    return id;
  }
  function saveEmployee(input) {
    refresh();
    const next = clone(state);
    const employee = next.employees.find(e => e.id === input.id);
    if (!employee || !input.name.trim() || !input.loginName.trim() ||
        !["Store Manager", "Barista", "Crew"].includes(input.role) ||
        input.categories.some(c => !categories.includes(c))) throw new Error("invalid_employee");
    if (next.employees.some(e => e.id !== input.id && e.loginName.toLowerCase() === input.loginName.trim().toLowerCase())) {
      throw new Error("duplicate_login");
    }
    Object.assign(employee, { name: input.name.trim(), loginName: input.loginName.trim(),
      role: input.role, categories: [...new Set(input.categories)] });
    commit(next);
  }
  return { stores, categories, ingredients, menuFor, inventoryFor, resolveStore, checkCart,
    saveDrink, saveEmployee, refresh, snapshot: () => clone(state) };
})();

// Pure checks can run in Node without a browser or a database.
if (typeof module !== "undefined") module.exports = Catalog;
