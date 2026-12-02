Object.assign(I18N.en, {
  maintenance_title: "Menu & Staff Maintenance",
  maintenance_intro: "Keep each store's menu and team ready for the next order.",
  maintenance_view: "View store", maintenance_local: "Demo changes are saved in this browser.",
  maintenance_catalog: "Menu & Recipes", maintenance_staff: "Staff & Categories",
  maintenance_drinks: "Drinks", maintenance_add_drink: "Add drink", maintenance_search: "Search drinks",
  maintenance_edit_drink: "Edit drink", maintenance_details: "Drink details",
  maintenance_global: "Name, category, description and recipe are shared by all stores.",
  maintenance_drink_name: "Drink name", maintenance_category: "Category", maintenance_description: "Description",
  maintenance_store_menu: "This store's menu", maintenance_price: "Price (¥)",
  maintenance_available: "Available on this store's menu", maintenance_recipe: "Recipe per standard cup",
  maintenance_recipe_hint: "Use each ingredient once. Amounts must be positive, with up to three decimal places.",
  maintenance_add_ingredient: "Add ingredient", maintenance_discard: "Discard changes",
  maintenance_save_drink: "Save drink & recipe", maintenance_team_hint: "Select a member of this store's team.",
  maintenance_edit_staff: "Edit staff member", maintenance_staff_details: "Employee details", maintenance_role: "Role",
  maintenance_assigned: "Assigned drink categories",
  maintenance_skills_hint: "A staff member can make drinks in any of their assigned categories.",
  maintenance_save_staff: "Save staff member", maintenance_ingredient: "Ingredient", maintenance_amount: "Amount",
  maintenance_remove: "Remove", maintenance_on: "Available", maintenance_off: "Unavailable",
  maintenance_not_offered: "Not on this menu", maintenance_empty: "No matching drinks.",
  maintenance_saved: "Saved. The store menu will show these changes when opened or refreshed.",
  maintenance_staff_saved: "Staff details and category assignments saved.",
  maintenance_invalid_drink: "Enter a name, category and a valid positive price.",
  maintenance_invalid_recipe: "Add at least one ingredient. Use positive amounts and do not repeat an ingredient.",
  maintenance_invalid_employee: "Enter a name, login name and role.",
  maintenance_duplicate_login: "This login name is already assigned to another employee.",
  maintenance_storage_error: "Changes could not be saved in this browser. Your edits are still here; please try again.",
  maintenance_unsaved: "Discard your unsaved changes?", maintenance_no_skills: "No categories assigned",
});
Object.assign(I18N.zh, {
  maintenance_title: "菜单与员工维护", maintenance_intro: "管理各店菜单、饮品配方与员工负责的分类。",
  maintenance_view: "查看门店", maintenance_local: "演示修改保存在当前浏览器。",
  maintenance_catalog: "菜单与配方", maintenance_staff: "员工与分类", maintenance_drinks: "饮品",
  maintenance_add_drink: "新增饮品", maintenance_search: "搜索饮品", maintenance_edit_drink: "编辑饮品",
  maintenance_details: "饮品资料", maintenance_global: "名称、分类、描述与配方由所有门店共用。",
  maintenance_drink_name: "饮品名称", maintenance_category: "分类", maintenance_description: "描述",
  maintenance_store_menu: "当前门店菜单", maintenance_price: "售价（元）", maintenance_available: "在当前门店上架",
  maintenance_recipe: "每标准杯配方", maintenance_recipe_hint: "同一种原料只添加一次，用量必须为正数，最多保留三位小数。",
  maintenance_add_ingredient: "添加原料", maintenance_discard: "放弃修改", maintenance_save_drink: "保存饮品与配方",
  maintenance_team_hint: "选择当前门店的一位员工。", maintenance_edit_staff: "编辑员工",
  maintenance_staff_details: "员工资料", maintenance_role: "职位", maintenance_assigned: "负责的饮品分类",
  maintenance_skills_hint: "员工可制作其负责分类中的饮品。", maintenance_save_staff: "保存员工",
  maintenance_ingredient: "原料", maintenance_amount: "用量", maintenance_remove: "移除",
  maintenance_on: "已上架", maintenance_off: "未上架", maintenance_not_offered: "尚未加入本店菜单",
  maintenance_empty: "没有匹配的饮品。", maintenance_saved: "已保存。打开或刷新门店菜单即可查看修改。",
  maintenance_staff_saved: "已保存员工资料与负责分类。", maintenance_invalid_drink: "请填写名称、分类与有效的正数售价。",
  maintenance_invalid_recipe: "请至少添加一种原料，用量须为正数，同一种原料不可重复。",
  maintenance_invalid_employee: "请填写姓名、登录名与职位。", maintenance_duplicate_login: "此登录名已被其他员工使用。",
  maintenance_storage_error: "浏览器未能保存修改。已保留表单内容，请重试。",
  maintenance_unsaved: "是否放弃尚未保存的修改？", maintenance_no_skills: "尚未分配分类",
});

