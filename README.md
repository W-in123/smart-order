# 🍔 SmartOrder: AI-Powered Table Ordering System

A mobile table-ordering system for restaurants. Customers scan a QR code at their table, then browse the menu, chat with an AI assistant in their own language, check allergens and call staff, all from their phone. Staff see orders and calls appear live on an admin dashboard.

**Live demo (customer view):** https://lafe.gt.tc/index.php?tableNo=1  
**Admin dashboard demo:** available on request

> Built as a portfolio project. It runs on free hosting (PHP + SQLite) with Google Gemini's free tier, so there are no running costs.

<p>
  <img src="docs/screenshots/menu.png" width="200" alt="Menu">
  <img src="docs/screenshots/allergens.png" width="200" alt="Allergen information">
  <img src="docs/screenshots/ai-assistant.png" width="200" alt="AI assistant">
  <img src="docs/screenshots/staff-call.png" width="200" alt="Staff call">
</p>

---

## ✨ Features

### For customers (phone)
| Feature | Details |
|---|---|
| 📱 **QR ordering per table** | Each table has its own QR code (`index.php?tableNo=N`). Orders are grouped per table until checkout. |
| 🤖 **AI ordering assistant** | Chat in any language: *"Can I have a cheeseburger and a coke?"* The AI matches the request to real menu items, adds them to the cart, and shows a confirmation card. The customer taps once to place the order. |
| 🌐 **Automatic menu translation** | The menu switches to the phone's language, or the language the customer writes in. Each translation is generated once by AI and then cached. |
| ⚠️ **Allergen information** | Every item shows its ingredients and allergens. The AI answers allergy questions **only from this data**, never says something is "100% safe", and calls staff for serious allergies. |
| 🔔 **Staff call button** | Call staff, ask for water, or request the bill with one tap. |
| ⏳ **Busy-kitchen notice** | When more than N items were ordered in the last 15 minutes, customers see a polite wait estimate, and the AI apologises and suggests quick items. |

### For staff (admin dashboard)
| Feature | Details |
|---|---|
| 🔴 **Live notifications** | Staff calls and new orders appear within seconds, with an optional sound and a tab-title badge. |
| 🧾 **Order management** | Sort orders, view details, mark tables as paid. |
| 🍔 **Menu editor** | Add or edit items, prices, photos, categories, ingredients and allergens, with no SQL needed. |
| ⭐ **Recommended items**, 📱 **QR code generator**, 🤖 **AI settings** (API key, connection test, busy threshold) | |

<img src="docs/screenshots/admin.png" width="820" alt="Admin dashboard with live notifications">

---

## 🛠 Tech stack

- **Backend:** PHP 8 (no framework), PDO
- **Database:** SQLite (single file, created and migrated automatically)
- **Frontend:** Vanilla JavaScript, HTML, CSS (mobile-first)
- **AI:** Google Gemini API: structured JSON output (`responseSchema`), with automatic model selection
- **Hosting:** InfinityFree (free PHP hosting)

## 🧠 How the AI assistant works

```
Customer message ──► ai.php ──► Gemini (system prompt + menu data + cart + kitchen status)
                                   │
                                   ▼  JSON: { reply, customerLanguage, actions[] }
                     ai.php validates every action against the database
                                   │
                                   ▼
Browser runs the safe actions: add_to_cart · remove_from_cart · show_cart ·
confirm_order (customer must tap) · call_staff · translate_menu
```

Design decisions:
- **The AI never places orders by itself.** It can only fill the cart and show a confirmation card, and the customer makes the final tap.
- **Server-side validation:** item IDs, quantities, language codes and call types are checked before anything reaches the browser, so made-up items are dropped.
- **Grounded allergy answers:** ingredients and allergens come from the database, not from the model's general knowledge.
- **Works without AI:** if no API key is set or the free quota runs out, customers get a polite message and can still order and call staff normally.
- **Cost control:** per-session rate limits, and translations are cached per language and per menu version.

## 🔒 Other details

- Admin pages are protected by a session login.
- Orders from one table are sent one at a time and wrapped in `BEGIN IMMEDIATE` transactions, so items never split into duplicate order numbers.
- The SQLite file lives in `data/`, which is blocked from web access by `.htaccess`.
- Order totals use the price at order time, so later price changes don't alter past orders.

## 🚀 Run it locally

```bash
# requires PHP 8 with pdo_sqlite (macOS: brew install php)
git clone https://github.com/W-in123/smart-order.git
cd smart-order
php -S 0.0.0.0:8000
```

| Page | URL |
|---|---|
| Customer menu | http://localhost:8000/index.php?tableNo=1 |
| Admin | http://localhost:8000/management.php (local default password `demo1234`; set your own in `auth.php` before deploying) |

The database and a sample menu are created on first visit.

**Enable the AI assistant (free):** get an API key from [Google AI Studio](https://aistudio.google.com/app/apikey), then go to Admin → 🤖 AI設定, paste the key and click 保存してテスト.

## ☁️ Deploy for free (InfinityFree)

1. Create a free account and site at infinityfree.com.
2. Upload all files into `htdocs` (File Manager → Upload & Extract a zip).
3. Open your site. The database creates itself.
4. Change the admin password in `auth.php` and add your Gemini key in AI設定.

## 📁 Project structure

```
index.php              Customer menu (cart, translation, staff call, AI chat UI)
script.js / style.css  Customer-side logic and styles
logic.php              Places an order line (transaction-safe)
ai.php                 AI assistant endpoint (prompt, schema, action validation)
translate.php          AI menu translation with caching
gemini.php             Gemini API client + automatic model selection
call.php               Staff call endpoint
notifications.php      Live feed for the admin dashboard
management.php         Admin: orders + live notifications
menu_management.php    Admin: menu, photos, ingredients, allergens
featured_management.php, qr_generator.php, ai_settings.php, order.php, checkout.php, reset_db.php
pdo.php                SQLite connection + automatic migrations + settings helpers
ui_strings.php         Japanese UI text (the source for AI translation)
```

## 📝 Notes

- Food photos are AI-generated images.
- The allergen data for the sample menu is demo data. A real restaurant must enter and verify its own.

---

## 🇯🇵 日本語の概要

テーブルのQRコードを読み取って、スマホから注文できるレストラン向けのセルフオーダーシステムです。

- **AIアシスタント**：どの言語でも会話で注文できます（カートに追加 → 確認カード → お客様がタップして注文確定）
- **メニュー自動翻訳**：スマホの言語、またはお客様が話した言語に合わせて切り替わります
- **アレルギー対応**：原材料・アレルゲンをデータベースに登録し、AIはその情報だけを使って回答。重いアレルギーの場合はスタッフを呼び出します
- **店員呼び出し**：店員・お水・お会計を管理画面にリアルタイム通知（通知音あり）
- **混雑時のご案内**：注文が多いときは、待ち時間の目安をていねいにお知らせします
- **管理画面**：注文管理、メニュー・写真・アレルゲンの編集、QRコード生成、AI設定

PHP 8 + SQLite + JavaScript + Google Gemini API（無料枠）で、無料ホスティング上で動作します。
