<?php



namespace App\Http\Requests\Product;



use Feeder\Core\Support\CommercialIdentifier;

use Feeder\Core\Support\YouTubeUrl;

use Feeder\Core\Http\Requests\Concerns\ValidatesProductDescriptions;

use Feeder\Core\Models\Market;

use Feeder\Core\Models\Product;

use Feeder\Core\Models\ProductVariant;

use Feeder\Core\Models\User;

use Illuminate\Foundation\Http\FormRequest;

use Illuminate\Validation\Rule;



class StoreProductRequest extends FormRequest

{

    use ValidatesProductDescriptions;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $originalVariants = [];



    public function authorize(): bool

    {

        return auth()->check();

    }



    protected function prepareForValidation(): void

    {

        $priceLocked = $this->boolean('price_locked');

        $variants = $this->input('variants', []);

        $this->originalVariants = is_array($variants) ? $variants : [];



        $this->prepareProductDescriptionsForValidation($this->resolvedProductMarket());



        if (is_array($variants)) {

            foreach ($variants as $index => $variant) {

                if (! is_array($variant)) {

                    continue;

                }



                $existing = ! empty($variant['id'])

                    ? ProductVariant::query()->find($variant['id'])

                    : null;



                if ($priceLocked) {

                    if ($existing) {

                        $variants[$index]['suggested_price'] = $existing->suggested_price;

                    }

                } else {

                    if ($existing) {

                        $variants[$index]['selling_price'] = $existing->selling_price;

                    } else {

                        $variants[$index]['selling_price'] = 0;

                    }



                    unset($variants[$index]['suggested_price']);

                }

            }

        }



        $warrantyAvailable = $this->boolean('warranty_available');

        $youtubeUrl = trim((string) $this->input('youtube_url', ''));

        $warrantyPeriod = trim((string) $this->input('warranty_period', ''));

        $this->merge([

            'system_visible' => $this->boolean('system_visible'),

            'web_visible' => $this->boolean('web_visible'),

            'price_locked' => $priceLocked,

            'warranty_available' => $warrantyAvailable,

            'youtube_url' => $youtubeUrl !== '' ? $youtubeUrl : null,

            'warranty_period' => $warrantyAvailable && $warrantyPeriod !== ''
                ? $warrantyPeriod
                : null,

            'variants' => is_array($variants) ? $variants : [],

        ]);

    }



    public function rules(): array

    {

        $priceLocked = $this->boolean('price_locked');



        return array_merge([

            'id' => ['prohibited'],

            'name' => ['required', 'string', 'max:255'],

            'category_id' => ['required', 'string', 'exists:product_categories,id'],

            'status' => ['nullable', 'string', Rule::in(['DRAFT', 'ACTIVE', 'INACTIVE'])],

            'save_action' => ['nullable', 'string', Rule::in(['draft', 'publish', 'deactivate', 'activate'])],

            'supplier_id' => ['prohibited'],

            'market_id' => ['prohibited'],

            'system_visible' => ['nullable', 'boolean'],

            'web_visible' => ['nullable', 'boolean'],

            'price_locked' => ['nullable', 'boolean'],

            'youtube_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (! YouTubeUrl::isValid(is_string($value) ? $value : null)) {
                        $fail('Enter a valid YouTube video URL (watch, youtu.be, shorts, or embed).');
                    }
                },
            ],

            'warranty_available' => ['nullable', 'boolean'],

            'warranty_period' => [
                'nullable',
                'required_if:warranty_available,1',
                'required_if:warranty_available,true',
                'string',
                'max:100',
            ],

            'variants' => ['required', 'array', 'min:1'],

            'variants.*.id' => ['nullable', 'integer', 'exists:product_variants,id'],

            'variants.*.name' => ['required', 'string', 'max:255'],

            'variants.*.barcode' => ['nullable', 'string', 'max:6', 'distinct'],

            'variants.*.cost' => ['required', 'numeric', 'min:0'],

            'variants.*.selling_price' => [

                $priceLocked ? 'required' : 'nullable',

                'numeric',

                'min:0',

            ],

            'variants.*.weight' => ['required', 'numeric', 'gt:0'],

            'variants.*.suggested_price' => [

                $priceLocked ? 'nullable' : 'prohibited',

                'numeric',

                'min:0',

            ],

            'variants.*.suggested_price_min' => [

                $priceLocked ? 'prohibited' : 'required',

                'numeric',

                'min:0',

            ],

            'variants.*.suggested_price_max' => [

                $priceLocked ? 'prohibited' : 'required',

                'numeric',

                'min:0',

            ],

            'variants.*.company_commission' => ['nullable', 'numeric', 'min:0'],

