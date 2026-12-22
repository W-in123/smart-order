// script.js — お客様画面（カート・翻訳・店員呼び出し・AIアシスタント）

const APP = window.APP || { tableNo: 1, ui: {}, menu: {}, kitchen: {} };
const TABLE = APP.tableNo;
const CART_KEY = 'smartorder_cart_t' + TABLE;
const CHAT_KEY = 'smartorder_chat_t' + TABLE;
const LANG_KEY = 'smartorder_lang';
const AFTER_ORDER_KEY = 'smartorder_after_order_t' + TABLE;

let I18N = Object.assign({}, APP.ui);   // 今の表示言語の文言
let TR = null;                           // 翻訳データ（日本語のときは null）
let currentLang = 'ja';
let kitchen = APP.kitchen || {};

let selectedItemId = null;
let selectedAmount = 1;

// ---------------- ちいさな道具 ----------------
function T(key, vars) {
    let s = I18N[key] != null ? I18N[key] : (APP.ui[key] != null ? APP.ui[key] : key);
    if (vars) Object.keys(vars).forEach(k => { s = s.split('{' + k + '}').join(vars[k]); });
    return s;
}
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}
function store(kind, key, value) {
    try { (kind === 'local' ? localStorage : sessionStorage).setItem(key, JSON.stringify(value)); } catch (e) {}
}
function load(kind, key, fallback) {
    try { const v = (kind === 'local' ? localStorage : sessionStorage).getItem(key); return v ? JSON.parse(v) : fallback; } catch (e) { return fallback; }
}
function yen(n) { return '¥' + Number(n).toLocaleString(); }
function itemName(id) {
    return (TR && TR.items && TR.items[id] && TR.items[id].name) || (APP.menu[id] && APP.menu[id].name) || ('#' + id);
}
function itemInfo(id) {
    const base = APP.menu[id] || {};
    const t = (TR && TR.items && TR.items[id]) || {};
    return { ingredients: t.ingredients || base.ingredients || '', allergens: (TR ? t.allergens : base.allergens) || '' };
}

/** トースト通知 */
function showToast(message, type = 'info', ms = 2200) {
    const toast = document.getElementById('toast');
    if (!toast) return;
    toast.textContent = message;
    toast.className = 'toast toast--' + (type === 'success' ? 'success' : type === 'error' ? 'error' : 'info');
    toast.style.display = 'block';
    void toast.offsetWidth;
    toast.classList.add('show');
    clearTimeout(showToast._t);
    showToast._t = setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => { toast.style.display = 'none'; }, 250);
    }, ms);
}

// ---------------- 混雑のお知らせ ----------------
function setKitchen(k) {
    if (!k) return;
    kitchen = k;
    const banner = document.getElementById('busyBanner');
    if (!banner) return;
    banner.style.display = k.busy ? '' : 'none';
    document.getElementById('busyText').textContent = T('busy_msg', { min: k.waitMinutes });
}

// ---------------- 翻訳 ----------------
function applyTranslation() {
    document.querySelectorAll('[data-i18n]').forEach(el => { el.textContent = T(el.dataset.i18n); });
    document.querySelectorAll('[data-i18n-placeholder]').forEach(el => { el.placeholder = T(el.dataset.i18nPlaceholder); });
    document.querySelectorAll('[data-chip]').forEach(el => { el.textContent = T(el.dataset.chip); });
    document.querySelectorAll('[data-item-name]').forEach(el => { el.textContent = itemName(el.dataset.itemName); });
    document.querySelectorAll('[data-item-ja]').forEach(el => { el.style.display = TR ? 'block' : 'none'; });
    // キャンペーンの文言
    document.querySelectorAll('[data-off]').forEach(el => { el.textContent = T('off', { p: el.dataset.off }); });
    document.querySelectorAll('[data-until]').forEach(el => { el.textContent = T('promo_until', { date: el.dataset.until }); });
    document.querySelectorAll('[data-promo-title]').forEach(el => {
        const p = TR && TR.promos && TR.promos[el.dataset.promoTitle];
        if (!el.dataset.ja) el.dataset.ja = el.textContent;
        el.textContent = (p && p.title) || el.dataset.ja;
    });
    document.querySelectorAll('[data-promo-msg]').forEach(el => {
        const p = TR && TR.promos && TR.promos[el.dataset.promoMsg];
        if (!el.dataset.ja) el.dataset.ja = el.textContent;
        el.textContent = (p && p.message) || el.dataset.ja;
    });
    document.querySelectorAll('[data-cat-name]').forEach(el => {
        const id = el.dataset.catName;
        el.textContent = (TR && TR.categories && TR.categories[id]) || el.dataset.catJa || el.textContent;
    });
    document.documentElement.lang = currentLang;
    setKitchen(kitchen);
    updateCartBadge();
    if (document.getElementById('cartModal').style.display === 'flex') displayCart();
    if (selectedItemId) fillItemModal(selectedItemId);
}

