const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'..');
const base='http://127.0.0.1:8080',demo='http://127.0.0.1:8081';
const states=['milk_tea_ms','milk_tea_sim_20261203'].map(db=>JSON.parse(fs.readFileSync(path.join(root,'tmp/apache/state-'+db+'.json'),'utf8')));
const checks={},logins=[];
async function request(origin,url,body,cookie,extraHeaders={}){
  const start=performance.now();
  const r=await fetch(origin+url,{method:body===undefined?'GET':'POST',redirect:'manual',
    headers:{...extraHeaders,...(cookie?{Cookie:cookie}:{}),...(body!==undefined?{'Content-Type':'application/json'}:{})},
    ...(body!==undefined?{body:JSON.stringify(body)}:{})});
  const text=await r.text();let data;try{data=JSON.parse(text)}catch{data=text}
  return {status:r.status,data,ms:performance.now()-start,cookie:r.headers.getSetCookie().at(-1)?.split(';')[0],
    server:r.headers.get('server'),location:r.headers.get('location')};
}
const api='/backend/api/';
const stats=api+'data.php?view=statistics&start=2026-01-01&end=2026-12-31';
function check(name,pass){assert.ok(pass,name);checks[name]=true}
(async()=>{
  const origins=[base,demo];
  try{
    for(let n=0;n<2;n++){
      const origin=origins[n],state=states[n],tag=n?'demo':'base';
      const home=await request(origin,'/');
      check(tag+' Apache and root redirect',home.status===302&&new URL(home.location,origin).pathname==='/frontend/index.html'&&/^Apache\//.test(home.server));
      check(tag+' followed homepage loads',(await request(origin,new URL(home.location,origin).pathname)).status===200);
      for(const url of ['/frontend/index.html','/frontend/assets/js/live.js','/frontend/assets/css/style.css'])
        check(tag+' static '+url,(await request(origin,url)).status===200);
      for(const url of ['/backend/config/database.php','/backend/lib/business.php','/backend/scripts/setup.php','/sql/01_schema.sql','/.git/config','/tmp/apache/installation.json','/tests/apache_capture.php','/sim/runs/milk_tea_release_20261203/dataset.sql','/phpmyadmin/','/php-cgi/php-cgi.exe']){
        check(tag+' denied '+url,[403,404].includes((await request(origin,url)).status));
      }
      const env=await request(origin,api+'deployment.php',undefined,undefined,{'DB_NAME':n?'milk_tea_ms':'milk_tea_sim_20261203','APP_READ_ONLY':'0'});
      check(tag+' request-scoped configuration',env.data.deployment.instance===tag&&env.data.deployment.read_only===Boolean(n));
      const result=await request(origin,stats,undefined,state.admin_cookie);
      check(tag+' correct database via authenticated statistics',result.status===200&&result.data.summary.orders===state.orders);
      check(tag+' other database session rejected',(await request(origin,stats,undefined,states[1-n].admin_cookie)).status===401);
      const login=await request(origin,api+'customer_login.php',{phone:state.customer_phone,password:'00000000'});
      check(tag+' real customer login',login.status===200&&login.data.user.role==='customer');logins.push([origin,login.cookie]);
      check(tag+' persisted customer session',(await request(origin,api+'session_check.php',undefined,login.cookie)).status===200);
      check(tag+' customer cannot access admin statistics',(await request(origin,stats,undefined,login.cookie)).status===403);
      if(n){
        for(const action of ['checkout','maintenance','dispatch','receive','cancel_request']){
          const r=await request(origin,api+'business.php',{action},state.admin_cookie);
          check('demo blocks '+action,r.status===403&&r.data.code==='READ_ONLY');
        }
        const signup=await request(origin,api+'customer_signup.php',{name:'Read only check',phone:state.customer_phone,password:'00000000',password_confirmation:'00000000'});
        check('demo blocks registration',signup.status===403&&signup.data.code==='READ_ONLY');
      }else{
        const invalid=await request(origin,api+'business.php',{action:'checkout',store_id:1,items:[]},login.cookie);
        check('base reaches business validation',invalid.status===400&&!invalid.data.code);
      }
    }
    check('cookie names differ by database',states[0].admin_cookie.split('=')[0]!==states[1].admin_cookie.split('=')[0]);
    const sharedJar=states.map(s=>s.admin_cookie).join('; ');
    const parallel=await Promise.all(Array.from({length:8},(_,i)=>request(origins[i%2],stats,undefined,sharedJar)));
    check('parallel mixed requests remain in their own database',parallel.every((r,i)=>r.status===200&&r.data.summary.orders===states[i%2].orders));
    const samples=[];let first;
    for(let n=0;n<=10;n++){const r=await request(demo,stats,undefined,states[1].admin_cookie);assert.equal(r.data.summary.orders,50000);if(n===0)first=r.ms;else samples.push(r.ms)}
    const sorted=[...samples].sort((a,b)=>a-b);
    const report={date:'2026-12-03',server:(await request(base,'/')).server,
      origins:{base:{url:base,database:states[0].database,orders:states[0].orders},demo:{url:demo,database:states[1].database,orders:states[1].orders,read_only:true}},
      authentication:'Actual customer password login; authenticated admin reads use short-lived local CLI acceptance sessions, without changing administrator passwords or rows.',
      checks,year_statistics_http:{first_ms:first,samples_ms:samples,median_ms:(sorted[4]+sorted[5])/2,p95_ms:sorted[9],max_ms:sorted[9]}};
    fs.writeFileSync(path.join(root,'docs/evidence/apache-deployment.json'),JSON.stringify(report,null,2)+'\n');
    console.log('PASS: '+Object.keys(checks).length+' Apache routing, isolation, authentication and read-only checks.');
    console.log('Apache yearly statistics median: '+report.year_statistics_http.median_ms.toFixed(2)+' ms');
  }finally{
    for(const [origin,cookie] of [...logins,...origins.map((o,i)=>[o,states[i].admin_cookie])]){
      if(cookie)await request(origin,api+'logout.php',{},cookie);
    }
  }
})().catch(e=>{console.error(e);process.exitCode=1});