            'variants.*.reorder_level' => ['nullable', 'integer', 'min:0'],

            'images' => ['nullable', 'array', 'max:4'],

            'images.*' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],

            'guideline' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],

        ], $this->productDescriptionRules($this->resolvedProductMarket()));

    }



    public function withValidator($validator): void

    {

        $validator->after(function ($validator) {

            $this->assertSubmittedDescriptionsMatchMarket($this->resolvedProductMarket());

            if ($this->boolean('warranty_available')
                && trim((string) $this->input('warranty_period', '')) === ''
            ) {
                $validator->errors()->add(
                    'warranty_period',
                    'Warranty period is required when warranty is available.'
                );
            }

            $priceLocked = $this->boolean('price_locked');



            foreach ($this->originalVariants as $index => $variant) {

                if (! is_array($variant)) {

                    continue;

                }



                $barcode = trim((string) ($variant['barcode'] ?? ''));



                if ($barcode !== '') {
                    $market = $this->resolvedProductMarket();
                    if ($market instanceof Market && $market->market_number !== null
                        && ! CommercialIdentifier::isValidProductBarcodeForMarket($barcode, (int) $market->market_number)) {
                        $validator->errors()->add(
                            "variants.{$index}.barcode",
                            'Barcode must be exactly 6 digits starting with market number '.$market->market_number.'.'
                        );
                    }

                    

                    $query = ProductVariant::query()->where('barcode', $barcode);



                    if (! empty($variant['id'])) {

                        $query->whereKeyNot($variant['id']);

                    }



                    if ($query->exists()) {

                        $validator->errors()->add(

                            "variants.{$index}.barcode",

                            'The barcode has already been taken.'

                        );

                    }

                }



                if ($priceLocked) {

                    if (! empty($variant['id'])) {

                        $existing = ProductVariant::query()->find($variant['id']);



                        // Disabled/omitted suggested_price inputs are not tampering.
                        if (
                            $existing
                            && $this->priceFieldWasSubmitted($variant, 'suggested_price')
                            && $this->submittedPriceWasTampered(
                                $variant['suggested_price'],
                                $existing->suggested_price
                            )
                        ) {

                            $validator->errors()->add(

                                "variants.{$index}.suggested_price",

                                'Suggested price cannot be modified when Price Lock is enabled.'

                            );

                        }

                    }

                } else {

                    $minPrice = $variant['suggested_price_min'] ?? null;

                    $maxPrice = $variant['suggested_price_max'] ?? null;



                    if (

                        $minPrice !== null

                        && $maxPrice !== null

                        && (float) $minPrice > (float) $maxPrice

                    ) {

                        $validator->errors()->add(

                            "variants.{$index}.suggested_price_max",

                            'Suggested maximum price must be greater than or equal to the minimum price.'

                        );

                    }



                    if (! empty($variant['id'])) {

                        $existing = ProductVariant::query()->find($variant['id']);



                        // When Price Lock is off the selling-price input is disabled and
                        // browsers omit it. Omission must preserve the stored price, not
                        // fail validation as a supplier tamper attempt.
                        if (
                            $existing
                            && $this->priceFieldWasSubmitted($variant, 'selling_price')
                            && $this->submittedPriceWasTampered(
                                $variant['selling_price'],
                                $existing->selling_price
                            )
                        ) {

                            $validator->errors()->add(

                                "variants.{$index}.selling_price",

                                'Selling price cannot be modified when Price Lock is disabled.'

                            );

                        }

                    }

                }

            }

        });

    }



    /**
     * @param  array<string, mixed>  $variant
     */
    private function priceFieldWasSubmitted(array $variant, string $field): bool
    {
        if (! array_key_exists($field, $variant)) {
            return false;
        }

        $value = $variant[$field];

        return $value !== null && $value !== '';
    }

    private function submittedPriceWasTampered(mixed $submitted, mixed $stored): bool

    {

        if ($submitted === null && $stored === null) {

            return false;

        }



        if ($submitted === null || $stored === null) {

            return true;

        }



        return (float) $submitted !== (float) $stored;

    }



    public function resolvedProductMarket(): ?Market

    {

        $product = $this->route('product');



        if ($product instanceof Product) {

            $product->loadMissing('market');



            return $product->market;

        }



        /** @var User|null $user */

        $user = $this->user();

        $user?->loadMissing('company.operationMarket');



        return $user?->company?->operationMarket;

    }

    public function messages(): array
    {
        return [
            'images.*.image' => 'Product images must be valid image files.',
            'images.*.mimes' => 'Product images must be JPG, PNG, or WebP files.',
            'images.*.max' => 'Each product image must be 2 MB or smaller.',
        ];
    }

}

