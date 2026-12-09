<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Accounting\AccountTypeCode;
use App\Models\Account;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductCategoryService
{
    /**
     * Get the 2-level taxonomy tree.
     */
    public function getTree(): Collection
    {
        return ProductCategory::query()
            ->whereNull('parent_id')
            ->with([
                'stockInputAccount:id,code,name,is_active',
                'incomeAccount:id,code,name,is_active',
                'children' => fn ($q) => $q
                    ->with([
                        'stockInputAccount:id,code,name,is_active',
                        'incomeAccount:id,code,name,is_active',
                    ])
                    ->orderBy('name')
                    ->withCount(['products' => fn ($pq) => $pq->active()]),
            ])
            ->withCount(['products' => fn ($q) => $q->active()])
            ->orderBy('name')
            ->get();
    }

    /**
     * Create a category.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ProductCategory
    {
        return DB::transaction(function () use ($data): ProductCategory {
            $stockInputAccount = $this->resolveAccount(
                $data['stock_input_account_id'] ?? null,
                AccountTypeCode::CurrentAssets,
                'stock_input_account_id',
                'stock_input_account'
            );
            $incomeAccount = $this->resolveAccount(
                $data['income_account_id'] ?? null,
                AccountTypeCode::Income,
                'income_account_id',
                'income_account'
            );

            $category = ProductCategory::create($data);

            if ($stockInputAccount !== null) {
                $category->setRelation('stockInputAccount', $stockInputAccount);
            }
            if ($incomeAccount !== null) {
                $category->setRelation('incomeAccount', $incomeAccount);
            }

            return $category;
        });
    }

    /**
     * Update a category.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ProductCategory $category, array $data): ProductCategory
    {
        return DB::transaction(function () use ($category, $data): ProductCategory {
            $stockInputAccount = array_key_exists('stock_input_account_id', $data)
                ? $this->resolveAccount(
                    $data['stock_input_account_id'],
                    AccountTypeCode::CurrentAssets,
                    'stock_input_account_id',
                    'stock_input_account'
                )
                : null;

            $incomeAccount = array_key_exists('income_account_id', $data)
                ? $this->resolveAccount(
                    $data['income_account_id'],
                    AccountTypeCode::Income,
                    'income_account_id',
                    'income_account'
                )
                : null;

            $category->update($data);

            $fresh = $category->fresh();
            if ($fresh) {
                $toLoad = [];

                if ($stockInputAccount !== null) {
                    $fresh->setRelation('stockInputAccount', $stockInputAccount);
                } elseif ($fresh->stock_input_account_id !== null) {
                    $toLoad[] = 'stockInputAccount:id,code,name,is_active';
                }

                if ($incomeAccount !== null) {
                    $fresh->setRelation('incomeAccount', $incomeAccount);
                } elseif ($fresh->income_account_id !== null) {
                    $toLoad[] = 'incomeAccount:id,code,name,is_active';
                }

                if ($toLoad !== []) {
                    $fresh->load($toLoad);
                }
            }

            return $fresh ?? $category;
        });
    }

    /**
     * Ensure the given account exists, is active, and matches the expected account type.
     */
    private function resolveAccount(
        mixed $accountId,
        AccountTypeCode $expectedType,
        string $field,
        string $translationPrefix
    ): ?Account {
        if ($accountId === null || $accountId === '') {
            return null;
        }

        $account = Account::query()
            ->with('accountType:id,code')
            ->lockForUpdate()
            ->find((int) $accountId);

        if (! $account) {
            throw ValidationException::withMessages([
                $field => [(string) __("products.{$translationPrefix}_not_found")],
            ]);
        }

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                $field => [(string) __("products.{$translationPrefix}_inactive")],
            ]);
        }

        if ($account->accountType?->code !== $expectedType->value) {
            throw ValidationException::withMessages([
                $field => [(string) __("products.{$translationPrefix}_invalid_type")],
            ]);
        }

        return $account;
    }

    /**
     * Delete categories by IDs, refusing any category that still has subcategories.
     *
     * @param  array<int>  $ids
     */
    public function delete(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $withChildren = ProductCategory::whereIn('id', $ids)->whereHas('children')->exists();

            if ($withChildren) {
                throw ValidationException::withMessages([
                    'category' => [__('products.delete_has_children')],
                ]);
            }

            return ProductCategory::whereIn('id', $ids)->delete();
        });
    }
}
