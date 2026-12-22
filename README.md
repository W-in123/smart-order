**English** | [日本語](README.ja.md)

<img src="images/logo.png" width="96" alt="Burger Queen's Smart Order logo">

# Burger Queen's Smart Order: AI-Powered Table Ordering System

A mobile table-ordering system for a fictional burger restaurant, **Burger Queen**. Customers scan a QR code at their table, then browse the menu, chat with an AI assistant in their own language, check allergens and call staff, all from their phone. Staff see orders and calls appear live on an admin dashboard.

**Live demo (customer view):** https://lafe.gt.tc/index.php?tableNo=1  
**Admin dashboard demo:** available on request

> Built as a portfolio project. It runs on free hosting (PHP + SQLite) with Google Gemini's free tier, so there are no running costs.

<p>
  <img src="docs/screenshots/menu.png" width="200" alt="Menu">
  <img src="docs/screenshots/sets.png" width="200" alt="Set menu and sizes">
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
| 🍟 **Set menus and sizes** | Make any burger a set (side + drink) or a large set, and pick S / M / L for fries and drinks. The price updates live in the item popup, and the kitchen sees e.g. *Lセット（フライドポテト・コーラ）*. The AI can order sets and sizes too. |
| 🌐 **Automatic menu translation** | 10 languages including Myanmar (မြန်မာ), plus any language the customer writes in. The menu follows the phone's language, or the language the customer chats in. Each translation is generated once by AI and then cached. |
| ⚠️ **Allergen information** | Every item shows its ingredients and allergens. The AI answers allergy questions **only from this data**, never says something is "100% safe", and calls staff for serious allergies. |
| 🔔 **Staff call button** | Call staff, ask for water, or request the bill with one tap. |
| 🎉 **Seasonal campaigns** | Limited-time banners, 期間限定 badges and sale prices (e.g. ~~¥390~~ ¥331). A subtle Christmas or New Year theme appears automatically while a themed campaign runs. |
| ⏳ **Busy-kitchen notice** | When more than N items were ordered in the last 15 minutes, customers see a polite wait estimate, and the AI apologises and suggests quick items. |

### For staff (admin dashboard)
| Feature | Details |
|---|---|
| 🔴 **Live notifications** | Staff calls and new orders appear within seconds, with an optional sound and a tab-title badge. |
| 🧾 **Order management** | Sort orders, view details, mark tables as paid. |
| 🎉 **Campaign manager** | Create, schedule, pause and delete campaigns: period, discount %, target items and seasonal theme. One-click Christmas and New Year presets. Sale prices are always decided on the server. |
| 🍔 **Menu editor** | Add or edit items, prices, S/L size prices, set prices and set choices, photos, categories, ingredients and allergens, with no SQL needed. |
| ⭐ **Recommended items**, 📱 **QR code generator**, 🤖 **AI settings** (API key, connection test, busy threshold) | |

<img src="docs/screenshots/admin.png" width="820" alt="Admin dashboard with live notifications">

<img src="docs/screenshots/campaigns.png" width="820" alt="Campaign manager with Christmas and New Year campaigns">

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
promotions.php         Admin: seasonal campaigns (discounts, banners, themes)
featured_management.php, qr_generator.php, ai_settings.php, order.php, checkout.php, reset_db.php
pdo.php                SQLite connection + automatic migrations + settings helpers
ui_strings.php         Japanese UI text (the source for AI translation)
```

## 📝 Notes

- Food photos are AI-generated images.
- The allergen data for the sample menu is demo data. A real restaurant must enter and verify its own.

---

## 🇯🇵 日本語

日本語のREADMEはこちら → **[README.ja.md](README.ja.md)**
