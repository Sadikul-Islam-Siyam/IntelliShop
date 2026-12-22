<div align="center">

# IntelliShop

**Intelligent Super Shop Management & Decision-Support Platform**

[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com/)
[![Python](https://img.shields.io/badge/Python-3.12_Analytics-3776AB?style=flat-square&logo=python&logoColor=white)](https://www.python.org/)
[![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=flat-square&logo=docker&logoColor=white)](https://www.docker.com/)
[![License: MIT](https://img.shields.io/badge/License-MIT-22C55E?style=flat-square)](#license)

*A production-oriented, multi-branch retail ERP and quantitative decision-support system combining transactional POS & FEFO batch inventory with a zero-dependency Python statistical analytics microservice and a sandboxed Gemini AI copilot.*

[Architecture](#system-architecture) •
[Software Flow](#compact-software-flow) •
[UI Showcase](#ui-showcase) •
[Decision Engines](#quantitative-decision-engines) •
[Database Schema](#database-schema) •
[Tech Stack](#technology-stack) •
[Quick Start](#getting-started) •
[API Reference](#api--service-contracts)

</div>

---

## Table of Contents

1. [Executive Summary](#executive-summary)
2. [System Architecture](#system-architecture)
3. [Compact Software Flow](#compact-software-flow)
4. [UI Showcase](#ui-showcase)
5. [Quantitative Decision Engines](#quantitative-decision-engines)
6. [Database Schema](#database-schema)
7. [Technology Stack](#technology-stack)
8. [Role-Based Access Control (RBAC)](#role-based-access-control-rbac)
9. [API & Service Contracts](#api--service-contracts)
10. [Getting Started](#getting-started)
11. [Testing, CI/CD & Performance](#testing-cicd--performance)
12. [Repository Structure & Git Workflow](#repository-structure--git-workflow)
13. [Authors](#authors)
14. [License](#license)

---

## Executive Summary

Modern multi-branch supermarkets operate under tight margin pressure across perishable inventory, fragmented supplier terms, stock-outs, and shrinkage. **IntelliShop** unifies day-to-day store execution with automated, mathematically transparent decision support:

- **Transactional Operations (OLTP)**: Live camera barcode POS checkout with atomic **FEFO (First-Expired, First-Out)** batch deduction, multi-branch inventory ledgers, purchase order lifecycle, barcode-assisted goods receiving, customer loyalty & premium membership tiers (automatic 10% member discounts), and immutable audit logging.
- **Quantitative Analytics Microservice**: A decoupled Python 3.12 HTTP/JSON service computing hold-out validated demand forecasts (with one-way ANOVA weekday significance testing), days-of-cover stock-out risk, constraint-aware Safety Stock / Reorder Point (SS/ROP) sizing, context-aware Simple Additive Weighting (SAW) supplier rankings, Modified Z-Score & Tukey IQR sales anomaly detection, Market Basket association rules, zero-waste expiring-batch markdowns, and phantom inventory screening.
- **Explainable Expert System & AI Copilot**: A forward-chaining `IF-THEN` recommendation engine with weighted priority scoring and human-in-the-loop approval queues, complemented by a **Gemini v1 Interactions API** conversational analyst protected by a **5-layer read-only SQL sandbox** and deterministic whitelisted NLQ fallback.

---

## System Architecture

IntelliShop uses a **Hybrid Service-Oriented Monolith + Stateless Analytics Sidecar** architecture. All client traffic terminates at Laravel; the analytics microservice is strictly server-to-server on an internal network.

```mermaid
flowchart TB
    subgraph Client["1. Client & Edge Layer"]
        WEB["Web Browser UI\n(Blade SSR · Tailwind v4 · Chart.js)"]
        POS["POS & Receiving Terminals\n(Live Camera Barcode Scan · Thermal Print)"]
        EXT["External / Mobile REST Clients\n(Sanctum Bearer · X-POS-TOKEN)"]
    end

    subgraph Core["2. Application & Security Gateway (Laravel 13 · PHP 8.4)"]
        SEC["Auth & Policy Layer\n(Session / Sanctum · 7-Role RBAC · Branch Scoping · Rate Limiter)"]
        SVC["Shared Domain Service Layer\n(POS FEFO · Inventory · Procurement · CRM · Expert Rules · Reports)"]
        AIGW["AI & Analytics Gateway\n(5-Layer Read-Only SQL Sandbox · Whitelisted NLQ · Briefings)"]
    end

    subgraph Intel["3. Intelligence & External AI Tier"]
        PY["Python 3.12 Analytics Service (:8001)\n(Forecast Backtest · ROP · SAW · MAD/IQR · Apriori · Markdown · Phantom)"]
        GEM["Google Gemini v1 Interactions API\n(NLQ SQL Generation · Executive Briefings · Promo Drafts)"]
    end

    subgraph Data["4. Persistence & Caching Layer"]
        DB[("MySQL 8.4 (ACID)\n33 Domain Tables · Row Locks\nComposite Indexes · Audit Log")]
        CACHE[("Cache & Session Store\n(OPcache · Query Freshness Cache)")]
    end

    WEB & POS -->|HTTPS / Blade & AJAX| SEC
    EXT -->|REST JSON /api/intellishop/*| SEC
    SEC --> SVC
    SEC --> AIGW

    SVC -->|ACID Transactions & FOR UPDATE| DB
    SVC <-->|Read/Write Summaries| CACHE
    SVC <-->|Internal HTTP JSON + Bearer Token| PY

    AIGW <-->|Schema-Constrained Prompts| GEM
    AIGW -->|Sandboxed SELECT LIMIT 100| DB
    AIGW <-->|Intent Fallback /nlq/resolve| PY
```

### Key Architectural Invariants

| Principle | Enforcement Mechanism |
| :--- | :--- |
| **Single-Entry Gateway** | Browsers communicate exclusively with Laravel (`:8000`). The Python analytics service (`:8001`) accepts only authenticated server-to-server calls via `ANALYTICS_SERVICE_TOKEN`. |
| **Unified Domain Services** | Web controllers (`App\Http\Controllers\Web\*`) and REST controllers (`App\Http\Controllers\Api\V1\*`) delegate to the exact same service classes (`App\Services\*`), eliminating behavioral drift. |
| **ACID & FEFO Stock Integrity** | `PosSaleIngestionService` wraps checkout inside a database transaction with pessimistic row locking, deducts inventory batches in ascending `expiry_date` order (FEFO), and appends immutable rows to `inventory_transactions`. |
| **Human-in-the-Loop Governance** | Analytical models never mutate operational stock silently. Phantom inventory flags open `cycle_counts` tasks; markdowns above `30%` escalate to `Admin`; reorder suggestions convert to `purchase_orders` only upon explicit manager approval. |
| **5-Layer AI SQL Sandbox** | `SafeReadOnlySqlExecutor` restricts Gemini-generated SQL to: (1) single `SELECT`/`WITH` statement without comments, (2) hard DDL/DML/sleep keyword blocklist, (3) strict 24-table business whitelist (blocking `users`, `sessions`, `personal_access_tokens`, `audit_logs`, `system_settings`), (4) branch-level scoping for non-admin roles, and (5) forced `LIMIT 100` cap with automatic fallback to `WhitelistedQueryRegistry`. |

---

## Compact Software Flow

The platform runs a closed-loop cycle connecting real-time store execution to statistical inference and manager-approved corrective actions:

```mermaid
flowchart LR
    A["1. Store Execution\nPOS Checkout (FEFO)\n& Goods Receiving"] --> B["2. Transactional Ledger\nMySQL ACID Storage\n+ Audit Trail"]
    B --> C["3. Python Analytics\nForecast · Risk · ROP\nSAW · Anomaly · Basket\nMarkdown · Phantom"]
    C --> D["4. Expert System\nIF-THEN Rules +\nPriority Scoring Queue"]
    D --> E["5. Manager Review\nApprove / Modify / Reject\n(Separation of Duties)"]
    E --> F["6. Closed-Loop Action\nAuto-PO · Batch Discount\nCycle Count · Promo Email"]
    F --> A
```

### Critical Runtime Flows

- **POS Checkout (`POST /api/intellishop/pos/sales`)**: Barcode scan → product & active branch validation → duplicate line merging → automatic 10% Premium Member discount check → transactional row lock → FEFO batch allocation (`sale_item_batches`) → stock ledger entry (`inventory_transactions`) → loyalty points accrual → thermal receipt output.
- **Replenishment & Procurement**: Hold-out demand forecast (`POST /forecast`) → days-of-cover stock projection (`POST /projection`) → SS/ROP & 4-stage constraint solver (`POST /reorder`) → context-aware SAW supplier ranking (`POST /suppliers/evaluate`) → prioritized AI recommendation → manager approval → `purchase_orders` generation → barcode-scanned goods receiving into `inventory_batches`.
- **Conversational Analytics (`POST /api/intellishop/nlq/chat`)**: Natural-language query → Gemini structured SQL synthesis (with 1 self-heal retry) → 5-layer `SafeReadOnlySqlExecutor` validation & branch scoping → grounded BDT (`৳`) narrative + verifiable data table + SQL trace → immutable `audit_logs` record (or deterministic whitelisted fallback if offline).

<details>
<summary><strong>View Detailed Sequence Diagrams (POS FEFO Checkout & Gemini AI SQL Sandbox)</strong></summary>

<br>

**POS Atomic Checkout & FEFO Batch Deduction**
![POS Checkout FEFO Sequence Diagram](system-diagram/sequence_pos_checkout_fefo.png)

**Gemini AI Database Chatbot & Read-Only SQL Sandbox**
![Gemini AI Chatbot Sequence Diagram](system-diagram/sequence_gemini_ai_chatbot.png)

</details>

---

## UI Showcase

All screenshots below are captured directly from the running IntelliShop environment loaded with the bundled five-year multi-branch synthetic retail dataset (6 branches, 210 catalog SKUs, BDT `৳` currency).

### Executive Operations & Point of Sale

| Admin Workspace & Gemini AI Morning Briefing | Live Camera Barcode POS Terminal |
| :---: | :---: |
| ![Admin Dashboard & AI Briefing](Screenshots/dashboard_admin_ai_briefing_and_kpis.png) | ![POS Live Camera Barcode Scan](Screenshots/pos_02_live_camera_barcode_scan.png) |
| *Role-scoped KPI cards, audit volume, and cached 3-bullet Gemini AI Action Plan synthesizing stock-out risks, phantom counts, and open recommendations.* | *Real-time EAN-13 camera barcode decoding, instant cart updates, optional customer attachment, cash change calculator, and atomic FEFO deduction.* |

### Business Intelligence & AI Copilot

| Financial & Inventory Reports (Chart.js) | Gemini AI Natural-Language Assistant |
| :---: | :---: |
| ![Reports and Charts](Screenshots/analytics_reports_01_kpis_and_top_charts.png) | ![AI Assistant NLQ](Screenshots/analytics_nlq_ai_assistant.png) |
| *Filterable branch/category KPIs, dual-axis daily revenue vs. units sold trend, stock-out risk distribution donut, CSV export, and print/PDF layout.* | *Multi-turn conversational analytics grounded in live MySQL queries with expandable tabular evidence (`View data`) and auditable SQL trace (`View SQL`).* |

### Forecasting, Risk & Automated Replenishment

| 14-Day Demand Forecasting | Stock-Out Risk Classification |
| :---: | :---: |
| ![Demand Forecasting](Screenshots/inventory_demand_forecasting.png) | ![Stock-Out Risk](Screenshots/inventory_stock_out_risk.png) |
| *SKU-branch daily demand projections (Tomorrow, 7-day, 14-day total, daily average) backed by hold-out backtested models and direct order drill-down.* | *Days-of-cover vs. Reorder Point (ROP) gauges, safety stock calculations, estimated stock-out dates, and tiered `HIGH` / `MEDIUM` / `LOW` risk badges.* |

| Dynamic Replenishment & PO Generation | Context-Aware Supplier SAW Ranking |
| :---: | :---: |
| ![Dynamic Replenishment](Screenshots/inventory_replenishment.png) | ![Supplier SAW Ranking](Screenshots/suppliers_04_saw_ranking_evaluation.png) |
| *Constraint-aware reorder quantities (MOQ, packaging multiples, capacity, shelf life) paired with preferred suppliers and one-click `Approve Order`.* | *2-stage vendor evaluation showing active context weights (`NORMAL` / `WARNING` / `PANIC`), normalized SAW scores, and Stage-1 disqualified vendors.* |

### Decision Intelligence, Anomalies & Loss Prevention

| Prioritized AI Recommendation Inbox | Market Basket Association Rules |
| :---: | :---: |
| ![AI Recommendations](Screenshots/analytics_recommendations.png) | ![Market Basket Analysis](Screenshots/analytics_market_basket.png) |
| *Forward-chaining `IF-THEN` recommendation queue ranked by weighted urgency score with explainable rationale and Approve/Reject governance.* | *Mined item affinity pairs (`Support`, `Confidence`, `Lift` up to `19.35x`) driving real-time POS cross-sell suggestions and targeted promotions.* |

| Statistical Sales Anomaly Review | Phantom Inventory & Cycle Counts |
| :---: | :---: |
| ![Sales Anomalies](Screenshots/analytics_sales_anomalies.png) | ![Cycle Counts](Screenshots/inventory_cycle_counts.png) |
| *Modified Z-Score & Tukey IQR outlier screening with operational weekday/discount context and Acknowledge / Explain / Dismiss workflow.* | *Persistent negative-sales Z-score alerts automatically opening physical cycle-count tasks to reconcile book-vs-shelf variances safely.* |

<details>
<summary><strong>View Additional Operational & Administration Screenshots (Receiving, CRM, Receipt, Audit Logs)</strong></summary>

<br>

| Barcode Goods Receiving Terminal | Customer Directory & Premium Tiers |
| :---: | :---: |
| ![Goods Receiving](Screenshots/receiving_01_live_camera_scan_and_queue.png) | ![Customers Directory](Screenshots/customers_01_directory_and_premium_badges.png) |
| *Camera barcode intake with automatic batch generation, expiry tracking, unit cost entry, and instant unknown-barcode product registration.* | *Customer segmentation (`Premium`, `loyal`, `regular`, `new`, `inactive`), loyalty point tracking, and one-click Premium membership enrollment/renewal.* |

| Thermal Receipt Print Preview | Immutable System Audit Logs |
| :---: | :---: |
| ![Thermal Receipt](Screenshots/pos_06_thermal_receipt_print_preview.png) | ![System Audit Logs](Screenshots/admin_audit_logs.png) |
| *80mm thermal invoice preview displaying itemized line totals, Premium discounts, payment tender, and change due.* | *Append-only governance trail tracking authentication, approvals, stock adjustments, NLQ queries, and configuration changes with IP metadata.* |

</details>

---

## Quantitative Decision Engines

The Python 3.12 microservice (`analytics-service/`) is implemented with **zero heavy third-party ML runtime dependencies**, ensuring deterministic behavior, millisecond cold starts, and full mathematical auditability.

| Engine | Module | Formulation & Decision Logic |
| :--- | :--- | :--- |
| **Demand Forecasting & Model Selection** | `models/backtest.py`, `linear_regression.py`, `mean_median.py`, `weekday_index.py`, `holt_winters.py`, `croston.py` | Strict time-based hold-out validation (never trains on future observations). Runs **one-way ANOVA F-test** ($\alpha = 0.05$, $df_1 = 6$) to test weekday seasonality; selects linear regression trend only if it achieves lower validation **SSE** than baseline mean and passes correlation threshold; tracks **SSE**, **RSE**, **$R^2$**, and `beats_baseline`. |
| **Stock-Out Projection** | `analytics/stock_projection.py` | Projects daily available inventory over forecast horizon against lead time ($L$) and review period ($R$), returning estimated stock-out date and `low` / `medium` / `high` / `critical` risk classification. |
| **Dynamic Replenishment (SS / ROP)** | `analytics/replenishment.py` | Computes Safety Stock ($SS = z \cdot \sigma_d \cdot \sqrt{L}$), Reorder Point ($ROP$), and Target Stock over $L + R$, then passes raw order quantity through a **4-stage sequential constraint pipeline**: (1) Minimum Order Quantity (MOQ), (2) Packaging Order Multiple, (3) Max Warehouse Capacity, and (4) Perishable Shelf-Life cap. Flags `cannot satisfy MOQ within capacity` conflicts explicitly. |
| **Supplier Evaluation (2-Stage SAW)** | `analytics/supplier_eligibility.py`, `supplier_scoring.py`, `weight_modes.py` | **Stage 1**: Filters inactive vendors, MOQ violations, and excessive lead times. **Stage 2**: Selects dynamic weights (`NORMAL`, `WARNING`, `PANIC` based on stock vs. ROP) and ranks eligible suppliers via Simple Additive Weighting: $S_i = w_p \frac{\min(p)}{p_i} + w_l \frac{\min(l)}{l_i} + w_r \frac{f_i}{\max(f)}$. |
| **Sales Anomaly Detection** | `models/zscore_anomaly.py` | Dual-detector combining **Modified Z-Score** ($M_i = 0.6745 \cdot (x_i - \tilde{x}) / \text{MAD}$, default $|M_i| > 3.5$) and **Tukey IQR Fences** ($[Q_1 - 1.5\cdot\text{IQR},\; Q_3 + 1.5\cdot\text{IQR}]$) with MAD-zero fallback. |
| **Market Basket Analysis** | `analytics/market_basket.py` | Mines 2-item directed association rules ($A \rightarrow B$) filtered by configurable `min_support`, `min_confidence`, and `min_lift`, ranked descending by lift, confidence, and support. |
| **Zero-Waste Batch Markdown** | `analytics/markdown.py` | Computes projected sell-through before `expiry_date` ($\text{Surplus} = \max(0, Q_{\text{batch}} - \bar{d} \cdot D_{\text{rem}})$), recommends stepped markdown `%` capped at `40%`, excludes expired batches, and routes approvals (`Branch Manager` $\le 30\%$, `Admin` $> 30\%$). |
| **Phantom Inventory Screening** | `analytics/phantom_inventory.py` | Flags SKUs with positive book stock whose sales stay at $z \le -2.0$ for $k = 3$ consecutive days against a 30-day baseline, guarded against active promotions/price spikes and recorded unavailability. Opens a `cycle_counts` task instead of auto-editing stock. |
| **Expert Recommendation Engine** | `app/Services/RecommendationEngine.php`, `PriorityScorer.php` | Forward-chaining `IF-THEN` engine synthesizing all upstream signals into `ai_recommendations` with structured JSON `factors` (`rule`, `inputs`, `rationale`, `action`) and composite `priority_score`. |

---

## Database Schema

IntelliShop persists state across **33 normalized domain tables** (plus 4 framework/operational tables: `cache`, `sessions`, `personal_access_tokens`, `local_dataset_imports`), defined in `database/migrations/` and documented in [docs/contracts/schema-v2.dbml](docs/contracts/schema-v2.dbml).

### Domain Tables Reference

#### 1. Identity, RBAC & Governance
| Table | Primary Key & Unique Keys | Foreign Keys | Core Purpose & Key Columns |
| :--- | :--- | :--- | :--- |
| `roles` | `id`, `UNIQUE(name)` | — | 7 canonical RBAC roles (`name`, `description`); granular permissions reside in `config/permissions.php`. |
| `users` | `id`, `UNIQUE(email)` | `role_id → roles`, `branch_id → branches` | Staff accounts (`name`, `email`, `password`, `phone`, `status`). |
| `branches` | `id`, `UNIQUE(name)` | `manager_id → users` | Store locations (`name`, `address`, `phone`, `status`). |
| `audit_logs` | `id` | `user_id → users` | Immutable security & operational audit log (`action`, `entity_type`, `entity_id`, `details`, `ip_address`, `created_at`). |
| `system_settings` | `id`, `UNIQUE(setting_key)` | `updated_by → users` | Runtime algorithm thresholds & business rules (`setting_group`, `setting_key`, `setting_value`, `value_type`). |

#### 2. Product Catalog & Supplier Network
| Table | Primary Key & Unique Keys | Foreign Keys | Core Purpose & Key Columns |
| :--- | :--- | :--- | :--- |
| `units` | `id` | — | Measurement units (`name`, `abbreviation`). |
| `categories` | `id` | `parent_category_id → categories` | Hierarchical product taxonomy (`name`, `description`). |
| `brands` | `id` | — | Manufacturer / brand catalog (`name`, `description`). |
| `products` | `id`, `UNIQUE(sku)`, `UNIQUE(barcode)` | `category_id`, `brand_id`, `unit_id` | Master SKU definitions (`cost_price`, `selling_price`, `min_stock_level`, `reorder_point`, `reorder_quantity`, `shelf_life_days`, `is_expiry_tracked`, `status`). |
| `suppliers` | `id` | — | Vendor master records (`name`, `contact_person`, `phone`, `email`, `address`, `rating`, `status`). |
| `product_suppliers` | `id`, `UNIQUE(product_id, supplier_id)` | `product_id`, `supplier_id` | Per-SKU procurement terms (`supply_price`, `lead_time_days`, `min_order_qty`, `order_multiple`, `quality_score`, `fulfillment_rate`, `is_preferred`). |

#### 3. Inventory, FEFO Batches & Procurement
| Table | Primary Key & Unique Keys | Foreign Keys | Core Purpose & Key Columns |
| :--- | :--- | :--- | :--- |
| `inventory` | `id`, `UNIQUE(product_id, branch_id)` | `product_id`, `branch_id` | Current branch stock balance (`quantity_available`, `quantity_reserved`, `max_capacity`, `last_updated`). |
| `inventory_batches` | `id`, `UNIQUE(product_id, branch_id, batch_no)` | `product_id`, `branch_id`, `purchase_id` | Lot-level expiry tracking for FEFO (`batch_no`, `expiry_date`, `quantity_received`, `quantity_remaining`, `unit_cost`, `status`). |
| `inventory_transactions` | `id` | `product_id`, `branch_id`, `batch_id`, `performed_by` | Append-only stock movement ledger (`transaction_type`, `quantity`, `quantity_before`, `quantity_after`, `reason`, `reference_type`, `reference_id`). |
| `stock_transfers` | `id` | `product_id`, `from_branch_id`, `to_branch_id`, `requested_by`, `approved_by` | Inter-branch stock transfer requests & approvals (`quantity`, `status`). |
| `purchase_orders` | `id` | `supplier_id`, `branch_id`, `created_by` | Procurement headers (`order_date`, `expected_date`, `status`, `total_amount`, `is_auto_generated`). |
| `purchase_order_items` | `id` | `purchase_order_id`, `product_id` | PO line items (`quantity`, `unit_price`, `subtotal`). |
| `purchases` | `id` | `purchase_order_id`, `product_id`, `received_by` | Goods receiving records (`batch_no`, `expiry_date`, `quantity_received`, `unit_cost`, `received_at`). |
| `cycle_counts` | `id` | `product_id`, `branch_id`, `batch_id`, `assigned_to`, `counted_by`, `reviewed_by`, `adjustment_transaction_id` | Physical shelf reconciliation & phantom inventory tasks (`trigger_source`, `baseline_mean`, `baseline_std`, `z_score`, `system_quantity`, `physical_quantity`, `variance`, `status`). |

#### 4. POS Sales, CRM & Promotions
| Table | Primary Key & Unique Keys | Foreign Keys | Core Purpose & Key Columns |
| :--- | :--- | :--- | :--- |
| `customers` | `id` | — | Shopper profiles (`name`, `email`, `phone`, `loyalty_points`, `segment`, `is_premium`, `premium_started_at`, `premium_expires_at`). |
| `customer_memberships` | `id` | `customer_id`, `branch_id`, `cashier_id` | Paid Premium membership subscription history (`plan_code`, `duration_days`, `fee_paid`, `payment_method`, `starts_at`, `expires_at`). |
| `sales` | `id`, `UNIQUE(invoice_no)` | `branch_id`, `customer_id`, `cashier_id` | POS transaction headers (`invoice_no`, `sale_date`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `payment_method`, `status`). |
| `sale_items` | `id` | `sale_id`, `product_id` | Sold line items (`quantity`, `unit_price`, `discount`, `subtotal`). |
| `sale_item_batches` | `id` | `sale_item_id`, `inventory_batch_id` | Exact FEFO batch deduction traceability per sold item (`quantity`). |
| `discounts` | `id` | `product_id`, `category_id`, `batch_id` | Active pricing rules & approved batch markdowns (`name`, `type`, `value`, `starts_at`, `ends_at`, `status`). |
| `product_promotions` | `id` | `product_id`, `customer_id` | Outbound targeted customer campaign log (`promotion_type`, `message`, `sent_at`, `status`, `opened`). |

#### 5. Analytics, ML & Decision Support
| Table | Primary Key & Unique Keys | Foreign Keys | Core Purpose & Key Columns |
| :--- | :--- | :--- | :--- |
| `model_runs` | `id` | `product_id`, `branch_id` | Backtest audit log per SKU-branch (`model_used`, `folds`, `sse`, `rse`, `r_squared`, `mae`, `rmse`, `smape`, `baseline_model`, `baseline_sse`, `baseline_smape`, `beats_baseline`, `selected`, `params`). |
| `demand_forecasts` | `id` | `product_id`, `branch_id`, `model_run_id` | Daily demand projections (`forecast_date`, `predicted_demand`, `model_used`, `confidence_score`, `generated_at`). |
| `stock_predictions` | `id` | `product_id`, `branch_id` | Days-of-cover & replenishment snapshot (`predicted_stockout_date`, `current_stock`, `predicted_demand`, `recommended_reorder_qty`, `risk_level`, `safety_stock`, `reorder_point`, `lead_time_days`). |
| `sales_anomalies` | `id` | `product_id`, `branch_id` | Flagged demand outliers (`detected_date`, `expected_value`, `actual_value`, `deviation_score`, `status`, `notes`). |
| `market_basket_rules` | `id`, `UNIQUE(antecedent_product_id, consequent_product_id)` | `antecedent_product_id → products`, `consequent_product_id → products` | Mined cross-sell association rules (`support`, `confidence`, `lift`, `generated_at`). |
| `ai_recommendations` | `id` | `reviewed_by → users` | Unified expert-system inbox (`type`, `related_entity_type`, `related_entity_id`, `recommendation_text`, `priority`, `priority_score`, `factors` JSON, `status`). |
| `markdown_recommendations` | `id` | `batch_id`, `product_id`, `branch_id`, `reviewed_by`, `discount_id` | Zero-waste perishable clearance queue (`avg_daily_sales`, `days_remaining`, `available_qty`, `projected_sales`, `surplus_qty`, `suggested_markdown_pct`, `max_markdown_pct`, `approval_authority`, `status`). |

### Targeted Composite Performance Indexes

Beyond primary and foreign key indexes, migration `2026_11_29_000001_add_performance_indexes.php` provisions five composite B-Tree indexes tailored to high-frequency dashboard, reporting, and analytical range scans:

| Table | Index Name | Indexed Columns | Optimized Access Path |
| :--- | :--- | :--- | :--- |
| `sales` | `idx_sales_status_date_branch` | `(status, sale_date, branch_id)` | Branch revenue KPIs & date-range sales reports |
| `inventory_transactions` | `idx_inv_tx_prod_branch_created` | `(product_id, branch_id, created_at)` | Per-SKU branch stock ledger & audit history |
| `sales_anomalies` | `idx_anomalies_branch_date` | `(branch_id, detected_date)` | Branch anomaly inbox chronological filtering |
| `stock_predictions` | `idx_stock_pred_branch_risk_date` | `(branch_id, risk_level, predicted_stockout_date)` | Stock-out risk triage & morning briefing queries |
| `demand_forecasts` | `idx_forecasts_branch_prod_date` | `(branch_id, product_id, forecast_date)` | 14-day forecast horizon lookups & ROP joins |

<details>
<summary><strong>View Core Entity-Relationship (ER) Diagram</strong></summary>

<br>

![IntelliShop Core ER Diagram](system-diagram/er_diagram.png)

</details>

---

## Technology Stack

| Layer | Technology | Version / Specification | Responsibility |
| :--- | :--- | :--- | :--- |
| **Core Backend** | PHP & Laravel | PHP `^8.4.1`, Laravel `^13.17` | Modular monolith, routing, Eloquent ORM, queue jobs, Blade SSR, shared domain services |
| **API Auth** | Laravel Sanctum | `^4.5` (prefix `ish_`) | Dual-mode authentication (stateless Bearer tokens + same-origin stateful sessions) + `X-POS-TOKEN` |
| **Analytics Sidecar** | Python | `3.12` (stdlib `http.server`) | Stateless statistical forecasting, ROP constraints, SAW ranking, MAD/IQR anomalies, Apriori, markdown, phantom detection |
| **Generative AI** | Google Gemini API | `v1/interactions` (`gemini-4-hydrogen`) | Sandboxed NLQ-to-SQL conversational analyst, morning operational briefings, promotional copy drafting |
| **Primary Database** | MySQL / SQLite | MySQL `8.4` (Docker & prod), SQLite (local `run.sh`) | ACID transactional store, FEFO batch locking, composite analytics indexes |
| **Frontend UI** | Blade, Tailwind CSS, Vite | Tailwind CSS `^4.0`, Vite `^8.0`, Axios `^1.7.9`, Chart.js | Server-rendered views, responsive dashboards, live camera barcode scanning, interactive charts |
| **Containerization** | Docker & Compose | `php:8.4-cli`, `python:3.12-slim`, `mysql:8.4`, `phpmyadmin:5.2` | Reproducible 4-container local stack and single-image production container (`Dockerfile`) |
| **Testing & Lint** | PHPUnit, `unittest`, Pint | PHPUnit `^12.5`, Python `unittest`, Laravel Pint `^1.27` | 136 PHP feature/unit tests + 72 Python analytics unit tests + automated GitHub Actions CI |

---

## Role-Based Access Control (RBAC)

IntelliShop enforces strict **Separation of Duties (SoD)** across 7 canonical roles defined in `config/permissions.php`, each routed to a dedicated workspace dashboard:

| Role | Dashboard Route | Core Responsibilities & Guardrails |
| :--- | :--- | :--- |
| **Admin** | `/dashboard/admin` | Full cross-branch control, user/role/branch management, system settings, audit logs, and high-threshold (`> 30%`) markdown approvals. |
| **Branch Manager** | `/dashboard/branch-manager` | Branch-scoped sales, inventory oversight, stock-transfer approvals, cycle-count reconciliation approval, anomaly review, and AI Copilot. |
| **Inventory Manager** | `/dashboard/inventory-manager` | Product catalog management, barcode goods receiving (`inventory_batches`), physical cycle-count execution, and low-stock/overstock triage. |
| **Cashier** | `/dashboard/cashier` | High-speed barcode POS terminal, cart checkout, discount application, customer lookup, thermal invoicing, and live cross-sell prompts. |
| **Sales Employee** | `/dashboard/sales-employee` | Customer directory, Premium membership enrollment, loyalty management, targeted promotional campaigns, and sales trend reports. |
| **Purchase Manager** | `/dashboard/purchase-manager` | Supplier directory & procurement terms, SAW vendor ranking, dynamic replenishment review, and PO creation/approval. |
| **System Analyst** | `/dashboard/system-analyst` | Analytics data export, demand forecasting backtests, anomaly screening, market basket mining, NLQ queries, and audit log inspection. |

---

## API & Service Contracts

### 1. Public & Authenticated REST API (`/api/intellishop/*`)

All endpoints share the domain service layer and return structured JSON envelopes. Authentication supports **Sanctum Bearer tokens** (`Authorization: Bearer ish_...`), **same-origin sessions**, **`X-POS-TOKEN`** (dedicated POS hardware ingestion), and **`ANALYTICS_SERVICE_TOKEN`** (data extraction).

| Domain | Representative Endpoints |
| :--- | :--- |
| **Auth & Profile** | `POST /auth/login`, `POST /auth/register`, `POST /auth/logout`, `GET /auth/me`, `GET/DELETE /auth/tokens`, `GET/PUT /profile` |
| **POS & CRM** | `POST /pos/sales`, `GET /pos/products`, `POST /pos/barcode/decode`, `GET /pos/substitutes/{product}`, `GET /crosssell/{product}`, `CRUD /customers`, `POST /customers/{customer}/premium`, `POST /promotions/ai-draft` |
| **Catalog, Inventory & Receiving** | `CRUD /products`, `GET /products/{product}/intelligence`, `GET /quick-search`, `GET /inventory`, `POST /inventory/adjust`, `CRUD /purchase-orders`, `POST /purchase-orders/{po}/receive`, `POST /receiving/direct` |
| **Analytics & Decision Support** | `GET/POST /forecasts`, `POST /forecasts/run-all`, `GET/POST /stock-risk`, `GET /reorder`, `POST /reorder/calculate`, `POST /reorder/approve`, `GET/POST /suppliers/evaluate`, `GET /suppliers/ranking` |
| **Anomalies, Basket, Markdown & Phantom** | `GET/POST /anomalies`, `POST /anomalies/{id}/review`, `GET/POST /basket/rules`, `GET/POST /markdown/recommendations`, `POST /markdown/{id}/approve`, `POST /phantom/run`, `GET/POST /cycle-counts/{id}/count\|approve` |
| **Recommendations & AI Copilot** | `GET/POST /recommendations`, `POST /recommendations/{id}/review`, `POST /nlq/resolve`, `POST /nlq/ask`, `POST /nlq/chat` |
| **Analytics Data Export** | `GET /analytics/export/{sales\|inventory\|batches\|purchases}` *(server-to-server token)* |

### 2. Internal Python Analytics Microservice (`http://analytics:8001`)

Formal JSON schemas are versioned in [docs/contracts/analytics-endpoints.json](docs/contracts/analytics-endpoints.json).

| Method & Path | Purpose |
| :--- | :--- |
| `GET /health` | Liveness probe (`status`, `version`, `service`) |
| `POST /forecast` & `/forecast/select` | Hold-out backtesting, ANOVA weekday test, model selection & horizon projection |
| `POST /projection` | Days-of-cover stock projection & stock-out risk classification |
| `POST /reorder` | Safety Stock, ROP, Target Stock & 4-stage constraint solver |
| `POST /suppliers/evaluate` | 2-stage eligibility filter + context-aware SAW supplier ranking |
| `POST /overstock/run` | Slow-moving & overstock inventory detection |
| `POST /markdown/run` | Perishable batch surplus estimation & stepped markdown recommendation |
| `POST /phantom/run` | Persistent Z-score phantom inventory candidate screening |
| `POST /anomaly/run` | Modified Z-Score (MAD) + Tukey IQR sales anomaly detection |
| `POST /basket/run` | Association rule mining (`support`, `confidence`, `lift`) |
| `POST /nlq/resolve` | Deterministic NLQ intent classification & slot extraction |

---

## Getting Started

### Option A: Docker Compose (Recommended)

Docker Compose boots the full 4-container stack (Laravel 13 + OPcache, Python 3.12 Analytics Service, MySQL 8.4, and phpMyAdmin), runs migrations, and automatically imports the bundled 5-year synthetic supermarket dataset on first startup.

```bash
# 1. Clone the repository
git clone https://github.com/<your-org>/IntelliShop.git
cd IntelliShop

# 2. (Optional) Configure Gemini API key for live AI Copilot & briefings
cp .env.example .env
# Edit .env and set GEMINI_API_KEY=<your_key>

# 3. Build and start all services
docker compose up --build
```

Once initialized, the services are available on localhost:

| Service | Local URL | Notes |
| :--- | :--- | :--- |
| **IntelliShop Web UI** | `http://localhost:8000` | Multi-role dashboard & POS terminal |
| **REST API (Sanctum)** | `http://localhost:8000/api/intellishop` | JSON API gateway |
| **Analytics Microservice** | `http://localhost:8001/health` | Python 3.12 statistical engine |
| **phpMyAdmin** | `http://localhost:8085` | MySQL 8.4 database inspector |

### Option B: Native Local Setup (No Docker)

**Prerequisites**: PHP `>= 8.4` (`pdo_mysql`/`pdo_sqlite`, `mbstring`, `bcmath`, `intl`, `zip`), Composer 2, Node.js `>= 22`, Python `>= 3.12`.

```bash
# 1. Install PHP & frontend dependencies and build assets
composer install
npm ci && npm run build

# 2. Start the Python analytics microservice (Terminal 1)
python3 analytics-service/api/app.py

# 3. Boot Laravel with SQLite + automatic migrations & dataset import (Terminal 2)
./run.sh
```

### Bundled Synthetic Dataset & Local Credentials

The repository ships a synthetic 5-year retail dataset at `database/datasets/intellishop_dataset_csv.zip` (strictly synthetic—no real customer or transaction records).
- Imported automatically once per database when `APP_ENV=local`.
- To deliberately reset and re-import local data:
  ```bash
  php artisan intellishop:import-local-dataset --refresh
  ```
- All bundled local user accounts use the password: `password`.
- Dataset importing is hard-disabled outside `APP_ENV=local`, and production Docker deployments exclude the dataset archive.

### Key Environment Variables

| Variable | Default (`.env.example`) | Description |
| :--- | :--- | :--- |
| `DB_CONNECTION` / `DB_HOST` | `mysql` / `mysql` | Primary database driver and host (`sqlite` supported via `run.sh`) |
| `ANALYTICS_SERVICE_URL` | `http://analytics:8001` | Internal URL for the Python analytics microservice |
| `ANALYTICS_SERVICE_TOKEN` | *(empty in local)* | Shared Bearer secret authenticating Laravel $\leftrightarrow$ Python requests |
| `SANCTUM_TOKEN_PREFIX` | `ish_` | Prefix applied to generated Sanctum personal access tokens |
| `GEMINI_API_KEY` | *(optional)* | Google Gemini API key; when unset, AI Copilot falls back cleanly to deterministic NLQ |
| `GEMINI_MODEL` | `gemini-4-hydrogen` | Target Gemini model for `v1/interactions` |
| `NLQ_PROVIDER` | `hybrid` | Hybrid Gemini SQL + deterministic whitelisted query registry mode |

---

## Testing, CI/CD & Performance

### Running Automated Test Suites

IntelliShop maintains **208 automated tests** across both runtime tiers:

```bash
# 1. Laravel Feature & Unit Tests (136 tests — RBAC, POS FEFO, Sanctum, NLQ Sandbox, Workflows)
php artisan test

# 2. Python Analytics Service Unit Tests (72 tests — Backtest, ROP, SAW, MAD/IQR, Apriori, Markdown, Phantom)
PYTHONPATH=analytics-service python3 -m unittest discover -s analytics-service/tests -v

# 3. Code Style Verification (Laravel Pint)
./vendor/bin/pint --test

# 4. Production Frontend Build Verification
npm run build
```

### Continuous Integration (`.github/workflows/ci.yml`)

Every push and pull request targeting `dev`, `main`, `feature/**`, or `fix/**` executes an automated Ubuntu runner pipeline provisioning **MySQL 8.0**, **PHP 8.4**, **Node.js 22**, and **Python 3.12** to verify database migrations/seeding, the complete PHPUnit test suite, the Python analytics test suite, and the Vite production bundle.

### Performance Optimization Highlights

- **Composite Index Coverage**: Dedicated multi-column indexes on `sales`, `inventory_transactions`, `sales_anomalies`, `stock_predictions`, and `demand_forecasts` eliminate full table scans on historical ranges.
- **Query Freshness & Briefing Caching**: Dashboard briefings (`MorningBriefingService`) and analytical rollups are cached by role and branch scope to avoid redundant LLM and SQL round trips.
- **PHP OPcache & Worker Concurrency**: Docker runtime enables CLI OPcache (`99-opcache-cli.ini`) and `PHP_CLI_SERVER_WORKERS=8` for concurrent local request throughput.

<details>
<summary><strong>View Measured Page Speedup After Query & Caching Optimization</strong></summary>

<br>

![Page Speedup After Optimization](system-diagram/Page%20Speedup%20After%20Optimization.png)

</details>

---

## Repository Structure & Git Workflow

```text
IntelliShop/
├── analytics-service/        # Python 3.12 stateless analytics HTTP microservice
│   ├── api/                  # Lightweight HTTP router & Bearer auth (app.py)
│   ├── analytics/            # ROP, SAW supplier scoring, markdown, phantom, market basket
│   ├── models/               # Hold-out backtest, ANOVA, regression, Croston, Holt-Winters, MAD/IQR
│   ├── nlq/                  # Deterministic NLQ intent resolver & query registry
│   ├── pipeline/             # Data extraction, cleaning & feature engineering
│   └── tests/                # 72 Python unittest test cases
├── app/
│   ├── Console/Commands/     # Dataset importer, fulfillment calculator, promo dispatcher
│   ├── Http/Controllers/     # Thin Web (Blade) & Api/V1 (Sanctum) controllers
│   ├── Models/               # 33 Eloquent domain models
│   └── Services/             # Shared domain services (Ai/, Nlq/, Pos/, Reports/, Expert Rules)
├── config/
│   └── permissions.php       # Canonical 7-role RBAC & separation-of-duties matrix
├── database/
│   ├── datasets/             # Bundled 5-year synthetic CSV archive (local dev only)
│   ├── migrations/           # Normalized schema + composite performance indexes
│   └── seeders/              # Deterministic dataset & role seeders
├── docs/
│   ├── contracts/            # JSON API contracts, fixtures & DBML schema (schema-v2.dbml)
│   └── staging.md            # Private-network staging deployment checklist
├── resources/                # Blade views, Tailwind CSS v4 styles & Vite JS modules
├── routes/                   # web.php & api.php (/api/intellishop/*)
├── tests/                    # 136 PHPUnit Feature & Unit tests
├── Screenshots/              # Cropped UI showcase screenshots
├── system-diagram/           # Architecture, ER, UML, sequence & benchmark diagrams
├── .github/workflows/ci.yml  # Automated GitHub Actions CI pipeline
├── Dockerfile                # Production PHP 8.4 container definition
├── compose.yaml              # 4-service Docker Compose stack (app, analytics, mysql, pma)
└── run.sh                    # Zero-Docker local launcher (SQLite + dataset import)
```

### Branching & Contribution Strategy

- `main` — stable, release-ready production code.
- `dev` — shared integration branch verified by CI.
- `feature/*` & `fix/*` — short-lived development branches; all changes merge into `dev` via Pull Request with passing CI checks.

---

## Authors

Developed as a **KUET CSE 3200 — System Development Project** (Department of Computer Science and Engineering, Khulna University of Engineering & Technology).

- **Shah Makhdum Sharif**
- **Md. Sadikul Islam Siyam**

---

## License

This project is licensed under the **MIT License**.

```text
MIT License

Copyright (c) 2026 Shah Makhdum Sharif & Md. Sadikul Islam Siyam

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```
