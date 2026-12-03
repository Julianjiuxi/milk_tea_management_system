const assert=require('node:assert/strict');
const fs=require('node:fs');const path=require('node:path');
const base=process.env.TEST_BASE_URL;
if(!/^http:\/\/127\.0\.0\.1:\d+$/.test(base||''))throw new Error('Set TEST_BASE_URL to the isolated performance server.');
async function request(query,cookie){
  const started=performance.now();const response=await fetch(base+'/backend/api/data.php?'+new URLSearchParams(query),{headers:{Cookie:cookie}});const text=await response.text();const elapsed=performance.now()-started;const data=JSON.parse(text);assert.equal(response.status,200);assert.equal(data.ok,true);return {elapsed,data,bytes:Buffer.byteLength(text)};
}
function summary(v){const s=[...v].sort((a,b)=>a-b);return {samples_ms:v,median_ms:(s[4]+s[5])/2,p95_ms:s[9],max_ms:s[9]};}
(async()=>{
  const login=await fetch(base+'/backend/api/admin_login.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({login_name:'performance-test-admin',password:'performance-test-password'})});assert.equal(login.status,200);const cookie=login.headers.getSetCookie().at(-1).split(';')[0];
  const cases={year_statistics:{view:'statistics',start:'2026-01-01',end:'2026-12-31'},filtered_history:{view:'transfers',request_start:'2026-01-01',request_end:'2026-01-07',request_status:'FULFILLED',transfer_page:1000000000},customer_directory_last:{view:'directory',kind:'customers',page:1000000000},movement_history:{view:'movements',inventory_id:1,page:1000000000}};
  const result={base,timestamp:new Date().toISOString(),samples:10,includes:'HTTP headers, authentication, snapshot, queries, JSON transfer and complete body consumption; loopback only',cases:{}};
  for(const [name,query] of Object.entries(cases)){
    const times=[],server=[],sql=[];let first,bytes;
    for(let i=0;i<=10;i++){const r=await request(query,cookie);bytes=r.bytes;if(name==='year_statistics')assert.equal(r.data.summary.orders,50000);if(i===0)first=r.elapsed;else{times.push(r.elapsed);server.push(r.data.elapsed_ms);sql.push(r.data.query_ms);}}
    result.cases[name]={...summary(times),first_ms:first,server:summary(server),sql:summary(sql),payload_bytes:bytes,query};
    console.log(name+': median '+result.cases[name].median_ms.toFixed(2)+' ms, max '+result.cases[name].max_ms.toFixed(2)+' ms');
  }
  fs.writeFileSync(path.join(__dirname,'../docs/evidence/http-performance.json'),JSON.stringify(result,null,2)+'\n');
})().catch(error=>{console.error(error);process.exitCode=1;});
