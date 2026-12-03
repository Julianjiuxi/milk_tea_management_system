// Database-backed screens; all business writes are validated by PHP.
const byId = id => document.getElementById(id);
const escapeHtml = value => String(value ?? "").replace(/[&<>"']/g, c => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
}[c]));
const money = value => Number(value || 0).toFixed(2);
const say = (en, zh) => LANG === "zh" ? zh : en;
const emptyRow = () => '<p class="list-empty">' + say("No records yet.", "暂无记录。") + '</p>';
const option = (value, name) => '<option value="' + escapeHtml(value) + '">' + escapeHtml(name) + '</option>';
Object.assign(I18N.en, {
  auth_network_error: "Cannot reach the server. Check your connection.",
  auth_server_error: "The server could not complete this request.",
  maintenance_local: "Changes are saved to the database.",
  manual_only: "Manual dispatch", store_per_10min: "",
});
Object.assign(I18N.zh, {
  auth_network_error: "无法连接服务器，请检查连接。",
  auth_server_error: "服务器未能完成本次请求。",
  maintenance_local: "修改将保存到数据库。",
  manual_only: "人工确认调拨", store_per_10min: "",
});
function showError(error) {
  const target = document.querySelector(".modal-mask.show .modal-dialog") || document.querySelector("main") || document.body;
  let box = target.querySelector(":scope > .live-error");
  if (!box) {
    box = document.createElement("p"); box.className = "maintenance-feedback is-error live-error";
    box.setAttribute("role", "alert"); target.prepend(box);
  }
  box.textContent = error.message || String(error);
}
async function busy(button, work) {
  if (button.disabled) return;
  button.disabled = true;
  try { await work(); } catch (e) { showError(e); } finally { button.disabled = false; }
}
async function guardPages() {
  const role = document.body.dataset.requireRole;
  if (!role) return true;
  try {
    const { user } = await DataAPI.request("session_check.php");
    if (user.role !== role) {
      location.replace(role === "admin" ? "admin-login.html" : "login.html"); return false;
    }
    const welcome = document.querySelector('[data-i18n="welcome_back"]');
    if (welcome) welcome.textContent = say("Welcome back, ", "欢迎回来，") + user.name;
    return true;
  } catch (e) {
    if ([401,403].includes(e.status)) location.replace(role === "admin" ? "admin-login.html" : "login.html");
    else showError(e);
    return false;
  }
}
function initLogout() {
  document.querySelectorAll("[data-logout]").forEach(button => button.addEventListener("click", async e => {
    e.preventDefault();
    try { await DataAPI.request("logout.php", {}); location.replace("index.html"); }
    catch (error) { showError(error); }
  }));
}
function initStores() {
  const list = byId("store-list") || byId("admin-store-list");
  if (!list) return;
  const admin = list.id === "admin-store-list";
  function render() {
    const keyword = (byId("store-search") || byId("admin-store-search"))?.value.toLowerCase() || "";
    list.innerHTML = Catalog.stores.filter(s => (s.name + " " + s.location).toLowerCase().includes(keyword)).map(s =>
      '<li class="list-row"><a class="live-record-link" href="' + (admin ? "admin-store-menu" : "menu") + '.html?store_id=' + s.id + '"><div class="row-main"><span class="row-name">' + escapeHtml(s.name) + '</span></div><div class="row-sub">' + escapeHtml(s.location) + '</div></a></li>'
    ).join("") || '<li class="list-empty">' + t("empty_stores") + '</li>';
  }
  (byId("store-search") || byId("admin-store-search"))?.addEventListener("input", render);
  render();
}
function initMenu() {
  const list = byId("menu-list");
  if (!list) return;
  const store = Catalog.resolveStore();
  if (!store) { list.innerHTML = emptyRow(); byId("checkout-btn").disabled = true; return; }
  byId("menu-store-name").textContent = store.name;
  const menu = Catalog.menuFor(store.id), categories = [...new Set(menu.map(d => d.cat))];
  let active = categories[0], sending = false;
  const cart = {};
  function renderMenu() {
    byId("menu-tabs").innerHTML = categories.map(c => '<button type="button" class="menu-tab' + (c===active?' active':'') + '" data-category="' + escapeHtml(c) + '">' + escapeHtml(c) + '</button>').join("");
    byId("menu-tabs").querySelectorAll("button").forEach(button => button.onclick = () => { active=button.dataset.category; renderMenu(); });
    list.innerHTML = menu.filter(d=>d.cat===active).map(d =>
      '<button type="button" class="drink-row live-drink ' + (d.isAvailable?'drink-available':'drink-soldout') + '" data-drink="' + d.id + '" ' + (!d.isAvailable?'disabled':'') + '><span class="drink-name">' + escapeHtml(d.name) + (!d.isAvailable?' '+t("sold_out"):'') + '</span><span class="drink-price">¥' + money(d.price) + '</span></button>'
    ).join("") || emptyRow();
    list.querySelectorAll("[data-drink]").forEach(button => button.onclick = () => {
      if (sending) return;
      cart[button.dataset.drink]=Math.min(9999,(cart[button.dataset.drink]||0)+1); renderCart();
    });
  }
  function totals() {
    let count=0, cents=0;
    for (const [id,qty] of Object.entries(cart)) { count+=qty; cents+=Math.round(menu.find(d=>d.id===Number(id)).price*100)*qty; }
    byId("cart-count").textContent=t("cart_items_count",{n:count});
    byId("cart-total").textContent=byId("sheet-total").textContent="¥"+money(cents/100);
  }
  function renderCart() {
    byId("cart-items").innerHTML=Object.entries(cart).map(([id,qty])=>{
      const d=menu.find(d=>d.id===Number(id));
      return '<li class="cart-item" data-id="'+id+'"><span class="cart-item-name">'+escapeHtml(d.name)+'</span><span class="qty-ctrl"><button type="button" class="qty-btn" data-step="-1">−</button><input class="qty-input" type="number" min="1" max="9999" step="1" required value="'+qty+'" aria-label="'+escapeHtml(t("cart_quantity",{name:d.name}))+'"><button type="button" class="qty-btn" data-step="1">+</button></span><span class="cart-item-price">¥'+money(qty*d.price)+'</span></li>';
    }).join("") || '<li class="cart-empty">'+t("cart_empty")+'</li>';
    byId("cart-items").querySelectorAll(".cart-item").forEach(li=>{
      const id=li.dataset.id;
      li.querySelectorAll("button").forEach(button=>button.onclick=()=>{
        if (sending) return;
        cart[id]=Math.min(9999,cart[id]+Number(button.dataset.step));
        if (cart[id]<=0) delete cart[id]; renderCart();
      });
      const input=li.querySelector("input");
      input.oninput=()=>{
        const q=Number(input.value);
        input.setCustomValidity(Number.isInteger(q)&&q>0&&q<=9999?"":t("order_quantity"));
        if (!input.checkValidity()) return;
        cart[id]=q;
        li.querySelector(".cart-item-price").textContent="¥"+money(q*menu.find(d=>d.id===Number(id)).price);
        totals();
      };
    }); totals();
  }
  const sheet=show=>{byId("sheet-mask").classList.toggle("show",show);byId("cart-sheet").classList.toggle("show",show);};
  byId("cart-bar").onclick=()=>{renderCart();sheet(true);};
  byId("sheet-mask").onclick=()=>sheet(false);
  byId("fail-close").onclick=()=>byId("fail-mask").classList.remove("show");
  byId("checkout-btn").onclick=async()=>{
    if (sending) return;
    const invalid=[...byId("cart-items").querySelectorAll("input")].find(i=>!i.checkValidity());
    if (invalid) {invalid.reportValidity();return;}
    sending=true; byId("checkout-btn").disabled=true;
    byId("cart-items").querySelectorAll("input,button").forEach(el=>el.disabled=true);
    try {
      const result=await DataAPI.write("checkout",{store_id:store.id,items:Object.entries(cart).map(([id,quantity])=>({drink_id:Number(id),quantity}))});
      const order=result.order;
      byId("success-order-no").textContent="#"+order.id;
      byId("success-store").textContent=order.store;
      byId("success-time").textContent=order.time;
      byId("success-items").innerHTML=order.items.map(i=>'<li class="success-item"><span>'+escapeHtml(i.name)+' × '+i.qty+' · '+escapeHtml(i.maker)+'</span><span>¥'+money(i.qty*i.price)+'</span></li>').join("");
      byId("success-total").textContent="¥"+money(order.items.reduce((n,i)=>n+i.qty*Math.round(i.price*100),0)/100);
      Object.keys(cart).forEach(id=>delete cart[id]); renderCart(); sheet(false);
      byId("success-mask").classList.add("show");
    } catch(error) {
      byId("fail-items").innerHTML='<li class="fail-item">'+escapeHtml(error.message)+'</li>'+
        (error.details?.shortages||[]).map(i=>'<li class="fail-item"><span>'+escapeHtml(i.name)+' ('+escapeHtml(i.unit)+')</span><span>'+escapeHtml(t("fail_short",{need:i.need,left:i.stock}))+'</span></li>').join("");
      if (!error.status) byId("fail-items").insertAdjacentHTML("beforeend",'<li>'+say("If the connection was interrupted after submission, check My Orders before retrying.","若提交后连接中断，请先查看“我的订单”再决定是否重试。")+'</li>');
      sheet(false);byId("fail-mask").classList.add("show");
    } finally {
      sending=false;byId("checkout-btn").disabled=false;
      byId("cart-items").querySelectorAll("input,button").forEach(el=>el.disabled=false);
    }
  };
  renderMenu();renderCart();
}
async function initOrders() {
  const list=byId("order-list"); if (!list) return;
  let offset=0;
  const more=document.createElement("button");more.type="button";more.className="btn btn-outline";more.textContent=say("Load more","加载更多");list.after(more);
  async function load() {
    const data=await DataAPI.get("orders",{offset});
    if (!offset&&!data.orders.length) list.innerHTML='<li class="list-empty">'+t("empty_orders")+'</li>';
    for (const o of data.orders) {
      const li=document.createElement("li");li.className="list-row";
      li.innerHTML='<details><summary><span class="row-name">'+escapeHtml(o.time)+'</span><span class="row-sub"> · '+escapeHtml(o.store)+' · #'+o.id+'</span></summary><div class="order-detail">'+o.items.map(i=>'<div class="order-detail-row"><span>'+escapeHtml(i.name)+' × '+i.qty+' · '+escapeHtml(i.maker)+'</span><span>¥'+money(i.qty*i.price)+'</span></div>').join("")+'<div class="order-detail-total">'+t("label_total")+' ¥'+money(o.items.reduce((n,i)=>n+i.qty*Math.round(i.price*100),0)/100)+'</div></div></details>';
      list.append(li);
    }
    offset+=data.orders.length;more.hidden=offset>=data.total;
  }
  more.onclick=()=>busy(more,load);await load();
}
function renderTable(headers, values) {
  return '<div class="live-table-scroll"><table class="live-table"><thead><tr>'+headers.map(h=>'<th>'+escapeHtml(h)+'</th>').join("")+'</tr></thead><tbody>'+values.map(row=>'<tr>'+row.map(v=>'<td>'+escapeHtml(v)+'</td>').join("")+'</tr>').join("")+'</tbody></table></div>';
}
function initAdminStoreMenu() {
  const list=byId("admin-menu-list");if (!list) return;
  const store=Catalog.resolveStore();
  if (!store) {list.innerHTML=emptyRow();return;}
  byId("admin-store-name").textContent=store.name;
  byId("btn-maintenance").href="admin-maintenance.html?store_id="+store.id;
  const menu=Catalog.menuFor(store.id),cats=[...new Set(menu.map(d=>d.cat))];
  let active=cats[0];
  function render() {
    byId("admin-menu-tabs").innerHTML=cats.map(c=>'<button type="button" class="menu-tab '+(active===c?'active':'')+'" data-cat="'+escapeHtml(c)+'">'+escapeHtml(c)+'</button>').join("");
    byId("admin-menu-tabs").querySelectorAll("button").forEach(b=>b.onclick=()=>{active=b.dataset.cat;render();});
    list.innerHTML=menu.filter(d=>d.cat===active).map(d=>'<button type="button" class="drink-row live-drink" data-id="'+d.id+'"><span class="drink-name">'+escapeHtml(d.name)+(d.isAvailable?'':' '+t("sold_out"))+'</span><span class="drink-price">¥'+money(d.price)+'</span></button>').join("")||emptyRow();
    list.querySelectorAll("button").forEach(b=>b.onclick=()=>{
      const d=menu.find(d=>d.id===Number(b.dataset.id));
      byId("recipe-title").textContent=d.name;
      byId("recipe-list").innerHTML=(Catalog.snapshot().recipes[d.id]||[]).map(r=>{
        const i=Catalog.ingredients.find(i=>i.id===r.ing);
        return '<li class="recipe-row"><span>'+escapeHtml(i?.name)+'</span><span>'+r.qty+' '+escapeHtml(i?.unit)+'</span></li>';
      }).join("")||emptyRow(); byId("recipe-mask").classList.add("show");
    });
  }
  byId("recipe-close").onclick=()=>byId("recipe-mask").classList.remove("show");
  const close=()=>{byId("drawer-mask").classList.remove("show");byId("summary-drawer").classList.remove("show");byId("staff-drawer").classList.remove("show");};
  byId("drawer-mask").onclick=byId("summary-close").onclick=byId("staff-close").onclick=close;
  byId("btn-staff").onclick=()=>{
    const state=Catalog.snapshot();
    byId("staff-list").innerHTML=state.employees.filter(e=>e.storeId===store.id).map(e=>'<li class="list-row"><div class="row-name">'+escapeHtml(e.name)+'</div><div class="row-sub">'+escapeHtml(loc(ROLE_ZH,e.role))+' · '+escapeHtml(e.loginName)+'</div><div class="row-sub">'+escapeHtml(e.categoryIds.map(id=>state.categories.find(c=>c.id===id)?.name).join(" · "))+'</div></li>').join("")||emptyRow();
    byId("drawer-mask").classList.add("show");byId("staff-drawer").classList.add("show");
  };
  byId("btn-summary").onclick=()=>{
    byId("inv-list").innerHTML=Catalog.inventoryFor(store.id).map(i=>'<li class="list-row"><div class="row-name">'+escapeHtml(i.name)+' · '+i.on_hand+' / '+(i.capacity===null?say("Unlimited","无上限"):i.capacity)+' '+escapeHtml(i.unit)+'</div><p class="row-sub">'+say("Reorder / reserve / incoming","补货点 / 保留量 / 在途")+'：'+i.reorder_point+' / '+i.reserve_level+' / '+i.in_transit+'</p><button class="btn btn-outline btn-sm" data-ledger="'+i.inventory_id+'">'+say("Movements","库存流水")+'</button><div class="ledger-result"></div></li>').join("")||emptyRow();
    byId("inv-list").querySelectorAll("[data-ledger]").forEach(b=>b.onclick=()=>busy(b,async()=>{
      const data=await DataAPI.get("movements",{inventory_id:b.dataset.ledger});
      b.nextElementSibling.innerHTML='<p class="maintenance-hint">'+say("Latest 100 movements","最近 100 条流水")+'</p>'+renderTable([say("Time","时间"),say("Type","类型"),say("Change","变动")],data.movements.map(m=>[m.occurred_at,m.movement_type,m.quantity_delta]));
    }));
    byId("drawer-mask").classList.add("show");byId("summary-drawer").classList.add("show");
  };
  const manage=byId("confirm-changes");manage.disabled=false;manage.removeAttribute("data-i18n");manage.textContent=say("Manage inventory","维护库存");manage.onclick=()=>location.href="admin-maintenance.html?store_id="+store.id+"&tab=base";
  render();
}
async function initAdminTransfer() {
  if (!byId("req-list")) return;
  let data;
  const load=async()=>{data=await DataAPI.get("transfers");render();};
  byId("mode-label").textContent=say("Manual","手动");
  byId("transfer-tabs").querySelectorAll("button").forEach(b=>b.onclick=()=>{
    byId("transfer-tabs").querySelectorAll("button").forEach(x=>x.classList.toggle("active",x===b));
    byId("panel-requests").classList.toggle("hidden",b.dataset.tab!=="requests");
    byId("panel-transfers").classList.toggle("hidden",b.dataset.tab!=="transfers");
  });
  byId("req-close").onclick=()=>byId("req-mask").classList.remove("show");
  byId("tr-close").onclick=()=>byId("tr-mask").classList.remove("show");
  ["req-search","tr-search","req-filter","tr-filter"].forEach(id=>byId(id).addEventListener(id.includes("search")?"input":"change",()=>render()));
  function render() {
    const search=byId("req-search").value.toLowerCase(),filter=byId("req-filter").value;
    const requests=data.requests.filter(r=>{
      const active=["OPEN","PARTIAL"].includes(r.status);
      return (filter==="all"||(filter==="active"?active:!active))&&[r.location_name,r.ingredient_name,r.created_at,String(r.request_id)].join(" ").toLowerCase().includes(search);
    });
    byId("req-list").innerHTML=requests.map(r=>'<li class="list-row"><button class="live-record-button" data-request="'+r.request_id+'"><div class="row-main"><span class="row-name">#'+r.request_id+' · '+escapeHtml(r.location_name)+' · '+escapeHtml(r.ingredient_name)+'</span><span class="row-sub">'+r.status+'</span></div><div class="row-sub">'+escapeHtml(r.created_at)+' · '+say("Unassigned","待安排")+' '+r.remaining+' '+escapeHtml(r.unit)+'</div></button></li>').join("")||emptyRow();
    byId("req-list").querySelectorAll("button").forEach(b=>b.onclick=()=>requestDetail(data.requests.find(r=>String(r.request_id)===b.dataset.request)));
    const trSearch=byId("tr-search").value.toLowerCase(),trFilter=byId("tr-filter").value;
    const transfers=data.transfers.filter(r=>(trFilter==="all"||r.status===trFilter)&&[r.transfer_id,r.source_name,r.destination_name,...r.items.map(i=>i.name)].join(" ").toLowerCase().includes(trSearch));
    byId("tr-list").innerHTML=transfers.map(r=>'<li class="list-row"><button class="live-record-button" data-transfer="'+r.transfer_id+'"><div class="row-main"><span class="row-name">#'+r.transfer_id+' · '+escapeHtml(r.source_name)+' / '+escapeHtml(r.destination_name)+'</span><span class="row-sub">'+r.status+'</span></div><div class="row-sub">'+escapeHtml(r.dispatched_at)+'</div></button></li>').join("")||emptyRow();
    byId("tr-list").querySelectorAll("button").forEach(b=>b.onclick=()=>transferDetail(data.transfers.find(r=>String(r.transfer_id)===b.dataset.transfer)));
    let limit=byId("transfer-limit");
    if (!limit) {limit=document.createElement("p");limit.id="transfer-limit";limit.className="maintenance-hint";byId("transfer-tabs").after(limit);}
    limit.textContent=say("Showing up to 200 requests and transfers; active records first. Total: ","最多显示各 200 条，活动记录优先。总记录数：")+data.request_total+" / "+data.transfer_total;
  }
  function requestDetail(r) {
    byId("req-title").textContent="#"+r.request_id+" · "+r.ingredient_name;
    const active=["OPEN","PARTIAL"].includes(r.status);
    byId("req-body").innerHTML='<p>'+escapeHtml(r.location_name)+' · '+r.status+'</p>'+renderTable(
      [say("Requested","请求量"),say("Received","已到达"),say("In transit","在途"),say("Unassigned","待安排")],
      [[r.requested_quantity,r.received,r.in_transit,r.remaining]])+
      (active&&Number(r.remaining)>0&&r.candidates.length?
      '<form id="dispatch-form" class="live-form"><div class="field"><label for="dispatch-source">'+say("Source","来源")+'</label><select id="dispatch-source">'+r.candidates.map(c=>option(c.location_id,c.name+" · "+say("available ","可调出 ")+c.available+" "+r.unit)).join("")+'</select></div><div class="field"><label for="dispatch-quantity">'+say("Quantity","数量")+' ('+escapeHtml(r.unit)+')</label><input id="dispatch-quantity" type="number" step="0.001" min="0.001" max="'+r.remaining+'" required></div><button class="btn btn-solid" type="submit">'+say("Confirm and dispatch","确认并发货")+'</button></form>':'<p class="maintenance-hint">'+say("No unassigned quantity or no available source.","当前无待安排数量，或无可用来源。")+'</p>')+
      (active?'<button id="cancel-request" class="btn btn-outline" '+(Number(r.in_transit)>0?'disabled':'')+'>'+say("Cancel request","取消请求")+'</button>':"");
    const form=byId("dispatch-form");
    if (form) form.onsubmit=e=>{e.preventDefault();busy(form.querySelector("button"),async()=>{
      await DataAPI.write("dispatch",{source_location_id:Number(byId("dispatch-source").value),destination_location_id:Number(r.location_id),items:[{request_id:r.request_id,quantity:byId("dispatch-quantity").value}]});
      byId("req-mask").classList.remove("show");await load();
    });};
    if (byId("cancel-request")) byId("cancel-request").onclick=()=>busy(byId("cancel-request"),async()=>{
      await DataAPI.write("cancel_request",{request_id:r.request_id});byId("req-mask").classList.remove("show");await load();
    });
    byId("req-mask").classList.add("show");
  }
  function transferDetail(r) {
    byId("tr-title").textContent="#"+r.transfer_id;
    byId("tr-body").innerHTML='<p>'+escapeHtml(r.source_name)+' / '+escapeHtml(r.destination_name)+' · '+r.status+'</p><p>'+say("Dispatched: ","发货：")+escapeHtml(r.dispatched_at)+'</p><p>'+say("Received: ","签收：")+escapeHtml(r.received_at||"—")+'</p><p>'+say("Advisory ETA: ","参考到达时间：")+escapeHtml(r.expected_arrival_at||"—")+'</p>'+
      renderTable([say("Ingredient","原料"),say("Quantity","数量"),say("Request","请求")],r.items.map(i=>[i.name,i.quantity+" "+i.unit,"#"+i.request_id]))+
      (r.status==="IN_TRANSIT"?'<button class="btn btn-solid" id="receive-transfer">'+say("Receive now","立即签收")+'</button>':"");
    if (byId("receive-transfer")) byId("receive-transfer").onclick=()=>busy(byId("receive-transfer"),async()=>{
      await DataAPI.write("receive",{transfer_id:r.transfer_id});byId("tr-mask").classList.remove("show");await load();
    });
    byId("tr-mask").classList.add("show");
  }
  await load();
}
async function initAdminStats() {
  if (!byId("ing-result")) return;
  const data=await DataAPI.get("statistics"), state=Catalog.snapshot();
  document.querySelectorAll(".stats-tabs [data-panel]").forEach(b=>b.onclick=()=>{
    document.querySelectorAll(".stats-tabs [data-panel]").forEach(x=>x.classList.toggle("active",b===x));
    ["ingredient","sales","transfer"].forEach(id=>byId("panel-"+id).classList.toggle("hidden",id!==b.dataset.panel));
  });
  const locationOptions=state.locations.map(l=>option(l.location_id,l.name)).join("");
  const ingredientOptions=state.ingredients.map(i=>option(i.id,i.name+" ("+i.unit+")")).join("");
  byId("ing-filter-store").innerHTML=byId("tr-store").innerHTML=locationOptions;
  byId("ing-filter-ing").innerHTML=byId("tr-ing").innerHTML=ingredientOptions;
  const note=document.createElement("p");note.className="maintenance-hint";note.textContent=data.period.start_date+" – "+data.period.end_date+" · "+say("Database records; no synthetic history. Ingredient units are kept separate.","数据库业务记录；没有补造历史数据，各种原料按自身单位统计。");document.querySelector(".stats-tabs").after(note);
  function ingredient() {
    const loc=byId("ing-filter-store").value,ing=byId("ing-filter-ing").value;
    const inv=state.inventory.find(v=>String(v.location_id)===loc&&String(v.ingredient_id)===ing);
    const rows=data.movements.filter(v=>String(v.location_id)===loc&&String(v.ingredient_id)===ing);
    byId("ing-result").innerHTML=(inv?'<p>'+say("Current stock / capacity / incoming: ","当前库存 / 容量 / 在途：")+inv.on_hand+" / "+(inv.capacity===null?say("Unlimited","无上限"):inv.capacity)+" / "+inv.in_transit+" "+escapeHtml(inv.unit)+'</p>':emptyRow())+renderTable([say("Date","日期"),say("Net stock movement","库存净变动")],rows.map(r=>[r.day,r.delta]));
  }
  function salesOptions() {
    const dim=byId("sales-dim").value;
    const choices=dim==="store"?state.stores:dim==="category"?state.categories:state.drinks;
    byId("sales-target").innerHTML=choices.map(c=>option(c.id,c.name)).join("");sales();
  }
  function sales() {
    const dim=byId("sales-dim").value,id=byId("sales-target").value,group={};
    for (const row of data.sales.filter(r=>String(r[dim+"_id"])===id)) {
      group[row.day] ||= {cups:0,cents:0}; group[row.day].cups+=Number(row.cups);group[row.day].cents+=Math.round(Number(row.revenue)*100);
    }
    byId("sales-result").innerHTML=Object.keys(group).length?renderTable([say("Date","日期"),say("Cups","杯数"),say("Revenue (¥)","销售额（元）")],Object.entries(group).map(([day,v])=>[day,v.cups,money(v.cents/100)])):emptyRow();
  }
  function transfer() {
    const rows=data.transfers.filter(r=>String(r.destination_location_id)===byId("tr-store").value&&String(r.ingredient_id)===byId("tr-ing").value);
    byId("tr-result").innerHTML=rows.length?renderTable([say("Date","日期"),say("Received quantity","签收数量"),say("Mean transit minutes","平均运输分钟")],rows.map(r=>[r.day,r.quantity,Number(r.minutes).toFixed(2)])):emptyRow();
  }
  ["ing-filter-store","ing-filter-ing"].forEach(id=>byId(id).onchange=ingredient);
  ["tr-store","tr-ing"].forEach(id=>byId(id).onchange=transfer);
  byId("sales-dim").onchange=salesOptions;byId("sales-target").onchange=sales;
  ingredient();salesOptions();transfer();
}
document.addEventListener("DOMContentLoaded", async()=>{
  applyI18n();mountLangToggle();initAuth();initAdminLogin();initLogout();
  const timing=document.createElement("p");timing.className="api-timing";timing.setAttribute("aria-live","polite");document.body.append(timing);
  document.addEventListener("api-timing",e=>{timing.textContent=say("SQL time: ","SQL 耗时：")+e.detail.query+" ms · "+say("Server processing: ","服务端处理耗时：")+e.detail.elapsed+" ms";});
  if (!await guardPages()) return;
  try {
    if (document.querySelector("#store-list,#menu-list,#admin-store-list,#admin-menu-list,#maintenance-store,#ing-result")) await Catalog.refresh();
    initStores();initMenu();initAdminStoreMenu();
    await initOrders();await initAdminTransfer();await initAdminStats();
    if (typeof initMaintenance==="function") await initMaintenance();
  } catch(error) {showError(error);}
});
