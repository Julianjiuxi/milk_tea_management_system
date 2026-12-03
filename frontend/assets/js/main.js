// Shared UI translations and real PHP authentication.
// ==================================================================
// 双语支持（EN / 中文）
// 说明：语言存 localStorage，切换后整页重载；静态文案用 data-i18n 标注，
//      动态文案统一走 t()。数据记录（门店名/人名等专有名词）保留英文。
// ==================================================================
const LANG_KEY = "coffeeciaga.lang";
let LANG = "en";
try { LANG = localStorage.getItem(LANG_KEY) === "zh" ? "zh" : "en"; } catch { /* Optional language preference. */ }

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
    stats_from: "From",
    stats_to: "To",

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
    stats_from: "起始",
    stats_to: "截止",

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
const CATEGORY_ZH = {}, ING_ZH = {}, DRINK_ZH = {};
const ROLE_ZH = { admin: '管理员', staff: '店员' };
function loc(map, value) { return LANG === 'zh' ? map[value] || value : value; }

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
    try { localStorage.setItem(LANG_KEY, LANG === "en" ? "zh" : "en"); } catch { return; }
    window.location.reload();
  });
}

// ==================================================================
// 认证页：字段校验与 PHP 登录；身份验证及 password_hash 由后端负责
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
