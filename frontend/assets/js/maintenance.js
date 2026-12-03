Object.assign(I18N.en, {
  maintenance_title: "Business Maintenance",
  maintenance_intro: "Manage store menus, staff and transfer center inventory.",
  maintenance_view: "View store", maintenance_local: "Changes are saved to the database.",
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
  maintenance_storage_error: "Changes could not be saved. Your edits are still here; please try again.",
  maintenance_unsaved: "Discard your unsaved changes?", maintenance_no_skills: "No categories assigned",
});

async function initMaintenance() {
  if (!byId("maintenance-store")) return;
  let state=Catalog.snapshot(),store=Catalog.resolveStore(),drinkId=state.drinks[0]?.id||null,employeeId=null,dirty=false,sequence=0;
  let baseKind="location",baseRecord="",activeTab="catalog";
  let drinkPage=1,employeePage=1,basePage=1,drinkGeneration=0,employeeGeneration=0,baseGeneration=0,fieldGeneration=0;
  const feedback=byId("maintenance-feedback"),drinkForm=byId("drink-editor"),employeeForm=byId("employee-editor");
  const baseTab=document.createElement("button");baseTab.className="stats-tab";baseTab.type="button";
  baseTab.dataset.maintTab="base";baseTab.textContent=say("Locations, stock & categories","地点、库存与分类");
  baseTab.setAttribute("role","tab");baseTab.setAttribute("aria-controls","maintenance-base");baseTab.id="tab-base";
  document.querySelector(".maintenance-tabs").append(baseTab);
  const base=document.createElement("section");base.id="maintenance-base";base.className="maintenance-grid";base.hidden=true;
  base.setAttribute("role","tabpanel");base.setAttribute("aria-labelledby","tab-base");
  base.innerHTML='<aside class="maintenance-picker"><h2>'+say("Basic records","基础资料")+'</h2><p class="maintenance-hint">'+say("Create locations, ingredients and categories first, then configure stock, recipes and staff.","先创建地点、原料和分类，再配置库存、配方与员工。")+'</p><div class="field"><label for="base-kind">'+say("Record type","资料类型")+'</label><select id="base-kind">'+[
    ["location",say("Location / store / center","地点 / 门店 / 转运中心")],["ingredient",say("Ingredient","原料")],["category",say("Category","饮品分类")],["inventory",say("Inventory","库存")]
  ].map(([v,l])=>option(v,l)).join("")+'</select></div><div class="field"><label for="base-record">'+say("Record","记录")+'</label><select id="base-record"></select></div></aside><form id="base-editor" class="maintenance-editor"><div id="base-fields"></div><div class="maintenance-form-actions"><button class="btn btn-solid" type="submit">'+say("Save to database","保存到数据库")+'</button></div></form>';
  byId("maintenance-staff").after(base);
  const baseSearch=document.createElement('input');baseSearch.type='search';baseSearch.placeholder=say('Search all records','搜索全部记录');baseSearch.setAttribute('aria-label',baseSearch.placeholder);byId('base-record').before(baseSearch);
  const basePager=mountPager(byId('base-record'),page=>loadBase(page));
  const drinkPager=mountPager(byId('maintenance-drinks'),page=>loadDrinks(page));
  const employeeSearch=document.createElement('input');employeeSearch.type='search';employeeSearch.placeholder=say('Search staff','搜索员工');employeeSearch.setAttribute('aria-label',employeeSearch.placeholder);byId('maintenance-employees').before(employeeSearch);
  const employeePager=mountPager(byId('maintenance-employees'),page=>loadEmployees(page));
  byId("new-employee").textContent=say("Add staff","新增员工");
  byId("employee-password-label").textContent=say("Password (required for a new employee; leave blank to keep)","密码（新员工必填，编辑时留空则保留）");
  byId("employee-role").innerHTML=option("staff",say("Staff","店员"))+option("admin",say("Administrator","管理员"));
  const note=(message,error=false)=>{feedback.textContent=message;feedback.classList.toggle("is-error",error);feedback.hidden=false;};
  const discard=()=>!dirty||confirm(t("maintenance_unsaved"));
  const centers=mountCenterInventory({getState:()=>state,save,discard,resetDirty:()=>{dirty=false;},refresh:async()=>{
    try {await refreshData();note(say("Inventory refreshed.","库存已刷新。"));} catch(error){note(error.message,true);}
  }});
  document.querySelectorAll("#drink-editor,#employee-editor,#base-editor,#center-editor").forEach(f=>f.addEventListener("input",()=>{dirty=true;feedback.hidden=true;}));
  window.addEventListener("beforeunload",e=>{if(dirty){e.preventDefault();e.returnValue="";}});
  async function refreshData(done,result) {
    await Catalog.refresh();state=Catalog.snapshot();store=state.stores.find(s=>s.id===store?.id)||state.stores[0];
    done?.(result);renderSelectors();await loadDrinks(drinkPage,true);await loadEmployees(employeePage,true);await loadBase(basePage,true);await centers.render();
  }
  async function save(form,body,done,message) {
    const button=form.querySelector('button[type="submit"]');
    if (button.disabled) return;button.disabled=true;
    try {
      const result=await DataAPI.write("maintenance",body);
      // The write has committed; distinguish a failed subsequent refresh from a failed save.
      dirty=false;
      try {
        await refreshData(done,result);
        note(message?message(result):say("Saved to the database.","已保存到数据库。"));
      } catch(error) {note(say("Saved, but refresh failed. Reload to see the saved data. ","已保存，但刷新失败，请重新加载页面。")+error.message,true);}
    } catch(error) {note(error.message,true);}
    finally {button.disabled=false;}
  }
  function renderSelectors() {
    byId("maintenance-store").innerHTML=state.stores.map(s=>option(s.id,s.name)).join("");
    byId("maintenance-store").value=store?.id||"";
    byId("drink-category").innerHTML=state.categories.map(c=>option(c.id,c.name)).join("");
    drinkForm.hidden=employeeForm.hidden=!store;
    byId("new-drink").disabled=!store||!state.categories.length||!state.ingredients.length;
    byId("new-employee").disabled=!store;
    byId("maintenance-preview").hidden=!store||activeTab==="base"||activeTab==="centers";
    byId("maintenance-store-toolbar").hidden=activeTab==="base"||activeTab==="centers";
    if (store) byId("maintenance-preview").href="admin-store-menu.html?store_id="+store.id;
  }
  function renderDrinks() {
    byId("maintenance-drinks").innerHTML=state.drinks.map(d=>{
      const offer=state.menus[store?.id]?.[d.id];
      return '<button type="button" class="maintenance-record '+(d.id===drinkId?'selected':'')+'" data-id="'+d.id+'"><span class="maintenance-record-name">'+escapeHtml(d.name)+'</span><span class="maintenance-record-meta">'+escapeHtml(d.cat)+(offer?' · ¥'+money(offer.price):'')+'</span><span class="maintenance-record-status">'+t(!offer?"maintenance_not_offered":offer.isAvailable?"maintenance_on":"maintenance_off")+'</span></button>';
    }).join("")||emptyRow();
    byId("maintenance-drinks").querySelectorAll("button").forEach(b=>b.onclick=()=>{
      if (!discard()) return;dirty=false;drinkId=Number(b.dataset.id);renderDrinks();loadDrink();
    });
  }
  function recipeRow(row={}) {
    if (!state.ingredients.length) return;
    const seq=++sequence,wrapper=document.createElement("div");wrapper.className="recipe-editor-row";
    wrapper.innerHTML='<div class="field"><label for="recipe-ing-'+seq+'">'+t("maintenance_ingredient")+'</label><select id="recipe-ing-'+seq+'" class="recipe-ingredient">'+state.ingredients.map(i=>option(i.id,i.name+" ("+i.unit+")")).join("")+'</select></div><div class="field"><label for="recipe-amount-'+seq+'">'+t("maintenance_amount")+'</label><input class="recipe-amount" id="recipe-amount-'+seq+'" type="number" min="0.001" max="999999999.999" step="0.001" required></div><button class="btn btn-outline btn-sm" type="button">'+t("maintenance_remove")+'</button>';
    if (row.ing) wrapper.querySelector("select").value=row.ing;
    wrapper.querySelector("input").value=row.qty??"";
    wrapper.querySelector("button").onclick=()=>{wrapper.remove();dirty=true;};
    byId("recipe-editor-rows").append(wrapper);
  }
  function loadDrink() {
    const drink=state.drinks.find(d=>d.id===drinkId),offer=state.menus[store?.id]?.[drinkId];
    byId("drink-editor-title").textContent=t(drink?"maintenance_edit_drink":"maintenance_add_drink");
    byId("drink-record-id").textContent=drink?"#"+drink.id:"";
    byId("drink-name").value=drink?.name||"";byId("drink-category").value=drink?.categoryId||state.categories[0]?.id||"";
    byId("drink-description").value=drink?.description||"";byId("drink-price").value=offer?money(offer.price):"";
    byId("drink-available").checked=offer?.isAvailable??true;byId("recipe-editor-rows").innerHTML="";
    (state.recipes[drinkId]||[{}]).forEach(recipeRow);
    drinkForm.querySelector('button[type="submit"]').disabled=!store||!state.categories.length||!state.ingredients.length;
  }
  async function loadDrinks(page=1,force=false){
    if(!force&&!discard())return;dirty=false;const token=++drinkGeneration;drinkPager.busy(true);drinkForm.inert=true;
    try{const data=await Catalog.load('drinks',{store_id:store?.id||'',q:byId('maintenance-search').value,page});if(!data||token!==drinkGeneration)return;state=Catalog.snapshot();drinkPage=data.pagination.page;if(!state.drinks.some(d=>d.id===drinkId))drinkId=state.drinks[0]?.id||null;renderDrinks();loadDrink();drinkForm.hidden=!store;drinkPager.update(data.pagination);}catch(error){if(token===drinkGeneration)drinkForm.hidden=true;throw error;}finally{if(token===drinkGeneration){drinkPager.busy(false);drinkForm.inert=false;}}
  }
  byId("maintenance-search").oninput=debounce(()=>loadDrinks(1));
  byId("new-drink").onclick=()=>{if(!discard())return;dirty=false;drinkId=null;loadDrink();renderDrinks();};
  byId("add-recipe-row").onclick=()=>{recipeRow();dirty=true;};
  byId("cancel-drink").onclick=()=>{if(discard()){dirty=false;loadDrink();}};
  drinkForm.onsubmit=e=>{
    e.preventDefault();
    save(drinkForm,{
      kind:"drink",id:drinkId,store_id:store.id,category_id:Number(byId("drink-category").value),
      name:byId("drink-name").value,description:byId("drink-description").value,price:byId("drink-price").value,
      is_available:byId("drink-available").checked,
      recipe:[...byId("recipe-editor-rows").children].map(r=>({ingredient_id:Number(r.querySelector("select").value),amount:r.querySelector("input").value})),
    },r=>{drinkId=Number(r.id);});
  };
  function renderEmployees() {
    byId("maintenance-employees").innerHTML=state.employees.filter(e=>e.storeId===store?.id).map(e=>
      '<button type="button" class="maintenance-record '+(e.id===employeeId?'selected':'')+'" data-id="'+e.id+'"><span class="maintenance-record-name">'+escapeHtml(e.name)+'</span><span class="maintenance-record-meta">'+escapeHtml(e.loginName)+' · '+escapeHtml(loc(ROLE_ZH,e.role))+'</span></button>'
    ).join("")||emptyRow();
    byId("maintenance-employees").querySelectorAll("button").forEach(b=>b.onclick=()=>{
      if (!discard()) return;dirty=false;employeeId=Number(b.dataset.id);renderEmployees();loadEmployee();
    });
  }
  function loadEmployee() {
    const employee=state.employees.find(e=>e.id===employeeId);
    byId("employee-record-id").textContent=employee?"#"+employee.id:say("New","新增");
    byId("employee-name").value=employee?.name||"";byId("employee-login").value=employee?.loginName||"";
    byId("employee-role").value=employee?.role||"staff";byId("employee-password").value="";byId("employee-password").required=!employee;
    byId("employee-categories").innerHTML=state.categories.map(c=>'<label class="maintenance-check"><input type="checkbox" value="'+c.id+'" '+(employee?.categoryIds.includes(c.id)?'checked':'')+'><span>'+escapeHtml(c.name)+'</span></label>').join("")||emptyRow();
  }
  async function loadEmployees(page=1,force=false){
    if(!force&&!discard())return;dirty=false;const token=++employeeGeneration;employeePager.busy(true);employeeForm.inert=true;
    try{const data=await Catalog.load('employees',{store_id:store?.id||'',q:employeeSearch.value,page});if(!data||token!==employeeGeneration)return;state=Catalog.snapshot();employeePage=data.pagination.page;if(!state.employees.some(e=>e.id===employeeId))employeeId=null;renderEmployees();loadEmployee();employeeForm.hidden=!store;employeePager.update(data.pagination);}catch(error){if(token===employeeGeneration)employeeForm.hidden=true;throw error;}finally{if(token===employeeGeneration){employeePager.busy(false);employeeForm.inert=false;}}
  }
  employeeSearch.oninput=debounce(()=>loadEmployees(1));
  byId("new-employee").onclick=()=>{if(!discard())return;dirty=false;employeeId=null;renderEmployees();loadEmployee();};
  byId("cancel-employee").onclick=()=>{if(discard()){dirty=false;loadEmployee();}};
  employeeForm.onsubmit=e=>{
    e.preventDefault();
    save(employeeForm,{kind:"employee",id:employeeId,store_id:store.id,name:byId("employee-name").value,
      login_name:byId("employee-login").value,role:byId("employee-role").value,password:byId("employee-password").value,
      category_ids:[...byId("employee-categories").querySelectorAll("input:checked")].map(i=>Number(i.value)),
    },r=>{employeeId=Number(r.id);});
  };
  byId("maintenance-store").onchange=async()=>{
    if (!discard()){byId("maintenance-store").value=store?.id||"";return;}
    store=state.stores.find(s=>s.id===Number(byId("maintenance-store").value));dirty=false;employeeId=null;
    const params=new URLSearchParams(location.search);params.set("store_id",store.id);history.replaceState(null,"","?"+params);
    renderSelectors();try{await loadDrinks(1,true);await loadEmployees(1,true);}catch(error){showError(error);}
  };
  async function loadBase(page=1,force=false){
    if(!force&&!discard())return;dirty=false;const token=++baseGeneration;basePager.busy(true);byId('base-editor').inert=true;
    const kind=byId('base-kind').value,key={location:'locations',ingredient:'ingredients',category:'categories',inventory:'inventory'}[kind];
    try{const data=await DataAPI.get('directory',{kind:key,q:baseSearch.value,page});if(token!==baseGeneration||kind!==byId('base-kind').value)return;basePage=data.pagination.page;
      // Keep reference dictionaries intact; the record picker alone uses this page.
      base._records=data.records;base._kind=kind;baseRecords();basePager.update(data.pagination);
    }catch(error){if(token===baseGeneration){byId('base-fields').innerHTML='';byId('base-editor').querySelector('button[type="submit"]').disabled=true;}throw error;}finally{if(token===baseGeneration){basePager.busy(false);byId('base-editor').inert=false;}}
  }
  baseSearch.oninput=debounce(()=>loadBase(1));
  function baseRecords() {
    const kind=byId("base-kind").value,select=byId("base-record"),old=select.value;
    let records=[];
    const source=base._kind===kind?base._records||[]:[];
    if (kind==="location") records=source.map(l=>[l.location_id,l.name+" · "+l.location_type]);
    if (kind==="ingredient") records=source.map(i=>[i.id,i.name+" ("+i.unit+")"]);
    if (kind==="category") records=source.map(c=>[c.id,c.name]);
    if (kind==="inventory") records=source.map(v=>[v.inventory_id,(state.locations.find(l=>Number(l.location_id)===Number(v.location_id))?.name||"")+" · "+v.name]);
    select.innerHTML=option("",say("New record","新增记录"))+records.map(([id,name])=>option(id,name)).join("");
    if (records.some(([id])=>String(id)===old)) select.value=old;
    baseFields();
  }
  function field(name,label,value="",type="text",extra="") {
    return '<div class="field"><label for="base-'+name+'">'+label+'</label><input name="'+name+'" id="base-'+name+'" type="'+type+'" value="'+escapeHtml(value)+'" '+extra+'></div>';
  }
  function selectField(name,label,options,value) {
    return '<div class="field"><label for="base-'+name+'">'+label+'</label><select id="base-'+name+'" name="'+name+'">'+options.map(([id,name])=>'<option value="'+escapeHtml(id)+'" '+(String(value)===String(id)?'selected':'')+'>'+escapeHtml(name)+'</option>').join("")+'</select></div>';
  }
  function baseFields() {
    const fieldToken=++fieldGeneration;
    byId('base-editor').querySelector('button[type="submit"]').disabled=false;
    const kind=byId("base-kind").value,id=byId("base-record").value;
    baseKind=kind;baseRecord=id;
    let html="";
    if (kind==="location") {
      const r=state.locations.find(r=>String(r.location_id)===id)||{};
      html=field("name",say("Location name","地点名称"),r.name,"text",'required maxlength="100"')+
        selectField("location_type",say("Type","类型"),[["STORE",say("Store","门店")],["CENTER",say("Transfer center","转运中心")]],r.location_type||"STORE")+
        '<div class="maintenance-fields">'+field("grid_x","Grid X",r.grid_x??0,"number",'required step="1" min="-1000000" max="1000000"')+
        field("grid_y","Grid Y",r.grid_y??0,"number",'required step="1" min="-1000000" max="1000000"')+'</div>'+
        field("address",say("Address","地址"),r.address,"text",'maxlength="255"');
    } else if (kind==="category"||kind==="ingredient") {
      const list=kind==="category"?state.categories:state.ingredients,r=list.find(r=>String(r.id)===id)||{};
      html=field("name",say("Name","名称"),r.name,"text",'required maxlength="100"');
      if (kind==="ingredient") html+=field("unit",say("Unit (e.g. g, ml, kg, L)","计量单位（如 g、ml、kg、L）"),r.unit,"text",'required maxlength="16"');
    } else {
      const r=(base._records||[]).find(r=>String(r.inventory_id)===id)||{};
      html=selectField("location_id",say("Location","地点"),state.locations.map(l=>[l.location_id,l.name]),r.location_id||store?.locationId)+
        selectField("ingredient_id",say("Ingredient","原料"),state.ingredients.map(i=>[i.id,i.name+" ("+i.unit+")"]),r.ingredient_id)+
        '<p class="maintenance-hint">'+say("Existing stock is adjusted by a signed delta; opening balances are only for new inventory.","已有库存填写增减量，正数增加、负数减少；期初库存只用于新建库存。")+'</p>'+
        field("on_hand",say("Opening / current stock","期初 / 当前库存"),r.on_hand??"0","number",'step="0.001" min="0" '+(r.inventory_id?'readonly':'required'))+
        field("adjustment",say("Adjustment (+ / −)","库存增减量"),"0","number",'step="0.001" required '+(!r.inventory_id?'readonly':''))+
        field("capacity",say("Capacity","容量"),r.capacity??"","number",'step="0.001" min="0" required')+
        field("reorder_point",say("Reorder point","补货点"),r.reorder_point??"0","number",'step="0.001" min="0" required')+
        field("reserve_level",say("Reserve level","保留量"),r.reserve_level??"0","number",'step="0.001" min="0" required');
    }
    byId("base-fields").innerHTML=html;
    if (kind==="inventory") {
      let pairSequence=0;
      const syncPair=async()=>{
        const token=++pairSequence,button=byId('base-editor').querySelector('button[type="submit"]');button.disabled=true;
        try{
        const data=await DataAPI.get('directory',{kind:'inventory',location_id:byId('base-location_id').value,ingredient_id:byId('base-ingredient_id').value});
        if(token!==pairSequence||fieldToken!==fieldGeneration||byId('base-kind').value!=='inventory')return;
        const r=data.records[0];
        if(r&&!byId('base-record').querySelector('option[value="'+r.inventory_id+'"]'))byId('base-record').insertAdjacentHTML('beforeend',option(r.inventory_id,r.name));
        byId("base-record").value=r?.inventory_id||"";
        baseRecord=byId("base-record").value;
        byId("base-on_hand").value=r?.on_hand??"0";byId("base-on_hand").readOnly=!!r;
        byId("base-adjustment").value="0";byId("base-adjustment").readOnly=!r;
        ["capacity","reorder_point","reserve_level"].forEach(k=>byId("base-"+k).value=r?.[k]??(k==="capacity"?"":"0"));
        const isCenter=state.locations.find(l=>String(l.location_id)===byId("base-location_id").value)?.location_type==="CENTER";
        const capacity=byId("base-capacity");capacity.required=!isCenter;capacity.disabled=isCenter;
        capacity.type=isCenter?"text":"number";
        if(isCenter)capacity.value=say("Unlimited","无上限");
        button.disabled=false;
        }catch(error){showError(error);}
      };
      byId("base-location_id").onchange=byId("base-ingredient_id").onchange=syncPair;
      if(state.locations.length&&state.ingredients.length)syncPair();
    }
  }
  byId("base-kind").onchange=()=>{if(!discard()){byId("base-kind").value=baseKind;return;}dirty=false;byId("base-record").value="";baseSearch.value='';baseKind=byId('base-kind').value;loadBase(1,true).catch(showError);};
  byId("base-record").onchange=()=>{if(!discard()){byId("base-record").value=baseRecord;return;}dirty=false;baseFields();};
  byId("base-editor").onsubmit=e=>{
    e.preventDefault();
    const body=Object.fromEntries(new FormData(e.currentTarget));body.kind=byId("base-kind").value;
    body.id=byId("base-record").value?Number(byId("base-record").value):null;
    if (body.kind==="location"){body.grid_x=Number(body.grid_x);body.grid_y=Number(body.grid_y);}
    save(e.currentTarget,body,r=>{if(body.kind==="location"&&body.location_type==="CENTER"&&!body.id){centers.select(r.id);tab("centers");}});
  };
  function tab(name) {
    activeTab=name;renderSelectors();
    const params=new URLSearchParams(location.search);params.set("tab",name);
    if(name!=="base")params.delete("new_center");
    if(name==="centers"&&centers.selectedId())params.set("center_id",centers.selectedId());
    history.replaceState(null,"","?"+params);
    document.querySelectorAll("[data-maint-tab]").forEach(b=>{
      const active=b.dataset.maintTab===name;b.classList.toggle("active",active);b.setAttribute("aria-selected",String(active));
      byId("maintenance-"+b.dataset.maintTab).hidden=!active;
    });
  }
  document.querySelectorAll("[data-maint-tab]").forEach(b=>b.onclick=()=>{
    if(!discard())return;dirty=false;renderSelectors();loadDrink();loadEmployee();baseFields();centers.render();tab(b.dataset.maintTab);
  });
  renderSelectors();await loadDrinks(1,true);await loadEmployees(1,true);await loadBase(1,true);await centers.render();
  const requested=new URLSearchParams(location.search).get("tab");
  tab(requested==="centers"?"centers":requested==="base"||!store||!state.ingredients.length||!state.categories.length?"base":"catalog");
  if(new URLSearchParams(location.search).get("new_center")==="1")byId("base-location_type").value="CENTER";
}
Object.assign(I18N.zh, {
  maintenance_title: "业务资料维护", maintenance_intro: "管理门店菜单、员工分类与转运中心原料库存。",
  maintenance_view: "查看门店", maintenance_local: "修改将保存到数据库。",
  maintenance_catalog: "菜单与配方", maintenance_staff: "员工与分类", maintenance_drinks: "饮品",
  maintenance_add_drink: "新增饮品", maintenance_search: "搜索饮品", maintenance_edit_drink: "编辑饮品",
  maintenance_details: "饮品资料", maintenance_global: "名称、分类、描述与配方由所有门店共用。",
  maintenance_drink_name: "饮品名称", maintenance_category: "分类", maintenance_description: "描述",
  maintenance_store_menu: "当前门店菜单", maintenance_price: "售价（元）", maintenance_available: "在当前门店上架",
  maintenance_recipe: "每标准杯配方", maintenance_recipe_hint: "同一种原料只添加一次，用量必须为正数，最多保留三位小数。",
  maintenance_add_ingredient: "添加原料", maintenance_discard: "放弃修改", maintenance_save_drink: "保存饮品与配方",
  maintenance_team_hint: "选择当前门店的一位员工。", maintenance_edit_staff: "编辑员工",
  maintenance_staff_details: "员工资料", maintenance_role: "角色", maintenance_assigned: "负责的饮品分类",
  maintenance_skills_hint: "员工可制作其负责分类中的饮品。", maintenance_save_staff: "保存员工",
  maintenance_ingredient: "原料", maintenance_amount: "用量", maintenance_remove: "移除",
  maintenance_on: "已上架", maintenance_off: "未上架", maintenance_not_offered: "尚未加入本店菜单",
  maintenance_empty: "没有匹配的饮品。", maintenance_saved: "已保存。打开或刷新门店菜单即可查看修改。",
  maintenance_staff_saved: "已保存员工资料与负责分类。", maintenance_invalid_drink: "请填写名称、分类与有效的正数售价。",
  maintenance_invalid_recipe: "请至少添加一种原料，用量须为正数，同一种原料不可重复。",
  maintenance_invalid_employee: "请填写姓名、登录名与角色。", maintenance_duplicate_login: "此登录名已被其他员工使用。",
  maintenance_storage_error: "未能保存修改。已保留表单内容，请重试。",
  maintenance_unsaved: "是否放弃尚未保存的修改？", maintenance_no_skills: "尚未分配分类",
});
