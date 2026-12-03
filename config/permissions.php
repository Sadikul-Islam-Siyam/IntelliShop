<?php

/**
 * IntelliShop — Role & Permission Matrix Configuration
 *
 * Defines the canonical system roles, module permissions, and default access matrix.
 */

use App\Models\Role;

return [

    /*
    |--------------------------------------------------------------------------
    | The 7 Canonical System Roles
    |--------------------------------------------------------------------------
    |
    | IntelliShop defines exactly 7 canonical roles. The roles table in the DB
    | stores only role names and descriptions (Schema v2, Appendix D).
    |
    */
    'canonical_roles' => [
        Role::ADMIN => [
            'slug' => 'admin',
            'description' => 'System-wide administrative control across all branches and modules.',
        ],
        Role::BRANCH_MANAGER => [
            'slug' => 'branch_manager',
            'description' => 'Manages branch operations, branch inventory, stock transfers, sales, and branch-level analytics.',
        ],
        Role::INVENTORY_MANAGER => [
            'slug' => 'inventory_manager',
            'description' => 'Oversees product catalog, stock adjustments, goods receiving, and low-stock alerts.',
        ],
        Role::CASHIER => [
            'slug' => 'cashier',
            'description' => 'Operates the Point of Sale terminal, processes customer sales, and prints receipts.',
        ],
        Role::SALES_EMPLOYEE => [
            'slug' => 'sales_employee',
            'description' => 'Manages customer relationships, customer segments, loyalty points, and promotional campaigns.',
        ],
        Role::PURCHASE_MANAGER => [
            'slug' => 'purchase_manager',
            'description' => 'Manages suppliers, procurement terms, purchase orders, and supplier evaluation rankings.',
        ],
        Role::SYSTEM_ANALYST => [
            'slug' => 'system_analyst',
            'description' => 'Monitors analytics data pipelines, demand forecasting backtests, anomaly detection, and business queries.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Granular Permission Definitions Grouped by Module
    |--------------------------------------------------------------------------
    */
    'permission_groups' => [
        'Authentication & RBAC' => [
            'auth.login' => 'Log into the system',
            'roles.view' => 'View system roles & permissions',
            'roles.manage' => 'Manage roles & permissions schema',
            'users.view' => 'View user accounts',
            'users.manage' => 'Register and manage user accounts',
            'audit_logs.view' => 'Access system audit logs',
        ],
        'Branch Management' => [
            'branches.view' => 'View branch profiles',
            'branches.manage' => 'Create, edit and manage branches',
        ],
        'Product & Catalog' => [
            'units.manage' => 'Manage unit definitions',
            'categories.manage' => 'Manage category taxonomy',
            'brands.manage' => 'Manage brand records',
            'products.view' => 'Browse product catalog',
            'products.manage' => 'Create and modify products (SKU, price, stock levels)',
            'products.images' => 'Upload and update product images',
        ],
        'Supplier Management' => [
            'suppliers.view' => 'View supplier listings and profiles',
            'suppliers.manage' => 'Create and edit suppliers',
            'supplier_terms.manage' => 'Manage product-supplier terms (price, MOQ, lead time)',
        ],
        'Inventory Management' => [
            'inventory.view' => 'Check branch inventory balances',
            'inventory.adjust' => 'Make inventory adjustments',
            'inventory.transactions.view' => 'Inspect immutable inventory transaction log',
            'stock_transfers.request' => 'Request stock transfer between branches',
            'stock_transfers.approve' => 'Approve stock transfers between branches',
            'inventory.alerts.view' => 'Receive low-stock & reorder-point alerts',
        ],
        'POS & Sales' => [
            'pos.access' => 'Access Barcode POS terminal',
            'pos.scan' => 'Scan barcodes and lookup products',
            'pos.cart' => 'Build sales cart',
            'pos.discounts' => 'Apply active promotional discounts',
            'pos.checkout' => 'Process customer payments',
            'pos.invoices' => 'Generate and print sale invoices',
            'sales.view' => 'Review historical sales receipts',
        ],
        'Purchase & Receiving' => [
            'purchase_orders.view' => 'View purchase orders',
            'purchase_orders.create' => 'Create new purchase orders and add line items',
            'purchase_orders.approve' => 'Approve purchase orders',
            'goods.receiving' => 'Receive incoming goods with batch and expiry tracking',
        ],
        'Customer Management' => [
            'customers.view' => 'View customer records',
            'customers.manage' => 'Create and edit customer profiles & segments',
            'customers.loyalty' => 'Track and manage customer loyalty points',
            'customers.promotions' => 'Trigger targeted customer promotion emails',
        ],
        'Reports & Dashboards' => [
            'dashboard.view' => 'Access role-specific dashboard',
            'reports.sales' => 'Generate sales analytical reports',
            'reports.inventory' => 'Generate inventory movement and valuation reports',
            'reports.charts' => 'Access Chart.js analytical visualizations',
        ],
        'AI / ML & Decision Support' => [
            'ml.data_export' => 'Export operational data to analytics service',
            'ml.forecast.view' => 'View demand forecast projections',
            'ml.stock_risk.view' => 'View stock-out risk predictions',
            'ml.reorder.calculate' => 'Calculate optimized reorder quantities',
            'ml.supplier_eval.view' => 'Access SAW supplier rankings',
            'ml.slow_moving.view' => 'Review overstock and slow-moving items',
            'ml.anomaly.view' => 'View detected sales anomalies',
            'ml.anomaly.review' => 'Acknowledge, explain, or dismiss sales anomalies',
            'ml.market_basket.view' => 'Inspect market basket association rules',
            'ml.recommendations.view' => 'View prioritized AI recommendations',
            'ml.recommendations.review' => 'Approve, modify or reject AI recommendations',
            'nlq.query' => 'Execute natural-language business queries',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Role to Permission Mappings (M11 & Section 2.3)
    |--------------------------------------------------------------------------
    */
    'roles' => [
        Role::SUPER_ADMIN => [
            'auth.login',
            'roles.view',
            'roles.manage',
            'users.view',
            'users.manage',
            'audit_logs.view',
            'branches.view',
            'branches.manage',
            'branches.manage',
            'units.manage',
            'categories.manage',
            'brands.manage',
            'products.view',
            'products.manage',
            'products.images',
            'suppliers.view',
            'suppliers.manage',
            'supplier_terms.manage',
            'inventory.view',
            'inventory.adjust',
            'inventory.transactions.view',
            'stock_transfers.request',
            'stock_transfers.approve',
            'inventory.alerts.view',
            'pos.access',
            'pos.scan',
            'pos.cart',
            'pos.discounts',
            'pos.checkout',
            'pos.invoices',
            'sales.view',
            'purchase_orders.view',
            'purchase_orders.create',
            'purchase_orders.approve',
            'goods.receiving',
            'customers.view',
            'customers.manage',
            'customers.loyalty',
            'customers.promotions',
            'dashboard.view',
            'reports.sales',
            'reports.inventory',
            'reports.charts',
            'ml.data_export',
            'ml.forecast.view',
            'ml.stock_risk.view',
            'ml.reorder.calculate',
            'ml.supplier_eval.view',
            'ml.slow_moving.view',
            'ml.anomaly.view',
            'ml.anomaly.review',
            'ml.market_basket.view',
            'ml.recommendations.view',
            'ml.recommendations.review',
            'nlq.query',
        ],

        Role::BRANCH_MANAGER => [
            'auth.login',
            'dashboard.view',
            'branches.view',
            'suppliers.view',
            'customers.manage',
            'products.view',
            'inventory.view',
            'inventory.transactions.view',
            'stock_transfers.request',
            'stock_transfers.approve',
            'inventory.alerts.view',
            'pos.invoices',
            'sales.view',
            'purchase_orders.view',
            'customers.view',
            'reports.sales',
            'reports.inventory',
            'reports.charts',
            'ml.forecast.view',
            'ml.stock_risk.view',
            'ml.slow_moving.view',
            'ml.anomaly.view',
            'ml.anomaly.review',
            'ml.recommendations.view',
            'nlq.query',
        ],

        Role::INVENTORY_MANAGER => [
            'auth.login',
            'dashboard.view',
            'suppliers.view',
            'units.manage',
            'categories.manage',
            'brands.manage',
            'products.view',
            'products.manage',
            'products.images',
            'inventory.view',
            'inventory.adjust',
            'inventory.transactions.view',
            'stock_transfers.request',
            'inventory.alerts.view',
            'goods.receiving',
            'reports.inventory',
            'ml.forecast.view',
            'ml.stock_risk.view',
            'ml.slow_moving.view',
        ],

        Role::CASHIER => [
            'auth.login',
            'dashboard.view',
            'pos.access',
            'pos.scan',
            'pos.cart',
            'pos.discounts',
            'pos.checkout',
            'pos.invoices',
            'products.view',
            'inventory.view',
            'customers.view',
            'ml.market_basket.view',
        ],

        Role::SALES_EMPLOYEE => [
            'auth.login',
            'dashboard.view',
            'customers.view',
            'customers.manage',
            'customers.loyalty',
            'customers.promotions',
            'products.view',
            'sales.view',
            'pos.invoices',
            'reports.sales',
            'ml.market_basket.view',
        ],

        Role::PURCHASE_MANAGER => [
            'auth.login',
            'dashboard.view',
            'suppliers.view',
            'suppliers.manage',
            'supplier_terms.manage',
            'purchase_orders.view',
            'purchase_orders.create',
            'purchase_orders.approve',
            'products.view',
            'inventory.view',
            'ml.supplier_eval.view',
            'ml.reorder.calculate',
            'ml.recommendations.view',
            'ml.recommendations.review',
        ],

        Role::SYSTEM_ANALYST => [
            'auth.login',
            'dashboard.view',
            'suppliers.view',
            'reports.sales',
            'reports.inventory',
            'reports.charts',
            'ml.data_export',
            'ml.forecast.view',
            'ml.stock_risk.view',
            'ml.supplier_eval.view',
            'ml.slow_moving.view',
            'ml.anomaly.view',
            'ml.market_basket.view',
            'nlq.query',
            'audit_logs.view',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Section 2.3 Roles and Default Access Matrix (Proposed)
    |--------------------------------------------------------------------------
    |
    | Values: 'full' (●) or 'limited' (○), or specific action like 'receive', 'request', 'approve'.
    |
    */
    'access_matrix' => [
        'users_roles_settings' => [
            Role::SUPER_ADMIN => 'full',
        ],
        'branches' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'limited',
        ],
        'catalog' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'limited',
            Role::INVENTORY_MANAGER => 'full',
            Role::CASHIER => 'limited',
            Role::SALES_EMPLOYEE => 'limited',
            Role::PURCHASE_MANAGER => 'limited',
            Role::SYSTEM_ANALYST => 'limited',
        ],
        'suppliers_terms' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'limited',
            Role::INVENTORY_MANAGER => 'limited',
            Role::PURCHASE_MANAGER => 'full',
            Role::SYSTEM_ANALYST => 'limited',
        ],
        'inventory' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::INVENTORY_MANAGER => 'full',
            Role::CASHIER => 'limited',
            Role::SALES_EMPLOYEE => 'limited',
            Role::PURCHASE_MANAGER => 'limited',
        ],
        'stock_transfers' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::INVENTORY_MANAGER => 'request',
        ],
        'pos' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::CASHIER => 'full',
            Role::SALES_EMPLOYEE => 'full',
        ],
        'discounts_markdown_under_threshold' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
        ],
        'markdown_approval_above_threshold' => [
            Role::SUPER_ADMIN => 'full',
        ],
        'purchases_receiving' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'limited',
            Role::INVENTORY_MANAGER => 'receive',
            Role::PURCHASE_MANAGER => 'full',
            Role::SYSTEM_ANALYST => 'limited',
        ],
        'customers_promotions' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::CASHIER => 'limited',
            Role::SALES_EMPLOYEE => 'full',
        ],
        'reports_dashboards' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::INVENTORY_MANAGER => 'limited',
            Role::CASHIER => 'limited',
            Role::SALES_EMPLOYEE => 'limited',
            Role::PURCHASE_MANAGER => 'limited',
            Role::SYSTEM_ANALYST => 'full',
        ],
        'ai_recommendations' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::INVENTORY_MANAGER => 'limited',
            Role::PURCHASE_MANAGER => 'reorder',
            Role::SYSTEM_ANALYST => 'view',
        ],
        'cycle_count' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'approve',
            Role::INVENTORY_MANAGER => 'perform',
        ],
        'analytics_jobs' => [
            Role::SUPER_ADMIN => 'full',
            Role::SYSTEM_ANALYST => 'full',
        ],
        'natural_language_queries' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'full',
            Role::INVENTORY_MANAGER => 'limited',
            Role::SALES_EMPLOYEE => 'limited',
            Role::SYSTEM_ANALYST => 'full',
        ],
        'audit_log' => [
            Role::SUPER_ADMIN => 'full',
            Role::BRANCH_MANAGER => 'limited',
            Role::SYSTEM_ANALYST => 'limited',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Role-Based Dashboard Redirect Map
    |--------------------------------------------------------------------------
    | Maps each canonical role to its dedicated dashboard URL path.
    */
    'role_redirect_map' => [
        Role::ADMIN => '/dashboard/admin',
        Role::BRANCH_MANAGER => '/dashboard/branch-manager',
        Role::INVENTORY_MANAGER => '/dashboard/inventory-manager',
        Role::CASHIER => '/dashboard/cashier',
        Role::SALES_EMPLOYEE => '/dashboard/sales-employee',
        Role::PURCHASE_MANAGER => '/dashboard/purchase-manager',
        Role::SYSTEM_ANALYST => '/dashboard/system-analyst',
    ],

    /*
    |--------------------------------------------------------------------------
    | Role Dashboard Workspace Metadata
    |--------------------------------------------------------------------------
    | Workspace titles, badges, descriptions, and primary navigation modules.
    */
    'role_dashboards' => [
        'admin' => [
            'role_name' => Role::ADMIN,
            'title' => 'Administrator Workspace',
            'badge' => 'Full System Control',
            'description' => 'System-wide administrative control across all branches, configurations, and user privileges.',
            'modules' => [
                ['name' => 'Customers & Segments', 'description' => 'Manage customer profiles, loyalty points, and purchase history.', 'route' => '/customers', 'icon' => 'users'],
                ['name' => 'Branch Network', 'description' => 'Oversee all supermarket branches and managers.', 'route' => '/branches', 'icon' => 'branches'],
                ['name' => 'Suppliers', 'description' => 'Manage supplier profiles, contact credentials, product terms, and performance evaluations.', 'route' => '/suppliers', 'icon' => 'suppliers'],
                ['name' => 'Demand Forecasting', 'description' => 'Statistical demand forecasting pipeline, backtest metrics, and intervals.', 'route' => '/forecasting', 'icon' => 'forecast'],
                ['name' => 'Stock-Out Risk', 'description' => 'Timeline days-of-cover projections and supplier risk classifications.', 'route' => '/stock-risk', 'icon' => 'risk'],
                ['name' => 'Dynamic Replenishment', 'description' => 'Automated Safety Stock (SS), Reorder Point (ROP), and constraint-aware purchase advice.', 'route' => '/reorders', 'icon' => 'reorder'],
                ['name' => 'Sales & Inventory Reports', 'description' => 'Date-range and branch financial reports with Chart.js visualizations.', 'route' => '/reports', 'icon' => 'reports'],
                ['name' => 'AI Recommendations', 'description' => 'Forward-chaining IF-THEN expert rules and weighted priority queue.', 'route' => '/recommendations', 'icon' => 'recommendations'],
                ['name' => 'Anomaly Detection', 'description' => 'Modified Z-Score & IQR sales anomaly screening and review workflow.', 'route' => '/anomalies', 'icon' => 'anomaly'],
                ['name' => 'Market Basket & Cross-Sell', 'description' => 'Association rule mining (Support, Confidence, Lift) and POS cross-sell display.', 'route' => '/market-basket', 'icon' => 'affinity'],
                ['name' => 'Natural-Language Queries', 'description' => 'Ask plain-English business questions resolved to whitelisted intents.', 'route' => '/nlq', 'icon' => 'nlq'],
                ['name' => 'System Audit Logs', 'description' => 'Inspect immutable event and security audit trails.', 'route' => '/audit-logs', 'icon' => 'audit'],
                ['name' => 'System Settings', 'description' => 'Configure algorithms, thresholds, and business rules.', 'route' => '/settings', 'icon' => 'settings'],
            ],
        ],
        'super-admin' => [
            'role_name' => Role::ADMIN,
            'title' => 'Administrator Workspace',
            'badge' => 'Full System Control',
            'description' => 'System-wide administrative control across all branches, configurations, and user privileges.',
            'modules' => [
                ['name' => 'Customers & Segments', 'description' => 'Manage customer profiles, loyalty points, and purchase history.', 'route' => '/customers', 'icon' => 'users'],
                ['name' => 'Branch Network', 'description' => 'Oversee all supermarket branches and managers.', 'route' => '/branches', 'icon' => 'branches'],
                ['name' => 'Suppliers', 'description' => 'Manage supplier profiles, contact credentials, product terms, and performance evaluations.', 'route' => '/suppliers', 'icon' => 'suppliers'],
                ['name' => 'Demand Forecasting', 'description' => 'Statistical demand forecasting pipeline, backtest metrics, and intervals.', 'route' => '/forecasting', 'icon' => 'forecast'],
                ['name' => 'Stock-Out Risk', 'description' => 'Timeline days-of-cover projections and supplier risk classifications.', 'route' => '/stock-risk', 'icon' => 'risk'],
                ['name' => 'Dynamic Replenishment', 'description' => 'Automated Safety Stock (SS), Reorder Point (ROP), and constraint-aware purchase advice.', 'route' => '/reorders', 'icon' => 'reorder'],
                ['name' => 'Sales & Inventory Reports', 'description' => 'Date-range and branch financial reports with Chart.js visualizations.', 'route' => '/reports', 'icon' => 'reports'],
                ['name' => 'AI Recommendations', 'description' => 'Forward-chaining IF-THEN expert rules and weighted priority queue.', 'route' => '/recommendations', 'icon' => 'recommendations'],
                ['name' => 'Anomaly Detection', 'description' => 'Modified Z-Score & IQR sales anomaly screening and review workflow.', 'route' => '/anomalies', 'icon' => 'anomaly'],
                ['name' => 'Market Basket & Cross-Sell', 'description' => 'Association rule mining (Support, Confidence, Lift) and POS cross-sell display.', 'route' => '/market-basket', 'icon' => 'affinity'],
                ['name' => 'Natural-Language Queries', 'description' => 'Ask plain-English business questions resolved to whitelisted intents.', 'route' => '/nlq', 'icon' => 'nlq'],
                ['name' => 'System Audit Logs', 'description' => 'Inspect immutable event and security audit trails.', 'route' => '/audit-logs', 'icon' => 'audit'],
                ['name' => 'System Settings', 'description' => 'Configure algorithms, thresholds, and business rules.', 'route' => '/settings', 'icon' => 'settings'],
            ],
        ],
        'branch-manager' => [
            'role_name' => Role::BRANCH_MANAGER,
            'title' => 'Branch Operations Portal',
            'badge' => 'Branch Operations',
            'description' => 'Branch-scoped oversight of daily sales, local inventory, staff performance, and stock transfers.',
            'modules' => [
                ['name' => 'POS Terminal', 'description' => 'Process branch checkout sales with live stock deduction.', 'route' => '/pos', 'icon' => 'pos'],
                ['name' => 'Purchase Orders', 'description' => 'Create, review, and track branch purchase orders.', 'route' => '/purchase-orders', 'icon' => 'orders'],
                ['name' => 'Goods Receiving', 'description' => 'Receive incoming supplier shipments into branch inventory.', 'route' => '/receiving', 'icon' => 'receiving'],
                ['name' => 'Cycle Counts', 'description' => 'Reconcile physical shelf counts and phantom inventory alerts.', 'route' => '/cycle-counts', 'icon' => 'inventory'],
                ['name' => 'Suppliers', 'description' => 'View supplier directory, catalogs, and contact details.', 'route' => '/suppliers', 'icon' => 'suppliers'],
                ['name' => 'Demand Forecasting', 'description' => 'Inspect statistical product-branch demand forecasts.', 'route' => '/forecasting', 'icon' => 'forecast'],
                ['name' => 'Stock-Out Risk', 'description' => 'Timeline days-of-cover projections and risk tiers.', 'route' => '/stock-risk', 'icon' => 'risk'],
                ['name' => 'Dynamic Replenishment', 'description' => 'Automated Safety Stock, ROP, and PO approval advice.', 'route' => '/reorders', 'icon' => 'reorder'],
                ['name' => 'Reports & Charts', 'description' => 'Track branch revenue, transactions, and inventory valuation.', 'route' => '/reports', 'icon' => 'reports'],
                ['name' => 'AI Copilot', 'description' => 'Ask natural-language questions over live branch data.', 'route' => '/nlq', 'icon' => 'nlq'],
            ],
        ],
        'inventory-manager' => [
            'role_name' => Role::INVENTORY_MANAGER,
            'title' => 'Inventory & Warehouse Center',
            'badge' => 'Warehouse & Catalog',
            'description' => 'Manage product definitions, stock adjustments, batch receipts, and inventory alerts.',
            'modules' => [
                ['name' => 'Goods Receiving', 'description' => 'Receive supplier purchase orders into batch inventory.', 'route' => '/receiving', 'icon' => 'receiving'],
                ['name' => 'Cycle Counts', 'description' => 'Record physical shelf counts and resolve stock variances.', 'route' => '/cycle-counts', 'icon' => 'stock'],
                ['name' => 'Stock-Out Risk', 'description' => 'Timeline days-of-cover projections and risk tiers.', 'route' => '/stock-risk', 'icon' => 'risk'],
                ['name' => 'Overstock Alerts', 'description' => 'Monitor slow-moving and surplus branch inventory.', 'route' => '/overstock', 'icon' => 'alerts'],
                ['name' => 'Demand Forecasting', 'description' => 'Inspect upcoming product demand projections.', 'route' => '/forecasting', 'icon' => 'forecast'],
                ['name' => 'Dynamic Replenishment', 'description' => 'Review Safety Stock, ROP, and reorder recommendations.', 'route' => '/reorders', 'icon' => 'reorder'],
                ['name' => 'Suppliers', 'description' => 'View supplier directory and product terms.', 'route' => '/suppliers', 'icon' => 'suppliers'],
                ['name' => 'Reports & Charts', 'description' => 'Review inventory valuation and stock health reports.', 'route' => '/reports', 'icon' => 'reports'],
            ],
        ],
        'cashier' => [
            'role_name' => Role::CASHIER,
            'title' => 'Point of Sale Terminal',
            'badge' => 'POS Checkout',
            'description' => 'High-speed barcode scanning, cart processing, discount application, and receipt printing.',
            'modules' => [
                ['name' => 'POS Terminal', 'description' => 'Launch active barcode checkout interface.', 'route' => '/pos', 'icon' => 'pos'],
                ['name' => 'Customers', 'description' => 'Look up customer profiles and loyalty balances.', 'route' => '/customers', 'icon' => 'customers'],
                ['name' => 'Sales History', 'description' => 'Review completed customer invoices and line items.', 'route' => '/history', 'icon' => 'invoices'],
                ['name' => 'Market Basket', 'description' => 'View frequently bought together cross-sell pairs.', 'route' => '/market-basket', 'icon' => 'affinity'],
            ],
        ],
        'sales-employee' => [
            'role_name' => Role::SALES_EMPLOYEE,
            'title' => 'Sales & Customer Hub',
            'badge' => 'Customer Relations',
            'description' => 'Customer profiles, segment analytics, loyalty points management, and promotions.',
            'modules' => [
                ['name' => 'POS Terminal', 'description' => 'Process walk-in and customer checkout sales.', 'route' => '/pos', 'icon' => 'pos'],
                ['name' => 'Customer Directory', 'description' => 'Search and manage registered customer accounts.', 'route' => '/customers', 'icon' => 'customers'],
                ['name' => 'Promotions', 'description' => 'Create and dispatch targeted customer campaigns.', 'route' => '/promotions', 'icon' => 'promotions'],
                ['name' => 'Sales History', 'description' => 'Review customer transaction history and items.', 'route' => '/history', 'icon' => 'history'],
                ['name' => 'Market Basket', 'description' => 'Inspect cross-sell product affinity rules.', 'route' => '/market-basket', 'icon' => 'affinity'],
                ['name' => 'Reports & Charts', 'description' => 'Analyze branch sales trends and revenue.', 'route' => '/reports', 'icon' => 'reports'],
            ],
        ],
        'purchase-manager' => [
            'role_name' => Role::PURCHASE_MANAGER,
            'title' => 'Procurement & Supplier Center',
            'badge' => 'Procurement',
            'description' => 'Supplier relationship management, purchasing orders, replenishment quotes, and vendor performance.',
            'modules' => [
                ['name' => 'Suppliers', 'description' => 'Manage supplier profiles and product terms.', 'route' => '/suppliers', 'icon' => 'suppliers'],
                ['name' => 'Supplier Ranking', 'description' => 'Compare vendors using context-aware SAW scoring.', 'route' => '/suppliers/evaluate', 'icon' => 'terms'],
                ['name' => 'Purchase Orders', 'description' => 'Create, approve, and track purchase orders.', 'route' => '/purchase-orders', 'icon' => 'orders'],
                ['name' => 'Dynamic Replenishment', 'description' => 'Review and approve automated replenishment advice.', 'route' => '/reorders', 'icon' => 'reorder'],
                ['name' => 'Stock-Out Risk', 'description' => 'Monitor urgent low-stock SKUs across branches.', 'route' => '/stock-risk', 'icon' => 'risk'],
                ['name' => 'Demand Forecasting', 'description' => 'Check upcoming demand before placing orders.', 'route' => '/forecasting', 'icon' => 'forecast'],
            ],
        ],
        'system-analyst' => [
            'role_name' => Role::SYSTEM_ANALYST,
            'title' => 'Analytics & Decision Intelligence Hub',
            'badge' => 'AI & Decision Support',
            'description' => 'Predictive demand forecasting, sales anomaly detection, market basket affinity, and natural-language queries.',
            'modules' => [
                ['name' => 'Suppliers', 'description' => 'Inspect supplier directory, fulfillment rates, and multi-criteria evaluations.', 'route' => '/suppliers', 'icon' => 'suppliers'],
                ['name' => 'Demand Forecasting', 'description' => 'Inspect statistical equation sales forecast projections and backtests.', 'route' => '/forecasting', 'icon' => 'forecast'],
                ['name' => 'Stock-Out Risk', 'description' => 'Timeline days-of-cover projections and supplier risk classifications.', 'route' => '/stock-risk', 'icon' => 'risk'],
                ['name' => 'Dynamic Replenishment', 'description' => 'Automated Safety Stock (SS), Reorder Point (ROP), and constraint-aware purchase advice.', 'route' => '/reorders', 'icon' => 'reorder'],
                ['name' => 'Anomaly Detection', 'description' => 'Review outlier sales and unusual spikes in demand.', 'route' => '/anomalies', 'icon' => 'anomaly'],
                ['name' => 'Market Basket Affinity', 'description' => 'Analyze item association rules and cross-sell pairs.', 'route' => '/market-basket', 'icon' => 'affinity'],
                ['name' => 'Natural Language Query', 'description' => 'Execute natural language business queries.', 'route' => '/nlq', 'icon' => 'nlq'],
            ],
        ],
    ],
];
