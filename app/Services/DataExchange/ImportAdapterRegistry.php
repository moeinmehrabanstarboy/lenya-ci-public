<?php

namespace App\Services\DataExchange;

use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

final class ImportAdapterRegistry
{
    /**
     * @param  iterable<ImportAdapter>  $adapters
     */
    public function __construct(private readonly iterable $adapters) {}

    public function get(string $key): ImportAdapter
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->key() === $key) {
                return $adapter;
            }
        }

        throw ValidationException::withMessages([
            'resource_key' => 'نوع اطلاعات برای ورود پشتیبانی نمی‌شود.',
        ]);
    }

    /**
     * @return array<string, array{label:string,fields:array<string,string>,required:array<int,string>}>
     */
    public function catalog(): array
    {
        $catalog = [];
        foreach ($this->adapters as $adapter) {
            $catalog[$adapter->key()] = [
                'label' => match ($adapter->key()) {
                    'parties' => 'مشتریان و تأمین‌کنندگان',
                    'products' => 'کالاها و خدمات',
                    'loyalty_members' => 'اعضای باشگاه مشتریان',
                    default => $adapter->key(),
                },
                'fields' => $adapter->fields(),
                'required' => $adapter->requiredFields(),
            ];
        }

        return $catalog;
    }
}
