<?php

namespace App\Services\DataExchange;

use Illuminate\Validation\ValidationException;

final class ExportAdapterRegistry
{
    /**
     * @param  iterable<ExportAdapter>  $adapters
     */
    public function __construct(private readonly iterable $adapters) {}

    public function get(string $key): ExportAdapter
    {
        foreach ($this->adapters as $adapter) {
            if ($adapter->key() === $key) {
                return $adapter;
            }
        }

        throw ValidationException::withMessages([
            'resource_key' => 'نوع اطلاعات برای خروجی پشتیبانی نمی‌شود.',
        ]);
    }

    /**
     * @return array<string, array{label:string,permission:string,columns:array<string,string>}>
     */
    public function catalog(): array
    {
        $catalog = [];
        foreach ($this->adapters as $adapter) {
            $catalog[$adapter->key()] = [
                'label' => $adapter->label(),
                'permission' => $adapter->permission(),
                'columns' => $adapter->columns(),
            ];
        }

        $catalog['workspace_bundle'] = [
            'label' => 'گزارش چندشیتی کل Workspace',
            'permission' => 'finance.view',
            'columns' => [],
        ];

        return $catalog;
    }

    /**
     * @return iterable<ExportAdapter>
     */
    public function all(): array
    {
        return is_array($this->adapters) ? array_values($this->adapters) : iterator_to_array($this->adapters);
    }
}
