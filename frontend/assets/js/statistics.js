// Offline SVG charts and calendar aggregation. No CDN or browser-owned business records.
Object.assign(I18N.en, {
  stats_intro: "Sales, ingredients and replenishment, in one view.", stats_apply: "Apply dates",
  stats_group: "Group by", stats_auto: "Auto", stats_day: "Day", stats_week: "Week", stats_month: "Month",
  stats_loading: "Loading statistics…", stats_ingredient: "Ingredient", stats_location: "Location",
  stats_destination: "Destination", stats_dimension: "Compare", stats_target: "Selection",
  stats_metric: "Metric", stats_revenue: "Revenue (¥)", th_cups: "Cups",
});
Object.assign(I18N.zh, {
  stats_intro: "查看销售表现、原料变化与补货情况。", stats_apply: "应用日期",
  stats_group: "汇总粒度", stats_auto: "自动", stats_day: "日", stats_week: "周", stats_month: "月",
  stats_loading: "正在读取统计数据…", stats_ingredient: "原料", stats_location: "地点",
  stats_destination: "目的地", stats_dimension: "比较维度", stats_target: "统计对象",
  stats_metric: "指标", stats_revenue: "销售额（元）", th_cups: "杯数",
});

const StatsData = (() => {
  const dayMs = 86400000;
  const date = value => new Date(value + "T00:00:00Z");
  const iso = value => value.toISOString().slice(0, 10);
  const scaled = (value, scale = 1000) => Math.round(Number(value || 0) * scale);
  function key(value, grain) {
    const d = date(value);
    if (grain === "month") d.setUTCDate(1);
    if (grain === "week") d.setUTCDate(d.getUTCDate() - (d.getUTCDay() + 6) % 7);
    return iso(d);
  }
  function buckets(period, choice) {
    const days = (date(period.end_date) - date(period.start_date)) / dayMs + 1;
    const grain = choice === "auto" ? (days <= 45 ? "day" : days <= 180 ? "week" : "month") : choice;
    const items = [];
    let cursor = date(key(period.start_date, grain));
    while (iso(cursor) <= period.end_date) {
      const next = new Date(cursor);
      if (grain === "month") next.setUTCMonth(next.getUTCMonth() + 1);
      else next.setUTCDate(next.getUTCDate() + (grain === "week" ? 7 : 1));
      const start = iso(cursor) < period.start_date ? period.start_date : iso(cursor);
      const end = iso(new Date(next - dayMs)) > period.end_date ? period.end_date : iso(new Date(next - dayMs));
      items.push({ key: iso(cursor), start, end, label: start === end ? start : start + " – " + end,
        tick: grain === "month" ? iso(cursor).slice(0, 7) : start.slice(5) });
      cursor = next;
    }
    return { grain, items };
  }
  function aggregate(rows, groups, fields) {
    const result = groups.items.map(b => ({ ...b, ...Object.fromEntries(Object.keys(fields).map(f => [f, 0])) }));
    const index = new Map(result.map(b => [b.key, b]));
    for (const row of rows) {
      const bucket = index.get(key(row.day, groups.grain));
      if (!bucket || row.day < bucket.start || row.day > bucket.end) continue;
      for (const [field, read] of Object.entries(fields)) bucket[field] += read(row);
    }
    return result;
  }
  function sales(rows, groups) {
    return aggregate(rows, groups, { cups: r => Number(r.cups), cents: r => scaled(r.revenue, 100) });
  }
  function inventory(rows, groups, opening) {
    const fields = Object.fromEntries(["delta", "consumption", "receipt", "dispatch", "opening", "adjustment"].map(f => [f, r => scaled(r[f])]));
    let balance = scaled(opening);
    return aggregate(rows, groups, fields).map(b => ({ ...b, balance: (balance += b.delta) }));
  }
  function transfers(rows, groups) {
    return aggregate(rows, groups, { quantity: r => scaled(r.quantity), count: r => Number(r.transfer_count), minutes: r => Number(r.total_minutes) })
      .map(b => ({ ...b, mean: b.count ? b.minutes / b.count : null }));
  }
  return { buckets, sales, inventory, transfers, scaled };
})();

