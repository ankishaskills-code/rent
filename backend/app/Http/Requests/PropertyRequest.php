<?php

namespace App\Http\Requests;

use App\Models\Locality;
use App\Models\PropertyCategory;
use App\Support\ContactMasker;
use App\Support\FurnishingItems;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / update a listing. Drafts may be partial; completeness is enforced on submit.
 * Money is in paise (₹1 = 100).
 */
class PropertyRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';
        $userId = $this->user()->id;
        // No phone numbers, emails or links in listing text: tenants reach owners through chat or the contact unlock.
        $noContact = function ($attr, $value, $fail) {
            if (is_string($value) && ContactMasker::containsContact($value)) {
                $fail('Please don\'t add phone numbers, emails or links here. Tenants contact you through the app.');
            }
        };

        return [
            'category_id' => [$req, 'integer', Rule::exists(PropertyCategory::class, 'id')->whereNotNull('parent_id')->where('is_active', true)],
            'locality_id' => [$req, 'integer', function ($attr, $value, $fail) use ($userId) {
                $ok = Locality::whereKey($value)->whereHas('city', fn ($q) => $q->where('is_active', true))
                    ->where(fn ($q) => $q->where('is_active', true)->orWhere('created_by', $userId))->exists();
                if (! $ok) {
                    $fail('Select a valid locality.');
                }
            }],
            'title' => [$req, 'string', 'min:10', 'max:150', $noContact],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000', $noContact],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:6,38', 'required_with:lng'],   // India bounding box
            'lng' => ['sometimes', 'nullable', 'numeric', 'between:68,98', 'required_with:lat'],
            'rent' => ['sometimes', 'nullable', 'integer', 'between:50000,100000000'],             // ₹500 – ₹10 lakh
            'deposit' => ['sometimes', 'nullable', 'integer', 'between:0,1000000000'],
            'advance_months' => ['sometimes', 'nullable', 'integer', Rule::in(\App\Models\Property::ADVANCE_MONTHS)],   // months of rent in advance
            'maintenance' => ['sometimes', 'nullable', 'integer', 'between:0,10000000'],
            'available_from' => ['sometimes', 'nullable', 'date', 'after_or_equal:today', 'before:+1 year'],
            'furnishing' => ['sometimes', 'nullable', Rule::in(['unfurnished', 'semi', 'full'])],
            // {item_key: count} — ticked items for semi/fully furnished listings (see FurnishingItems)
            'furnishing_items' => ['sometimes', 'nullable', 'array', 'max:'.count(FurnishingItems::ITEMS), function ($attr, $value, $fail) {
                if ($msg = FurnishingItems::error($value)) {
                    $fail($msg);
                }
            }],
            // Items not in the checklist. No phone numbers / links: contact goes through the paid unlock.
            'furnishing_other' => ['sometimes', 'nullable', 'string', 'max:200', $noContact],
            'bedrooms' => ['sometimes', 'nullable', 'integer', 'between:0,20'],
            'bathrooms' => ['sometimes', 'nullable', 'integer', 'between:0,20'],
            'floor' => ['sometimes', 'nullable', 'integer', 'between:-2,100'],
            'total_floors' => ['sometimes', 'nullable', 'integer', 'between:1,100', 'gte:floor'],
            'area_sqft' => ['sometimes', 'nullable', 'integer', 'between:50,100000'],
            'parking' => ['sometimes', 'nullable', Rule::in(['none', 'bike', 'car', 'both'])],
            'water_supply' => ['sometimes', 'nullable', Rule::in(['municipal', 'borewell', 'both', '24x7'])],
            'power_backup' => ['sometimes', 'boolean'],
            'electricity_included' => ['sometimes', 'boolean'],
            'gender_pref' => ['sometimes', Rule::in(['male', 'female', 'any'])],
            'tenant_pref' => ['sometimes', Rule::in(['family', 'bachelor', 'any'])],
            'food_available' => ['sometimes', 'boolean'],
            'rules' => ['sometimes', 'nullable', 'string', 'max:2000', $noContact],
            'contact_pref' => ['sometimes', Rule::in(['chat', 'call', 'whatsapp', 'all'])],
            'amenity_ids' => ['sometimes', 'array', 'max:40'],
            'amenity_ids.*' => ['integer', 'distinct', Rule::exists('amenities', 'id')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'rent.between' => 'Rent must be between ₹500 and ₹10,00,000 (send the value in paise).',
            'lat.between' => 'Location must be within India.',
            'lng.between' => 'Location must be within India.',
        ];
    }
}