async function setLanguage(lang, opts = {}) {
    const select = document.getElementById('langSelect');
    if (lang === 'ja') {
        TR = null; I18N = Object.assign({}, APP.ui); currentLang = 'ja';
        store('local', LANG_KEY, 'ja');
        if (select) select.value = 'ja';
        applyTranslation();
        return true;
    }
    if (!opts.silent) showToast(T('translating'), 'info', 8000);
    try {
        const res = await fetch('translate.php?lang=' + encodeURIComponent(lang));
        const data = await res.json();
        if (data.status !== 'success') throw new Error(data.message || 'translate failed');
        TR = data;
        I18N = Object.assign({}, APP.ui, data.ui || {});
        currentLang = lang;
        store('local', LANG_KEY, lang);
        if (select) {
            if (![...select.options].some(o => o.value === lang)) {
                select.add(new Option(data.languageName || lang, lang));
            }
            select.value = lang;
        }
        applyTranslation();
        if (!opts.silent) showToast('🌐 ' + (data.languageName || lang), 'success');
        return true;
    } catch (e) {
        if (select) select.value = currentLang;
        if (!opts.silent) showToast('🌐 Translation is not available right now.', 'error', 3000);
        return false;
    }
}

// ---------------- サイズ・セット ----------------
const SETS = APP.sets || { side: [], drink: [], largeExtra: 100, enabled: false };

function hasSizes(id) { const m = APP.menu[id]; return !!(m && (m.priceS > 0 || m.priceL > 0)); }
function canSet(id) { const m = APP.menu[id]; return !!(m && m.setPrice > 0 && SETS.enabled); }

/** 選んだオプションを、その商品で選べる形にそろえる */
function normOptions(id, o) {
    o = o || {};
    const m = APP.menu[id] || {};
    const out = { size: '', set: 0, setSize: 'M', side: 0, drink: 0 };
    if (hasSizes(id)) {
        const s = String(o.size || 'M').toUpperCase();
        out.size = (s === 'S' && m.priceS > 0) ? 'S' : (s === 'L' && m.priceL > 0) ? 'L' : 'M';
    }
    if (o.set && canSet(id)) {
        out.set = 1;
        out.setSize = String(o.setSize || 'M').toUpperCase() === 'L' ? 'L' : 'M';
        out.side = SETS.side.includes(Number(o.side)) ? Number(o.side) : SETS.side[0];
        out.drink = SETS.drink.includes(Number(o.drink)) ? Number(o.drink) : SETS.drink[0];
    }
    return out;
}
function optKey(id, o) { return [id, o.size, o.set, o.setSize, o.side, o.drink].join('|'); }