const StatsCharts = (() => {
  const colors = ["#6f4e37", "#668a78", "#c08a5e"];
  const number = (value, digits = 0) => Number(value).toLocaleString(LANG === "zh" ? "zh-CN" : "en-US", { maximumFractionDigits: digits });
  const short = value => new Intl.NumberFormat(LANG === "zh" ? "zh-CN" : "en-US", { notation: "compact", maximumFractionDigits: 1 }).format(value);
  function chart(title, buckets, series, { type = "line", unit = "", references = [] } = {}) {
    const w = 680, h = 280, left = 66, right = 18, top = 28, bottom = 44;
    const pw = w - left - right, ph = h - top - bottom;
    const values = series.flatMap(s => s.values).filter(v => v !== null && Number.isFinite(v));
    const all = [...values, ...references.map(r => r.value), 0];
    const low = Math.min(...all), high = Math.max(...all);
    const min = low < 0 ? low * 1.1 : 0, max = high > 0 ? high * 1.1 : 1;
    const y = v => top + (max - v) / (max - min) * ph;
    const x = i => left + (i + 0.5) * pw / Math.max(1, buckets.length);
    let marks = '<text x="' + left + '" y="15" class="stats-axis">' + escapeHtml(unit) + '</text>';
    for (let i = 0; i <= 4; i++) {
      const value = min + (max - min) * i / 4, py = y(value);
      marks += `<line x1="${left}" x2="${w - right}" y1="${py}" y2="${py}" class="stats-gridline"/><text x="${left - 10}" y="${py + 4}" text-anchor="end" class="stats-axis">${escapeHtml(short(value))}</text>`;
    }
    const interval = Math.max(1, Math.ceil(buckets.length / 6));
    buckets.forEach((b, i) => {
      if (i % interval === 0 || (i === buckets.length - 1 && i % interval > interval / 2)) {
        marks += `<text x="${x(i)}" y="${h - 15}" text-anchor="middle" class="stats-axis">${escapeHtml(b.tick)}</text>`;
      }
    });
    references.forEach((r, i) => {
      marks += `<line x1="${left}" x2="${w - right}" y1="${y(r.value)}" y2="${y(r.value)}" stroke="${colors[(i + 1) % colors.length]}" stroke-dasharray="6 5" opacity=".85"><title>${escapeHtml(r.label + ': ' + number(r.value, 3) + ' ' + unit)}</title></line>`;
    });
    series.forEach((s, si) => {
      const color = colors[si % colors.length];
      if (type === "bar") {
        const width = pw / Math.max(1, buckets.length) * 0.72 / series.length;
        s.values.forEach((v, i) => {
          if (v === null) return;
          const tip = buckets[i].label + ' · ' + s.name + ': ' + number(v, 3) + ' ' + unit;
          marks += `<rect x="${x(i) - width * series.length / 2 + si * width}" y="${Math.min(y(0), y(v))}" width="${Math.max(.2, width - 1)}" height="${Math.abs(y(v) - y(0))}" rx="2" fill="${color}"><title>${escapeHtml(tip)}</title></rect>`;
        });
      } else {
        let path = "", connected = false;
        s.values.forEach((v, i) => {
          if (v === null) { connected = false; return; }
          path += !connected ? `M${x(i)},${y(v)}` : type === "step" ? `H${x(i)}V${y(v)}` : `L${x(i)},${y(v)}`;
          connected = true;
        });
        marks += `<path d="${path}" fill="none" stroke="${color}" stroke-width="2.5" stroke-linejoin="round"/>`;
        s.values.forEach((v, i) => {
          if (v === null) return;
          marks += `<circle cx="${x(i)}" cy="${y(v)}" r="3" fill="${color}"><title>${escapeHtml(buckets[i].label + ' · ' + s.name + ': ' + number(v, 3) + ' ' + unit)}</title></circle>`;
        });
      }
    });
    const legends = series.map((s, i) => `<span><i style="background:${colors[i % colors.length]}"></i>${escapeHtml(s.name)}</span>`)
      .concat(references.map((r, i) => `<span><i class="stats-reference" style="border-color:${colors[(i + 1) % colors.length]}"></i>${escapeHtml(r.label)}</span>`)).join("");
    return '<section class="stats-chart-card"><h3>' + escapeHtml(title) + '</h3><div class="stats-legend">' + legends + '</div>' +
      (values.length ? `<div class="stats-chart-plot"><svg viewBox="0 0 ${w} ${h}" role="img" aria-label="${escapeHtml(title + ' (' + unit + ')')}"><title>${escapeHtml(title)}</title>${marks}</svg></div>` : '<div class="stats-chart-empty">' + emptyRow() + '</div>') + '</section>';
  }
  function ranking(title, entries, unit) {
    const top = entries.filter(e => e.value > 0).sort((a, b) => b.value - a.value || a.id - b.id).slice(0, 10);
    return '<section class="stats-chart-card"><h3>' + escapeHtml(title) + '</h3><p class="stats-chart-note">' + escapeHtml(unit) + '</p>' +
      (top.length ? '<ol class="stats-ranking">' + top.map(e => '<li><div><span>' + escapeHtml(e.name) + '</span><strong>' + number(e.value, 2) + '</strong></div><div class="stats-ranking-track"><span style="width:' + (100 * e.value / top[0].value).toFixed(2) + '%"></span></div></li>').join('') + '</ol>' : emptyRow()) + '</section>';
  }
  function details(headers, rows) {
    return '<details class="stats-details"><summary>' + say('View data table', '查看统计明细表') + '</summary>' + renderTable(headers, rows) + '</details>';
  }
  return { chart, ranking, details, number };
})();

