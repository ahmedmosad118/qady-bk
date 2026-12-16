<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Accounting\AccountTypeCode;
use App\Models\Account;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductCategoryService
{
    /**
     * Get the 2-level taxonomy tree.
     */
    public function getTree(): Collection
    {
        $tree = ProductCategory::query()
            ->whereNull('parent_id')
            ->with([
                'media',
                'stockInputAccount:id,code,name,is_active',
                'incomeAccount:id,code,name,is_active',
                'children' => fn ($q) => $q
                    ->with([
                        'media',
                        'stockInputAccount:id,code,name,is_active',
                        'incomeAccount:id,code,name,is_active',
                    ])
                    ->orderBy('name')
                    ->withCount(['products' => fn ($pq) => $pq->active()]),
            ])
            ->withCount(['products' => fn ($q) => $q->active()])
            ->orderBy('name')
            ->get();

        $tree->each(function (ProductCategory $parent): void {
            $parent->append('image_url');
            $parent->children->each->append('image_url');
        });

        return $tree;
    }

    /**
     * Create a category.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ProductCategory
    {
        return DB::transaction(function () use ($data): ProductCategory {
            [$image, $removeImage] = $this->pullImageInput($data);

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

            $data['show_in_shop'] = (bool) ($data['show_in_shop'] ?? false);

            $category = ProductCategory::create($data);
            $this->applyImage($category, $image, $removeImage);

            if ($stockInputAccount !== null) {
                $category->setRelation('stockInputAccount', $stockInputAccount);
            }
            if ($incomeAccount !== null) {
                $category->setRelation('incomeAccount', $incomeAccount);
            }

            return $category->append('image_url');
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
            [$image, $removeImage] = $this->pullImageInput($data);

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
            $this->applyImage($category, $image, $removeImage);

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

            return ($fresh ?? $category)->append('image_url');
        });
    }

    /**
     * Take the image inputs out of the payload (they are not model attributes).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: UploadedFile|null, 1: bool}
     */
    private function pullImageInput(array &$data): array
    {
        $image = $data['image'] ?? null;
        $removeImage = (bool) ($data['remove_image'] ?? false);
        unset($data['image'], $data['remove_image']);

        return [$image instanceof UploadedFile ? $image : null, $removeImage];
    }

    /**
     * Store a new image (replacing the old one, the collection holds a single file) or remove the current one.
     */
    private function applyImage(ProductCategory $category, ?UploadedFile $image, bool $removeImage): void
    {
        if ($image !== null) {
            $category->addMedia($image)->toMediaCollection(ProductCategory::IMAGE_COLLECTION);

            return;
        }

        if ($removeImage) {
            $category->clearMediaCollection(ProductCategory::IMAGE_COLLECTION);
        }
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

            // Delete model by model (not a mass delete) so media-library removes each category's
            // image files and the activity log records every deletion.
            $categories = ProductCategory::query()->with('media')->whereIn('id', $ids)->get();
            $categories->each->delete();

            return $categories->count();
        });
    }
}
