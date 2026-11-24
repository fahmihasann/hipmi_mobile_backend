<?php

namespace App\Http\Requests\Business;

class UpdateBusinessRequest extends StoreBusinessRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'remove_banner' => ['nullable', 'boolean'],
            'remove_document' => ['nullable', 'boolean'],
        ];
    }
}
