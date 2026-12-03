// 前端行为层：集中管理后端接口地址；当前所有数据均为静态演示，接口仅预留调用点

// ============ 接口契约（前后端约定，后端就绪后改这里即可） ============
const API_BASE = ""; // 部署后如需子目录，改成 "/milk_tea_management_system"

const API = {
  login: `${API_BASE}/api/login.php`,          // 登录
  signup: `${API_BASE}/api/signup.php`,        // 注册
  stores: `${API_BASE}/api/stores.php`,        // 店铺列表（含地点、近 10 分钟均单量）
  menu: (storeId) => `${API_BASE}/api/menu.php?store_id=${storeId}`, // 某店菜单
  orders: `${API_BASE}/api/orders.php`,        // 我的订单
  checkout: `${API_BASE}/api/checkout.php`,    // 提交订单
};

// 读取表单数据为普通对象
function collect(form) {
  const data = new FormData(form);
  return Object.fromEntries(data.entries());
}

// ==================================================================
// 双语支持（EN / 中文）
// 说明：语言存 localStorage，切换后整页重载；静态文案用 data-i18n 标注，
//      动态文案统一走 t()。数据记录（门店名/人名等专有名词）保留英文。
// ==================================================================
const LANG_KEY = "coffeeciaga.lang";
let LANG = localStorage.getItem(LANG_KEY) === "zh" ? "zh" : "en";

const I18N = {
  en: {
    // 品牌 / 通用
    brand: "Coffeeciaga",
    back: "Back",
    label_total: "Total",
    btn_login: "Log in",
    btn_signup: "Sign up",
    btn_logout: "Log out",
    btn_cancel: "Cancel",
    btn_confirm: "Confirm",
    btn_close: "Close",

    // 首页
    nav_admin: "Admin",
    slogan: "Brewed fresh, every cup.",

    // 认证
    auth_login_title: "Log in",
    auth_signup_title: "Sign up",
    auth_admin_title: "Administrator Log in",
    field_password: "Password",
    field_confirm: "Confirm password",
    ph_password: "Enter your password",
    ph_confirm: "Repeat your password",
    ph_admin_password: "Enter admin password",
    login_switch: "Don't have an account? <a href=\"signup.html\">Sign up</a>",
    signup_switch: "Already have an account? <a href=\"login.html\">Log in</a>",
    admin_only: "Administrator access only.",
    admin_login_failed: "Invalid login name or password.",
    admin_login_network_error: "Cannot reach the server. Please try again.",
    admin_login_server_error: "Server error. Please make sure the database service is running.",

    // 个人主页 / 管理主页
    welcome_back: "Welcome back.",
    tile_place_order: "Place Order",
    tile_my_orders: "My Orders",
    admin_console: "Administrator Console",
    tile_stores: "Stores",
    tile_transfer: "Transfer",
    tile_statistics: "Statistics",

    // 选店
    title_choose_store: "Choose a Store",
    title_stores: "Stores",
    ph_search_store: "Search by store or location…",
    empty_stores: "No stores found.",
    store_per_10min: "~{n} orders / 10 min",

    // 菜单 / 下单
    store_default: "Store",
    cart_items_count: "{n} items",
    cart_empty: "Your cart is empty.",
    sheet_title: "Your Cart",
    btn_confirm_order: "Confirm Order",
    sold_out: "(Unavailable)",
    success_title: "Order Placed!",
    success_sub: "Thanks for your order.",
    meta_order_no: "Order No.",
    meta_store: "Store",
    meta_placed_at: "Placed at",
    btn_view_order: "View Order",
    btn_back_home: "Back to Home",
    fail_title: "Order Failed",
    fail_sub: "Your order could not be placed. Review the details below.",
    fail_note: "Please adjust the quantities and try again.",
    btn_back_menu: "Back to Menu",
    fail_short: "need {need}, left {left}",

    // 订单
    title_my_orders: "My Orders",
    empty_orders: "No orders yet.",
    order_line: "Order {id} · {cups} cup(s) · ¥{total}",

    // 管理·店铺菜单
    btn_staff: "Staff",
    btn_summary: "Summary",
    recipe_title: "Recipe",
    drawer_ing_summary: "Ingredient Summary",
    drawer_hint:
      "Bars show on-hand / capacity. Markers: Capacity, Reserve Level, Reorder Point.<br>" +
      "<strong>Reserve Level</strong>: stock that must stay after any transfer out. " +
      "<strong>Reorder Point</strong>: level that triggers a replenishment request.",
    in_stock: "In stock: {n} {unit}",
    slider_reserve: "Reserve Level",
    slider_reorder: "Reorder Point",
    btn_confirm_changes: "Confirm Changes",
    confirm_changes_title: "Confirm Changes",

    // 管理·统计
    title_statistics: "Statistics",
    tab_ingredient: "Ingredient Status",
    tab_sales: "Sales",
    tab_transfer: "Transfer",
    opt_all_stores: "All stores",
    dim_drink: "By drink",
    dim_category: "By category",
    dim_store: "By store",
    stat_latest: "{ing} · latest <strong>{n}</strong>",
    sales_title: "{target} · daily sales",
    sales_note: "7-day average <strong>{avg} cups/day</strong>",
    tr_note: "7-day received <strong>{qty} {unit}</strong> · avg time <strong>{time} min</strong>",
    th_day: "Day",
    th_time: "Time",

    // 管理·转运
    title_replenishment: "Replenishment",
    mode_prefix: "Mode:",
    mode_current: "Mode: {mode}",
    btn_agent: "Agent",
    tab_requests: "Requests",
    tab_transfers: "Transfers",
    ph_search_req: "Search by time, store or ingredient…",
    ph_search_tr: "Search by transfer id, node or ingredient…",
    opt_all_requests: "All requests",
    opt_active: "Active",
    opt_done: "Completed",
    opt_all_transfers: "All transfers",
    opt_in_transit: "In transit",
    opt_received: "Received",
    empty_requests: "No requests found.",
    empty_transfers: "No transfers found.",
    badge_active: "Active",
    badge_completed: "Completed",
    badge_in_transit: "In transit",
    badge_received: "Received",
    req_counts: "Received {r} · In transit {t} · Remaining {m} {unit}",
    tr_eta: "Dispatched {d} · ETA {eta}",
    tr_signed: "Dispatched {d} · Signed",
    mode_title: "Agent Mode",
    mode_auto: "Fully Auto",
    mode_auto_desc: "Auto-confirm the optimal plan the moment a shortage request is raised.",
    mode_semi: "Semi Auto",
    mode_semi_desc: "Optimizer plans the best solution automatically; admin only confirms.",
    mode_manual: "Manual",
    mode_manual_desc: "Admin picks a supply plan by hand, then confirms.",
    btn_apply: "Apply",
    switch_title: "Switch Mode?",
    switch_text: "Switch from {a} to {b}?",
    req_time: "Time",
    req_store: "Store",
    req_requested: "Requested",
    req_received: "Received",
    req_in_transit: "In transit",
    req_remaining: "Remaining to arrange",
    req_status: "Status",
    sec_transit_batches: "In transit batches",
    sec_received_batches: "Received batches",
    btn_receive: "Receive",
    req_dispatched_sub: "dispatched {d}",
    req_received_sub: "received {d}",
    sec_arrange: "Arrange the remaining {n} {unit}",
    rule_note:
      "Each supplier can transfer at most its stock above its Reserve Level (distribution centers included). " +
      "Total allocation cannot exceed the remaining {n} {unit}.",
    cand_max: "Max {n}",
    cand_sub_static: "{loc} · ETA {eta} · qty {qty} {unit}",
    cand_sub_alloc: "{loc} · ETA {eta} · max {max}",
    unit_min: "min",
    btn_confirm_replenishment: "Confirm Replenishment",
    btn_confirm_replenishment_n: "Confirm Replenishment ({n} {unit})",
    warn_supplier_max: "Cannot exceed this supplier's transfer limit (max {n}).",
    warn_total_max: "Total allocation cannot exceed the remaining {n} {unit}.",
    note_done: "This request has been fulfilled and is closed.",
    note_covered:
      "The shortfall is fully covered ({n} {unit} in transit). The request stays active until every batch is signed for.",
    note_semi: "Optimizer recommended plan for the remaining {n} {unit} (external LP solver).",
    note_auto: "Fully Auto is on — the optimal plan is confirmed automatically.",
    node_center: "Center",
    node_store: "Store",
    tr_from: "From",
    tr_to: "To",
    tr_item: "Item",
    tr_dispatched: "Dispatched",
    tr_received_at: "Received at",
    tr_request: "Request",
    tr_status: "Status",
    tr_status_transit: "In transit · ETA {eta}",
    tr_status_received: "Received",
    tr_note_transit: "The source request stays active until this batch is signed for.",
    btn_receive_sign: "Receive (Sign)",
    tr_note_received:
      "Signed for at {t}. Demo ledger: {to} {ing} increased by {qty} {unit} (now {after} {unit}). " +
      "Front-end demo only — not a database write.",
  },
  zh: {
    // 品牌 / 通用
    brand: "咖啡世家",
    back: "返回",
    label_total: "合计",
    btn_login: "登录",
    btn_signup: "注册",
    btn_logout: "退出登录",
    btn_cancel: "取消",
    btn_confirm: "确认",
    btn_close: "关闭",

    // 首页
    nav_admin: "管理端",
    slogan: "每一杯，现磨先萃。",

    // 认证
    auth_login_title: "登录",
    auth_signup_title: "注册",
    auth_admin_title: "管理员登录",
    field_password: "密码",
    field_confirm: "确认密码",
    ph_password: "请输入密码",
    ph_confirm: "请再次输入密码",
    ph_admin_password: "请输入管理员密码",
    login_switch: "还没有账号？<a href=\"signup.html\">立即注册</a>",
    signup_switch: "已有账号？<a href=\"login.html\">去登录</a>",
    admin_only: "仅限管理员访问。",
    admin_login_failed: "员工登录名或密码错误。",
    admin_login_network_error: "无法连接服务器，请稍后重试。",
    admin_login_server_error: "服务器错误，请确认数据库服务已启动。",
    auth_network_error: "无法连接服务器，请稍后重试。",
    auth_server_error: "服务器错误，请确认数据库服务已启动。",

    // 个人主页 / 管理主页
    welcome_back: "欢迎回来。",
    tile_place_order: "开始下单",
    tile_my_orders: "我的订单",
    admin_console: "管理员控制台",
    tile_stores: "门店",
    tile_transfer: "调拨",
    tile_statistics: "统计",

    // 选店
    title_choose_store: "选择门店",
    title_stores: "门店",
    ph_search_store: "按门店或地址搜索…",
    empty_stores: "未找到门店",
    store_per_10min: "近 10 分钟约 {n} 单",

    // 菜单 / 下单
    store_default: "门店",
    cart_items_count: "{n} 件",
    cart_empty: "购物车是空的。",
    sheet_title: "购物车",
    btn_confirm_order: "确认下单",
    sold_out: "（未上架）",
    success_title: "下单成功！",
    success_sub: "感谢您的惠顾。",
    meta_order_no: "订单号",
    meta_store: "门店",
    meta_placed_at: "下单时间",
    btn_view_order: "查看订单",
    btn_back_home: "返回主页",
    fail_title: "下单失败",
    fail_sub: "本次订单未提交，请查看以下原料需求或菜单问题。",
    fail_note: "请调整数量后重试。",
    btn_back_menu: "返回菜单",
    fail_short: "需 {need}，仅剩 {left}",

    // 订单
    title_my_orders: "我的订单",
    empty_orders: "暂无订单",
    order_line: "订单 {id} · {cups} 杯 · ¥{total}",

    // 管理·店铺菜单
    btn_staff: "员工",
    btn_summary: "汇总",
    recipe_title: "配方",
    drawer_ing_summary: "原料汇总",
    drawer_hint:
      "进度条显示 在库 / 容量。标记线：容量、保留量（Reserve Level）、补货点（Reorder Point）。<br>" +
      "<strong>保留量</strong>：调拨后必须保留的库存。" +
      "<strong>补货点</strong>：触发补货请求的库存水平。",
    in_stock: "库存：{n} {unit}",
    slider_reserve: "保留量 Reserve Level",
    slider_reorder: "补货点 Reorder Point",
    btn_confirm_changes: "确认变更",
    confirm_changes_title: "确认变更",

    // 管理·统计
    title_statistics: "统计",
    tab_ingredient: "原料情况",
    tab_sales: "销量",
    tab_transfer: "调拨",
    opt_all_stores: "全部门店",
    dim_drink: "按饮品",
    dim_category: "按种类",
    dim_store: "按门店",
    stat_latest: "{ing} · 最新 <strong>{n}</strong>",
    sales_title: "{target} · 日销量",
    sales_note: "7 天日均 <strong>{avg} 杯</strong>",
    tr_note: "7 天签收 <strong>{qty} {unit}</strong> · 平均用时 <strong>{time} 分钟</strong>",
    th_day: "日期",
    th_time: "用时",

    // 管理·转运
    title_replenishment: "补货",
    mode_prefix: "模式：",
    mode_current: "模式：{mode}",
    btn_agent: "代理",
    tab_requests: "补货请求",
    tab_transfers: "调拨批次",
    ph_search_req: "按时间、门店或原料搜索…",
    ph_search_tr: "按调拨号、节点或原料搜索…",
    opt_all_requests: "全部请求",
    opt_active: "进行中",
    opt_done: "已完成",
    opt_all_transfers: "全部调拨",
    opt_in_transit: "在途",
    opt_received: "已签收",
    empty_requests: "未找到请求",
    empty_transfers: "未找到调拨",
    badge_active: "进行中",
    badge_completed: "已完成",
    badge_in_transit: "在途",
    badge_received: "已签收",
    req_counts: "已收货 {r} · 在途 {t} · 剩余 {m} {unit}",
    tr_eta: "发出 {d} · 预计 {eta}",
    tr_signed: "发出 {d} · 已签收",
    mode_title: "代理模式",
    mode_auto: "全自动",
    mode_auto_desc: "一旦产生缺货请求，立即自动确认最优方案。",
    mode_semi: "半自动",
    mode_semi_desc: "由优化器自动规划最优方案，管理员只需确认。",
    mode_manual: "手动",
    mode_manual_desc: "管理员手动选择补货方案后再确认。",
    btn_apply: "应用",
    switch_title: "切换模式？",
    switch_text: "从 {a} 切换到 {b}？",
    req_time: "时间",
    req_store: "门店",
    req_requested: "请求量",
    req_received: "已收货",
    req_in_transit: "在途",
    req_remaining: "剩余可安排",
    req_status: "状态",
    sec_transit_batches: "在途批次",
    sec_received_batches: "已签收批次",
    btn_receive: "签收",
    req_dispatched_sub: "发出于 {d}",
    req_received_sub: "签收于 {d}",
    sec_arrange: "安排剩余 {n} {unit}",
    rule_note: "每个供应方最多可调出其库存高于保留量的部分（含转运中心）。总安排量不得超过剩余 {n} {unit}。",
    cand_max: "上限 {n}",
    cand_sub_static: "{loc} · 预计 {eta} · 数量 {qty} {unit}",
    cand_sub_alloc: "{loc} · 预计 {eta} · 上限 {max}",
    unit_min: "分钟",
    btn_confirm_replenishment: "确认补货",
    btn_confirm_replenishment_n: "确认补货（{n} {unit}）",
    warn_supplier_max: "不得超过该供应方的调拨上限（上限 {n}）。",
    warn_total_max: "总安排量不得超过剩余 {n} {unit}。",
    note_done: "该请求已满足并关闭。",
    note_covered: "缺口已被完全覆盖（{n} {unit} 在途）。在所有批次签收前，请求保持进行中。",
    note_semi: "优化器针对剩余 {n} {unit} 给出的推荐方案（外部 LP 求解器）。",
    note_auto: "当前为全自动模式——最优方案已自动确认。",
    node_center: "中心",
    node_store: "门店",
    tr_from: "来源",
    tr_to: "目的地",
    tr_item: "物料",
    tr_dispatched: "发出时间",
    tr_received_at: "签收时间",
    tr_request: "关联请求",
    tr_status: "状态",
    tr_status_transit: "在途 · 预计 {eta}",
    tr_status_received: "已签收",
    tr_note_transit: "在该批次签收前，来源请求保持进行中。",
    btn_receive_sign: "签收",
    tr_note_received:
      "已于 {t} 签收。演示账本：{to} 的 {ing} 增加 {qty} {unit}（现为 {after} {unit}）。" +
      "仅为前端演示，并非数据库写入。",
  },
};

