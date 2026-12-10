<?php

declare(strict_types=1);

$categories = [
    'Sales & POS' => ['POS Terminal', 'Sales Invoices', 'POS Payments', 'POS Returns', 'POS Shifts'],
    'Contacts' => ['Contacts'],
    'Storefront' => ['Governorates', 'Coupons'],
    'Purchases' => ['Purchase Orders', 'Purchase Invoices', 'Supplier Payments', 'Purchase Settings'],
    'Catalog' => ['Products', 'Product Categories'],
    'Inventory' => ['Warehouses', 'Inventory Documents', 'Warehouse Stocks', 'Stocktaking'],
    'Expenses' => ['Expense Categories', 'General Expenses'],
    'Accounting' => ['Chart of Accounts', 'Journals', 'Fiscal Years', 'Accounting Periods', 'Journal Entries', 'All Payments', 'Accounting Settings'],
    'Administration' => ['Users', 'Roles', 'Activity Log'],
];

$modules = [
    // Sales & POS
    [
        'name' => 'POS Terminal',
        'slug' => 'POS Terminal',
        'model' => 'PosSale',
        'prefix' => 'pos',
        'actions' => [
            'sell',
            'apply_item_discount',
            'apply_invoice_discount',
            'override_price',
            'view_dashboard',
        ],
    ],
    [
        'name' => 'Sales Invoices',
        'slug' => 'Sales Invoices',
        'model' => 'PosSale',
        'prefix' => 'pos_sales',
        'actions' => [
            'view',
        ],
    ],
    [
        'name' => 'POS Payments',
        'slug' => 'POS Payments',
        'model' => 'PaymentSalesPayment',
        'prefix' => 'pos_payments',
        'actions' => [
            'view',
        ],
    ],
    [
        'name' => 'POS Returns',
        'slug' => 'POS Returns',
        'model' => 'PosReturn',
        'prefix' => 'pos_returns',
        'actions' => [
            'view',
            'create',
        ],
    ],
    [
        'name' => 'POS Shifts',
        'slug' => 'POS Shifts',
        'model' => 'PosShift',
        'prefix' => 'pos_shifts',
        'actions' => [
            'view',
            'manage_cash',
        ],
    ],

    // Contacts
    [
        'name' => 'Contacts',
        'slug' => 'Contacts',
        'model' => 'Contact',
        'prefix' => 'contacts',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],

    // Purchases
    [
        'name' => 'Purchase Orders',
        'slug' => 'Purchase Orders',
        'model' => 'PurchaseOrder',
        'prefix' => 'purchase_orders',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'confirm',
            'cancel',
        ],
    ],
    [
        'name' => 'Purchase Invoices',
        'slug' => 'Purchase Invoices',
        'model' => 'PurchaseInvoice',
        'prefix' => 'purchase_invoices',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'cancel',
        ],
    ],
    [
        'name' => 'Supplier Payments',
        'slug' => 'Supplier Payments',
        'model' => 'Payment',
        'prefix' => 'supplier_payments',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'post',
            'cancel',
        ],
    ],
    [
        'name' => 'Purchase Settings',
        'slug' => 'Purchase Settings',
        'model' => 'Setting',
        'prefix' => 'purchase_settings',
        'actions' => [
            'view',
            'update',
        ],
    ],

    // Catalog
    [
        'name' => 'Products',
        'slug' => 'Products',
        'model' => 'Product',
        'prefix' => 'products',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'print_barcodes',
        ],
    ],
    [
        'name' => 'Product Categories',
        'slug' => 'Product Categories',
        'model' => 'ProductCategory',
        'prefix' => 'product_categories',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],

    // Inventory
    [
        'name' => 'Warehouses',
        'slug' => 'Warehouses',
        'model' => 'Warehouse',
        'prefix' => 'warehouses',
        'actions' => [
            'view',
            'update',
        ],
    ],
    [
        'name' => 'Inventory Documents',
        'slug' => 'Inventory Documents',
        'model' => 'InventoryDocument',
        'prefix' => 'inventory_documents',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'submit',
            'approve',
            'reject',
            'cancel',
            'post',
            'reverse',
        ],
    ],
    [
        'name' => 'Warehouse Stocks',
        'slug' => 'Warehouse Stocks',
        'model' => 'WarehouseStock',
        'prefix' => 'warehouse_stocks',
        'actions' => [
            'view',
            'view_movements',
        ],
    ],
    [
        'name' => 'Stocktaking',
        'slug' => 'Stocktaking',
        'model' => 'Stocktake',
        'prefix' => 'stocktakes',
        'actions' => [
            'view',
            'create',
            'start',
            'count',
            'submit',
            'approve',
            'reject',
            'cancel',
            'review_results',
        ],
    ],

    // Expenses
    [
        'name' => 'Expense Categories',
        'slug' => 'Expense Categories',
        'model' => 'ExpenseCategory',
        'prefix' => 'expense_categories',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'General Expenses',
        'slug' => 'General Expenses',
        'model' => 'Expense',
        'prefix' => 'expenses',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],

    // Accounting
    [
        'name' => 'Chart of Accounts',
        'slug' => 'Chart of Accounts',
        'model' => 'ChartOfAccount',
        'prefix' => 'accounting.accounts',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Journals',
        'slug' => 'Journals',
        'model' => 'Journal',
        'prefix' => 'accounting.journals',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Fiscal Years',
        'slug' => 'Fiscal Years',
        'model' => 'FiscalYear',
        'prefix' => 'accounting.fiscal_years',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Accounting Periods',
        'slug' => 'Accounting Periods',
        'model' => 'AccountingPeriod',
        'prefix' => 'accounting.periods',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Journal Entries',
        'slug' => 'Journal Entries',
        'model' => 'JournalEntry',
        'prefix' => 'accounting.journal_entries',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'post',
        ],
    ],
    [
        'name' => 'All Payments',
        'slug' => 'All Payments',
        'model' => 'Payment',
        'prefix' => 'payments',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
            'post',
            'cancel',
        ],
    ],
    [
        'name' => 'Accounting Settings',
        'slug' => 'Accounting Settings',
        'model' => 'Setting',
        'prefix' => 'accounting.settings',
        'actions' => [
            'view',
            'update',
        ],
    ],

    // Administration
    [
        'name' => 'Users',
        'slug' => 'Users',
        'model' => 'User',
        'prefix' => 'users',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Roles',
        'slug' => 'Roles',
        'model' => 'Role',
        'prefix' => 'roles',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Activity Log',
        'slug' => 'Activity Log',
        'model' => 'Activity',
        'prefix' => 'activities',
        'actions' => [
            'view',
            'delete',
            'clear',
        ],
    ],

    // Storefront
    [
        'name' => 'Governorates',
        'slug' => 'Governorates',
        'model' => 'Governorate',
        'prefix' => 'governorates',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
    [
        'name' => 'Coupons',
        'slug' => 'Coupons',
        'model' => 'Coupon',
        'prefix' => 'coupons',
        'actions' => [
            'view',
            'create',
            'update',
            'delete',
        ],
    ],
];

return [
    'categories' => $categories,
    'modules' => $modules,
];
