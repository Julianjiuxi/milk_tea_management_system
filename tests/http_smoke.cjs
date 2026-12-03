const assert = require("node:assert/strict");
const base = process.env.TEST_BASE_URL || "http://127.0.0.1:8766";
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(base)) throw new Error("Use an isolated loopback test server.");
async function request(path, body, cookie) {
  const response = await fetch(base + path, {
    method: body === undefined ? "GET" : "POST",
    headers: { ...(body === undefined ? {} : {"Content-Type":"application/json"}), ...(cookie ? {Cookie:cookie} : {}) },
    ...(body === undefined ? {} : {body:JSON.stringify(body)}), redirect:"manual",
  });
  const text=await response.text();
  let data; try {data=JSON.parse(text);} catch {data=text;}
  return {status:response.status,data,cookie:response.headers.getSetCookie().at(-1)?.split(";")[0]};
}
(async()=>{
  assert.equal((await request("/frontend/index.html")).status,200);
  assert.equal((await request("/backend/api/data.php")).status,401);
  for (const path of ["/backend/scripts/setup.php","/backend/config/database.php","/sql/01_schema.sql","/.git/config","/tmp/legacy-backup.sql","/sim/config.php","/sim/runs/test/dataset.sql"]) {
    assert.ok([403,404].includes((await request(path)).status), 'private path must be denied: '+path);
  }
  const admin=await request("/backend/api/admin_login.php",{login_name:"test-admin",password:"test-password"});
  assert.equal(admin.status,200); assert.equal(admin.data.user.role,"admin");
  assert.match(admin.cookie,/^milk_tea_[a-f0-9]{16}=/);
  const catalog=await request("/backend/api/data.php?view=catalog",undefined,admin.cookie);
  assert.equal(catalog.status,200);
  assert.ok(catalog.data.locations.some(l=>l.location_type==="CENTER"));
  assert.ok(!JSON.stringify(catalog.data).includes("password_hash"));
  const customer=await request("/backend/api/customer_login.php",{phone:"12345678901",password:"test-password"});
  assert.equal(customer.status,200);
  const before=await request("/backend/api/data.php?view=orders",undefined,customer.cookie);
  assert.ok(before.data.orders.length);
  assert.equal((await request("/backend/api/data.php?view=transfers",undefined,customer.cookie)).status,403);
  assert.equal((await request("/backend/api/data.php?view=statistics",undefined,customer.cookie)).status,403);
  assert.equal((await request("/backend/api/business.php",{action:"maintenance",kind:"category",name:"Forbidden"},customer.cookie)).status,403);
  assert.equal((await request("/backend/api/business.php",{action:"maintenance",kind:"center_inventory",location_id:1,items:[]},customer.cookie)).status,403);
  const publicCatalog=await request("/backend/api/data.php?view=catalog",undefined,customer.cookie);
  assert.ok(!publicCatalog.data.employees && !publicCatalog.data.inventory);
  assert.equal((await request('/backend/api/data.php?view=directory&kind=employees',undefined,customer.cookie)).status,403);
  assert.equal((await request('/backend/api/data.php?view=directory&kind=drinks&store_id=1&page_size=101',undefined,customer.cookie)).status,400);
  assert.equal((await request('/backend/api/data.php?view=transfers&request_status=invalid',undefined,admin.cookie)).status,400);
  assert.equal((await request('/backend/api/data.php?view=movements&inventory_id=1&start=2026-02-30',undefined,admin.cookie)).status,400);
  const directory=await request('/backend/api/data.php?view=directory&kind=drinks&store_id=1&page_size=1&page=2',undefined,customer.cookie);
  assert.equal(directory.status,200);assert.equal(directory.data.records.length,1);assert.ok(directory.data.pagination.total>=2);
  const filtered=await request('/backend/api/data.php?view=orders&start=1900-01-01&end=1900-01-01',undefined,customer.cookie);
  assert.equal(filtered.data.total,0);assert.equal(filtered.data.orders.length,0);
  const store=publicCatalog.data.stores[0].id,drink=publicCatalog.data.drinks[0].id;
  const order=await request("/backend/api/business.php",{action:"checkout",store_id:store,time:"2000-01-01 00:00:00",ordered_at:"2000-01-01 00:00:00",items:[{drink_id:drink,quantity:1,price:0.01,maker_employee_id:9999}]},customer.cookie);
  assert.equal(order.status,200);assert.ok(order.data.order.order_id || order.data.order.id);
  const serverTime=Date.parse(order.data.ordered_at.replace(" ","T")+"+08:00");
  assert.ok(Number.isFinite(serverTime) && Math.abs(serverTime-Date.now())<60000,"HTTP callers cannot inject the trusted virtual clock");
  assert.equal(Number(order.data.order.items[0].price),Number(publicCatalog.data.menus.find(m=>Number(m.drink_id)===Number(drink)&&Number(m.store_id)===Number(store)).current_price));
  const after=await request("/backend/api/data.php?view=orders",undefined,customer.cookie);
  assert.equal(after.data.total,before.data.total+1);
  assert.ok(Number.isFinite(after.data.query_ms));
  const stats=await request("/backend/api/data.php?view=statistics",undefined,admin.cookie);
  assert.equal(stats.status,200);assert.ok(stats.data.summary.orders>0);
  assert.equal(stats.data.summary.cups,stats.data.sales.reduce((n,r)=>n+Number(r.cups),0));
  assert.equal(Math.round(Number(stats.data.summary.revenue)*100),stats.data.sales.reduce((n,r)=>n+Math.round(Number(r.revenue)*100),0));
  assert.ok(stats.data.inventory.every(r=>Object.hasOwn(r,'opening_balance')));
  assert.ok(stats.data.transfers.every(r=>Number(r.transfer_count)>0 && Number.isFinite(Number(r.total_minutes))));
  const range=await request("/backend/api/data.php?view=statistics&start=2026-01-01&end=2026-01-07",undefined,admin.cookie);
  assert.equal(range.status,200);assert.deepEqual(range.data.period,{start_date:'2026-01-01',end_date:'2026-01-07'});
  assert.ok(range.data.sales.every(r=>r.day>='2026-01-01' && r.day<='2026-01-07'));
  const reversed=await request("/backend/api/data.php?view=statistics&start=2026-01-07&end=2026-01-01",undefined,admin.cookie);
  assert.equal(reversed.status,200);assert.deepEqual(reversed.data.summary,range.data.summary);
  assert.equal((await request("/backend/api/data.php?view=statistics&start=2026-13-40",undefined,admin.cookie)).status,400);
  assert.equal((await request("/backend/api/data.php?view=statistics&start[]=2026-01-01",undefined,admin.cookie)).status,400);
  assert.equal((await request("/backend/api/data.php?view=transfers",undefined,admin.cookie)).status,200);
  assert.equal((await request("/backend/api/logout.php",{},customer.cookie)).status,200);
  assert.equal((await request("/backend/api/data.php?view=orders",undefined,customer.cookie)).status,401);
  console.log("PASS: real HTTP auth, roles, database catalogue/order/statistics, logout and private-file routing.");
})().catch(e=>{console.error(e);process.exitCode=1;});