// 取词：按当前语言返回，缺失回退英文；支持 {name} 参数替换
Object.assign(I18N.en, {
  field_name: "Name", field_phone: "Phone number", field_login_name: "Employee login name",
  ph_name: "Enter your name", ph_phone: "Enter your phone number", ph_login_name: "Enter employee login name",
  invalid_phone: "Enter a valid phone number (7–15 digits, optional + prefix).",
  required_name: "Please enter a name.", password_mismatch: "The passwords do not match.",
  required_login: "Please enter an employee login name.",
  btn_maintenance: "Maintenance", tile_maintenance: "Maintenance",
  staff_role: "{role} · {login}", th_quantity: "Received quantity",
  order_unavailable: "This drink is not on this store's menu.",
  order_recipe: "A complete recipe and ingredient stock are required.",
  order_quantity: "Quantity must be a whole number from 1 to 9999.", order_empty: "Your cart is empty.",
  cart_quantity: "Quantity for {name}",
});
Object.assign(I18N.zh, {
  field_name: "姓名", field_phone: "手机号", field_login_name: "员工登录名",
  ph_name: "请输入姓名", ph_phone: "请输入手机号", ph_login_name: "请输入员工登录名",
  invalid_phone: "请输入有效手机号（7–15 位数字，可带 + 前缀）。",
  required_name: "请输入姓名。", password_mismatch: "两次输入的密码不一致。",
  required_login: "请输入员工登录名。",
  btn_maintenance: "基础维护", tile_maintenance: "基础维护",
  staff_role: "{role} · {login}", th_quantity: "签收数量",
  order_unavailable: "该饮品尚未在本店上架。", order_recipe: "缺少完整配方或对应原料库存。",
  order_quantity: "杯数必须是 1 到 9999 的整数。", order_empty: "购物车为空。",
  cart_quantity: "{name}的杯数",
});

function t(key, params) {
  let s = (I18N[LANG] && I18N[LANG][key]) ?? I18N.en[key] ?? key;
  if (params) {
    Object.keys(params).forEach((k) => {
      s = s.split(`{${k}}`).join(params[k]);
    });
  }
  return s;
}

// 名称本地化：数据记录用英文，中文模式下按映射表转换（未收录则保留原值）
const CATEGORY_ZH = { "Milk Tea": "奶茶", "Fruit Tea": "果茶", Coffee: "咖啡", Milkshake: "奶昔", "Ice Cream": "雪糕" };
const ING_ZH = {
  Milk: "牛奶", "Tea Base": "茶底", Pearl: "珍珠", "Sugar Syrup": "糖浆",
  "Coffee Bean": "咖啡豆", "Taro Powder": "香芋粉", "Fruit Base": "果酱", "Ice Cream Mix": "冰淇淋浆",
};
const DRINK_ZH = {
  "Pearl Milk Tea": "珍珠奶茶", "Brown Sugar Milk Tea": "黑糖奶茶", "Taro Milk Tea": "香芋奶茶",
  "Passion Fruit Tea": "百香果茶", "Grapefruit Oolong": "西柚乌龙", "Lemon Green Tea": "柠檬绿茶",
  "Caffe Latte": "拿铁", Americano: "美式咖啡", Cappuccino: "卡布奇诺",
  "Vanilla Milkshake": "香草奶昔", "Chocolate Milkshake": "巧克力奶昔", "Vanilla Cone": "香草甜筒", "Matcha Sundae": "抹茶圣代",
};
const ROLE_ZH = { "Store Manager": "店长", Barista: "咖啡师", Crew: "店员" };
function loc(map, en) {
  return LANG === "zh" ? map[en] || en : en;
}

// 应用静态文案：data-i18n（文本）、data-i18n-html（含标记）、data-i18n-ph（占位符）
function applyI18n(root = document) {
  root.querySelectorAll("[data-i18n]").forEach((el) => {
    el.textContent = t(el.dataset.i18n);
  });
  root.querySelectorAll("[data-i18n-html]").forEach((el) => {
    el.innerHTML = t(el.dataset.i18nHtml);
  });
  root.querySelectorAll("[data-i18n-ph]").forEach((el) => {
    el.placeholder = t(el.dataset.i18nPh);
  });
  document.documentElement.lang = LANG === "zh" ? "zh-CN" : "en";
}

// 语言切换按钮（首页）：显示目标语言，点击后写入并整页重载
function mountLangToggle() {
  const btn = document.getElementById("lang-toggle");
  if (!btn) return;
  btn.textContent = LANG === "en" ? "中文" : "EN";
  btn.addEventListener("click", () => {
    localStorage.setItem(LANG_KEY, LANG === "en" ? "zh" : "en");
    window.location.reload();
  });
}

