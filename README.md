# İşletme360

English · **[Türkçe](README.tr.md)**

**Multi-tenant management software for food factories, dormitories, restaurants and small businesses.**

It brings a business's daily work into one place: menus and recipes, stock, purchasing, invoicing, staff and customer accounts. It is built to run in production with real businesses.

> **Note:** This repository is a showcase: features, architecture decisions and selected code samples. The full source code is kept in a private repository for commercial reasons. I am happy to walk through the code on a screen share during an interview.

**Contents:** [Overview](#overview) · [Highlights](#highlights) · [Architecture decisions](#architecture-decisions) · [Code samples](#code-samples) · [Tech stack](#tech-stack) · [Testing and quality](#testing-and-quality)

---

## Overview

A business's **type** (factory, dormitory, canteen, restaurant, producer, retail, service) sets its starting layout. Which sections are open is controlled per business with switches. The same product therefore fits a food factory, a restaurant and a small bakery.

| Area | What it covers |
|---|---|
| **Menu and recipes** | Meals, monthly menu, menu suggestion, recipes, cost per portion |
| **Stock and purchasing** | Ingredients, suppliers, stock counts, purchases, purchase planning |
| **Production** | Production records tied to meals, batch production, finished-goods stock |
| **Sales (point of sale)** | Tables, orders, bills, open-account customers, balance messages, customers who are due |
| **Finance** | Current accounts, cash and bank, cheques and notes, expenses, incoming and outgoing invoices, profit and loss |
| **Human resources** | Staff, attendance, payroll |
| **AI** | Chat-based queries, drafts from uploaded files, approval cards |
| **Platform** | Sign-up applications, plans and subscriptions, backups, setup guide |

---

## Highlights

_Screenshots use sample (demo) data. The interface is in Turkish._

### Menu suggestion

Learns from a business's past menus and prepares alternative menus for the empty days.

- Learns from history which dish categories appear together and which dishes are cooked together.
- Shows the cost per portion for each meal.
- Avoids repeating the same dish too soon.
- States clearly what each suggestion is based on.
- A suggestion is never written to the menu on its own; the user approves it first.
- Planning runs in a small, stateless Python service.

<img src="ekran-goruntuleri/menu-onerme.png" alt="Menu suggestion" width="640">

### e-Invoice reading

Reads an invoice file from a supplier and turns it into a purchase.

- Upload an XML or ZIP file; seller, lines, discounts and VAT are read.
- Checks that the invoice was actually issued to the business.
- The same invoice is never saved twice.
- Read lines are turned into a purchase with one click.
- Reading is rule-based and free (no AI is used) and runs as a separate Python service.

<img src="ekran-goruntuleri/efatura-yukleme.png" alt="e-Invoice upload" width="640">

The lines, discount and VAT of the invoice that was read:

<img src="ekran-goruntuleri/efatura-okuma.png" alt="e-Invoice detail" width="640">

### AI assistant

Answers questions about the business's figures and prepares record drafts through chat.

- Turns a request such as "write a 3100 TL food purchase" into an **approval card**.
- The card shows the VAT-inclusive and VAT-exclusive amounts, category and date.
- The record is written only when the user presses "Approve and save", through the normal API with its permission checks.
- The card is then marked as saved.

_Real names and company details are covered in this screenshot._

<img src="ekran-goruntuleri/asistan.png" alt="AI assistant approval card" width="640">

### Stock status

Shows what is in the warehouse together with its cost.

- Current quantity, minimum-stock warning, batch cost and average cost.
- Clicking an ingredient opens its batches and movement history.

<img src="ekran-goruntuleri/stok.png" alt="Stock status" width="640">

---

## Architecture decisions

### 1. One business can never see another's data

The biggest risk in a multi-tenant system is forgetting a `where tenant_id = ?` in one query. I did not leave isolation to a single layer:

| Layer | What it does |
|---|---|
| **Application** | Every model uses the `BelongsToTenant` trait; queries are filtered to the current business automatically, and return **nothing** when the business is unknown. |
| **Database** | PostgreSQL **row level security (RLS)**: a row is visible only if it matches the session's `app.tenant_id`. `FORCE` applies it to the application's own role too. |

- The few places that must look across businesses (e.g. finding a user by e-mail at sign-in) are marked **explicitly** with `TenantContext::asSystem()`.
- The rules are enforced by tests: a new tenant table without RLS, or an API route without the `auth` and `tenant` middleware, fails the test suite.
- Related code: see [Code samples](#code-samples).

### 2. No floating-point numbers for money

Amounts, VAT and balances are calculated with fixed-precision decimal/string arithmetic rather than `float`, so there are no rounding errors.

### 3. The audit log cannot be changed

Rows in `audit_logs` cannot be deleted or updated. This is enforced by a **database trigger**, not by application code.

### 4. Authorization: roles, permissions and section switches

- A user has a **role**, and a role has **permissions** (such as `kullanici.yonet`, `adisyon.gecmis`).
- On top of that come per-business **section switches**. A closed section is hidden in the menu and closed in the API.
- Dependencies are resolved automatically (menu ⇒ recipes ⇒ stock).

### 5. The AI never writes records on its own

- The assistant prepares a draft, the **user approves**, and the record goes through the normal permission checks.
- The card's state (pending, saved, dismissed) is also written into the chat history, so the assistant does not guess whether something was saved.

### 6. Security

- Two-factor authentication (2FA) and a forgot-password flow
- A confirmation step before a business is reset
- A business's own SMS/WhatsApp credentials are stored encrypted
- Each business's data belongs only to that business (KVKK, the Turkish data protection law)

---

## Code samples

Files taken as they are from the project, showing the core of these decisions (in the `ornek-kod/` folder). Each one is small and readable on its own. Code comments are in English; a few test messages are in Turkish.

| File | What it shows |
|---|---|
| [`BelongsToTenant.php`](ornek-kod/BelongsToTenant.php) | The trait that ties a model to a business: filters queries, stamps new rows with the business, and prevents moving a row to another business |
| [`TenantScope.php`](ornek-kod/TenantScope.php) | Filters every query to the current business; returns **nothing** when there is none (fails closed) |
| [`TenantContext.php`](ornek-kod/TenantContext.php) | Holds the current business and mirrors it into the database session; cross-business exceptions are marked with `asSystem()` |
| [`TenantRowSecurity.php`](ornek-kod/TenantRowSecurity.php) | Adds a PostgreSQL row level security (RLS) policy to a table |
| [`TenancyGuardsTest.php`](ornek-kod/TenancyGuardsTest.php) | Fails the build when a table is added without RLS, so isolation does not depend on someone remembering it |
| [`balanceMessage.ts`](ornek-kod/balanceMessage.ts) and [its test](ornek-kod/balanceMessage.test.ts) | The balance message sent to a customer, plus WhatsApp/SMS links: small, pure, tested front-end code |

---

## Tech stack

| | |
|---|---|
| **Back end** | Laravel 13 (PHP 8.3), REST API (`/api/v1`), Sanctum, PostgreSQL 17 |
| **Front end** | React, TypeScript, Vite, Tailwind CSS, TanStack Query; Capacitor planned for mobile |
| **Helper services** | e-invoice reader and menu planner: separate, stateless small Python services |
| **Quality tools** | Pint, Larastan, ESLint, PHPUnit, Vitest, GitHub Actions |
| **Server** | Ubuntu, nginx, one-command update script, automatic backups and restore drills |

---

## Testing and quality

- More than 140 back-end test classes and more than 160 front-end Vitest files
- Architecture rules are tested too: tenant isolation, RLS presence, route middleware
- On every push, GitHub Actions runs Pint, Larastan, PHPUnit (against a real PostgreSQL 17), ESLint, the build and the front-end tests

## How it was built

One developer, growing it step by step around the needs of a real business; more than 570 commits. Plans, decision records and reports (business types, current accounts, invoicing, performance measurement, sales and subscription plan) are kept next to the code in `docs/`.

## Contact

**Zehra İlayda Demirci** · [zilaydademirci@gmail.com](mailto:zilaydademirci@gmail.com) · [LinkedIn](https://www.linkedin.com/in/zehrailaydademirci)
