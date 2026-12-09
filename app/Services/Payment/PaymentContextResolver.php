<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\Accounting\AccountTypeCode;
use App\Enums\Accounting\JournalType;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Journal;
use App\Models\PaymentMethod;
use App\Support\Decimal;
use Illuminate\Validation\ValidationException;

class PaymentContextResolver
{
    public function resolveActiveSupplier(int $contactId): Contact
    {
        if ($contactId <= 0) {
            throw ValidationException::withMessages([
                'contact_id' => [(string) __('payments.errors.supplier_invalid')],
            ]);
        }

        $supplier = Contact::query()
            ->where('is_supplier', true)
            ->where('is_active', true)
            ->find($contactId);

        if (! $supplier) {
            throw ValidationException::withMessages([
                'contact_id' => [(string) __('payments.errors.supplier_invalid')],
            ]);
        }

        return $supplier;
    }

    public function resolveActiveCustomer(int $contactId): Contact
    {
        if ($contactId <= 0) {
            throw ValidationException::withMessages([
                'contact_id' => [(string) __('payments.errors.customer_invalid')],
            ]);
        }

        $customer = Contact::query()
            ->where('is_customer', true)
            ->where('is_active', true)
            ->find($contactId);

        if (! $customer) {
            throw ValidationException::withMessages([
                'contact_id' => [(string) __('payments.errors.customer_invalid')],
            ]);
        }

        return $customer;
    }

    public function resolveActivePaymentMethod(int $paymentMethodId): PaymentMethod
    {
        if ($paymentMethodId <= 0) {
            throw ValidationException::withMessages([
                'payment_method_id' => [(string) __('payments.errors.payment_method_invalid')],
            ]);
        }

        $paymentMethod = PaymentMethod::query()
            ->where('is_active', true)
            ->find($paymentMethodId);

        if (! $paymentMethod || $paymentMethod->account_id === null) {
            throw ValidationException::withMessages([
                'payment_method_id' => [(string) __('payments.errors.payment_method_invalid')],
            ]);
        }

        $account = Account::query()
            ->with('accountType:id,code')
            ->find((int) $paymentMethod->account_id);

        if (! $account || ! $account->is_active || $account->accountType?->code !== AccountTypeCode::BankCash->value) {
            throw ValidationException::withMessages([
                'payment_method_id' => [(string) __('payments.errors.payment_method_account_invalid')],
            ]);
        }

        return $paymentMethod;
    }

    public function resolveActiveTransferDestinationAccount(int $accountId, PaymentMethod $sourceMethod): Account
    {
        if ($accountId <= 0) {
            throw ValidationException::withMessages([
                'account_id' => [(string) __('payments.errors.transfer_account_invalid')],
            ]);
        }

        if ($accountId === (int) $sourceMethod->account_id) {
            throw ValidationException::withMessages([
                'account_id' => [(string) __('payments.errors.transfer_same_account')],
            ]);
        }

        $account = Account::query()
            ->with('accountType:id,code')
            ->find($accountId);

        if (! $account || ! $account->is_active || $account->accountType?->code !== AccountTypeCode::BankCash->value) {
            throw ValidationException::withMessages([
                'account_id' => [(string) __('payments.errors.transfer_account_invalid')],
            ]);
        }

        return $account;
    }

    public function resolveActivePaymentJournal(int $journalId): Journal
    {
        if ($journalId <= 0) {
            throw ValidationException::withMessages([
                'journal_id' => [(string) __('payments.errors.journal_invalid')],
            ]);
        }

        $journal = Journal::query()
            ->where('is_active', true)
            ->whereIn('type', [JournalType::Cash->value, JournalType::Bank->value])
            ->find($journalId);

        if (! $journal) {
            throw ValidationException::withMessages([
                'journal_id' => [(string) __('payments.errors.journal_invalid')],
            ]);
        }

        return $journal;
    }

    public function parsePositiveAmount(mixed $raw, string $field = 'amount', string $errorKey = 'payments.errors.amount_must_be_positive'): string
    {
        $parsed = Decimal::parse($raw);
        if ($parsed === null) {
            throw ValidationException::withMessages([
                $field => [(string) __($errorKey)],
            ]);
        }

        $amount = Decimal::round($parsed, Decimal::MONEY_SCALE);
        $zero = Decimal::fromNumeric(0, Decimal::MONEY_SCALE);

        if (Decimal::comp($amount, $zero, Decimal::MONEY_SCALE) <= 0) {
            throw ValidationException::withMessages([
                $field => [(string) __($errorKey)],
            ]);
        }

        return $amount;
    }

    public function normalizeOptionalText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
