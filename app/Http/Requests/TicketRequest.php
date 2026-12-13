<?php

namespace App\Http\Requests;

use App\Traits\ResponseTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketRequest extends FormRequest
{
    use ResponseTrait;
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'id' => 'nullable|integer',
            'title' => 'required|string|max:150',
            'details' => 'required|string|max:5000',
            'topic_id' => ['nullable', 'integer', Rule::exists('ticket_topics', 'id')->where(function ($q) {
                $q->where('owner_user_id', getOwnerUserId())->whereNull('deleted_at');
            })],
            'priority' => 'nullable|integer|in:1,2,3,4',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,pdf,doc,docx,xls,xlsx',
        ];
    }

    public function messages()
    {
        return [
            'title.required' => __('Give your ticket a short title.'),
            'details.required' => __('Describe the problem or question.'),
            'topic_id.exists' => __('Pick a topic from the list.'),
            'attachments.max' => __('You can attach up to 5 files.'),
            'attachments.*.max' => __('Each file must be 10 MB or smaller.'),
            'attachments.*.mimes' => __('Attach photos, PDFs or Office files only.'),
        ];
    }

    public function failedValidation(Validator $validator)
    {
        if ($this->header('accept') == "application/json") {
            $error = '';
            if ($validator->fails()) {
                $error = $validator->errors()->first();
            }
            return $this->validationErrorApi($validator, $error);
        } else {
            throw (new ValidationException($validator))
                ->errorBag($this->errorBag)
                ->redirectTo($this->getRedirectUrl());
        }
    }
}
