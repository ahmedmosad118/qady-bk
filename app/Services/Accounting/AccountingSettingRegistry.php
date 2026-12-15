<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\Accounting\AccountTypeCode;

/**
 * Single source of truth for active Accounting Settings keys, constraints, and metadata.
 */
class AccountingSettingRegistry
{
    public const SETTING_TYPE = 'accounting';

    /**
     * Obsolete keys removed when moving cash/bank to Payment Methods.
     *
     * @var array<int, string>
     */
    public const OBSOLETE_KEYS = [
        'cash',
        'bank',
    ];

    /**
     * Return active accounting setting definitions keyed by setting key.
     *
     * @return array<string, array{
     *     key: string,
     *     account_type: AccountTypeCode,
     *     required: bool
     * }>
     */
    public static function definitions(): array
    {
        return [
            'accounts_receivable' => [
                'key' => 'accounts_receivable',
                'account_type' => AccountTypeCode::Receivable,
                'required' => false,
            ],
            'accounts_payable' => [
                'key' => 'accounts_payable',
                'account_type' => AccountTypeCode::Payable,
                'required' => false,
            ],
            'default_stock_input_account_id' => [
                'key' => 'default_stock_input_account_id',
                'account_type' => AccountTypeCode::CurrentAssets,
                'required' => false,
            ],
            'additional_expenses_account_id' => [
                'key' => 'additional_expenses_account_id',
                'account_type' => AccountTypeCode::Expenses,
                'required' => false,
            ],
        ];
    }

    /**
     * Return POS-specific accounting setting definitions keyed by setting key.
     *
     * @return array<string, array{
     *     key: string,
     *     account_type: AccountTypeCode,
     *     required: bool
     * }>
     */
    public static function posDefinitions(): array
    {
        return [
            'pos_sales_revenue_account_id' => [
                'key' => 'pos_sales_revenue_account_id',
                'account_type' => AccountTypeCode::Income,
                'required' => false,
            ],
            'pos_cash_shortage_account_id' => [
                'key' => 'pos_cash_shortage_account_id',
                'account_type' => AccountTypeCode::Expenses,
                'required' => false,
            ],
            'pos_cash_overage_account_id' => [
                'key' => 'pos_cash_overage_account_id',
                'account_type' => AccountTypeCode::OtherIncome,
                'required' => false,
            ],
        ];
    }

    /**
     * Return online store & shipping accounting setting definitions keyed by setting key.
     *
     * @return array<string, array{
     *     key: string,
     *     account_type: AccountTypeCode,
     *     required: bool
     * }>
     */
    public static function shippingDefinitions(): array
    {
        return [
            'shipping_receivables_account_id' => [
                'key' => 'shipping_receivables_account_id',
                'account_type' => AccountTypeCode::Receivable,
                'required' => false,
            ],
            'store_sales_revenue_account_id' => [
                'key' => 'store_sales_revenue_account_id',
                'account_type' => AccountTypeCode::Income,
                'required' => false,
            ],
            'shipping_revenue_account_id' => [
                'key' => 'shipping_revenue_account_id',
                'account_type' => AccountTypeCode::Income,
                'required' => false,
            ],
            'shipping_commission_expense_account_id' => [
                'key' => 'shipping_commission_expense_account_id',
                'account_type' => AccountTypeCode::Expenses,
                'required' => false,
            ],
            'store_sales_returns_account_id' => [
                'key' => 'store_sales_returns_account_id',
                'account_type' => AccountTypeCode::Income,
                'required' => false,
            ],
        ];
    }

    /**
     * Return all account-based setting definitions (general + POS + shipping).
     *
     * @return array<string, array{
     *     key: string,
     *     account_type: AccountTypeCode,
     *     required: bool
     * }>
     */
    public static function allAccountDefinitions(): array
    {
        return array_merge(self::definitions(), self::posDefinitions(), self::shippingDefinitions());
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * @return array<int, string>
     */
    public static function posAccountKeys(): array
    {
        return array_keys(self::posDefinitions());
    }

    /**
     * @return array<int, string>
     */
    public static function shippingAccountKeys(): array
    {
        return array_keys(self::shippingDefinitions());
    }

    /**
     * @return array<int, string>
     */
    public static function allAccountKeys(): array
    {
        return array_keys(self::allAccountDefinitions());
    }

    /**
     * @return array<int, string>
     */
    public static function obsoleteKeys(): array
    {
        return self::OBSOLETE_KEYS;
    }

    public static function label(string $key): string
    {
        return (string) __("accounting.settings.keys.{$key}.label");
    }

    public static function description(string $key): string
    {
        return (string) __("accounting.settings.keys.{$key}.description");
    }

    public static function accountTypeLabel(AccountTypeCode $type): string
    {
        return (string) __("accounting.account_type_codes.{$type->value}");
    }
}
