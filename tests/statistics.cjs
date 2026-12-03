const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

class Element {
  constructor(id, select = false) {
    this.id = id; this.select = select; this.value = ''; this.disabled = true; this.attributes = {};
    this.classes = new Set();
    this.classList = { add: s => this.classes.add(s), remove: s => this.classes.delete(s), toggle: (s, on) => on ? this.classes.add(s) : this.classes.delete(s) };
  }
  set innerHTML(html) { this.html = html; if (this.select) this.value = /<option value="([^"]*)"/.exec(html)?.[1] || ''; }
  get innerHTML() { return this.html; }
  setAttribute(key, value) { this.attributes[key] = value; }
}
const selects = ['stats-grain','sales-dim','sales-target','sales-metric','ing-filter-store','ing-filter-ing','tr-store','tr-ing'];
const ids = [...selects, 'stats-range-form','stats-start','stats-end','stats-apply','stats-status','stats-period','stats-summary','stats-coverage',
  'ing-result','ing-charts','sales-result','sales-charts','tr-result','tr-charts','panel-sales','panel-ingredient','panel-transfer'];
const elements = Object.fromEntries(ids.map(id => [id, new Element(id, selects.includes(id))]));
elements['sales-dim'].value = 'drink'; elements['sales-metric'].value = 'cups'; elements['stats-grain'].value = 'auto';
const state = {
  stores: [{id:1,name:'Store A'},{id:2,name:'Store B'}], locations: [{location_id:1,name:'Store A'}],
  categories: [{id:1,name:'Tea'}], drinks: [{id:1,name:'Tea A'},{id:2,name:'Tea <img src=x onerror=alert(1)>'}],
  ingredients: [{id:1,name:'Milk',unit:'ml'}], inventory: [],
};
const requests = [];
const context = vm.createContext({
  console, I18N: {en:{},zh:{}}, LANG: 'en', Catalog: {snapshot: () => structuredClone(state)},
  DataAPI: {get(view, params) {return new Promise((resolve,reject) => requests.push({view,params:{...params},resolve,reject}));}},
  document: {
    getElementById: id => elements[id], addEventListener() {},
    querySelectorAll(selector) {
      if (selector === '#stats-range-form input, #stats-apply') return ['stats-start','stats-end','stats-apply'].map(id => elements[id]);
      if (selector === '.stats-panel select, .stats-tabs button, #stats-grain') return selects.map(id => elements[id]);
      return [];
    },
  },
});
context.t = key => context.I18N[context.LANG][key] || key;
for (const file of ['live.js','statistics.js']) vm.runInContext(fs.readFileSync(path.join(__dirname,'../frontend/assets/js',file),'utf8'),context);
const data = vm.runInContext('StatsData',context), charts = vm.runInContext('StatsCharts',context);
const period = (start, end) => ({start_date:start,end_date:end});
function same(actual, expected) { assert.equal(JSON.stringify(actual),JSON.stringify(expected)); }
function payload(start='2026-01-01',end='2026-01-03') {
  return {period:period(start,end),summary:{orders:2,cups:3,revenue:'35.75',average_order_value:'17.88',first_order_date:'2026-01-01',last_order_date:'2026-01-03'},
    inventory:[{location_id:1,ingredient_id:1,on_hand:'500',capacity:null,in_transit:'0',opening_balance:'100',reorder_point:'25',reserve_level:'80',unit:'ml'}],
    sales:[{day:'2026-01-01',store_id:1,drink_id:2,category_id:1,cups:3,revenue:'35.75'}],movements:[],transfers:[]};
}
(async () => {
  const leap = data.buckets(period('2024-02-28','2024-03-01'),'day');
  same(leap.items.map(b=>b.start),['2024-02-28','2024-02-29','2024-03-01']);
  const months = data.buckets(period('2026-01-30','2026-02-02'),'month');
  same(months.items.map(b=>[b.start,b.end]),[['2026-01-30','2026-01-31'],['2026-02-01','2026-02-02']]);
  assert.equal(data.buckets(period('2025-12-29','2026-01-04'),'week').items.length,1);
  assert.equal(data.buckets(period('2025-12-03','2026-12-03'),'auto').grain,'month');
  const days = data.buckets(period('2026-01-01','2026-01-03'),'day');
  const sales = data.sales([{day:'2026-01-01',cups:1,revenue:'0.10'},{day:'2026-01-01',cups:1,revenue:'0.20'}],days);
  same(sales.map(s=>s.cents),[30,0,0]);
  const balances = data.inventory([{day:'2026-01-01',delta:'-0.005'},{day:'2026-01-03',delta:'0.010'}],days,'10.005');
  same(balances.map(b=>b.balance),[10000,10000,10010]);
  const weekly = data.transfers([{day:'2026-01-01',quantity:'1.001',transfer_count:1,total_minutes:10},{day:'2026-01-02',quantity:'2.002',transfer_count:9,total_minutes:270}],data.buckets(period('2026-01-01','2026-01-03'),'week'));
  assert.equal(weekly[0].mean,28);assert.equal(weekly[0].quantity,3003);
  assert.equal(data.transfers([],days)[0].mean,null);
  const safe = charts.ranking('Test',[{id:1,name:'<img src=x onerror=alert(1)>',value:1}],'cups');
  assert.ok(!safe.includes('<img'));assert.ok(safe.includes('&lt;img'));
  console.log('PASS: calendar boundaries, leap days, zero-filled buckets, integer precision, weighted means and escaped labels.');

  const init = vm.runInContext('initAdminStats()',context);
  assert.equal(elements['sales-target'].disabled,true);
  assert.doesNotThrow(()=>elements['ing-filter-ing'].onchange());
  requests[0].resolve(payload());await init;
  assert.equal(elements['sales-target'].disabled,false);
  elements['sales-target'].value='2';elements['sales-target'].onchange();
  elements['stats-end'].value='2026-01-07';elements['stats-end'].onchange();
  assert.equal(requests.length,1,'editing a date alone must not fetch');
  const old = elements['stats-range-form'].onsubmit({preventDefault(){}});
  assert.equal(elements['stats-start'].disabled,true);assert.equal(elements['stats-end'].disabled,true);
  elements['stats-end'].value='2026-01-03';
  const latest = elements['stats-range-form'].onsubmit({preventDefault(){}});
  requests[2].resolve(payload());await latest;
  requests[1].resolve(payload('2026-01-01','2026-01-07'));await old;
  assert.equal(elements['stats-end'].value,'2026-01-03','old response cannot overwrite latest range');
  assert.equal(elements['sales-target'].value,'2','date refresh preserves selection');
  assert.ok(!elements['sales-charts'].innerHTML.includes('<img'));
  const displayed = elements['sales-result'].innerHTML;
  const failure = elements['stats-range-form'].onsubmit({preventDefault(){}});
  requests[3].reject(new Error('Offline'));await failure;
  assert.equal(elements['sales-result'].innerHTML,displayed);
  assert.equal(elements['stats-apply'].disabled,false);assert.ok(elements['stats-status'].classes.has('is-error'));
  const retry = elements['stats-range-form'].onsubmit({preventDefault(){}});
  requests[4].resolve(payload());await retry;
  assert.ok(!elements['stats-status'].classes.has('is-error'));
  const emptyRefresh=elements['stats-range-form'].onsubmit({preventDefault(){}});
  requests[5].resolve({...payload(),drinks:[],sales:[]});await emptyRefresh;
  assert.equal(elements['sales-target'].value,'2','an empty range must preserve the selected drink label');
  elements['sales-dim'].value='store';elements['sales-dim'].onchange();
  elements['sales-target'].value='2';elements['sales-target'].onchange();
  elements['sales-dim'].value='drink';elements['sales-dim'].onchange();
  assert.equal(elements['sales-target'].value,'2','each dimension remembers its target');
  console.log('PASS: initial loading guard, explicit apply, latest-response wins, preserved filters, failed-request recovery and per-dimension choices.');
})().catch(error=>{console.error(error);process.exitCode=1;});
