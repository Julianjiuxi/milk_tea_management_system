// Only the explicitly isolated Apache fixture listener, never either live entry.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const base='http://127.0.0.1:18880',demo='http://127.0.0.1:18881',checks={};
async function req(origin,url,body,cookie){
  const r=await fetch(origin+'/backend/api/'+url,{method:body===undefined?'GET':'POST',
    headers:{...(body!==undefined?{'Content-Type':'application/json'}:{}),...(cookie?{Cookie:cookie}:{})},
    ...(body!==undefined?{body:JSON.stringify(body)}:{})});
  return {status:r.status,data:await r.json(),cookie:r.headers.getSetCookie().at(-1)?.split(';')[0]};
}
function check(name,pass){assert.ok(pass,name);checks[name]=true}
(async()=>{
  const admin=await req(base,'admin_login.php',{login_name:'test-admin',password:'test-password'});
  assert.equal(admin.status,200);const cookie=admin.cookie;
  const write=body=>req(base,'business.php',body,cookie);
  try{
    const {data:catalog}=await req(base,'data.php?view=catalog',undefined,cookie);
    const store=catalog.stores.find(s=>s.name==='Test shop');
    assert.ok(store,'Only the known integration fixture may be mutated.');
    const inv=catalog.inventory.find(v=>Number(v.location_id)===Number(store.locationId));
    const center=catalog.locations.find(l=>l.location_type==='CENTER');
    const created=await write({action:'maintenance',kind:'category',name:'Apache maintenance '+Date.now()});
    check('HTTP master record creation',created.status===200);
    const edited=await write({action:'maintenance',kind:'category',id:created.data.id,name:'Apache updated '+Date.now()});
    check('HTTP master record editing',edited.status===200);
    const adjustment=await write({action:'maintenance',kind:'inventory',location_id:inv.location_id,ingredient_id:inv.ingredient_id,capacity:inv.capacity,reorder_point:inv.reorder_point,reserve_level:inv.reserve_level,adjustment:(-Number(inv.on_hand)).toFixed(3)});
    check('HTTP stock adjustment',adjustment.status===200);
    const {data:requests}=await req(base,'data.php?view=transfers&request_status=active&request_location_id='+inv.location_id,undefined,cookie);
    const demand=requests.requests.find(r=>Number(r.inventory_id)===Number(inv.inventory_id)&&Number(r.remaining)>0);
    assert.ok(demand);
    const shipped=await write({action:'dispatch',source_location_id:center.location_id,destination_location_id:inv.location_id,expected_arrival_at:'2099-01-01 08:00:00',items:[{request_id:demand.request_id,quantity:demand.remaining}]});
    check('HTTP dispatch',shipped.status===200);
    const received=await write({action:'receive',transfer_id:shipped.data.transfer_id});
    check('HTTP receipt before ETA',received.status===200);
    check('HTTP duplicate receipt rejected',(await write({action:'receive',transfer_id:shipped.data.transfer_id})).status===409);
    const {data:after}=await req(base,'data.php?view=directory&kind=inventory&id='+inv.inventory_id,undefined,cookie);
    check('HTTP receipt credits exact quantity',Number(after.records[0].on_hand)===Number(demand.remaining));
    const phone='19'+Date.now().toString().slice(-9);
    const signup=await req(base,'customer_signup.php',{name:'Apache fixture customer',phone,password:'test-password',password_confirmation:'test-password'});
    check('HTTP customer registration',signup.status===200);
    const login=await req(base,'customer_login.php',{phone,password:'test-password'});
    check('HTTP registered customer login',login.status===200);
    await req(base,'logout.php',{},login.cookie);
    const demoLogin=await req(demo,'admin_login.php',{login_name:'test-admin',password:'test-password'});
    check('HTTP readonly administrator login',demoLogin.status===200);
    check('HTTP readonly maintenance rejected',(await req(demo,'business.php',{action:'maintenance',kind:'category',name:'Must not be written'},demoLogin.cookie)).status===403);
    await req(demo,'logout.php',{},demoLogin.cookie);
    fs.writeFileSync(path.join(__dirname,'../docs/evidence/apache-workflows.json'),JSON.stringify({date:'2026-12-03',test_databases:['milk_tea_apache_base_test','milk_tea_apache_demo_test'],checks},null,2)+'\n');
    console.log('PASS: '+Object.keys(checks).length+' real Apache write/readonly workflows in isolated fixtures.');
  }finally{await req(base,'logout.php',{},cookie)}
})().catch(e=>{console.error(e);process.exitCode=1});
