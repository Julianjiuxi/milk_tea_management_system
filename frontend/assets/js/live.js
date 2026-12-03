// Database-backed screens; all business writes are validated by PHP.
const byId = id => document.getElementById(id);
const escapeHtml = value => String(value ?? "").replace(/[&<>"']/g, c => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
}[c]));
const money = value => Number(value || 0).toFixed(2);
const say = (en, zh) => LANG === "zh" ? zh : en;
const emptyRow = () => '<p class="list-empty">' + say("No records yet.", "暂无记录。") + '</p>';
const option = (value, name) => '<option value="' + escapeHtml(value) + '">' + escapeHtml(name) + '</option>';
function debounce(work, delay=350) {
  let timer;return (...args)=>{clearTimeout(timer);timer=setTimeout(()=>Promise.resolve(work(...args)).catch(showError),delay);};
}
function mountPager(anchor, onPage) {
  const box=document.createElement("div");box.className="server-pager";
  box.innerHTML='<button type="button" class="btn btn-outline btn-sm" data-prev>'+say("Previous","上一页")+'</button><div class="pager-jump"><label>'+say("Page","页码")+' <input type="number" min="1" value="1" aria-label="'+say("Page number","页码")+'"></label> <span></span><button type="button" data-go class="btn btn-outline btn-sm">'+say("Go","跳转")+'</button></div><button type="button" class="btn btn-outline btn-sm" data-next>'+say("Next","下一页")+'</button>';
  anchor.after(box);let current={page:1,pages:1,total:0},loading=false;
  const go=page=>{if(!loading)Promise.resolve(onPage(Math.max(1,Math.min(current.pages,page)))).catch(showError);};
  box.querySelector('[data-prev]').onclick=()=>go(current.page-1);box.querySelector('[data-next]').onclick=()=>go(current.page+1);
  box.querySelector('[data-go]').onclick=()=>{const input=box.querySelector('input');if(input.reportValidity())go(Number(input.value));};
  box.querySelector('input').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();e.stopPropagation();box.querySelector('[data-go]').click();}};
  function update(p=current){current=p;box.querySelector('input').value=p.page;box.querySelector('input').max=p.pages;box.querySelector('span').textContent='/ '+p.pages+' · '+p.total+say(' records',' 条');box.querySelector('[data-prev]').disabled=loading||p.page<=1;box.querySelector('[data-next]').disabled=loading||p.page>=p.pages;}
  return {update,busy(value){loading=value;box.querySelectorAll('input,button').forEach(x=>x.disabled=value);update();},element:box};
}
function mountHistoryFilters(anchor,onApply,{search=false,extra=""}={}) {
  const form=document.createElement('form');form.className='history-filters';
  form.innerHTML=(search?'<label>'+say('Search all history','搜索完整历史')+'<input name="q" type="search" maxlength="100"></label>':'')+
    '<label>'+say('From','开始日期')+'<input name="start" type="date"></label><label>'+say('Through','结束日期')+'<input name="end" type="date"></label>'+extra+
    '<button type="submit" class="btn btn-outline btn-sm">'+say('Apply filters','应用筛选')+'</button><button type="reset" class="btn btn-outline btn-sm">'+say('Reset','重置')+'</button>';
  anchor.before(form);
  const values=()=>Object.fromEntries(new FormData(form));
  let applied=values();
  form.onsubmit=e=>{e.preventDefault();const next=values();if(next.start&&next.end&&next.start>next.end){showError(new Error(say('Start date must not be after end date.','开始日期不能晚于结束日期。')));return;}applied=next;Promise.resolve(onApply()).catch(showError);};
  form.onreset=()=>{setTimeout(()=>{applied=values();Promise.resolve(onApply()).catch(showError);},0);};
  return {values:()=>({...applied}),element:form};
}
async function mountLedger(container,inventoryId) {
  container.innerHTML='';const result=document.createElement('div');container.append(result);let sequence=0;
  const filters=mountHistoryFilters(result,()=>load(1),{extra:'<label>'+say('Type','类型')+'<select name="status">'+option('',say('All movements','全部流水'))+['OPENING','ADJUSTMENT','CONSUMPTION','DISPATCH','RECEIPT'].map(s=>option(s,s)).join('')+'</select></label>'});
  const pager=mountPager(result,load);
  async function load(page=1){const token=++sequence;pager.busy(true);try{const data=await DataAPI.get('movements',{inventory_id:inventoryId,page,...filters.values()});if(token!==sequence)return;result.innerHTML=renderTable([say('Time','时间'),say('Type','类型'),say('Change','变动'),say('Order item / transfer item','订单明细 / 调拨明细')],data.movements.map(m=>[m.occurred_at,m.movement_type,m.quantity_delta,(m.order_item_id?'O#'+m.order_item_id:'')+(m.transfer_item_id?'T#'+m.transfer_item_id:'')]));pager.update(data.pagination);}finally{if(token===sequence)pager.busy(false);}}
  await load();
}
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
async function mountDeploymentNotice() {
  const {deployment}=await DataAPI.getDeployment();
  if(!deployment?.instance && !deployment?.read_only)return;
  const note=document.createElement('aside');note.className='deployment-notice';note.setAttribute('aria-label',say('System environment','系统环境'));
  const title=document.createElement('strong');
  title.textContent=deployment.read_only?say('Historical demo · Read only','历史演示 · 只读'):say('Base system · Business editing','基础系统 · 可操作');
  note.append(title);
  if(deployment.read_only){
    const text=document.createElement('span');text.textContent=say('Browse recorded data. Place orders and make changes in the base system.','查看历史数据；下单和修改请进入基础系统。');note.append(text);
    if(deployment.base_url){const link=document.createElement('a');link.href=deployment.base_url;link.textContent=say('Open base system','进入基础系统');note.append(link);}
  }
  (document.querySelector('main')||document.body).prepend(note);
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
async function initStores() {
  const list = byId("store-list") || byId("admin-store-list");
  if (!list) return;
  const admin = list.id === "admin-store-list";
  let sequence=0;const pager=mountPager(list,render);
  async function render(page=1) {
    const token=++sequence;pager.busy(true);
    try{
    const keyword = (byId("store-search") || byId("admin-store-search"))?.value.toLowerCase() || "";
    const data=await DataAPI.get('directory',{kind:'stores',q:keyword,page});if(token!==sequence)return;
    list.innerHTML = data.records.map(s =>
      '<li class="list-row"><a class="live-record-link" href="' + (admin ? "admin-store-menu" : "menu") + '.html?store_id=' + s.id + '"><div class="row-main"><span class="row-name">' + escapeHtml(s.name) + '</span></div><div class="row-sub">' + escapeHtml(s.location) + '</div></a></li>'
    ).join("") || '<li class="list-empty">' + t("empty_stores") + '</li>';
    pager.update(data.pagination);
    }finally{if(token===sequence)pager.busy(false);}
  }
  (byId("store-search") || byId("admin-store-search"))?.addEventListener("input", debounce(()=>render(1)));
  await render();
}
async function initMenu() {
  const list = byId("menu-list");
  if (!list) return;
  const store = Catalog.resolveStore();
  if (!store) { list.innerHTML = emptyRow(); byId("checkout-btn").disabled = true; return; }
  byId("menu-store-name").textContent = store.name;
  let menu = [],visible=[];const categories = Catalog.categories;
  let active = categories[0]?.id, sending = false,sequence=0;
  const cart = {};
  const pager=mountPager(list,renderMenu);
  async function renderMenu(page=1) {
    const token=++sequence;pager.busy(true);
    byId("menu-tabs").innerHTML = categories.map(c => '<button type="button" class="menu-tab' + (c.id===active?' active':'') + '" data-category="' + c.id + '">' + escapeHtml(c.name) + '</button>').join("");
    byId("menu-tabs").querySelectorAll("button").forEach(button => button.onclick = () => { active=Number(button.dataset.category);renderMenu().catch(showError); });
    try{
    const data=await Catalog.load('drinks',{store_id:store.id,offered_only:1,category_id:active||'',page});if(token!==sequence||!data)return;
    visible=Catalog.menuFor(store.id);
    for(const drink of visible){const index=menu.findIndex(d=>d.id===drink.id);if(index<0)menu.push(drink);else menu[index]=drink;}
    list.innerHTML = visible.map(d =>
      '<button type="button" class="drink-row live-drink ' + (d.isAvailable?'drink-available':'drink-soldout') + '" data-drink="' + d.id + '" ' + (!d.isAvailable?'disabled':'') + '><span class="drink-name">' + escapeHtml(d.name) + (!d.isAvailable?' '+t("sold_out"):'') + '</span><span class="drink-price">¥' + money(d.price) + '</span></button>'
    ).join("") || emptyRow();
    list.querySelectorAll("[data-drink]").forEach(button => button.onclick = () => {
      if (sending) return;
      cart[button.dataset.drink]=Math.min(9999,(cart[button.dataset.drink]||0)+1); renderCart();
    });
    pager.update(data.pagination);
    }finally{if(token===sequence)pager.busy(false);}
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
  await renderMenu();renderCart();
}
async function initOrders() {
  const list=byId("order-list"); if (!list) return;
  let sequence=0;
  const filters=mountHistoryFilters(list,()=>load(1),{search:true}),pager=mountPager(list,load);
  async function load(page=1) {
    const token=++sequence;pager.busy(true);
    try {
    const data=await DataAPI.get("orders",{page,...filters.values()});
    if(token!==sequence)return;
    list.innerHTML=data.orders.length?'':'<li class="list-empty">'+t("empty_orders")+'</li>';
    for (const o of data.orders) {
      const li=document.createElement("li");li.className="list-row";
      li.innerHTML='<details><summary><span class="row-name">'+escapeHtml(o.time)+'</span><span class="row-sub"> · '+escapeHtml(o.store)+' · #'+o.id+'</span></summary><div class="order-detail">'+o.items.map(i=>'<div class="order-detail-row"><span>'+escapeHtml(i.name)+' × '+i.qty+' · '+escapeHtml(i.maker)+'</span><span>¥'+money(i.qty*i.price)+'</span></div>').join("")+'<div class="order-detail-total">'+t("label_total")+' ¥'+money(o.items.reduce((n,i)=>n+i.qty*Math.round(i.price*100),0)/100)+'</div></div></details>';
      list.append(li);
    }
    pager.update(data.pagination);
    } finally {if(token===sequence)pager.busy(false);}
  }
  await load();
}
function renderTable(headers, values) {
  return '<div class="live-table-scroll"><table class="live-table"><thead><tr>'+headers.map(h=>'<th>'+escapeHtml(h)+'</th>').join("")+'</tr></thead><tbody>'+values.map(row=>'<tr>'+row.map(v=>'<td>'+escapeHtml(v)+'</td>').join("")+'</tr>').join("")+'</tbody></table></div>';
}
async function initAdminStoreMenu() {
  const list=byId("admin-menu-list");if (!list) return;
  const store=Catalog.resolveStore();
  if (!store) {list.innerHTML=emptyRow();return;}
  byId("admin-store-name").textContent=store.name;
  byId("btn-maintenance").href="admin-maintenance.html?store_id="+store.id;
  const cats=Catalog.categories;let menu=[],active=cats[0]?.id,sequence=0;
  const pager=mountPager(list,render);
  async function render(page=1) {
    const token=++sequence;pager.busy(true);
    byId("admin-menu-tabs").innerHTML=cats.map(c=>'<button type="button" class="menu-tab '+(active===c.id?'active':'')+'" data-cat="'+c.id+'">'+escapeHtml(c.name)+'</button>').join("");
    byId("admin-menu-tabs").querySelectorAll("button").forEach(b=>b.onclick=()=>{active=Number(b.dataset.cat);render().catch(showError);});
    try{
    const data=await Catalog.load('drinks',{store_id:store.id,offered_only:1,category_id:active||'',page});if(token!==sequence||!data)return;
    menu=Catalog.menuFor(store.id);
    list.innerHTML=menu.map(d=>'<button type="button" class="drink-row live-drink" data-id="'+d.id+'"><span class="drink-name">'+escapeHtml(d.name)+(d.isAvailable?'':' '+t("sold_out"))+'</span><span class="drink-price">¥'+money(d.price)+'</span></button>').join("")||emptyRow();
    list.querySelectorAll("button").forEach(b=>b.onclick=()=>{
      const d=menu.find(d=>d.id===Number(b.dataset.id));
      byId("recipe-title").textContent=d.name;
      byId("recipe-list").innerHTML=(Catalog.snapshot().recipes[d.id]||[]).map(r=>{
        const i=Catalog.ingredients.find(i=>i.id===r.ing);
        return '<li class="recipe-row"><span>'+escapeHtml(i?.name)+'</span><span>'+r.qty+' '+escapeHtml(i?.unit)+'</span></li>';
      }).join("")||emptyRow(); byId("recipe-mask").classList.add("show");
    });
    pager.update(data.pagination);
    }finally{if(token===sequence)pager.busy(false);}
  }
  byId("recipe-close").onclick=()=>byId("recipe-mask").classList.remove("show");
  const close=()=>{byId("drawer-mask").classList.remove("show");byId("summary-drawer").classList.remove("show");byId("staff-drawer").classList.remove("show");};
  byId("drawer-mask").onclick=byId("summary-close").onclick=byId("staff-close").onclick=close;
  const staffPager=mountPager(byId('staff-list'),staff);
  async function staff(page=1){staffPager.busy(true);try{
    const data=await Catalog.load('employees',{store_id:store.id,page});if(!data)return;
    const state=Catalog.snapshot();
    byId("staff-list").innerHTML=state.employees.filter(e=>e.storeId===store.id).map(e=>'<li class="list-row"><div class="row-name">'+escapeHtml(e.name)+'</div><div class="row-sub">'+escapeHtml(loc(ROLE_ZH,e.role))+' · '+escapeHtml(e.loginName)+'</div><div class="row-sub">'+escapeHtml(e.categoryIds.map(id=>state.categories.find(c=>c.id===id)?.name).join(" · "))+'</div></li>').join("")||emptyRow();
    byId("drawer-mask").classList.add("show");byId("staff-drawer").classList.add("show");
    staffPager.update(data.pagination);
  }finally{staffPager.busy(false);}}
  byId('btn-staff').onclick=()=>staff().catch(showError);
  const stockPager=mountPager(byId('inv-list'),stock);
  async function stock(page=1){stockPager.busy(true);try{
    const data=await Catalog.load('inventory',{location_id:store.locationId,page});if(!data)return;
    byId("inv-list").innerHTML=Catalog.inventoryFor(store.id).map(i=>'<li class="list-row"><div class="row-name">'+escapeHtml(i.name)+' · '+i.on_hand+' / '+(i.capacity===null?say("Unlimited","无上限"):i.capacity)+' '+escapeHtml(i.unit)+'</div><p class="row-sub">'+say("Reorder / reserve / incoming","补货点 / 保留量 / 在途")+'：'+i.reorder_point+' / '+i.reserve_level+' / '+i.in_transit+'</p><button class="btn btn-outline btn-sm" data-ledger="'+i.inventory_id+'">'+say("Movements","库存流水")+'</button><div class="ledger-result"></div></li>').join("")||emptyRow();
    byId("inv-list").querySelectorAll("[data-ledger]").forEach(b=>b.onclick=()=>busy(b,async()=>{
      await mountLedger(b.nextElementSibling,b.dataset.ledger);
    }));
    byId("drawer-mask").classList.add("show");byId("summary-drawer").classList.add("show");
    stockPager.update(data.pagination);
  }finally{stockPager.busy(false);}}
  byId('btn-summary').onclick=()=>stock().catch(showError);
  const manage=byId("confirm-changes");manage.disabled=false;manage.removeAttribute("data-i18n");manage.textContent=say("Manage inventory","维护库存");manage.onclick=()=>location.href="admin-maintenance.html?store_id="+store.id+"&tab=base";
  await render();
}
async function initAdminTransfer() {
  if (!byId("req-list")) return;
  let data,requestPage=1,transferPage=1,sequence=0;
  const requestDates=mountHistoryFilters(byId('req-list'),()=>{requestPage=1;return load();});
  const transferDates=mountHistoryFilters(byId('tr-list'),()=>{transferPage=1;return load();},{extra:'<label>'+say('Date field','日期依据')+'<select name="date_field">'+option('dispatched',say('Dispatched','发货时间'))+option('received',say('Received','签收时间'))+'</select></label>'});
  const requestPager=mountPager(byId('req-list'),page=>{requestPage=page;return load();});
  const transferPager=mountPager(byId('tr-list'),page=>{transferPage=page;return load();});
  const load=async()=>{
    const token=++sequence;requestPager.busy(true);transferPager.busy(true);
    const params={request_page:requestPage,transfer_page:transferPage,request_q:byId('req-search').value,request_status:byId('req-filter').value==='done'?'closed':byId('req-filter').value,transfer_q:byId('tr-search').value,transfer_status:byId('tr-filter').value};
    for(const [k,v] of Object.entries(requestDates.values()))params['request_'+k]=v;
    for(const [k,v] of Object.entries(transferDates.values()))params['transfer_'+k]=v;
    try{const result=await DataAPI.get('transfers',params);if(token!==sequence)return;data=result;requestPage=data.request_pagination.page;transferPage=data.transfer_pagination.page;render();requestPager.update(data.request_pagination);transferPager.update(data.transfer_pagination);}
    finally{if(token===sequence){requestPager.busy(false);transferPager.busy(false);}}
  };
  byId("mode-label").textContent=say("Manual","手动");
  byId("transfer-tabs").querySelectorAll("button").forEach(b=>b.onclick=()=>{
    byId("transfer-tabs").querySelectorAll("button").forEach(x=>x.classList.toggle("active",x===b));
    byId("panel-requests").classList.toggle("hidden",b.dataset.tab!=="requests");
    byId("panel-transfers").classList.toggle("hidden",b.dataset.tab!=="transfers");
  });
  byId("req-close").onclick=()=>byId("req-mask").classList.remove("show");
  byId("tr-close").onclick=()=>byId("tr-mask").classList.remove("show");
  ["req-search","tr-search","req-filter","tr-filter"].forEach(id=>byId(id).addEventListener(id.includes("search")?"input":"change",debounce(()=>{if(id.startsWith('req'))requestPage=1;else transferPage=1;return load();})));
  function render() {
    const requests=data.requests;
    byId("req-list").innerHTML=requests.map(r=>'<li class="list-row"><button class="live-record-button" data-request="'+r.request_id+'"><div class="row-main"><span class="row-name">#'+r.request_id+' · '+escapeHtml(r.location_name)+' · '+escapeHtml(r.ingredient_name)+'</span><span class="row-sub">'+r.status+'</span></div><div class="row-sub">'+escapeHtml(r.created_at)+' · '+say("Unassigned","待安排")+' '+r.remaining+' '+escapeHtml(r.unit)+'</div></button></li>').join("")||emptyRow();
    byId("req-list").querySelectorAll("button").forEach(b=>b.onclick=()=>requestDetail(data.requests.find(r=>String(r.request_id)===b.dataset.request)));
    const transfers=data.transfers;
    byId("tr-list").innerHTML=transfers.map(r=>'<li class="list-row"><button class="live-record-button" data-transfer="'+r.transfer_id+'"><div class="row-main"><span class="row-name">#'+r.transfer_id+' · '+escapeHtml(r.source_name)+' / '+escapeHtml(r.destination_name)+'</span><span class="row-sub">'+r.status+'</span></div><div class="row-sub">'+escapeHtml(r.dispatched_at)+'</div></button></li>').join("")||emptyRow();
    byId("tr-list").querySelectorAll("button").forEach(b=>b.onclick=()=>transferDetail(data.transfers.find(r=>String(r.transfer_id)===b.dataset.transfer)));
    let limit=byId("transfer-limit");
    if (!limit) {limit=document.createElement("p");limit.id="transfer-limit";limit.className="maintenance-hint";byId("transfer-tabs").after(limit);}
    limit.textContent=say("All history is searchable; newest first. Matching requests / transfers: ","可筛选完整历史，按时间倒序。匹配的请求 / 批次：")+data.request_total+" / "+data.transfer_total;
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
document.addEventListener("DOMContentLoaded", async()=>{
  applyI18n();mountLangToggle();initAuth();initAdminLogin();initLogout();
  mountDeploymentNotice().catch(showError);
  const timing=document.createElement("p");timing.className="api-timing";timing.setAttribute("aria-live","polite");document.body.append(timing);
  document.addEventListener("api-timing",e=>{timing.textContent=say("SQL time: ","SQL 耗时：")+e.detail.query+" ms · "+say("Server processing: ","服务端处理耗时：")+e.detail.elapsed+" ms · "+say("HTTP round trip: ","请求往返：")+e.detail.roundtrip+" ms";});
  if (!await guardPages()) return;
  try {
    if (document.querySelector("#menu-list,#admin-menu-list,#maintenance-store,#ing-result")) await Catalog.refresh({metadata_only:byId('maintenance-store')?'0':'1'});
    await initStores();await initMenu();await initAdminStoreMenu();
    await initOrders();await initAdminTransfer();
    if (typeof initAdminStats==="function") await initAdminStats();
    if (typeof initMaintenance==="function") await initMaintenance();
  } catch(error) {showError(error);}
});