/** 1個あたりの価格（表示用。実際の価格はサーバーが決めます） */
function unitPrice(id, o) {
    const m = APP.menu[id];
    if (!m) return 0;
    let p = o.size === 'S' ? m.priceS : o.size === 'L' ? m.priceL : m.price;
    if (o.set) p += m.setPrice + (o.setSize === 'L' ? SETS.largeExtra : 0);
    return p;
}
/** 「Lセット（フライドポテト・コーラ）」のような説明（表示言語で） */
function optLabel(id, o) {
    const parts = [];
    if (o.size) parts.push(T('size_label', { s: o.size }));
    if (o.set) parts.push(T(o.setSize === 'L' ? 'set_large' : 'set_label') + '（' + itemName(o.side) + '・' + itemName(o.drink) + '）');
    return parts.join(' ');
}

// ---------------- カート ----------------
function getCart() { return load('local', CART_KEY, []); }
function saveCart(cart) { store('local', CART_KEY, cart); }

function addToCart(itemId, amount, opts) {
    itemId = Number(itemId);
    if (!APP.menu[itemId]) return;
    const o = normOptions(itemId, opts);
    const key = optKey(itemId, o);
    const cart = getCart();
    const existing = cart.find(i => optKey(i.itemId, normOptions(i.itemId, i)) === key);
    if (existing) existing.amount = Math.min(99, existing.amount + amount);
    else cart.push(Object.assign({ itemId: itemId, amount: amount }, o));
    saveCart(cart);
    updateCartBadge();
}

/** カートの idx 行目を削除 */
function removeFromCart(idx) {
    const cart = getCart();
    cart.splice(Number(idx), 1);
    saveCart(cart);
    updateCartBadge();
    if (document.getElementById('cartModal').style.display === 'flex') displayCart();
}
/** その商品の行をすべて削除（AIアシスタント用） */
function removeItemFromCart(itemId) {
    saveCart(getCart().filter(i => i.itemId !== Number(itemId)));
    updateCartBadge();
    if (document.getElementById('cartModal').style.display === 'flex') displayCart();
}

function updateCartQuantity(idx, newAmount) {
    if (newAmount < 1) { removeFromCart(idx); return; }
    const cart = getCart();
    const item = cart[Number(idx)];
    if (item) { item.amount = Math.min(99, newAmount); saveCart(cart); updateCartBadge(); displayCart(); }
}

function clearCart() { try { localStorage.removeItem(CART_KEY); } catch (e) {} updateCartBadge(); }

function cartLines() {
    const lines = [];
    getCart().forEach((i, idx) => {
        if (!APP.menu[i.itemId]) return;
        const o = normOptions(i.itemId, i);
        const price = unitPrice(i.itemId, o);
        lines.push({ idx: idx, itemId: i.itemId, amount: i.amount, opts: o, label: optLabel(i.itemId, o), price: price, subtotal: price * i.amount });
    });
    return lines;
}
function getCartTotal() { return cartLines().reduce((t, l) => t + l.subtotal, 0); }

let lastCartCount = null;
function updateCartBadge() {
    const badge = document.getElementById('cartBadge');
    const bar = document.getElementById('cartBar');
    const total = document.getElementById('cartBarTotal');
    const count = getCart().reduce((c, i) => c + i.amount, 0);
    if (badge) { badge.textContent = count; badge.style.display = count > 0 ? 'flex' : 'none'; }
    if (total) total.textContent = yen(getCartTotal());
    if (bar) {
        bar.classList.toggle('is-empty', count === 0);
        // 商品が増えたら、カートを軽く弾ませて気づいてもらう
        if (lastCartCount !== null && count > lastCartCount) {
            bar.classList.remove('bump'); void bar.offsetWidth; bar.classList.add('bump');
        }
    }
    lastCartCount = count;
}

