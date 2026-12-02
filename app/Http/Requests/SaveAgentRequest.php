<?php

namespace App\Http\Requests;

use App\Enums\AgentDirection;
use App\Enums\CallType;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class SaveAgentRequest extends FormRequest
{
    // On PATCH, validate the saved agent merged with the new input
    public function validationData(): array
    {
        $agent = $this->route('agent');

        return $agent
            ? array_merge(Arr::only($agent->attributesToArray(), $agent->getFillable()), $this->all())
            : $this->all();
    }

    public function rules(): array
    {
        $phone = 'regex:/^\+[1-9]\d{7,14}$/';

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'voice' => ['required', Rule::in(['alloy', 'nova', 'echo', 'shimmer'])],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => ['distinct', Rule::in(['en', 'hi', 'ta', 'bn'])],
            'direction' => ['required', Rule::enum(AgentDirection::class)],
            'call_type' => ['required', Rule::enum(CallType::class)],
            'phone_number' => ['nullable', 'required_if:call_type,sip', $phone,Rule::unique('agents')->ignore($this->route('agent'))],
            'is_active' => ['sometimes', 'boolean'],
            'call_transfer_enabled' => ['sometimes', 'boolean'],
            'transfer_number' => ['nullable', 'required_if_accepted:call_transfer_enabled', $phone,'different:phone_number'],
        ];

        // The organization is set only at creation
        if ($this->isMethod('post')) {
            $rules['organization_id'] = ['required', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function ($validator) {
            $data = $this->validationData();
            $organization = $this->route('agent')?->organization
                ?? Organization::find($this->integer('organization_id'));

            if (filter_var($data['call_transfer_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
                && $organization && ! $organization->call_transfer_enabled) {
                $validator->errors()->add('call_transfer_enabled',
                    'Call transfer is not enabled for this organization.');
            }
        }];
    }
}