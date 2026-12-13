<?php

namespace App\Http\Requests\Interactions;

use App\Enums\TypeReaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['type' => ['required', Rule::enum(TypeReaction::class)]];
    }

    public function type(): TypeReaction
    {
        return TypeReaction::from($this->string('type')->toString());
    }
}