function displayCart() {
    const box = document.getElementById('cartItems');
    const lines = cartLines();
    if (!lines.length) {
        box.innerHTML = '<p style="text-align: center; color: #999;">' + escapeHtml(T('cart_empty')) + '</p>';
        document.getElementById('cartTotal').textContent = '¥0';
        return;
    }
    box.innerHTML = lines.map(l => `
        <div class="cart-item">
            <div style="flex: 1; min-width: 120px; text-align: left;">
                <div style="font-weight: bold; margin-bottom: 3px;">${escapeHtml(itemName(l.itemId))}</div>
                ${l.label ? `<div class="cart-opt">${escapeHtml(l.label)}</div>` : ''}
                <div style="color: #d62300; font-size: 0.9em;">${yen(l.price)} × ${l.amount}</div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="display: flex; align-items: center; gap: 5px;">
                    <button class="btn-qty" onclick="updateCartQuantity(${l.idx}, ${l.amount - 1})" style="width: 30px; height: 30px; font-size: 0.9em;">-</button>
                    <span style="min-width: 30px; text-align: center;">${l.amount}</span>
                    <button class="btn-qty" onclick="updateCartQuantity(${l.idx}, ${l.amount + 1})" style="width: 30px; height: 30px; font-size: 0.9em;">+</button>
                </div>
                <div style="font-weight: bold; min-width: 70px; text-align: right;">${yen(l.subtotal)}</div>
                <button onclick="removeFromCart(${l.idx})" class="cart-del">${escapeHtml(T('delete'))}</button>
            </div>
        </div>`).join('');
    document.getElementById('cartTotal').textContent = yen(getCartTotal());
}

function openCartModal() { displayCart(); document.getElementById('cartModal').style.display = 'flex'; }
function closeCartModal() { document.getElementById('cartModal').style.display = 'none'; }

// ---------------- 商品のモーダル（サイズ・セット・原材料・アレルゲン） ----------------
let selectedOpts = {};

function fillItemModal(itemId) {
    document.getElementById('modalItemName').textContent = itemName(itemId);
    document.getElementById('modalItemJa').textContent = TR ? APP.menu[itemId].name : '';
    const info = itemInfo(itemId);
    const allergens = info.allergens.split(/[,、，]/).map(s => s.trim()).filter(Boolean);
    let html = '';
    if (info.ingredients) html += `<div class="detail-row"><b>${escapeHtml(T('ingredients'))}</b> ${escapeHtml(info.ingredients)}</div>`;
    html += `<div class="detail-row"><b>${escapeHtml(T('allergens'))}</b> ` +
        (allergens.length ? allergens.map(a => `<span class="allergen-chip">${escapeHtml(a)}</span>`).join('') : escapeHtml(T('no_allergens'))) + '</div>';
    html += `<div class="detail-note">⚠️ ${escapeHtml(T('allergy_note'))}</div>`;
    document.getElementById('modalItemInfo').innerHTML = html;
    renderOptions(itemId);
}