async function initAdminStats() {
  if (!byId("stats-range-form")) return;
  const state = Catalog.snapshot(), start = byId("stats-start"), end = byId("stats-end"), status = byId("stats-status");
  const n = StatsCharts.number;
  let data = null, generation = 0;
  const savedTargets = { drink: "all", category: "all", store: "all" };
  let dimension = byId("sales-dim").value;
  const locations = state.locations.map(l => option(l.location_id, l.name)).join("");
  const ingredients = state.ingredients.map(i => option(i.id, i.name + ' (' + i.unit + ')')).join("");
  byId("ing-filter-store").innerHTML = byId("tr-store").innerHTML = locations;
  byId("ing-filter-ing").innerHTML = byId("tr-ing").innerHTML = ingredients;
  const choices = () => dimension === "store" ? state.stores : dimension === "category" ? state.categories : state.drinks;
  function salesOptions() {
    byId("sales-target").innerHTML = option("all", say("All", "全部")) + choices().map(c => option(c.id, c.name)).join("");
    byId("sales-target").value = savedTargets[dimension];
    if (!byId("sales-target").value) byId("sales-target").value = "all";
  }
  salesOptions();
  const groups = () => StatsData.buckets(data.period, byId("stats-grain").value);
  function sales() {
    if (!data) return;
    const target = byId("sales-target").value, metric = byId("sales-metric").value, field = dimension + "_id";
    const source = data.sales.filter(r => target === "all" || String(r[field]) === target);
    const buckets = StatsData.sales(source, groups());
    const revenue = metric === "revenue", unit = revenue ? say("¥", "元") : say("cups", "杯");
    const label = revenue ? say("Revenue", "销售额") : say("Cups sold", "售出杯数");
    const name = target === "all" ? say("All", "全部") : choices().find(c => String(c.id) === target)?.name || target;
    const totals = new Map();
    data.sales.forEach(r => totals.set(Number(r[field]), (totals.get(Number(r[field])) || 0) + (revenue ? StatsData.scaled(r.revenue, 100) : Number(r.cups))));
    byId("sales-charts").innerHTML = StatsCharts.chart(label + ' · ' + name, buckets, [{ name: label, values: buckets.map(b => revenue ? b.cents / 100 : b.cups) }], { unit }) +
      StatsCharts.ranking(say("Top 10 · all ", "Top 10 · 全部") + ({ drink: say("drinks", "饮品"), category: say("categories", "分类"), store: say("stores", "门店") })[dimension], choices().map(c => ({ ...c, value: (totals.get(c.id) || 0) / (revenue ? 100 : 1) })), unit);
    byId("sales-result").innerHTML = StatsCharts.details([say("Period", "周期"), say("Cups", "杯数"), say("Revenue (¥)", "销售额（元）")], buckets.map(b => [b.label, n(b.cups), n(b.cents / 100, 2)]));
  }
  function ingredient() {
    if (!data) return;
    const location = byId("ing-filter-store").value, ing = byId("ing-filter-ing").value;
    const inv = data.inventory.find(v => String(v.location_id) === location && String(v.ingredient_id) === ing);
    if (!inv) { byId("ing-charts").innerHTML = ""; byId("ing-result").innerHTML = emptyRow(); return; }
    const rows = data.movements.filter(r => String(r.location_id) === location && String(r.ingredient_id) === ing);
    const buckets = StatsData.inventory(rows, groups(), inv.opening_balance);
    const references = [
      { value: Number(inv.reorder_point), label: say("Current reorder point", "当前安全阈值") },
      { value: Number(inv.reserve_level), label: say("Current reserve level", "当前冗余阈值") },
    ].filter(r => r.value > 0);
    byId("ing-charts").innerHTML = StatsCharts.chart(say("Ingredient flows", "原料消耗与调拨"), buckets, [
      { name: say("Consumption", "消耗"), values: buckets.map(b => b.consumption / 1000) },
      { name: say("Received", "调拨入库"), values: buckets.map(b => b.receipt / 1000) },
      { name: say("Dispatched", "调拨出库"), values: buckets.map(b => b.dispatch / 1000) },
    ], { type: "bar", unit: inv.unit }) + StatsCharts.chart(say("Period-end stock balance", "周期末库存余额"), buckets, [
      { name: say("Stock balance", "库存余额"), values: buckets.map(b => b.balance / 1000) },
    ], { type: "step", unit: inv.unit, references });
    const current = say("Current stock / capacity / incoming: ", "当前库存 / 容量 / 在途：") + n(inv.on_hand, 3) + ' / ' + (inv.capacity === null ? say("Unlimited", "无上限") : n(inv.capacity, 3)) + ' / ' + n(inv.in_transit, 3) + ' ' + inv.unit;
    const note = say("Opening balance before the selected range: ", "所选区间开始前的库存余额：") + n(inv.opening_balance, 3) + ' ' + inv.unit + '. ' + say("Balances include opening entries and adjustments. Thresholds reflect current settings; period-end values do not show intraday lows.", "余额包含期初录入和调整；阈值线为当前配置，周期末余额不代表周期内最低库存。");
    byId("ing-result").innerHTML = '<p class="stats-context">' + escapeHtml(current) + '</p><p class="maintenance-hint">' + escapeHtml(note) + '</p>' + StatsCharts.details(
      [say("Period", "周期"), say("Consumption", "消耗"), say("Received", "入库"), say("Dispatched", "出库"), say("Opening entry", "期初录入"), say("Adjustment", "调整"), say("Net change", "净变动"), say("Closing balance", "期末余额")].map((h, i) => i ? h + ' (' + inv.unit + ')' : h),
      buckets.map(b => [b.label, ...["consumption", "receipt", "dispatch", "opening", "adjustment", "delta", "balance"].map(f => n(b[f] / 1000, 3))]));
  }
  function transfer() {
    if (!data) return;
    const ing = byId("tr-ing").value, location = byId("tr-store").value;
    const unit = state.ingredients.find(i => String(i.id) === ing)?.unit || '';
    const source = data.transfers.filter(r => String(r.destination_location_id) === location && String(r.ingredient_id) === ing);
    const buckets = StatsData.transfers(source, groups());
    byId("tr-charts").innerHTML = StatsCharts.chart(say("Received quantity", "调拨签收量"), buckets, [
      { name: say("Received", "已签收"), values: buckets.map(b => b.quantity / 1000) },
    ], { type: "bar", unit }) + StatsCharts.chart(say("Mean transit time", "平均运输时长"), buckets, [
      { name: say("Mean per batch", "按批次平均"), values: buckets.map(b => b.mean) },
    ], { unit: say("min", "分钟") });
    byId("tr-result").innerHTML = '<p class="maintenance-hint">' + say("Received batches only, grouped by receipt date. Each batch counts once per ingredient; periods without receipts have no average time.", "仅统计已签收批次，按签收日期归属。同一原料在一个批次内只计一次运输时间；无签收的周期不计算平均时长。") + '</p>' + StatsCharts.details(
      [say("Period", "周期"), say("Batches", "批次数"), say("Received", "签收量") + ' (' + unit + ')', say("Mean time (min)", "平均用时（分钟）")],
      buckets.map(b => [b.label, n(b.count), n(b.quantity / 1000, 3), b.mean === null ? '—' : n(b.mean, 2)]));
  }
  function render() {
    if (!data) return;
    const s = data.summary, grain = groups().grain;
    byId("stats-period").textContent = data.period.start_date + ' – ' + data.period.end_date + ' · ' + say("Grouped by ", "按") + t('stats_' + grain) + say(". Boundary periods include selected dates only.", "汇总；首尾周期只统计所选日期。");
    byId("stats-summary").setAttribute("aria-label", say("All stores in the selected date range", "所选日期内全部门店"));
    byId("stats-summary").innerHTML = [
      [say("Orders", "订单数"), n(s.orders)], [say("Cups sold", "售出杯数"), n(s.cups)],
      [say("Revenue (¥)", "销售额（元）"), n(s.revenue, 2)], [say("Avg. order value (¥)", "客单价（元）"), s.average_order_value === null ? '—' : n(s.average_order_value, 2)],
    ].map(([label, value]) => '<div class="stats-kpi"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(value) + '</strong></div>').join('');
    byId("stats-coverage").textContent = say("Overview: all stores in this date range. ", "总览口径：所选日期内全部门店。") + (s.first_order_date ? say("Order records: ", "订单记录覆盖：") + s.first_order_date + ' – ' + s.last_order_date + '. ' : say("No orders in this range. ", "该区间没有订单。")) + say("Zero means no recorded activity, not proof that a store was open. Product categories use current classifications.", "零值表示没有业务记录，不代表该日已营业；饮品分类采用当前分类。");
    sales(); ingredient(); transfer();
  }
  function loading(active) {
    document.querySelectorAll('#stats-range-form input, #stats-apply').forEach(el => { el.disabled = active; });
    document.querySelectorAll('.stats-panel select, .stats-tabs button, #stats-grain').forEach(el => { el.disabled = active || !data; });
    byId("stats-summary").setAttribute("aria-busy", String(active));
  }
  async function reload(params) {
    const request = ++generation;
    loading(true); status.classList.remove('is-error'); status.textContent = t('stats_loading');
    try {
      const result = await DataAPI.get("statistics", params);
      if (request !== generation) return;
      data = result;
      if(data.drinks){savedTargets[dimension]=byId('sales-target').value;const labels=new Map(state.drinks.map(d=>[Number(d.id),d]));for(const d of data.drinks)labels.set(Number(d.id),{...d,id:Number(d.id)});state.drinks=[...labels.values()];salesOptions();}
      start.value = data.period.start_date; end.value = data.period.end_date;
      render(); status.textContent = say("Up to date. Hover over chart marks for values; tables are available below.", "已更新。悬停图形可查看数值，下方可展开明细表。");
    } catch (error) {
      if (request !== generation) return;
      status.classList.add('is-error');
      status.textContent = say("Could not load statistics. ", "统计加载失败。") + error.message + (data ? say(" Previous results remain displayed.", " 当前保留上一次成功加载的结果。") : '');
    } finally { if (request === generation) loading(false); }
  }
  byId("stats-range-form").onsubmit = e => { e.preventDefault(); return reload({ start: start.value, end: end.value }); };
  [start, end].forEach(el => { el.onchange = () => { status.textContent = say("Dates changed. Apply to update the results.", "日期已修改，点击“应用日期”更新结果。"); }; });
  document.querySelectorAll('.stats-tabs [data-panel]').forEach(button => { button.onclick = () => {
    document.querySelectorAll('.stats-tabs [data-panel]').forEach(b => { b.classList.toggle('active', b === button); b.setAttribute('aria-pressed', String(b === button)); });
    ['sales', 'ingredient', 'transfer'].forEach(id => byId('panel-' + id).classList.toggle('hidden', id !== button.dataset.panel));
  }; });
  byId("sales-dim").onchange = () => { savedTargets[dimension] = byId("sales-target").value; dimension = byId("sales-dim").value; salesOptions(); sales(); };
  byId("sales-target").onchange = sales; byId("sales-metric").onchange = sales;
  ["ing-filter-store", "ing-filter-ing"].forEach(id => { byId(id).onchange = ingredient; });
  ["tr-store", "tr-ing"].forEach(id => { byId(id).onchange = transfer; });
  byId("stats-grain").onchange = render;
  await reload({});
}