// ==================================================================
// 认证页：字段校验与静态跳转；身份验证及 password_hash 由后端负责
// ==================================================================
function initAuth() {
  initCustomerLogin();
  initCustomerSignup();
}

// 手机号归一化：去空格 / 括号 / 连字符（与后端 customer_*.php 规则一致）
function normalizePhoneValue(value) {
  return String(value).trim().replace(/[\s()\-]/g, "");
}
function isValidPhoneValue(phone) {
  return /^\+?\d{7,15}$/.test(phone);
}

// 顾客登录：提交到 PHP 后端校验（session 由服务端维护）
function initCustomerLogin() {
  const form = document.getElementById("login-form");
  if (!form) return;
  const errorBox = document.getElementById("login-error");
  const submitBtn = form.querySelector('button[type="submit"]');

  form.addEventListener("input", () => {
    form.querySelectorAll("input").forEach(input => input.setCustomValidity(""));
    hideFormError(errorBox);
  });

  form.addEventListener("submit", async e => {
    e.preventDefault();
    const phoneInput = form.elements.phone;
    phoneInput.value = normalizePhoneValue(phoneInput.value);
    phoneInput.setCustomValidity(isValidPhoneValue(phoneInput.value) ? "" : t("invalid_phone"));
    if (!form.reportValidity()) return;

    hideFormError(errorBox);
    if (submitBtn) submitBtn.disabled = true;
    try {
      const res = await fetch("../backend/api/customer_login.php", {
        method: "POST",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({ phone: phoneInput.value, password: form.elements.password.value }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) {
        window.location.href = data.redirect || "profile.html";
        return;
      }
      showFormError(errorBox, typeof data.error === "string" ? data.error : t("auth_server_error"));
    } catch (_err) {
      showFormError(errorBox, t("auth_network_error"));
    } finally {
      if (submitBtn) submitBtn.disabled = false;
    }
  });
}

// 顾客注册：提交到 PHP 后端，由后端参数化 INSERT 写入 customer 表
function initCustomerSignup() {
  const form = document.getElementById("signup-form");
  if (!form) return;
  const errorBox = document.getElementById("signup-error");
  const submitBtn = form.querySelector('button[type="submit"]');

  form.addEventListener("input", () => {
    form.querySelectorAll("input").forEach(input => input.setCustomValidity(""));
    hideFormError(errorBox);
  });

  form.addEventListener("submit", async e => {
    e.preventDefault();
    const name = form.elements.name;
    const phoneInput = form.elements.phone;
    const confirm = form.elements.password_confirmation;
    name.value = name.value.trim();
    name.setCustomValidity(name.value ? "" : t("required_name"));
    phoneInput.value = normalizePhoneValue(phoneInput.value);
    phoneInput.setCustomValidity(isValidPhoneValue(phoneInput.value) ? "" : t("invalid_phone"));
    confirm.setCustomValidity(
      form.elements.password.value === confirm.value ? "" : t("password_mismatch"));
    if (!form.reportValidity()) return;

    hideFormError(errorBox);
    if (submitBtn) submitBtn.disabled = true;
    try {
      const res = await fetch("../backend/api/customer_signup.php", {
        method: "POST",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({
          name: name.value,
          phone: phoneInput.value,
          password: form.elements.password.value,
          password_confirmation: confirm.value,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) {
        window.location.href = data.redirect || "login.html";
        return;
      }
      showFormError(errorBox, typeof data.error === "string" ? data.error : t("auth_server_error"));
    } catch (_err) {
      showFormError(errorBox, t("auth_network_error"));
    } finally {
      if (submitBtn) submitBtn.disabled = false;
    }
  });
}

// ==================================================================
// 演示数据（静态，仅用于展示；真实数据由后端接口返回）
// ==================================================================
// Catalogue views share the maintenance page's browser-local data.
const DEMO_STORES = Catalog.stores;
const DEMO_MENU = { categories: Catalog.categories, drinks: Catalog.snapshot().drinks };
const escapeHtml = value => String(value).replace(/[&<>"']/g, c => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
}[c]));
const money = value => Number(value).toFixed(2);

// 生成订单号：CC + 日期 + 4 位序号（演示用）
function genOrderNo() {
  const d = new Date();
  const ymd = `${d.getFullYear()}${String(d.getMonth() + 1).padStart(2, "0")}${String(d.getDate()).padStart(2, "0")}`;
  const seq = String(Math.floor(Math.random() * 10000)).padStart(4, "0");
  return `CC${ymd}-${seq}`;
}

// 当前时间文案：YYYY-MM-DD HH:mm（演示用）
function nowText() {
  const d = new Date();
  const p = (n) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`;
}

// 会话内订单：本会话新下的订单，刷新前可见，用于贯通“下单 → 我的订单”闭环。
// 标注：这是前端演示存储，不是数据库；后端就绪后由订单接口返回真实数据。
const SESSION_ORDER_KEY = "cafeciaga.sessionOrders";
function loadSessionOrders() {
  try {
    return JSON.parse(sessionStorage.getItem(SESSION_ORDER_KEY) || "[]");
  } catch {
    return [];
  }
}
function saveSessionOrder(order) {
  const list = loadSessionOrders();
  list.unshift(order);
  sessionStorage.setItem(SESSION_ORDER_KEY, JSON.stringify(list));
}

// 历史订单：按时间倒序，items 为明细
const DEMO_ORDERS = [
  {
    id: "CC20261124-0031", time: "2026-11-24 19:42", store: "Central Plaza",
    items: [ { name: "Pearl Milk Tea", qty: 2, price: 15 }, { name: "Caffe Latte", qty: 1, price: 22 } ],
  },
  {
    id: "CC20261123-0118", time: "2026-11-23 14:05", store: "Harbor View",
    items: [ { name: "Grapefruit Oolong", qty: 1, price: 19 }, { name: "Vanilla Cone", qty: 2, price: 8 } ],
  },
  {
    id: "CC20261121-0077", time: "2026-11-21 10:30", store: "Central Plaza",
    items: [ { name: "Brown Sugar Milk Tea", qty: 3, price: 18 } ],
  },
];

// ==================================================================
// 选店页
// ==================================================================
function initStores() {
  const list = document.getElementById("store-list");
  if (!list) return;

  // TODO: 后端就绪后改为 fetch(API.stores) 拉取
  const stores = DEMO_STORES;

  function render(keyword = "") {
    const kw = keyword.trim().toLowerCase();
    const shown = stores.filter(
      (s) => s.name.toLowerCase().includes(kw) || s.location.toLowerCase().includes(kw)
    );

    list.innerHTML = "";
    if (shown.length === 0) {
      list.innerHTML = `<li class="list-empty">${t("empty_stores")}</li>`;
      return;
    }

    shown.forEach((s) => {
      const li = document.createElement("li");
      li.className = "list-row";
      li.innerHTML = `
        <div class="row-main">
          <span class="row-name">${s.name}</span>
        </div>
        <div class="row-sub">${s.location} · ${t("store_per_10min", { n: s.avgOrders })}</div>`;
      li.addEventListener("click", () => {
        window.location.href = `menu.html?store_id=${s.id}`;
      });
      list.appendChild(li);
    });
  }

  render();
  const search = document.getElementById("store-search");
  if (search) search.addEventListener("input", (e) => render(e.target.value));
}

// ==================================================================
// 菜单页：分类切换 + 加购 + 购物车半屏弹层
// ==================================================================
function initMenu() {
  const menuList = document.getElementById("menu-list");
  if (!menuList) return;

  // 显示当前店铺名（从 URL 参数取，缺省用第一个店铺）
  const store = Catalog.resolveStore();
  const storeName = store.name;
  let menuDrinks = Catalog.menuFor(store.id);
  document.getElementById("menu-store-name").textContent = storeName;

  const tabsEl = document.getElementById("menu-tabs");
  let activeCat = DEMO_MENU.categories[0];
  const cart = {}; // { drinkId: qty }

  // 渲染右侧分类选项卡
  DEMO_MENU.categories.forEach((cat) => {
    const tab = document.createElement("div");
    tab.className = "menu-tab" + (cat === activeCat ? " active" : "");
    tab.dataset.cat = cat;
    tab.textContent = loc(CATEGORY_ZH, cat);
    tab.addEventListener("click", () => {
      activeCat = cat;
      [...tabsEl.children].forEach((c) => c.classList.toggle("active", c.dataset.cat === cat));
      renderMenu();
    });
    tabsEl.appendChild(tab);
  });

  // 渲染左侧饮品列表
  function renderMenu() {
    menuList.innerHTML = "";
    menuDrinks
      .filter((d) => d.cat === activeCat)
      .forEach((d) => {
        const row = document.createElement("div");
        row.className = "drink-row " + (!d.isAvailable ? "drink-soldout" : "drink-available");
        row.innerHTML = `
          <span class="drink-name">${escapeHtml(loc(DRINK_ZH, d.name))}${!d.isAvailable ? " " + t("sold_out") : ""}</span>
          <span class="drink-price">¥${money(d.price)}</span>`;
        if (d.isAvailable) {
          row.addEventListener("click", () => {
            cart[d.id] = Math.min(9999, (cart[d.id] || 0) + 1); // 点击即加 1
            renderCart();
          });
        }
        menuList.appendChild(row);
      });
  }

  // 购物车汇总
  function sumUp() {
    let count = 0;
    let total = 0;
    Object.entries(cart).forEach(([id, qty]) => {
      const d = menuDrinks.find((x) => x.id === Number(id));
      count += qty;
      total += qty * d.price;
    });
    return { count, total };
  }

  // Update totals without replacing an input while the customer is typing.
  function renderCartTotals() {
    const { count, total } = sumUp();
    document.getElementById("cart-count").textContent = t("cart_items_count", { n: count });
    document.getElementById("cart-total").textContent = `¥${money(total)}`;
    document.getElementById("sheet-total").textContent = `¥${money(total)}`;
    return count;
  }

  // 刷新底部条与弹层
  function renderCart() {
    const count = renderCartTotals();
    const itemsEl = document.getElementById("cart-items");
    itemsEl.innerHTML = "";
    if (count === 0) {
      itemsEl.innerHTML = `<li class="cart-empty">${t("cart_empty")}</li>`;
      return;
    }

    Object.entries(cart).forEach(([id, qty]) => {
      const d = menuDrinks.find((x) => x.id === Number(id));
      const li = document.createElement("li");
      li.className = "cart-item";
      li.innerHTML = `
        <span class="cart-item-name">${escapeHtml(loc(DRINK_ZH, d.name))}</span>
        <span class="qty-ctrl">
          <button class="qty-btn" data-act="dec">−</button>
          <input class="qty-input" type="number" min="1" max="9999" step="1" value="${qty}" data-drink-id="${id}" required
            aria-label="${escapeHtml(t("cart_quantity", { name: loc(DRINK_ZH, d.name) }))}">
          <button class="qty-btn" data-act="inc">+</button>
        </span>
        <span class="cart-item-price">¥${money(d.price * qty)}</span>`;

      li.querySelector('[data-act="inc"]').addEventListener("click", () => {
        cart[id] = Math.min(9999, cart[id] + 1);
        renderCart();
      });
      li.querySelector('[data-act="dec"]').addEventListener("click", () => {
        cart[id] -= 1;
        if (cart[id] <= 0) delete cart[id];
        renderCart();
      });
      const quantityInput = li.querySelector(".qty-input");
      quantityInput.addEventListener("input", () => {
        const quantity = Number(quantityInput.value);
        if (!Number.isInteger(quantity) || quantity < 1 || quantity > 9999) {
          quantityInput.setCustomValidity(t("order_quantity"));
          return;
        }
        quantityInput.setCustomValidity("");
        cart[id] = quantity;
        li.querySelector(".cart-item-price").textContent = `¥${money(d.price * quantity)}`;
        renderCartTotals();
      });
      itemsEl.appendChild(li);
    });
  }

  // 半屏弹层开关
  const mask = document.getElementById("sheet-mask");
  const sheet = document.getElementById("cart-sheet");
  const openSheet = () => {
    renderCart();
    mask.classList.add("show");
    sheet.classList.add("show");
  };
  const closeSheet = () => {
    mask.classList.remove("show");
    sheet.classList.remove("show");
  };
  document.getElementById("cart-bar").addEventListener("click", openSheet);
  mask.addEventListener("click", closeSheet);

  // Static preflight only: aggregate ALL recipes, without changing stock.
  document.getElementById("checkout-btn").addEventListener("click", () => {
    const invalidInput = [...document.querySelectorAll(".qty-input")].find(input => !input.checkValidity());
    if (invalidInput) { invalidInput.reportValidity(); return; }
    // Read the visible values as well: autofill can update a field without a blur event.
    document.querySelectorAll(".qty-input").forEach(input => {
      cart[input.dataset.drinkId] = Number(input.value);
    });
    const result = Catalog.checkCart(store.id, cart);
    if (!result.ok) {
      const messages = result.errors.map(error =>
        `<li class="fail-item"><span>${escapeHtml(loc(DRINK_ZH, error.name))}</span><span class="fail-short">${t("order_" + error.reason)}</span></li>`);
      const shortages = result.shortages.map(ingredient =>
        `<li class="fail-item"><span>${loc(ING_ZH, ingredient.name)} (${ingredient.unit})</span><span class="fail-short">${t("fail_short", { need: ingredient.need, left: ingredient.stock })}</span></li>`);
      document.getElementById("fail-items").innerHTML = [...messages, ...shortages].join("");
      closeSheet();
      document.getElementById("fail-mask").classList.add("show");
      return; // Keep the entire cart; no order or stock write.
    }
    menuDrinks = Catalog.menuFor(store.id);
    const { total, items: orderItems } = result;

    // 成功分支：生成订单号与时间（同时用于弹窗展示与“我的订单”）
    const orderNo = genOrderNo();
    const orderTime = nowText();
    document.getElementById("success-order-no").textContent = orderNo;
    document.getElementById("success-store").textContent = storeName;
    document.getElementById("success-time").textContent = orderTime;

    // 把购物车快照写入成功界面（清空前）
    const successItems = document.getElementById("success-items");
    successItems.innerHTML = "";
    orderItems.forEach(item => {
      const li = document.createElement("li");
      li.className = "success-item";
      li.innerHTML = `<span>${escapeHtml(loc(DRINK_ZH, item.name))} × ${item.qty}</span><span>¥${money(item.price * item.qty)}</span>`;
      successItems.appendChild(li);
    });
    document.getElementById("success-total").textContent = `¥${money(total)}`;

    // 写入会话内演示订单，供“我的订单”页读取（贯通下单 → 查看订单）
    saveSessionOrder({ id: orderNo, time: orderTime, store: storeName, items: orderItems });

    // TODO: 后端就绪后改为 fetch(API.checkout, { method: "POST", ... })
    console.log("[cafeciaga] checkout:", { store: storeName, cart, total });

    // 清空购物车并切换界面：关闭购物车弹层 → 打开成功界面
    Object.keys(cart).forEach((k) => delete cart[k]);
    renderCart();
    closeSheet();
    document.getElementById("success-mask").classList.add("show");
  });

  // 失败界面：返回菜单继续修改
  document.getElementById("fail-close").addEventListener("click", () => {
    document.getElementById("fail-mask").classList.remove("show");
  });

  renderMenu();
  renderCart();
}

// ==================================================================
// 我的订单页：历史列表 + 点击展开明细
// ==================================================================
function initOrders() {
  const list = document.getElementById("order-list");
  if (!list) return;

  // TODO: 后端就绪后改为 fetch(API.orders) 拉取
  // 演示：本会话新下的订单（sessionStorage）在前，固定历史订单在后
  const orders = [...loadSessionOrders(), ...DEMO_ORDERS];

  if (orders.length === 0) {
    list.innerHTML = `<li class="list-empty">${t("empty_orders")}</li>`;
    return;
  }

  orders.forEach((o) => {
    const total = o.items.reduce((s, it) => s + it.qty * it.price, 0);
    const cups = o.items.reduce((s, it) => s + it.qty, 0);

    const li = document.createElement("li");
    li.className = "list-row";
    li.innerHTML = `
      <div class="row-main">
        <span class="row-name">${o.time}</span>
        <span class="row-sub">${o.store}</span>
      </div>
      <div class="row-sub">${t("order_line", { id: o.id, cups, total })}</div>`;

    // 明细区（默认隐藏，点击展开）
    const detail = document.createElement("div");
    detail.className = "order-detail";
    detail.style.display = "none";
    detail.innerHTML =
      o.items
        .map(
          (it) =>
            `<div class="order-detail-row"><span>${escapeHtml(loc(DRINK_ZH, it.name))} × ${it.qty}</span><span>¥${it.qty * it.price}</span></div>`
        )
        .join("") +
      `<div class="order-detail-total"><span>${t("label_total")}</span><span>¥${total}</span></div>`;
    li.appendChild(detail);

    li.addEventListener("click", () => {
      detail.style.display = detail.style.display === "none" ? "block" : "none";
    });

    list.appendChild(li);
  });
}

// ==================================================================
// 管理员：演示数据
// ==================================================================
// 原料库存：onHand 实际库存，capacity 最大容量
// reserve 保留量 Reserve Level（调拨后必须保留的库存），reorder 补货点 Reorder Point（触发补货）
const ADMIN_INGREDIENTS = Catalog.ingredients;
const ADMIN_RECIPES = Catalog.snapshot().recipes;

// ==================================================================
// 管理员登录：提交到 PHP 后端校验（session 由服务端维护）
// ==================================================================
function initAdminLogin() {
  const form = document.getElementById("admin-login-form");
  if (!form) return;
  const loginName = form.elements.login_name;
  const errorBox = document.getElementById("admin-login-error");
  loginName.addEventListener("input", () => loginName.setCustomValidity(""));

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    loginName.value = loginName.value.trim();
    loginName.setCustomValidity(loginName.value ? "" : t("required_login"));
    if (!form.reportValidity()) return;

    hideFormError(errorBox);    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;

    try {
      const res = await fetch("../backend/api/admin_login.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({
          login_name: loginName.value,
          password: form.elements.password.value,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) {
        window.location.href = data.redirect || "admin.html";
        return;
      }
      if (typeof data.error === "string") {
        showFormError(errorBox, data.error);                     // 后端明确拒绝（如密码错误）
      } else {
        showFormError(errorBox, t("admin_login_server_error"));  // 非预期响应，多为服务器/数据库故障
      }
    } catch (_err) {
      showFormError(errorBox, t("admin_login_network_error"));
    } finally {
      if (submitBtn) submitBtn.disabled = false;
    }
  });
}

function showFormError(box, message) {
  if (!box) return;
  box.textContent = message;
  box.hidden = false;
}

function hideFormError(box) {
  if (!box) return;
  box.hidden = true;
  box.textContent = "";
}

// ==================================================================
// 登录守卫：受保护页面先校验会话，未登录/角色不符则跳回对应登录页
// 页面用 <body data-require-role="admin|customer"> 声明所需角色
// ==================================================================
const GUARD_LOGIN_PAGE = {
  admin: "admin-login.html",
  staff: "admin-login.html",
  customer: "login.html",
};

async function guardPages() {
  const requiredRole = document.body.dataset.requireRole;
  if (!requiredRole) return;                    // 非受保护页面，直接放行

  // 先整体隐藏，避免未登录时页面内容闪一下再跳走
  document.documentElement.style.visibility = "hidden";
  try {
    const res = await fetch("../backend/api/session_check.php", {
      headers: { "Accept": "application/json" },
      credentials: "same-origin",
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.ok || !data.user || data.user.role !== requiredRole) {
      throw new Error("unauthorized");
    }
    document.documentElement.style.visibility = "";  // 通过：恢复显示
  } catch (_err) {
    // 未登录或角色不符：用 replace 跳转，避免“后退”又回到受保护页
    window.location.replace(GUARD_LOGIN_PAGE[requiredRole] || "login.html");
  }
}

// ==================================================================
// 退出登录：调用后端销毁会话，再离开页面
// ==================================================================
function initLogout() {
  const triggers = document.querySelectorAll("[data-logout]");
  if (triggers.length === 0) return;

  triggers.forEach((el) => {
    el.addEventListener("click", async (e) => {
      e.preventDefault();
      try {
        await fetch("../backend/api/logout.php", {
          method: "POST",
          headers: { "Accept": "application/json" },
          credentials: "same-origin",
        });
      } catch (_err) {
        // 即使请求失败也照常离开，避免用户卡在管理页
      } finally {
        window.location.replace("index.html");
      }
    });
  });
}

// ==================================================================
// 管理员选店页
// ==================================================================
function initAdminStores() {
  const list = document.getElementById("admin-store-list");
  if (!list) return;

  const stores = DEMO_STORES;

  function render(keyword = "") {
    const kw = keyword.trim().toLowerCase();
    const shown = stores.filter(
      (s) => s.name.toLowerCase().includes(kw) || s.location.toLowerCase().includes(kw)
    );

    list.innerHTML = "";
    if (shown.length === 0) {
      list.innerHTML = `<li class="list-empty">${t("empty_stores")}</li>`;
      return;
    }

    shown.forEach((s) => {
      const li = document.createElement("li");
      li.className = "list-row";
      li.innerHTML = `
        <div class="row-main">
          <span class="row-name">${s.name}</span>
        </div>
        <div class="row-sub">${s.location} · ${t("store_per_10min", { n: s.avgOrders })}</div>`;
      li.addEventListener("click", () => {
        window.location.href = `admin-store-menu.html?store_id=${s.id}`;
      });
      list.appendChild(li);
    });
  }

  render();
  const search = document.getElementById("admin-store-search");
  if (search) search.addEventListener("input", (e) => render(e.target.value));
}

// ==================================================================
// 管理员 · 店铺菜单页（查看构成、汇总库存、员工）
// ==================================================================
function initAdminStoreMenu() {
  const menuList = document.getElementById("admin-menu-list");
  if (!menuList) return;

  // 当前店铺名
  const store = Catalog.resolveStore();
  const storeName = store.name;
  let menuDrinks = Catalog.menuFor(store.id);
  document.getElementById("admin-store-name").textContent = storeName;

  document.getElementById("btn-maintenance").href = `admin-maintenance.html?store_id=${store.id}`;
  const storeIngredients = Catalog.inventoryFor(store.id);
  // ---------- 分类选项卡 + 饮品列表 ----------
  const tabsEl = document.getElementById("admin-menu-tabs");
  let activeCat = DEMO_MENU.categories[0];

  DEMO_MENU.categories.forEach((cat) => {
    const tab = document.createElement("div");
    tab.className = "menu-tab" + (cat === activeCat ? " active" : "");
    tab.dataset.cat = cat;
    tab.textContent = loc(CATEGORY_ZH, cat);
    tab.addEventListener("click", () => {
      activeCat = cat;
      [...tabsEl.children].forEach((c) => c.classList.toggle("active", c.dataset.cat === cat));
      renderMenu();
    });
    tabsEl.appendChild(tab);
  });

  function renderMenu() {
    menuList.innerHTML = "";
    menuDrinks
      .filter((d) => d.cat === activeCat)
      .forEach((d) => {
        const row = document.createElement("div");
        // 管理员视角：即使售罄也可查看构成，故不灰显
        row.className = "drink-row drink-available";
        row.innerHTML = `
          <span class="drink-name">${escapeHtml(loc(DRINK_ZH, d.name))}${!d.isAvailable ? " " + t("sold_out") : ""}</span>
          <span class="drink-price">¥${money(d.price)}</span>`;
        row.addEventListener("click", () => openRecipe(d));
        menuList.appendChild(row);
      });
  }

  // ---------- 菜品构成浮窗 ----------
  const recipeMask = document.getElementById("recipe-mask");
  function openRecipe(drink) {
    document.getElementById("recipe-title").textContent = loc(DRINK_ZH, drink.name);
    const ul = document.getElementById("recipe-list");
    ul.innerHTML = "";

    const recipe = ADMIN_RECIPES[drink.id] || [];
    recipe.forEach((r) => {
      const ing = storeIngredients.find((x) => x.id === r.ing);
      const li = document.createElement("li");
      li.className = "recipe-item";
      li.innerHTML = `
        <span>${loc(ING_ZH, ing.name)} <span class="recipe-item-qty">× ${r.qty} ${ing.unit}</span></span>
        <span class="recipe-stock ${ing.onHand < ing.reorder ? "low" : ""}">${t("in_stock", { n: ing.onHand, unit: ing.unit })}</span>`;
      ul.appendChild(li);
    });
    recipeMask.classList.add("show");
  }
  document.getElementById("recipe-close").addEventListener("click", () => recipeMask.classList.remove("show"));
  recipeMask.addEventListener("click", (e) => {
    if (e.target === recipeMask) recipeMask.classList.remove("show");
  });

  // ---------- 汇总抽屉：库存进度条 + 阈值滑动 + 确认 ----------
  const inv = storeIngredients.map((x) => ({ ...x }));   // 当前（可编辑）值
  const baseline = storeIngredients.map((x) => ({ reserve: x.reserve, reorder: x.reorder })); // 已确认基线
  const drawerMask = document.getElementById("drawer-mask");
  const summaryDrawer = document.getElementById("summary-drawer");
  const staffDrawer = document.getElementById("staff-drawer");
  const confirmBtn = document.getElementById("confirm-changes");

  const pct = (v, cap) => Math.max(0, Math.min(100, (v / cap) * 100));

  // 始终保证 reorder_point <= reserve_level <= capacity
  function clamp(i) {
    const it = inv[i];
    if (it.reorder > it.reserve) it.reorder = it.reserve;
    if (it.reserve > it.capacity) it.reserve = it.capacity;
  }

  function pendingCount() {
    let n = 0;
    inv.forEach((it, i) => {
      if (it.reserve !== baseline[i].reserve) n += 1;
      if (it.reorder !== baseline[i].reorder) n += 1;
    });
    return n;
  }

  function renderInventory() {
    const ul = document.getElementById("inv-list");
    ul.innerHTML = "";

    inv.forEach((it, i) => {
      const li = document.createElement("li");
      li.className = "inv-item";
      li.innerHTML = `
        <div class="inv-head">
          <span class="inv-name">${loc(ING_ZH, it.name)}</span>
          <span class="inv-amount">${it.onHand} / ${it.capacity} ${it.unit}</span>
        </div>
        <div class="inv-bar">
          <div class="inv-fill" style="width:${pct(it.onHand, it.capacity)}%"></div>
          <div class="inv-mark mark-reorder" style="left:${pct(it.reorder, it.capacity)}%"></div>
          <div class="inv-mark mark-reserve" style="left:${pct(it.reserve, it.capacity)}%"></div>
          <div class="inv-mark mark-cap" style="left:100%"></div>
        </div>
        <div class="inv-sliders">
          <label class="inv-slider-row">
            <span>${t("slider_reserve")}</span>
            <input type="range" class="s-reserve" min="0" max="${it.capacity}" step="1" value="${it.reserve}">
            <span class="slider-val s-reserve-val">${it.reserve}</span>
          </label>
          <label class="inv-slider-row">
            <span>${t("slider_reorder")}</span>
            <input type="range" class="s-reorder" min="0" max="${it.capacity}" step="1" value="${it.reorder}">
            <span class="slider-val s-reorder-val">${it.reorder}</span>
          </label>
        </div>`;

      const bar = li.querySelector(".inv-bar");
      const reserveSlider = li.querySelector(".s-reserve");
      const reorderSlider = li.querySelector(".s-reorder");
      const reserveVal = li.querySelector(".s-reserve-val");
      const reorderVal = li.querySelector(".s-reorder-val");

      // 移动滑块只更新当前行，避免重绘整个列表
      function refreshRow() {
        bar.querySelector(".mark-reserve").style.left = pct(inv[i].reserve, inv[i].capacity) + "%";
        bar.querySelector(".mark-reorder").style.left = pct(inv[i].reorder, inv[i].capacity) + "%";
        reserveVal.textContent = inv[i].reserve;
        reorderVal.textContent = inv[i].reorder;
        reserveSlider.value = inv[i].reserve;
        reorderSlider.value = inv[i].reorder;
        updateConfirmState();
      }

      reserveSlider.addEventListener("input", () => {
        inv[i].reserve = Number(reserveSlider.value);
        clamp(i);
        refreshRow();
      });
      reorderSlider.addEventListener("input", () => {
        inv[i].reorder = Number(reorderSlider.value);
        clamp(i);
        refreshRow();
      });

      ul.appendChild(li);
    });
    updateConfirmState();
  }

  function updateConfirmState() {
    const n = pendingCount();
    confirmBtn.disabled = n === 0;
    confirmBtn.textContent = n === 0 ? t("btn_confirm_changes") : `${t("btn_confirm_changes")} (${n})`;
  }

  function openDrawer(drawer) {
    drawerMask.classList.add("show");
    drawer.classList.add("show");
  }
  function closeDrawers() {
    drawerMask.classList.remove("show");
    summaryDrawer.classList.remove("show");
    staffDrawer.classList.remove("show");
  }

  document.getElementById("btn-summary").addEventListener("click", () => {
    renderInventory();
    openDrawer(summaryDrawer);
  });
  document.getElementById("summary-close").addEventListener("click", closeDrawers);
  drawerMask.addEventListener("click", closeDrawers);

  // ---------- 阈值变更确认环节 ----------
  const confirmMask = document.getElementById("confirm-mask");
  confirmBtn.addEventListener("click", () => {
    const ul = document.getElementById("confirm-list");
    ul.innerHTML = "";
    inv.forEach((it, i) => {
      if (it.reserve !== baseline[i].reserve) {
        ul.insertAdjacentHTML(
          "beforeend",
          `<li class="confirm-item"><span>${loc(ING_ZH, it.name)} · ${t("slider_reserve")}</span><span>${baseline[i].reserve} <span class="arrow">→</span> ${it.reserve}</span></li>`
        );
      }
      if (it.reorder !== baseline[i].reorder) {
        ul.insertAdjacentHTML(
          "beforeend",
          `<li class="confirm-item"><span>${loc(ING_ZH, it.name)} · ${t("slider_reorder")}</span><span>${baseline[i].reorder} <span class="arrow">→</span> ${it.reorder}</span></li>`
        );
      }
    });
    confirmMask.classList.add("show");
  });
  document.getElementById("confirm-cancel").addEventListener("click", () => confirmMask.classList.remove("show"));
  document.getElementById("confirm-ok").addEventListener("click", () => {
    // 提交变更：更新基线（真实场景此处调用后端接口）
    // TODO: 后端就绪后改为 fetch(API.updateThresholds, { method: "POST", ... })
    inv.forEach((it, i) => {
      baseline[i].reserve = it.reserve;
      baseline[i].reorder = it.reorder;
    });
    console.log("[cafeciaga] thresholds updated:", inv.map((x) => ({ id: x.id, reserve: x.reserve, reorder: x.reorder })));
    confirmMask.classList.remove("show");
    updateConfirmState();
  });

  // ---------- 员工抽屉 ----------
  document.getElementById("btn-staff").addEventListener("click", () => {
    const ul = document.getElementById("staff-list");
    ul.innerHTML = "";
    Catalog.snapshot().employees.filter(employee => employee.storeId === store.id).forEach((s) => {
      const li = document.createElement("li");
      li.className = "staff-item";
      li.innerHTML = `
        <div class="staff-name">${escapeHtml(s.name)}</div>
        <div class="staff-meta">${t("staff_role", { role: loc(ROLE_ZH, s.role), login: escapeHtml(s.loginName) })}</div>
        <div class="staff-tags">${s.categories.map((c) => `<span class="staff-tag">${loc(CATEGORY_ZH, c)}</span>`).join("")}</div>`;
      ul.appendChild(li);
    });
    openDrawer(staffDrawer);
  });
  document.getElementById("staff-close").addEventListener("click", closeDrawers);

  renderMenu();
}

// ==================================================================
// 管理员 · 转运页（补货请求 / 代理模式）
// ==================================================================
// 供应节点的可调拨上限 max = 在库 - Reserve Level（转运中心同理，并非无限供应）
// 补货请求只回答“缺什么、缺多少”；调拨批次见 DEMO_TRANSFERS
const DEMO_REQUESTS = [
  {
    id: "RQ-20261125-01", time: "2026-11-25 09:12", store: "Coffeeciaga · Central Plaza",
    ing: "Milk", qty: 10, unit: "L", received: 0, status: "ACTIVE",
    candidates: [
      { node: "Distribution Center A", type: "CENTER", location: "Nansha, Guangzhou", eta: "40 min", max: 260 },
      { node: "Coffeeciaga · Harbor View", type: "STORE", location: "12 Coastal Ave", eta: "25 min", max: 16 },
    ],
    recommended: "Distribution Center A",
  },
  {
    id: "RQ-20261125-02", time: "2026-11-25 10:05", store: "Coffeeciaga · Harbor View",
    ing: "Pearl", qty: 3, unit: "kg", received: 0, status: "ACTIVE",
    candidates: [
      { node: "Distribution Center A", type: "CENTER", location: "Nansha, Guangzhou", eta: "40 min", max: 180 },
      { node: "Distribution Center B", type: "CENTER", location: "Doumen, Zhuhai", eta: "55 min", max: 120 },
      { node: "Coffeeciaga · Central Plaza", type: "STORE", location: "88 Zhongshan Rd", eta: "15 min", max: 9 },
    ],
    recommended: "Distribution Center A",
  },
  {
    id: "RQ-20261125-03", time: "2026-11-25 11:20", store: "Coffeeciaga · University Town",
    ing: "Tea Base", qty: 6, unit: "L", received: 0, status: "ACTIVE",
    candidates: [
      { node: "Distribution Center B", type: "CENTER", location: "Doumen, Zhuhai", eta: "55 min", max: 150 },
      { node: "Coffeeciaga · Central Plaza", type: "STORE", location: "88 Zhongshan Rd", eta: "15 min", max: 21 },
      { node: "Coffeeciaga · Harbor View", type: "STORE", location: "12 Coastal Ave", eta: "25 min", max: 12 },
    ],
    recommended: "Distribution Center B",
  },
  {
    id: "RQ-20261124-07", time: "2026-11-24 16:40", store: "Coffeeciaga · Central Plaza",
    ing: "Coffee Bean", qty: 2, unit: "kg", received: 2, status: "DONE",
    candidates: [],
  },
  {
    id: "RQ-20261123-04", time: "2026-11-23 13:02", store: "Coffeeciaga · Harbor View",
    ing: "Taro Powder", qty: 1, unit: "kg", received: 1, status: "DONE",
    candidates: [],
  },
];

// 调拨批次：回答“哪一批从哪里运来、何时发出、是否签收”，与请求独立编号
let DEMO_TRANSFERS = [
  {
    id: "TR-20261125-01", requestId: "RQ-20261125-01", from: "Distribution Center A",
    to: "Coffeeciaga · Central Plaza", ing: "Milk", unit: "L", qty: 4,
    dispatchedAt: "2026-11-25 09:20", etaLeft: "18 min", status: "IN_TRANSIT",
  },
  {
    id: "TR-20261124-07", requestId: "RQ-20261124-07", from: "Distribution Center A",
    to: "Coffeeciaga · Central Plaza", ing: "Coffee Bean", unit: "kg", qty: 2,
    dispatchedAt: "2026-11-24 16:52", etaLeft: "arrived", status: "RECEIVED",
  },
  {
    id: "TR-20261123-04", requestId: "RQ-20261123-04", from: "Distribution Center B",
    to: "Coffeeciaga · Harbor View", ing: "Taro Powder", unit: "kg", qty: 1,
    dispatchedAt: "2026-11-23 13:15", etaLeft: "arrived", status: "RECEIVED",
  },
];

function initAdminTransfer() {
  const reqList = document.getElementById("req-list");
  if (!reqList) return;

  const MODE_LABEL = { AUTO: t("mode_auto"), SEMI: t("mode_semi"), MANUAL: t("mode_manual") };
  let currentMode = "MANUAL";
  let pendingMode = null;
  let trSeq = 2;
  document.getElementById("mode-label").textContent = MODE_LABEL[currentMode];

  const reqSearch = document.getElementById("req-search");
  const reqFilter = document.getElementById("req-filter");
  const trList = document.getElementById("tr-list");
  const trSearch = document.getElementById("tr-search");
  const trFilter = document.getElementById("tr-filter");
  const reqMask = document.getElementById("req-mask");
  const reqBody = document.getElementById("req-body");

  // ---------- 派生量：仍可安排 = 请求量 - 已收货 - 在途 ----------
  const inTransitOf = (rid) =>
    DEMO_TRANSFERS.filter((t) => t.requestId === rid && t.status === "IN_TRANSIT").reduce((s, t) => s + t.qty, 0);
  const remainingOf = (r) => Math.max(0, r.qty - r.received - inTransitOf(r.id));

  const nowStr = () => {
    const d = new Date();
    const p = (n) => String(n).padStart(2, "0");
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`;
  };
  const todayCompact = () => {
    const d = new Date();
    const p = (n) => String(n).padStart(2, "0");
    return `${d.getFullYear()}${p(d.getMonth() + 1)}${p(d.getDate())}`;
  };

  // ---------- 目的地在库（演示账本） ----------
  // key = "store|ingredient"；签收时累加，用于演示“签收 → 入库”的数值联动。
  // 注意：这是前端演示数据，不是数据库写入；接后端后由库存接口返回真实库存。
  const DEMO_STORE_STOCK = {};
  const addStock = (store, ing, qty) => {
    const k = `${store}|${ing}`;
    DEMO_STORE_STOCK[k] = (DEMO_STORE_STOCK[k] || 0) + qty;
    return DEMO_STORE_STOCK[k];
  };

  // ---------- 标签切换：Requests / Transfers ----------
  const tabBar = document.getElementById("transfer-tabs");
  tabBar.addEventListener("click", (e) => {
    const btn = e.target.closest(".stats-tab");
    if (!btn) return;
    [...tabBar.children].forEach((b) => b.classList.toggle("active", b === btn));
    document.querySelectorAll(".transfer-panel").forEach((p) => p.classList.add("hidden"));
    document.getElementById("panel-" + btn.dataset.tab).classList.remove("hidden");
  });

  // ---------- 补货请求列表 ----------
  function renderRequests() {
    const kw = reqSearch.value.trim().toLowerCase();
    const filter = reqFilter.value;

    const shown = DEMO_REQUESTS.filter((r) => {
      const matchKw =
        !kw ||
        r.time.toLowerCase().includes(kw) ||
        r.store.toLowerCase().includes(kw) ||
        r.ing.toLowerCase().includes(kw);
      const matchFilter =
        filter === "all" ||
        (filter === "active" && r.status === "ACTIVE") ||
        (filter === "done" && r.status === "DONE");
      return matchKw && matchFilter;
    });

    reqList.innerHTML = "";
    if (shown.length === 0) {
      reqList.innerHTML = `<li class="list-empty">${t("empty_requests")}</li>`;
      return;
    }

    shown.forEach((r) => {
      const active = r.status === "ACTIVE";
      const li = document.createElement("li");
      li.className = "list-row " + (active ? "req-active" : "req-done");
      li.innerHTML = `
        <div class="row-main">
          <span class="row-name">${loc(ING_ZH, r.ing)} · ${r.qty} ${r.unit}</span>
          <span class="badge ${active ? "badge-open" : "badge-done"}">${active ? t("badge_active") : t("badge_completed")}</span>
        </div>
        <div class="row-sub">${r.store} · ${r.time} · ${r.id}</div>
        <div class="row-sub">${t("req_counts", { r: r.received, t: inTransitOf(r.id), m: remainingOf(r), unit: r.unit })}</div>`;
      li.addEventListener("click", () => openRequest(r));
      reqList.appendChild(li);
    });
  }

  // ---------- 调拨批次列表 ----------
  function renderTransfers() {
    const kw = trSearch.value.trim().toLowerCase();
    const filter = trFilter.value;

    const shown = DEMO_TRANSFERS.filter((t) => {
      const matchKw =
        !kw ||
        t.id.toLowerCase().includes(kw) ||
        t.ing.toLowerCase().includes(kw) ||
        t.from.toLowerCase().includes(kw) ||
        t.to.toLowerCase().includes(kw);
      return matchKw && (filter === "all" || t.status === filter);
    });

    trList.innerHTML = "";
    if (shown.length === 0) {
      trList.innerHTML = `<li class="list-empty">${t("empty_transfers")}</li>`;
      return;
    }

    shown.forEach((tr) => {
      const moving = tr.status === "IN_TRANSIT";
      const li = document.createElement("li");
      li.className = "list-row " + (moving ? "req-active" : "req-done");
      li.innerHTML = `
        <div class="row-main">
          <span class="row-name">${tr.from} → ${tr.to}</span>
          <span class="badge ${moving ? "badge-open" : "badge-done"}">${moving ? t("badge_in_transit") : t("badge_received")}</span>
        </div>
        <div class="row-sub">${loc(ING_ZH, tr.ing)} · ${tr.qty} ${tr.unit} · ${tr.id}</div>
        <div class="row-sub">${moving ? t("tr_eta", { d: tr.dispatchedAt, eta: tr.etaLeft }) : t("tr_signed", { d: tr.dispatchedAt })}</div>`;
      li.addEventListener("click", () => openTransfer(tr));
      trList.appendChild(li);
    });
  }

  reqSearch.addEventListener("input", renderRequests);
  reqFilter.addEventListener("change", renderRequests);
  trSearch.addEventListener("input", renderTransfers);
  trFilter.addEventListener("change", renderTransfers);

  // ---------- 模式选择 / 切换确认 ----------
  const modeMask = document.getElementById("mode-mask");
  const switchMask = document.getElementById("mode-switch-mask");

  document.getElementById("btn-mode").addEventListener("click", () => {
    document.querySelector(`input[name="agent-mode"][value="${currentMode}"]`).checked = true;
    modeMask.classList.add("show");
  });
  document.getElementById("mode-cancel").addEventListener("click", () => modeMask.classList.remove("show"));

  document.getElementById("mode-apply").addEventListener("click", () => {
    const sel = document.querySelector('input[name="agent-mode"]:checked');
    if (!sel) return;
    const chosen = sel.value;
    modeMask.classList.remove("show");
    if (chosen === currentMode) return; // 未变化则无需确认

    pendingMode = chosen;
    document.getElementById("mode-switch-text").textContent =
      t("switch_text", { a: MODE_LABEL[currentMode], b: MODE_LABEL[chosen] });
    switchMask.classList.add("show");
  });

  document.getElementById("mode-switch-cancel").addEventListener("click", () => switchMask.classList.remove("show"));
  document.getElementById("mode-switch-ok").addEventListener("click", () => {
    currentMode = pendingMode;
    document.getElementById("mode-label").textContent = MODE_LABEL[currentMode];
    switchMask.classList.remove("show");

    // 全自动：切换瞬间自动安排所有仍有缺口的活动请求
    if (currentMode === "AUTO") {
      DEMO_REQUESTS.forEach((r) => {
        if (r.status === "ACTIVE") autoAllocate(r);
      });
    }
  });

  // 全自动：按推荐方案自动安排剩余缺口（受节点上限与剩余量约束）
  function autoAllocate(r) {
    const remaining = remainingOf(r);
    if (remaining <= 0) return;
    const pick = r.candidates.find((c) => c.node === r.recommended) || r.candidates[0];
    if (!pick) return;
    const qty = Math.min(remaining, pick.max);
    dispatch(r, [{ node: pick.node, qty, eta: pick.eta }], true);
  }

  // ---------- 请求详情 ----------
  // 静态候选行（半自动：仅展示推荐方案）
  function candStaticHtml(c, qty, unit) {
    return `<li class="candidate-item">
      <div class="cand-row">
        <div class="candidate-main">
          <div class="candidate-name">${c.node} <span class="node-type">${c.type === "CENTER" ? t("node_center") : t("node_store")}</span></div>
          <div class="candidate-sub">${t("cand_sub_static", { loc: c.location, eta: c.eta, qty, unit })}</div>
        </div>
      </div>
    </li>`;
  }

  // 可调拨候选行（手动：加/减/直接输入数量），上限 = 在库 - Reserve Level
  function candAllocHtml(c, val) {
    return `<li class="candidate-item">
      <div class="cand-row">
        <div class="candidate-main">
          <div class="candidate-name">${c.node} <span class="node-type">${c.type === "CENTER" ? t("node_center") : t("node_store")}</span></div>
          <div class="candidate-sub">${t("cand_sub_alloc", { loc: c.location, eta: c.eta, max: c.max })}</div>
        </div>
        <div class="qty-ctrl">
          <button class="qty-btn" data-act="dec" type="button">−</button>
          <input class="cand-qty" type="number" min="0" max="${c.max}" value="${val}">
          <button class="qty-btn" data-act="inc" type="button">+</button>
        </div>
      </div>
      <div class="cand-warn"></div>
    </li>`;
  }

  // 签收：批次转为 RECEIVED，记录实际签收时间并累加到请求已收货；收满则请求完成
  function receiveTransfer(t) {
    if (!t || t.status !== "IN_TRANSIT") return;
    t.status = "RECEIVED";
    t.etaLeft = "arrived";
    t.receivedAt = nowStr(); // 记录实际签收时间 received_at
    t.stockAfter = addStock(t.to, t.ing, t.qty); // 演示：目的地入库累加
    const r = DEMO_REQUESTS.find((x) => x.id === t.requestId);
    if (r) {
      r.received += t.qty;
      if (r.received >= r.qty) r.status = "DONE";
    }
    // TODO: 后端就绪后改为 fetch(API.receiveTransfer, { method: "POST", ... })
    console.log("[cafeciaga] received:", t.id, { receivedAt: t.receivedAt, destStock: t.stockAfter });
    renderRequests();
    renderTransfers();
  }

  // 发货：按来源逐条创建调拨批次；不改变请求状态（签收后才可能完成）
  function dispatch(r, allocations, silent) {
    allocations.forEach((a) => {
      DEMO_TRANSFERS.unshift({
        id: `TR-${todayCompact()}-${String(trSeq++).padStart(2, "0")}`,
        requestId: r.id, from: a.node, to: r.store,
        ing: r.ing, unit: r.unit, qty: a.qty,
        dispatchedAt: nowStr(), etaLeft: a.eta, status: "IN_TRANSIT",
      });
    });
    // TODO: 后端就绪后改为 fetch(API.dispatch, { method: "POST", ... })
    console.log("[cafeciaga] dispatched:", r.id, allocations);
    renderRequests();
    renderTransfers();
    if (!silent) openRequest(r);
  }

  function openRequest(r) {
    document.getElementById("req-title").textContent = `${loc(ING_ZH, r.ing)} · ${r.store}`;
    const transit = DEMO_TRANSFERS.filter((t) => t.requestId === r.id && t.status === "IN_TRANSIT");
    const remaining = remainingOf(r);

    let html = `
      <div class="req-info">
        <div class="req-info-row"><span>${t("req_time")}</span><span>${r.time}</span></div>
        <div class="req-info-row"><span>${t("req_store")}</span><span>${r.store}</span></div>
        <div class="req-info-row"><span>${t("req_requested")}</span><span>${loc(ING_ZH, r.ing)} · ${r.qty} ${r.unit}</span></div>
        <div class="req-info-row"><span>${t("req_received")}</span><span>${r.received} ${r.unit}</span></div>
        <div class="req-info-row"><span>${t("req_in_transit")}</span><span>${inTransitOf(r.id)} ${r.unit}</span></div>
        <div class="req-info-row"><span>${t("req_remaining")}</span><span>${remaining} ${r.unit}</span></div>
        <div class="req-info-row"><span>${t("req_status")}</span><span>${r.status === "ACTIVE" ? t("badge_active") : t("badge_completed")}</span></div>
      </div>`;

    // 在途批次：显示每个来源的数量、预计剩余时间，并可签收
    if (transit.length) {
      html += `<div class="section-label">${t("sec_transit_batches")}</div><ul class="transit-list">`;
      transit.forEach((bt) => {
        html += `<li class="transit-item">
          <span>${bt.from} · ${bt.qty} ${r.unit}<br><span class="row-sub">${bt.id} · ${t("req_dispatched_sub", { d: bt.dispatchedAt })}</span></span>
          <span><span class="transit-eta">${bt.etaLeft}</span>
          <button class="btn btn-outline btn-sm" data-receive="${bt.id}" type="button">${t("btn_receive")}</button></span>
        </li>`;
      });
      html += `</ul>`;
    }

    // 已签收批次：展示实际签收时间 received_at
    const receivedBatches = DEMO_TRANSFERS.filter((bt) => bt.requestId === r.id && bt.status === "RECEIVED");
    if (receivedBatches.length) {
      html += `<div class="section-label">${t("sec_received_batches")}</div><ul class="transit-list">`;
      receivedBatches.forEach((bt) => {
        html += `<li class="transit-item">
          <span>${bt.from} · ${bt.qty} ${r.unit}<br><span class="row-sub">${bt.id} · ${t("req_received_sub", { d: bt.receivedAt || "—" })}</span></span>
          <span class="transit-eta">${t("tr_status_received")}</span>
        </li>`;
      });
      html += `</ul>`;
    }

    if (r.status === "DONE") {
      html += `<div class="note-box">${t("note_done")}</div>`;
    } else if (remaining <= 0) {
      html += `<div class="note-box">${t("note_covered", { n: inTransitOf(r.id), unit: r.unit })}</div>`;
    } else if (currentMode === "MANUAL") {
      html += `<div class="section-label">${t("sec_arrange", { n: remaining, unit: r.unit })}</div><ul class="candidate-list" id="cand-list"></ul>`;
      html += `<div class="rule-note">${t("rule_note", { n: remaining, unit: r.unit })}</div>`;
      html += `<button class="btn btn-solid btn-block" id="req-confirm" type="button" disabled>${t("btn_confirm_replenishment")}</button>`;
    } else if (currentMode === "SEMI") {
      const pick = r.candidates.find((c) => c.node === r.recommended) || r.candidates[0];
      const qty = Math.min(remaining, pick.max);
      html += `<div class="note-box">${t("note_semi", { n: remaining, unit: r.unit })}</div>`;
      html += `<ul class="candidate-list">${candStaticHtml(pick, qty, r.unit)}</ul>`;
      html += `<button class="btn btn-solid btn-block" id="req-confirm" type="button">${t("btn_confirm")}</button>`;
    } else {
      html += `<div class="note-box">${t("note_auto")}</div>`;
    }

    reqBody.innerHTML = html;
    reqMask.classList.add("show");

    // 在途批次的签收按钮
    reqBody.querySelectorAll("[data-receive]").forEach((btn) => {
      btn.addEventListener("click", () => {
        receiveTransfer(DEMO_TRANSFERS.find((x) => x.id === btn.dataset.receive));
        openRequest(r);
      });
    });

    const confirmBtn = document.getElementById("req-confirm");
    if (currentMode === "MANUAL" && confirmBtn) {
      const candList = document.getElementById("cand-list");
      const alloc = r.candidates.map(() => 0);
      const totalAlloc = () => alloc.reduce((s, v) => s + v, 0);

      // 一次性构建候选行：输入框常驻，避免每次 input 重建 DOM 导致失焦
      candList.innerHTML = r.candidates.map((c) => candAllocHtml(c, 0)).join("");
      const rowEls = [...candList.children];

      // 只更新“数值 / 提示 / 合计”，不重建输入框
      const refresh = (warnIndex, warnText) => {
        rowEls.forEach((liEl, i) => {
          const input = liEl.querySelector(".cand-qty");
          if (input.value !== String(alloc[i])) input.value = alloc[i]; // 相同则不赋值，避免光标跳动
          const warnEl = liEl.querySelector(".cand-warn");
          if (i === warnIndex && warnText) {
            warnEl.textContent = warnText;
            warnEl.classList.add("show");
          } else {
            warnEl.textContent = "";
            warnEl.classList.remove("show");
          }
        });
        const total = totalAlloc();
        confirmBtn.disabled = total <= 0;
        confirmBtn.textContent =
          total > 0 ? t("btn_confirm_replenishment_n", { n: total, unit: r.unit }) : t("btn_confirm_replenishment");
      };

      // 约束一：不超过该来源可调出量；约束二：总安排量不超过剩余缺口
      const setQty = (i, v) => {
        const c = r.candidates[i];
        if (isNaN(v) || v < 0) v = 0;
        const others = totalAlloc() - alloc[i];
        let warn = "";
        if (v > c.max) {
          v = c.max;
          warn = t("warn_supplier_max", { n: c.max });
        }
        if (others + v > remaining) {
          v = Math.max(0, remaining - others);
          warn = t("warn_total_max", { n: remaining, unit: r.unit });
        }
        alloc[i] = v;
        refresh(i, warn);
      };

      rowEls.forEach((liEl, i) => {
        liEl.querySelector('[data-act="inc"]').addEventListener("click", () => setQty(i, alloc[i] + 1));
        liEl.querySelector('[data-act="dec"]').addEventListener("click", () => setQty(i, alloc[i] - 1));
        liEl.querySelector(".cand-qty").addEventListener("input", (e) =>
          setQty(i, parseInt(e.target.value || "0", 10))
        );
      });

      refresh();
      confirmBtn.addEventListener("click", () => {
        const allocations = r.candidates
          .map((c, i) => ({ node: c.node, qty: alloc[i], eta: c.eta }))
          .filter((a) => a.qty > 0);
        if (allocations.length === 0) return;
        dispatch(r, allocations);
      });
    } else if (currentMode === "SEMI" && confirmBtn) {
      const pick = r.candidates.find((c) => c.node === r.recommended) || r.candidates[0];
      const qty = Math.min(remaining, pick.max);
      confirmBtn.addEventListener("click", () => dispatch(r, [{ node: pick.node, qty, eta: pick.eta }]));
    }
  }

  // ---------- 调拨批次详情 ----------
  const trMask = document.getElementById("tr-mask");
  const trBody = document.getElementById("tr-body");
  function openTransfer(tr) {
    document.getElementById("tr-title").textContent = tr.id;
    const moving = tr.status === "IN_TRANSIT";
    let html = `
      <div class="req-info">
        <div class="req-info-row"><span>${t("tr_from")}</span><span>${tr.from}</span></div>
        <div class="req-info-row"><span>${t("tr_to")}</span><span>${tr.to}</span></div>
        <div class="req-info-row"><span>${t("tr_item")}</span><span>${loc(ING_ZH, tr.ing)} · ${tr.qty} ${tr.unit}</span></div>
        <div class="req-info-row"><span>${t("tr_dispatched")}</span><span>${tr.dispatchedAt}</span></div>
        ${moving ? "" : `<div class="req-info-row"><span>${t("tr_received_at")}</span><span>${tr.receivedAt || "—"}</span></div>`}
        <div class="req-info-row"><span>${t("tr_request")}</span><span>${tr.requestId}</span></div>
        <div class="req-info-row"><span>${t("tr_status")}</span><span>${moving ? t("tr_status_transit", { eta: tr.etaLeft }) : t("tr_status_received")}</span></div>
      </div>`;
    html += moving
      ? `<div class="note-box">${t("tr_note_transit")}</div>
         <button class="btn btn-solid btn-block" id="tr-receive" type="button">${t("btn_receive_sign")}</button>`
      : `<div class="note-box">${t("tr_note_received", { t: tr.receivedAt || "—", to: tr.to, ing: loc(ING_ZH, tr.ing), qty: tr.qty, unit: tr.unit, after: tr.stockAfter ?? "—" })}</div>`;
    trBody.innerHTML = html;
    trMask.classList.add("show");
    const rb = document.getElementById("tr-receive");
    if (rb) rb.addEventListener("click", () => { receiveTransfer(tr); openTransfer(tr); });
  }

  // 点击遮罩关闭弹窗
  reqMask.addEventListener("click", (e) => {
    if (e.target === reqMask) reqMask.classList.remove("show");
  });
  trMask.addEventListener("click", (e) => {
    if (e.target === trMask) trMask.classList.remove("show");
  });

  // 明确的关闭按钮（不再只依赖点击遮罩）
  document.getElementById("req-close").addEventListener("click", () => reqMask.classList.remove("show"));
  document.getElementById("tr-close").addEventListener("click", () => trMask.classList.remove("show"));

  renderRequests();
  renderTransfers();
}

// ==================================================================
// 管理员 · 统计页（原料情况 / 销量 / 转运）
// ==================================================================
const STAT_DAYS_EN = ["Nov 19", "Nov 20", "Nov 21", "Nov 22", "Nov 23", "Nov 24", "Nov 25"];
const STAT_DAYS_ZH = ["11-19", "11-20", "11-21", "11-22", "11-23", "11-24", "11-25"];
const STAT_DAYS = LANG === "zh" ? STAT_DAYS_ZH : STAT_DAYS_EN;

function statHash(str) {
  let h = 0;
  for (let i = 0; i < str.length; i++) h = (h * 31 + str.charCodeAt(i)) % 9973;
  return h;
}

// 依据 key 生成一段确定性的 7 天序列（演示数据）
function statSeries(key, base, swing) {
  const h = statHash(key);
  return STAT_DAYS.map((_, i) => {
    const wave = Math.sin((h % 100) / 9 + i * 1.6) * swing;
    const drift = (i - 3) * swing * 0.18;
    return Math.max(0, Math.round(base + wave + drift));
  });
}

// 竖向柱状图
function chartHtml(values, unit) {
  const max = Math.max(...values, 1);
  return (
    `<div class="chart">` +
    values
      .map(
        (v, i) => `
    <div class="chart-col">
      <span class="chart-val">${v}${unit || ""}</span>
      <div class="chart-track"><div class="chart-fill" style="height:${(v / max) * 100}%"></div></div>
      <span class="chart-label">${STAT_DAYS[i]}</span>
    </div>`
      )
      .join("") +
    `</div>`
  );
}

function initAdminStats() {
  const tabs = document.querySelector(".stats-tabs");
  if (!tabs) return;

  const STORES = DEMO_STORES.map((s) => s.name);
  const INGS = ADMIN_INGREDIENTS.map((x) => x.name);

  // ---------- 面板切换 ----------
  tabs.addEventListener("click", (e) => {
    const btn = e.target.closest(".stats-tab");
    if (!btn) return;
    [...tabs.children].forEach((b) => b.classList.toggle("active", b === btn));
    document.querySelectorAll(".stats-panel").forEach((p) => p.classList.add("hidden"));
    document.getElementById("panel-" + btn.dataset.panel).classList.remove("hidden");
  });

  // ---------- 面板一：原料情况 ----------
  const ingSel = document.getElementById("ing-filter-ing");
  const ingStoreSel = document.getElementById("ing-filter-store");
  ingSel.innerHTML = INGS.map((n) => `<option>${loc(ING_ZH, n)}</option>`).join("");
  ingStoreSel.innerHTML =
    `<option value="">${t("opt_all_stores")}</option>` + STORES.map((n) => `<option>${n}</option>`).join("");

  function renderIngredient() {
    const ing = ingSel.value;
    const filterStore = ingStoreSel.value;
    const stores = filterStore ? [filterStore] : STORES;
    document.getElementById("ing-result").innerHTML = stores
      .map((s) => {
        const series = statSeries(`stock|${s}|${ing}`, 45, 18);
        return `<div class="stat-card">
          <div class="stat-card-head">
            <span class="stat-card-title">${s}</span>
            <span class="stat-card-note">${t("stat_latest", { ing: loc(ING_ZH, ing), n: series[6] })}</span>
          </div>
          ${chartHtml(series)}
        </div>`;
      })
      .join("");
  }
  ingSel.addEventListener("change", renderIngredient);
  ingStoreSel.addEventListener("change", renderIngredient);
  renderIngredient();

  // ---------- 面板二：销量 ----------
  const dimSel = document.getElementById("sales-dim");
  const targetSel = document.getElementById("sales-target");

  const targetOptions = () => {
    if (dimSel.value === "drink") return DEMO_MENU.drinks.map((d) => loc(DRINK_ZH, d.name));
    if (dimSel.value === "category") return DEMO_MENU.categories.map((c) => loc(CATEGORY_ZH, c));
    return STORES;
  };
  const fillTargets = () => {
    targetSel.innerHTML = targetOptions().map((n) => `<option>${escapeHtml(n)}</option>`).join("");
  };
  function renderSales() {
    const series = statSeries(`sales|${dimSel.value}|${targetSel.value}`, 80, 30);
    const avg = Math.round(series.reduce((s, v) => s + v, 0) / series.length);
    document.getElementById("sales-result").innerHTML = `<div class="stat-card">
      <div class="stat-card-head">
        <span class="stat-card-title">${t("sales_title", { target: escapeHtml(targetSel.value) })}</span>
        <span class="stat-card-note">${t("sales_note", { avg })}</span>
      </div>
      ${chartHtml(series)}
    </div>`;
  }
  dimSel.addEventListener("change", () => {
    fillTargets();
    renderSales();
  });
  targetSel.addEventListener("change", renderSales);
  fillTargets();
  renderSales();

  // ---------- 面板三：转运 ----------
  const trStoreSel = document.getElementById("tr-store");
  const trIngSel = document.getElementById("tr-ing");
  trStoreSel.innerHTML = STORES.map((n) => `<option>${n}</option>`).join("");
  trIngSel.innerHTML = INGS.map((n) => `<option>${loc(ING_ZH, n)}</option>`).join("");

  function renderTransfer() {
    const key = `transfer|${trStoreSel.value}|${trIngSel.value}`;
    const quantity = statSeries(key + "|quantity", 12, 6);
    const unit = ADMIN_INGREDIENTS[trIngSel.selectedIndex].unit;
    const time = statSeries(key + "|time", 40, 18);
    const rows = STAT_DAYS.map(
      (d, i) => `<tr><td>${d}</td><td class="num">${quantity[i]} ${unit}</td><td class="num">${time[i]} ${t("unit_min")}</td></tr>`
    ).join("");
    const totalQuantity = quantity.reduce((s, v) => s + v, 0);
    const avgTime = Math.round(time.reduce((s, v) => s + v, 0) / time.length);
    document.getElementById("tr-result").innerHTML = `<div class="stat-card">
      <div class="stat-card-head">
        <span class="stat-card-title">${trStoreSel.value} · ${trIngSel.value}</span>
        <span class="stat-card-note">${t("tr_note", { qty: totalQuantity, unit, time: avgTime })}</span>
      </div>
      <table class="stat-table">
        <thead><tr><th>${t("th_day")}</th><th>${t("th_quantity")}</th><th>${t("th_time")}</th></tr></thead>
        <tbody>${rows}</tbody>
      </table>
    </div>`;
  }
  trStoreSel.addEventListener("change", renderTransfer);
  trIngSel.addEventListener("change", renderTransfer);
  renderTransfer();
}

// ==================================================================
// 页面加载后按当前页面分派初始化
// ==================================================================
document.addEventListener("DOMContentLoaded", () => {
  guardPages();
  applyI18n();
  mountLangToggle();
  initAuth();
  initLogout();
  initStores();
  initMenu();
  initOrders();
  initAdminLogin();
  initAdminStores();
  initAdminStoreMenu();
  initAdminTransfer();
  initAdminStats();
});