/** サイズ・セットの選択ボタン */
function renderOptions(itemId) {
    const box = document.getElementById('modalOptions');
    const m = APP.menu[itemId];
    const o = normOptions(itemId, selectedOpts);
    selectedOpts = o;
    let html = '';
    const btn = (group, value, active, title, price) =>
        `<button type="button" class="opt-btn${active ? ' active' : ''}" data-group="${group}" data-value="${value}">` +
        `<span class="opt-title">${escapeHtml(title)}</span><span class="opt-price">${escapeHtml(price)}</span></button>`;

    if (hasSizes(itemId)) {
        html += `<div class="opt-group"><div class="opt-label">${escapeHtml(T('size'))}</div><div class="opt-row">` +
            (m.priceS > 0 ? btn('size', 'S', o.size === 'S', 'S', yen(m.priceS)) : '') +
            btn('size', 'M', o.size === 'M', 'M', yen(m.price)) +
            (m.priceL > 0 ? btn('size', 'L', o.size === 'L', 'L', yen(m.priceL)) : '') + '</div></div>';
    }
    if (canSet(itemId)) {
        const mode = o.set ? (o.setSize === 'L' ? 'L' : 'M') : 'single';
        html += `<div class="opt-group"><div class="opt-label">${escapeHtml(T('set_label'))} <small>${escapeHtml(T('set_desc'))}</small></div><div class="opt-row">` +
            btn('set', 'single', mode === 'single', T('single'), yen(m.price)) +
            btn('set', 'M', mode === 'M', T('set_label'), yen(m.price + m.setPrice)) +
            btn('set', 'L', mode === 'L', T('set_large'), yen(m.price + m.setPrice + SETS.largeExtra)) + '</div></div>';
        if (o.set) {
            const chip = (group, id) => `<button type="button" class="opt-chip${(group === 'side' ? o.side : o.drink) === id ? ' active' : ''}" data-group="${group}" data-value="${id}">${escapeHtml(itemName(id))}</button>`;
            html += `<div class="opt-group"><div class="opt-label">🍟 ${escapeHtml(T('set_side'))}</div><div class="opt-row">${SETS.side.map(id => chip('side', id)).join('')}</div></div>`;
            html += `<div class="opt-group"><div class="opt-label">🥤 ${escapeHtml(T('set_drink'))}</div><div class="opt-row">${SETS.drink.map(id => chip('drink', id)).join('')}</div></div>`;
        }
    }
    box.innerHTML = html;
    box.style.display = html ? '' : 'none';
    box.querySelectorAll('[data-group]').forEach(b => b.addEventListener('click', () => {
        const g = b.dataset.group, v = b.dataset.value;
        if (g === 'size') selectedOpts.size = v;
        if (g === 'set') { selectedOpts.set = v === 'single' ? 0 : 1; selectedOpts.setSize = v === 'L' ? 'L' : 'M'; }
        if (g === 'side') selectedOpts.side = Number(v);
        if (g === 'drink') selectedOpts.drink = Number(v);
        renderOptions(itemId);
    }));
    updateQuantityDisplay();
}

function confirmOrder(itemId) {
    selectedItemId = itemId;
    selectedAmount = 1;
    selectedOpts = {};
    fillItemModal(itemId);
    document.getElementById('orderModal').style.display = 'flex';
}
function changeQuantity(delta) { selectedAmount = Math.max(1, Math.min(99, selectedAmount + delta)); updateQuantityDisplay(); }
function updateQuantityDisplay() {
    document.getElementById('qty-display').textContent = selectedAmount;
    const total = document.getElementById('modalTotal');
    if (total && selectedItemId) total.textContent = yen(unitPrice(selectedItemId, normOptions(selectedItemId, selectedOpts)) * selectedAmount);
}
function closeModal() { document.getElementById('orderModal').style.display = 'none'; selectedItemId = null; }

function addToCartFromModal() {
    if (!selectedItemId) return;
    addToCart(selectedItemId, selectedAmount, selectedOpts);
    showToast(T('added'), 'success');
    closeModal();
}

// ---------------- 注文 ----------------
let isOrdering = false;

