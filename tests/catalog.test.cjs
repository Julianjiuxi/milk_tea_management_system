const test = require("node:test");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const vm = require("node:vm");

const code = fs.readFileSync(path.join(__dirname, "../frontend/assets/js/catalog.js"), "utf8");
function fixture(saved = new Map()) {
  let blocked = false;
  const context = { module: { exports: {} }, localStorage: {
    getItem: key => saved.get(key) ?? null,
    setItem: (key, value) => { if (blocked) throw new Error("storage blocked"); saved.set(key, value); },
  } };
  vm.runInNewContext(code, context);
  return { catalog: context.module.exports, saved, block: () => { blocked = true; } };
}
function drinkEdit(catalog, overrides = {}) {
  const state = catalog.snapshot();
  return { ...state.drinks.find(d => d.id === 101), ...state.menus[1][101], recipe: state.recipes[101], ...overrides };
}

test("shared milk can reject a cart even when each drink individually fits", () => {
  const { catalog } = fixture();
  const before = JSON.stringify(catalog.inventoryFor(1));
  assert.equal(catalog.checkCart(1, { 102: 160 }).ok, true);
  assert.equal(catalog.checkCart(1, { 301: 160 }).ok, true);
  const result = catalog.checkCart(1, { 102: 160, 301: 160 });
  assert.equal(result.ok, false);
  assert.equal(result.shortages.length, 1);
  assert.equal(result.shortages[0].id, "milk");
  assert.equal(result.shortages[0].need, 64);
  assert.equal(result.shortages[0].stock, 60);
  assert.equal(JSON.stringify(catalog.inventoryFor(1)), before);
});

test("an exact decimal stock boundary passes without deducting stock", () => {
  const { catalog } = fixture();
  const before = JSON.stringify(catalog.inventoryFor(1));
  const result = catalog.checkCart(1, { 102: 100, 301: 200 });
  assert.equal(result.ok, true);
  assert.equal(result.total, 6200);
  assert.equal(JSON.stringify(catalog.inventoryFor(1)), before);
});

test("invalid quantities, unknown items, unavailable items and empty carts fail closed", () => {
  const { catalog } = fixture();
  for (const cart of [{}, { 101: 0 }, { 101: -1 }, { 101: 1.5 }, { 101: 10000 }, { 999: 1 }, { 103: 1 }]) {
    assert.equal(catalog.checkCart(1, cart).ok, false);
  }
  assert.equal(catalog.checkCart(999, { 101: 1 }).ok, false);
});

test("store price/availability stay local while recipes are shared and persist on reload", () => {
  const { catalog, saved } = fixture();
  catalog.saveDrink(1, drinkEdit(catalog, { price: 16.5, isAvailable: false,
    recipe: [{ ing: "milk", qty: 0.25 }, { ing: "tea", qty: 0.1 }] }));
  const reloaded = fixture(saved).catalog;
  assert.equal(reloaded.menuFor(1).find(d => d.id === 101).price, 16.5);
  assert.equal(reloaded.checkCart(1, { 101: 1 }).ok, false);
  assert.equal(reloaded.menuFor(2).find(d => d.id === 101).price, 15);
  const result = reloaded.checkCart(2, { 101: 241 });
  assert.equal(result.shortages[0].id, "milk");
  assert.equal(result.shortages[0].need, 60.25);
});

test("new drinks appear only on the selected store's menu", () => {
  const { catalog } = fixture();
  const id = catalog.saveDrink(2, drinkEdit(catalog, { id: null, name: "New tea", recipe: [{ ing: "tea", qty: 0.2 }] }));
  assert.equal(catalog.menuFor(1).some(d => d.id === id), false);
  assert.equal(catalog.checkCart(2, { [id]: 1 }).ok, true);
});

test("invalid recipe or price edits leave saved catalogue intact", () => {
  const { catalog } = fixture();
  const before = JSON.stringify(catalog.snapshot());
  for (const changes of [
    { recipe: [] }, { recipe: [{ ing: "milk", qty: 0 }] },
    { recipe: [{ ing: "missing", qty: 1 }] },
    { recipe: [{ ing: "milk", qty: 1 }, { ing: "milk", qty: 2 }] },
    { price: -2 }, { name: "   " },
  ]) assert.throws(() => catalog.saveDrink(1, drinkEdit(catalog, changes)));
  assert.equal(JSON.stringify(catalog.snapshot()), before);
});

test("employee login names stay unique and category changes preserve store membership", () => {
  const { catalog } = fixture();
  const employee = catalog.snapshot().employees[0];
  assert.throws(() => catalog.saveEmployee({ ...employee, loginName: "BARISTA1" }), /duplicate_login/);
  catalog.saveEmployee({ ...employee, categories: ["Coffee", "Milk Tea"] });
  const updated = catalog.snapshot().employees[0];
  assert.equal(updated.storeId, employee.storeId);
  assert.equal(updated.categories.join(","), "Coffee,Milk Tea");
});

test("a failed local save does not pretend to commit changes", () => {
  const { catalog, block } = fixture();
  const before = JSON.stringify(catalog.snapshot());
  block();
  assert.throws(() => catalog.saveDrink(1, drinkEdit(catalog, { price: 99 })), /storage blocked/);
  assert.equal(JSON.stringify(catalog.snapshot()), before);
});
