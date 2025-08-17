<?php

namespace App\Http\Requests\Listing;

use App\Http\Helpers\VendorPermissionHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use App\Models\Language;
use App\Models\Location\Country;
use App\Models\Location\State;
use App\Rules\ImageMimeTypeRule;

class ListingStoreRequest extends FormRequest
{
    /**
     * Авторизация запроса.
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Правила валидации.
     */
    public function rules(Request $request)
    {
        // === Ветка для гостя (нет vendor_id или он равен 0) ===
        if ($request->vendor_id == null || $request->vendor_id == 0) {
            $video = (bool) $request->video_url;

            $rules = [
                // слайдер обязателен
                'slider_images' => 'required',

                // принимаем любой разумный тип/размер, без жёстких "dimensions"
                'feature_image' => [
                    'required',
                    new ImageMimeTypeRule(),
                    'mimes:jpeg,jpg,png,gif,webp,bmp,svg,tiff',
                    'max:10240', // ~10 МБ
                ],

                // обложка для видео — по наличию video_url
                'video_background_image' => [
                    $video ? 'required' : 'nullable',
                    new ImageMimeTypeRule(),
                    'mimes:jpeg,jpg,png,gif,webp,bmp,svg,tiff',
                    'max:10240', // ~10 МБ
                ],

                // остальные поля формы
                'mail'      => 'required',
                'phone'     => 'required',
                'max_price' => 'nullable|numeric|required_with:min_price|gt:min_price',
                'min_price' => 'nullable|numeric|required_with:max_price|lt:max_price',
                'status'    => 'required',
                'latitude'  => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
            ];

            // Языковые поля
            $languages = Language::all();
            foreach ($languages as $language) {
                $property = $language->code . '_country_id';

                if ($request->$property) {
                    $stateCount = State::where('country_id', $property)->count();
                    $hasState = $stateCount != 0;
                } else {
                    $stateCount = State::where('language_id', $language->id)->count();
                    $hasState = $stateCount != 0;
                }

                $countryCount = Country::where('language_id', $language->id)->count();
                $hasCountry = $countryCount != 0;

                $rules[$language->code . '_title']       = 'required|max:255';
                $rules[$language->code . '_address']     = 'required';
                $rules[$language->code . '_category_id'] = 'required';
                $rules[$language->code . '_state_id']    = $hasState ? 'required' : '';
                $rules[$language->code . '_country_id']  = $hasCountry ? 'required' : '';
                $rules[$language->code . '_city_id']     = 'required';
                $rules[$language->code . '_description'] = 'required|min:15';
                $rules[$language->code . '_aminities']   = 'required';
            }

            return $rules;
        }

        // === Ветка для вендора (vendor_id задан) ===
        $vendorId = $request->vendor_id;
        $video = (bool) $request->video_url;

        $packagePermission = VendorPermissionHelper::packagePermission($vendorId);
        if ($packagePermission == []) {
            // На всякий случай вернём базовый набор, если у пакета нет прав
            return [
                'feature_image' => ['required', new ImageMimeTypeRule()],
                'mail'          => 'required',
                'phone'         => 'required',
                'status'        => 'required',
            ];
        }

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

        $rules = [
            // у вендора слайдер — массив, ограничиваем количеством по пакету
            'slider_images' => 'required|array|max:' . $listingImageLimit,

            // снимаем ограничение dimensions, оставляем типы и размер файла
            'feature_image' => [
                'required',
                new ImageMimeTypeRule(),
                'mimes:jpeg,jpg,png,gif,webp,bmp,svg,tiff',
                'max:10240', // ~10 МБ
            ],

            'video_background_image' => [
                $video ? 'required' : 'nullable',
                new ImageMimeTypeRule(),
                'mimes:jpeg,jpg,png,gif,webp,bmp,svg,tiff',
                'max:10240', // ~10 МБ
            ],

            'mail'      => 'required',
            'phone'     => 'required',
            'max_price' => 'nullable|numeric|required_with:min_price|gt:min_price',
            'min_price' => 'nullable|numeric|required_with:max_price|lt:max_price',
            'status'    => 'required',
            'latitude'  => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];

        // Языковые поля
        $languages = Language::all();
        foreach ($languages as $language) {
            $property = $language->code . '_country_id';

            if ($request->$property) {
                $stateCount = State::where('country_id', $property)->count();
                $hasState = $stateCount != 0;
            } else {
                $stateCount = State::where('language_id', $language->id)->count();
                $hasState = $stateCount != 0;
            }

            $countryCount = Country::where('language_id', $language->id)->count();
            $hasCountry = $countryCount != 0;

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

    /**
     * Сообщения об ошибках.
     */
    public function messages()
    {
        $messageArray = [];

        $languages = Language::all();
        foreach ($languages as $language) {
            $code = $language->code;

            $messageArray[$code . '_title.required']       = __('The title field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_title.max']             = __('The title field cannot contain more than 255 characters for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_address.required']      = __('The address field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_category_id.required']  = __('The category field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_city_id.required']      = __('The city field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_state_id.required']     = __('The state field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_country_id.required']   = __('The Country field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_description.required']  = __('The description field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_description.min']       = __('The description field must have at least 15 characters for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_aminities.required']    = __('The Amenities field is required for') . ' ' . $language->name . ' ' . __('language') . '.';
            $messageArray[$code . '_aminities.max']         = __('Maximum') . ' ' . $this->aminitiesLimit() . ' ' . __('aminities can be added per listing for') . ' ' . $language->name . ' ' . __('language') . '.';
        }

        return $messageArray;
    }

    /**
     * Лимит аминити для сообщений.
     */
    private function aminitiesLimit()
    {
        $vendorId = $this->vendor_id;
        if ($vendorId == 0) {
            return PHP_INT_MAX;
        }
        return packageTotalAminities($vendorId);
        }
}