// Same-origin PHP gateway. There is no browser-owned business data.
const DataAPI = {
  async request(path, body) {
    const response = await fetch("../backend/api/" + path, {
      method: body === undefined ? "GET" : "POST",
      credentials: "same-origin",
      headers: { Accept: "application/json", ...(body === undefined ? {} : { "Content-Type": "application/json" }) },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.ok) {
      const error = new Error(data?.error || "The server did not return a valid response.");
      error.status = response.status;
      error.details = data || {};
      throw error;
    }
    document.dispatchEvent(new CustomEvent("api-timing", { detail: { query: data.query_ms, elapsed: data.elapsed_ms } }));
    return data;
  },
  get(view, params = {}) { return this.request("data.php?" + new URLSearchParams({ view, ...params })); },
  write(action, body = {}) { return this.request("business.php", { action, ...body }); },
};
const Catalog = (() => {
  let state = { stores: [], categories: [], drinks: [], menus: {}, recipes: {}, employees: [], ingredients: [], locations: [], inventory: [] };
  async function refresh() {
    const data = await DataAPI.get("catalog");
    const menus = {}, recipes = {};
    for (const offer of data.menus) {
      (menus[offer.store_id] ||= {})[offer.drink_id] = {
        price: Number(offer.current_price), isAvailable: Boolean(Number(offer.is_available)),
      };
    }
    for (const row of data.recipes || []) {
      (recipes[row.drink_id] ||= []).push({ ing: Number(row.ingredient_id), qty: Number(row.amount) });
    }
    const categories = data.categories.map(c => ({ id: Number(c.id), name: c.name }));
    state = {
      stores: data.stores.map(s => ({ ...s, id: Number(s.id), locationId: Number(s.locationId) })),
      categories,
      drinks: data.drinks.map(d => ({ ...d, id: Number(d.id), categoryId: Number(d.categoryId) })),
      menus, recipes,
      locations: data.locations || [],
      ingredients: (data.ingredients || []).map(i => ({ ...i, id: Number(i.id) })),
      inventory: data.inventory || [],
      employees: (data.employees || []).map(e => ({
        ...e, id: Number(e.id), storeId: Number(e.storeId),
        categoryIds: (data.assignments || []).filter(a => Number(a.employee_id) === Number(e.id)).map(a => Number(a.category_id)),
      })),
    };
    return state;
  }
  return {
    refresh,
    snapshot: () => structuredClone(state),
    get stores() { return state.stores; },
    get categories() { return state.categories; },
    get ingredients() { return state.ingredients; },
    get locations() { return state.locations; },
    resolveStore(params = new URLSearchParams(location.search)) {
      const id = params.get("store_id");
      return id ? state.stores.find(s => s.id === Number(id)) : state.stores[0];
    },
    menuFor(id) { return state.drinks.filter(d => state.menus[id]?.[d.id]).map(d => ({ ...d, ...state.menus[id][d.id] })); },
    inventoryFor(storeId) {
      const store = state.stores.find(s => s.id === Number(storeId));
      return store ? state.inventory.filter(i => Number(i.location_id) === store.locationId) : [];
    },
  };
})();
// Remove only the retired demo payloads. Keep the user's language preference.
try {
  localStorage.removeItem("coffeeciaga.catalog.v1");
  sessionStorage.removeItem("cafeciaga.sessionOrders");
} catch { /* Browser storage is optional. */ }
