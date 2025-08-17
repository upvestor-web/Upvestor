<?php

namespace App\Http\Requests\Listing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use App\Models\Language;
use App\Models\Location\Country;
use App\Models\Location\State;
use App\Http\Helpers\VendorPermissionHelper;
use App\Rules\ImageMimeTypeRule;

class ListingUpdateRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules(Request $request)
    {
        $vendorId = (int) ($request->vendor_id ?? 0);

        // --- картинки при обновлении НЕ обязательны ---
        $rules = [
            'thumbnail' => [
                'nullable',
                new ImageMimeTypeRule(),
                'mimes:jpeg,jpg,png,gif,webp,bmp,svg,tiff',
                'max:10240', // ~10MB
            ],
            'video_background_image' => [
                'nullable',
                new ImageMimeTypeRule(),
                'mimes:jpeg,jpg,png,gif,webp,bmp,svg,tiff',
                'max:10240', // ~10MB
            ],

            'mail'      => 'required',
            'phone'     => 'required',
            'max_price' => 'nullable|numeric|required_with:min_price|gt:min_price',
            'min_price' => 'nullable|numeric|required_with:max_price|lt:max_price',
            'status'    => 'required',
            'latitude'  => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];

        // --- если есть пакетные ограничения (для вендора) ---
        if ($vendorId > 0) {
            $listingImageLimit      = packageTotalListingImage($vendorId);
            $permissionsJson        = currentPackageFeatures($vendorId);
            $additionalFeatureLimit = packageTotalAdditionalSpecification($vendorId);
            $aminitiesLimit         = packageTotalAminities($vendorId);

            $permissions = [];
            if (!empty($permissionsJson)) {
                $decoded = json_decode($permissionsJson, true);
                if (is_array($decoded)) {
                    $permissions = $decoded;
                }
            }
            $amenitiesEnabled = in_array('Amenities', $permissions, true);

            // если передали новые слайды — ограничим их количество
            $rules['slider_images'] = 'nullable|array|max:' . $listingImageLimit;

            // языковые поля с учётом лимитов
            $languages = Language::all();
            foreach ($languages as $language) {
                $property = $language->code . '_country_id';

                if ($request->$property) {
                    $stateCount = State::where('country_id', $property)->count();
                    $hasState   = $stateCount != 0;
                } else {
                    $stateCount = State::where('language_id', $language->id)->count();
                    $hasState   = $stateCount != 0;
                }

                $countryCount = Country::where('language_id', $language->id)->count();
                $hasCountry   = $countryCount != 0;

                $rules[$language->code . '_title']           = 'required|max:255';
                $rules[$language->code . '_address']         = 'required';
                $rules[$language->code . '_category_id']     = 'required';
                $rules[$language->code . '_city_id']         = 'required';
                $rules[$language->code . '_state_id']        = $hasState ? 'required' : '';
                $rules[$language->code . '_country_id']      = $hasCountry ? 'required' : '';
                $rules[$language->code . '_description']     = 'required|min:15';
                $rules[$language->code . '_aminities']       = $amenitiesEnabled ? ('required|array|max:' . $aminitiesLimit) : '';
                $rules[$language->code . '_feature_heading'] = 'sometimes|array|max:' . $additionalFeatureLimit;
            }

            return $rules;
        }

        // --- для админа/гостя (без пакетов) ---
        $languages = Language::all();
        foreach ($languages as $language) {
            $property = $language->code . '_country_id';

            if ($request->$property) {
                $stateCount = State::where('country_id', $property)->count();
                $hasState   = $stateCount != 0;
            } else {
                $stateCount = State::where('language_id', $language->id)->count();
                $hasState   = $stateCount != 0;
            }

            $countryCount = Country::where('language_id', $language->id)->count();
            $hasCountry   = $countryCount != 0;

            $rules[$language->code . '_title']       = 'required|max:255';
            $rules[$language->code . '_address']     = 'required';
            $rules[$language->code . '_category_id'] = 'required';
            $rules[$language->code . '_city_id']     = 'required';
            $rules[$language->code . '_state_id']    = $hasState ? 'required' : '';
            $rules[$language->code . '_country_id']  = $hasCountry ? 'required' : '';
            $rules[$language->code . '_description'] = 'required|min:15';
            $rules[$language->code . '_aminities']   = 'required';
        }

        return $rules;
    }
}