async function checkoutCart() {
    const cart = getCart();
    if (!cart.length) { showToast(T('cart_empty'), 'info'); return; }
    if (isOrdering) return;
    isOrdering = true;
    document.querySelectorAll('.btn-order, .chat-confirm-btn').forEach(b => { b.disabled = true; });

    let completed = 0, failed = 0, lastKitchen = null;
    // 1件ずつ順番に送る（同時だと注文番号が分かれるため）
    for (const item of cart) {
        const fd = new FormData();
        fd.append('itemId', item.itemId);
        fd.append('tableNo', TABLE);
        fd.append('amount', item.amount);
        const o = normOptions(item.itemId, item);
        fd.append('size', o.size);
        if (o.set) { fd.append('set', '1'); fd.append('setSize', o.setSize); fd.append('side', o.side); fd.append('drink', o.drink); }
        try {
            const res = await fetch('logic.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (data.status === 'success') { completed++; lastKitchen = data.kitchen || lastKitchen; }
            else { failed++; console.error('Order error:', data.message); }
        } catch (e) { failed++; console.error(e); }
    }

    if (failed === 0) clearCart();
    store('session', AFTER_ORDER_KEY, { ok: failed === 0, completed, failed, kitchen: lastKitchen });
    setTimeout(() => location.reload(), 300);
}

function afterOrderMessage() {
    const info = load('session', AFTER_ORDER_KEY, null);
    if (!info) return;
    try { sessionStorage.removeItem(AFTER_ORDER_KEY); } catch (e) {}
    if (info.kitchen) setKitchen(info.kitchen);

    let text = info.ok ? T('thanks') : T('order_failed', { ok: info.completed, ng: info.failed });
    if (info.ok && info.kitchen && info.kitchen.busy) text += '\n' + T('busy_msg', { min: info.kitchen.waitMinutes });
    showToast(text, info.ok ? 'success' : 'error', info.kitchen && info.kitchen.busy ? 7000 : 3500);

    // チャットを使っていた場合は、チャットにもお知らせを残す
    const history = load('session', CHAT_KEY, []);
    if (history.length) {
        history.push({ role: 'assistant', text: (info.ok ? '✅ ' : '⚠️ ') + text });
        store('session', CHAT_KEY, history);
    }
}

// ---------------- 店員呼び出し ----------------
function openCallSheet() { document.getElementById('callSheet').style.display = 'flex'; }
function closeCallSheet() { document.getElementById('callSheet').style.display = 'none'; }

async function callStaff(type, message) {
    closeCallSheet();
    const fd = new FormData();
    fd.append('tableNo', TABLE);
    fd.append('type', type || 'staff');
    if (message) fd.append('message', message);
    try {
        const res = await fetch('call.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.status !== 'success') throw new Error(data.message);
        showToast('🔔 ' + T('call_sent'), 'success', 3500);
        return true;
    } catch (e) {
        showToast('⚠️ Error', 'error');
        return false;
    }
}

// ---------------- AIアシスタント ----------------
let chatHistory = load('session', CHAT_KEY, []);
let chatBusy = false;

function saveChat() { store('session', CHAT_KEY, chatHistory.slice(-40)); }

function renderChat() {
    const log = document.getElementById('chatLog');
    log.innerHTML = chatHistory.map(m => {
        if (m.role === 'note') return `<div class="chat-note">${escapeHtml(m.text)}</div>`;
        const cls = m.role === 'user' ? 'chat-msg user' : 'chat-msg bot';
        return `<div class="${cls}">${escapeHtml(m.text).replace(/\n/g, '<br>')}</div>`;
    }).join('');
    log.scrollTop = log.scrollHeight;
}

function openChat() {
    document.getElementById('chatPanel').style.display = 'flex';
    document.body.classList.add('chat-open');
    if (!chatHistory.length) {
        chatHistory.push({ role: 'assistant', text: T('ai_hello') });
        saveChat();
    }
    renderChat();
    setTimeout(() => document.getElementById('chatInput').focus(), 50);
}
function closeChat() {
    document.getElementById('chatPanel').style.display = 'none';
    document.body.classList.remove('chat-open');
}

function addNote(text) { chatHistory.push({ role: 'note', text: text }); saveChat(); renderChat(); }

function showConfirmCard() {
    const lines = cartLines();
    if (!lines.length) return;
    const log = document.getElementById('chatLog');
    const card = document.createElement('div');
    card.className = 'chat-confirm';
    card.innerHTML = `<div class="chat-confirm-title">🧾 ${escapeHtml(T('ai_confirm_title'))}</div>` +
        lines.map(l => `<div class="chat-confirm-line"><span>${escapeHtml(itemName(l.itemId))}${l.label ? ' <small>' + escapeHtml(l.label) + '</small>' : ''} × ${l.amount}</span><span>${yen(l.subtotal)}</span></div>`).join('') +
        `<div class="chat-confirm-line total"><span>${escapeHtml(T('cart_total'))}</span><span>${yen(getCartTotal())}</span></div>` +
        `<button type="button" class="chat-confirm-btn">✅ ${escapeHtml(T('ai_confirm'))}</button>`;
    card.querySelector('button').addEventListener('click', checkoutCart);
    log.appendChild(card);
    log.scrollTop = log.scrollHeight;
}

async function runActions(actions) {
    let confirm = false;
    for (const a of actions || []) {
        switch (a.type) {
            case 'add_to_cart':
                addToCart(a.itemId, a.amount, a);
                { const lbl = optLabel(a.itemId, normOptions(a.itemId, a));
                  addNote('🛒 ' + T('ai_added') + ': ' + itemName(a.itemId) + (lbl ? ' ' + lbl : '') + ' × ' + a.amount); }
                break;
            case 'remove_from_cart':
                removeItemFromCart(a.itemId);
                addNote('🗑 ' + T('ai_removed') + ': ' + itemName(a.itemId));
                break;
            case 'show_cart':
                openCartModal();
                break;
            case 'confirm_order':
                confirm = true;
                break;
            case 'call_staff':
                if (await callStaff(a.callType, a.message)) addNote('🔔 ' + T('ai_called'));
                break;
            case 'translate_menu':
                if (a.lang !== currentLang && await setLanguage(a.lang, { silent: true })) addNote('🌐 ' + T('ai_translated'));
                break;
        }
    }
    if (confirm) showConfirmCard();
}

async function sendChat(text) {
    text = (text || '').trim();
    if (!text || chatBusy) return;
    chatBusy = true;
    document.getElementById('chatSend').disabled = true;
    document.getElementById('chatChips').style.display = 'none';

    chatHistory.push({ role: 'user', text: text });
    saveChat();
    renderChat();

    const log = document.getElementById('chatLog');
    const typing = document.createElement('div');
    typing.className = 'chat-msg bot typing';
    typing.textContent = T('ai_thinking');
    log.appendChild(typing);
    log.scrollTop = log.scrollHeight;

    try {
        const res = await fetch('ai.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                tableNo: TABLE,
                displayLang: currentLang,
                cart: getCart(),
                messages: chatHistory.filter(m => m.role === 'user' || m.role === 'assistant').slice(-12),
            }),
        });
        const data = await res.json();
        typing.remove();
        chatHistory.push({ role: 'assistant', text: data.reply || '…' });
        saveChat();
        renderChat();
        if (data.kitchen) setKitchen(data.kitchen);
        await runActions(data.actions);
    } catch (e) {
        typing.remove();
        chatHistory.push({ role: 'assistant', text: '⚠️ ' + 'Connection error. / 通信エラーが発生しました。' });
        saveChat();
        renderChat();
    } finally {
        chatBusy = false;
        document.getElementById('chatSend').disabled = false;
    }
}