document.addEventListener("DOMContentLoaded", () => {
  const storeSelect = document.getElementById("maintenance-store");
  if (!storeSelect) return;
  const byId = id => document.getElementById(id);
  let store = Catalog.resolveStore();
  let drinkId = Catalog.snapshot().drinks[0].id;
  let employeeId = null;
  let dirty = false;
  let recipeSequence = 0;
  const feedback = byId("maintenance-feedback");
  const drinkForm = byId("drink-editor");
  const employeeForm = byId("employee-editor");

  function notify(key, error = false) {
    feedback.textContent = t(key);
    feedback.classList.toggle("is-error", error);
    feedback.hidden = false;
  }
  function discardAllowed() { return !dirty || window.confirm(t("maintenance_unsaved")); }
  function clearState() {
    dirty = false;
    feedback.hidden = true;
    document.querySelectorAll(".maintenance-editor input").forEach(input => input.setCustomValidity(""));
  }
  [drinkForm, employeeForm].forEach(form => form.addEventListener("input", () => { dirty = true; feedback.hidden = true; }));
  window.addEventListener("beforeunload", e => { if (dirty) { e.preventDefault(); e.returnValue = ""; } });

  storeSelect.innerHTML = Catalog.stores.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join("");
  byId("drink-category").innerHTML = Catalog.categories.map(c => `<option value="${c}">${loc(CATEGORY_ZH, c)}</option>`).join("");
  byId("employee-role").innerHTML = ["Store Manager", "Barista", "Crew"].map(role => `<option value="${role}">${loc(ROLE_ZH, role)}</option>`).join("");

  function renderDrinks() {
    const state = Catalog.snapshot();
    const keyword = byId("maintenance-search").value.trim().toLowerCase();
    const shown = state.drinks.filter(d => `${d.name} ${loc(DRINK_ZH, d.name)} ${loc(CATEGORY_ZH, d.cat)}`.toLowerCase().includes(keyword));
    const list = byId("maintenance-drinks");
    list.innerHTML = shown.map(d => {
      const offer = state.menus[store.id][d.id];
      const status = !offer ? "maintenance_not_offered" : offer.isAvailable ? "maintenance_on" : "maintenance_off";
      return `<button class="maintenance-record${d.id === drinkId ? " selected" : ""}" type="button" data-drink-id="${d.id}" aria-pressed="${d.id === drinkId}">
        <span class="maintenance-record-name">${escapeHtml(loc(DRINK_ZH, d.name))}</span>
        <span class="maintenance-record-meta">${loc(CATEGORY_ZH, d.cat)}${offer ? ` · ¥${money(offer.price)}` : ""}</span>
        <span class="maintenance-record-status">${t(status)}</span></button>`;
    }).join("") || `<p class="maintenance-hint">${t("maintenance_empty")}</p>`;
    list.querySelectorAll("[data-drink-id]").forEach(button => button.addEventListener("click", () => {
      if (!discardAllowed()) return;
      drinkId = Number(button.dataset.drinkId);
      clearState(); loadDrink(); renderDrinks();
    }));
  }

  function addRecipeRow(row) {
    const seq = ++recipeSequence;
    const wrapper = document.createElement("div");
    wrapper.className = "recipe-editor-row";
    wrapper.innerHTML = `<div class="field"><label for="recipe-ing-${seq}">${t("maintenance_ingredient")}</label>
      <select id="recipe-ing-${seq}" class="recipe-ingredient">${Catalog.ingredients.map(i => `<option value="${i.id}">${loc(ING_ZH, i.name)}</option>`).join("")}</select></div>
      <div class="field"><label for="recipe-qty-${seq}">${t("maintenance_amount")} <span class="recipe-editor-unit"></span></label>
      <input id="recipe-qty-${seq}" class="recipe-amount" type="number" min="0.001" max="1000" step="0.001" required></div>
      <button class="btn btn-outline btn-sm recipe-remove" type="button">${t("maintenance_remove")}</button>`;
    const select = wrapper.querySelector("select");
    select.value = row.ing;
    wrapper.querySelector("input").value = row.qty;
    const updateUnit = () => { wrapper.querySelector(".recipe-editor-unit").textContent = `(${Catalog.ingredients.find(i => i.id === select.value).unit})`; };
    select.addEventListener("change", updateUnit);
    wrapper.querySelector("button").addEventListener("click", () => { wrapper.remove(); dirty = true; feedback.hidden = true; });
    updateUnit();
    byId("recipe-editor-rows").appendChild(wrapper);
  }

  function loadDrink() {
    const state = Catalog.snapshot();
    const drink = state.drinks.find(d => d.id === drinkId);
    const offer = state.menus[store.id][drinkId];
    byId("drink-editor-title").textContent = t(drink ? "maintenance_edit_drink" : "maintenance_add_drink");
    byId("drink-record-id").textContent = drink ? `#${drink.id}` : "";
    byId("drink-name").value = drink?.name || "";
    byId("drink-category").value = drink?.cat || Catalog.categories[0];
    byId("drink-description").value = drink?.description || "";
    byId("drink-price").value = offer ? money(offer.price) : "15.00";
    byId("drink-available").checked = offer?.isAvailable ?? !drink;
    byId("recipe-editor-rows").innerHTML = "";
    (state.recipes[drinkId] || [{ ing: Catalog.ingredients[0].id, qty: 0.2 }]).forEach(addRecipeRow);
  }
  byId("maintenance-search").addEventListener("input", renderDrinks);
  byId("new-drink").addEventListener("click", () => {
    if (!discardAllowed()) return;
    drinkId = null; clearState(); loadDrink(); renderDrinks(); byId("drink-name").focus();
  });
  byId("add-recipe-row").addEventListener("click", () => {
    const used = [...document.querySelectorAll(".recipe-ingredient")].map(select => select.value);
    const next = Catalog.ingredients.find(i => !used.includes(i.id));
    if (!next) { notify("maintenance_invalid_recipe", true); return; }
    addRecipeRow({ ing: next.id, qty: 0.001 }); dirty = true; feedback.hidden = true;
  });
  byId("cancel-drink").addEventListener("click", () => {
    if (!discardAllowed()) return;
    if (!drinkId) drinkId = Catalog.snapshot().drinks[0].id;
    clearState(); loadDrink(); renderDrinks();
  });
  drinkForm.addEventListener("submit", e => {
    e.preventDefault();
    const recipe = [...document.querySelectorAll(".recipe-editor-row")].map(row => ({
      ing: row.querySelector("select").value, qty: Number(row.querySelector("input").value),
    }));
    try {
      drinkId = Catalog.saveDrink(store.id, { id: drinkId, name: byId("drink-name").value,
        cat: byId("drink-category").value, description: byId("drink-description").value,
        price: Number(byId("drink-price").value), isAvailable: byId("drink-available").checked, recipe });
      clearState(); loadDrink(); renderDrinks(); notify("maintenance_saved");
    } catch (error) {
      notify(["invalid_drink", "invalid_recipe"].includes(error.message) ? "maintenance_" + error.message : "maintenance_storage_error", true);
    }
  });

  function renderEmployees() {
    const employees = Catalog.snapshot().employees.filter(e => e.storeId === store.id);
    if (!employees.some(e => e.id === employeeId)) employeeId = employees[0]?.id;
    byId("maintenance-employees").innerHTML = employees.map(employee =>
      `<button class="maintenance-record${employee.id === employeeId ? " selected" : ""}" type="button" data-employee-id="${employee.id}" aria-pressed="${employee.id === employeeId}">
        <span class="maintenance-record-name">${escapeHtml(employee.name)}</span>
        <span class="maintenance-record-meta">${loc(ROLE_ZH, employee.role)} · ${escapeHtml(employee.loginName)}</span>
        <span class="maintenance-record-status">${employee.categories.map(c => loc(CATEGORY_ZH, c)).join(" · ") || t("maintenance_no_skills")}</span></button>`).join("");
    byId("maintenance-employees").querySelectorAll("button").forEach(button => button.addEventListener("click", () => {
      if (!discardAllowed()) return;
      employeeId = Number(button.dataset.employeeId); clearState(); renderEmployees(); loadEmployee();
    }));
  }
  function loadEmployee() {
    const employee = Catalog.snapshot().employees.find(e => e.id === employeeId);
    employeeForm.hidden = !employee;
    if (!employee) return;
    byId("employee-record-id").textContent = `#${employee.id}`;
    byId("employee-name").value = employee.name;
    byId("employee-login").value = employee.loginName;
    byId("employee-role").value = employee.role;
    byId("employee-categories").innerHTML = Catalog.categories.map(category =>
      `<label class="maintenance-check"><input type="checkbox" value="${category}" ${employee.categories.includes(category) ? "checked" : ""}><span>${loc(CATEGORY_ZH, category)}</span></label>`).join("");
  }
  byId("cancel-employee").addEventListener("click", () => { if (discardAllowed()) { clearState(); loadEmployee(); } });
  employeeForm.addEventListener("submit", e => {
    e.preventDefault();
    try {
      Catalog.saveEmployee({ id: employeeId, name: byId("employee-name").value, loginName: byId("employee-login").value,
        role: byId("employee-role").value, categories: [...byId("employee-categories").querySelectorAll("input:checked")].map(input => input.value) });
      clearState(); renderEmployees(); loadEmployee(); notify("maintenance_staff_saved");
    } catch (error) {
      notify(["invalid_employee", "duplicate_login"].includes(error.message) ? "maintenance_" + error.message : "maintenance_storage_error", true);
    }
  });

  function showStore() {
    storeSelect.value = store.id;
    byId("maintenance-preview").href = `admin-store-menu.html?store_id=${store.id}`;
    window.history.replaceState(null, "", `?store_id=${store.id}`);
    renderDrinks(); loadDrink(); renderEmployees(); loadEmployee();
  }
  storeSelect.addEventListener("change", () => {
    if (!discardAllowed()) { storeSelect.value = store.id; return; }
    store = Catalog.stores.find(s => s.id === Number(storeSelect.value));
    clearState(); showStore();
  });
  document.querySelectorAll("[data-maint-tab]").forEach(button => button.addEventListener("click", () => {
    if (!discardAllowed()) return;
    clearState(); loadDrink(); loadEmployee();
    document.querySelectorAll("[data-maint-tab]").forEach(tab => {
      const active = tab === button;
      tab.classList.toggle("active", active); tab.setAttribute("aria-selected", active);
      byId("maintenance-" + tab.dataset.maintTab).hidden = !active;
    });
  }));
  showStore();
});