// ---------------- はじめに ----------------
document.addEventListener('DOMContentLoaded', function () {
    // カテゴリ名の日本語を覚えておく（日本語に戻すとき用）
    document.querySelectorAll('[data-cat-name]').forEach(el => { el.dataset.catJa = el.textContent; });
    document.querySelectorAll('[data-item-ja]').forEach(el => { el.style.display = 'none'; });

    updateCartBadge();
    afterOrderMessage();

    document.getElementById('langSelect').addEventListener('change', e => setLanguage(e.target.value));

    document.getElementById('chatForm').addEventListener('submit', e => {
        e.preventDefault();
        const input = document.getElementById('chatInput');
        const text = input.value;
        input.value = '';
        sendChat(text);
    });
    document.querySelectorAll('[data-chip]').forEach(btn => btn.addEventListener('click', () => sendChat(btn.textContent)));

    if (chatHistory.length) document.getElementById('chatChips').style.display = 'none';

    // 言語：前回選んだ言語 → なければスマホの言語に合わせる
    const saved = load('local', LANG_KEY, null);
    const options = [...document.getElementById('langSelect').options].map(o => o.value);
    let initial = saved;
    if (!initial) {
        const nav = (navigator.language || 'ja');
        initial = options.find(o => o.toLowerCase() === nav.toLowerCase()) || options.find(o => o.split('-')[0] === nav.split('-')[0].toLowerCase()) || 'ja';
    }
    if (initial && initial !== 'ja') setLanguage(initial, { silent: true });
});
