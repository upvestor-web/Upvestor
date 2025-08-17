<?php

namespace App\Http\Controllers\Admin\Listing;

use App\Http\Controllers\Controller;
use App\Models\Language;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;
use App\Models\Aminite;
use App\Models\Listing\ListingContent;
use App\Models\ListingCategory;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

class AminiteController extends Controller
{
    public function index(Request $request)
    {
        $language = Language::query()->where('code', '=', $request->language)->firstOrFail();
        $information['aminites'] = $language->aminiteInfo()->whereNull('category_id')->orderByDesc('id')->get();
        $information['langs'] = Language::all();

        return view('admin.amenitie.index', $information);
    }

    public function store(Request $request)
    {
        $rules = [
            'language_id' => 'required',
            'icon' => 'required',
            'title' => [
                'required',
                Rule::unique('aminites')->where(function ($query) use ($request) {
                    return $query->where('language_id', $request->input('language_id'));
                }),
                'max:255',
            ],
        ];

        $message = [
            'language_id.required' => __('The language field is required.')
        ];

        $validator = Validator::make($request->all(), $rules, $message);

        if ($validator->fails()) {
            return Response::json([
                'errors' => $validator->getMessageBag()
            ], 400);
        }
        Aminite::query()->create($request->except('language'));

        Session::flash('success', __('Aminite stored successfully') . '!');

        return Response::json(['status' => 'success'], 200);
    }

    public function update(Request $request)
    {
        $rules = [
            'title' => [
                'required',
                Rule::unique('aminites')->where(function ($query) use ($request) {
                    return $query->where('language_id', $request->input('language_id'));
                })->ignore($request->id, 'id'),
                'max:255',
            ],
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return Response::json([
                'errors' => $validator->getMessageBag()
            ], 400);
        }

        $aminiteInfo = Aminite::query()->find($request->id);

        $aminiteInfo->update($request->except('language'));

        Session::flash('success', __('Aminite updated successfully') . '!');

        return Response::json(['status' => 'success'], 200);
    }

    public function destroy($id)
    {

        $listing = ListingContent::select('aminities')->get();
        $data = json_decode($listing, true);
        $found = false;

        foreach ($data as $item) {

            $aminities = json_decode($item['aminities']);

            if (in_array($id, $aminities)) {
                $found = true;
                break;
            }
        }
        if ($found) {
            return redirect()->back()->with('warning', __('First delete all the listing of this Amenitie') . '!');
        } else {
            $aminiteInfo = Aminite::query()->find($id);
            $aminiteInfo->delete();
            return redirect()->back()->with('success', __('Aminite deleted successfully') . '!');
        }
    }

    public function bulkDestroy(Request $request)
    {
        $ids = $request['ids'];

        $listing = ListingContent::select('aminities')->get();
        $data = json_decode($listing, true);
        $found = false;
        $errorOccurred = false;

        foreach ($ids as $id) {
            $found = false;

            foreach ($data as $item) {

                $aminities = json_decode($item['aminities']);
                if (in_array($id, $aminities)) {
                    $found = true;
                    break;
                }
            }
            if ($found) {
                $errorOccurred = true;
                break;
            } else {
                $aminiteInfo = Aminite::query()->find($id);
                $aminiteInfo->delete();
            }
        }
        if ($errorOccurred == true) {
            Session::flash('warning', __('First delete all the listing of these Amenities') . '!');
        } else {
            Session::flash('success', __('Selected Informations deleted successfully') . '!');
        }
        return Response::json(['status' => 'success'], 200);
    }


    public function categoryAminitesIndex(Request $request)
    {
        $language = Language::query()->where('code', '=', $request->language)->firstOrFail();
        
        $categoryId = $request->query('category');
        if($categoryId == 'all'){
            $categoryId = null;
        }
        
        $information['aminites'] = Aminite::join('listing_categories', 'aminites.category_id' , 'listing_categories.id')
        ->where('aminites.language_id', $language->id)
        ->whereNotNull('aminites.category_id')
        ->when($categoryId,function($query,$categoryId){
           return $query->where('aminites.category_id','=',$categoryId);
        })
        ->select('aminites.*', 'listing_categories.name as category_name')
        ->get();
        
        $information['language'] = $language;
        $information['langs'] = Language::all();
        $information['categories'] = $language->listingCategory()->orderByDesc('id')->get();

        return view('admin.category_aminities.index', $information);
    }

    public function storeCategoryAminites(Request $request)
    {
        $rules = [
            'language_id' => 'required',
            'category_id' => 'required',
            'icon' => 'required',
            'title' => [
                'required',
                Rule::unique('aminites')->where(function ($query) use ($request) {
                    return $query->where('language_id', $request->input('language_id'))->where('category_id', $request->input('category_id'));
                }),
                'max:255',
            ],
        ];

        $message = [
            'language_id.required' => __('The language field is required.')
        ];

        $validator = Validator::make($request->all(), $rules, $message);

        if ($validator->fails()) {
            return Response::json([
                'errors' => $validator->getMessageBag()
            ], 400);
        }
        
        $requestInputs = $request->except('_token');
        Aminite::create($requestInputs);
        Session::flash('success', __('Aminite By Category stored successfully') . '!');

        return Response::json(['status' => 'success'], 200);
    }

    public function updateCategoryAminites(Request $request)
    {
        $rules = [
            'title' => [
                'required',
                Rule::unique('aminites')->where(function ($query) use ($request) {
                    return $query->where('language_id', $request->input('language_id'))->where('category_id', $request->input('category_id'));
                })->ignore($request->id, 'id'),
                'max:255',
            ],
        ];
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return Response::json([
                'errors' => $validator->getMessageBag()
            ], 400);
        }

        $aminiteInfo = Aminite::query()->find($request->id);
        $aminiteInfo->update($request->except('language'));
        Session::flash('success', __('Category Aminite updated successfully') . '!');

        return Response::json(['status' => 'success'], 200);
    }

    public function deleteCategoryAminites($id)
    {

        $listing = ListingContent::select('aminities')->get();
        $data = json_decode($listing, true);
        $found = false;

        foreach ($data as $item) {

            $aminities = json_decode($item['aminities']);

            if (in_array($id, $aminities)) {
                $found = true;
                break;
            }
        }
        if ($found) {
            return redirect()->back()->with('warning', __('First delete all the listing of this Amenitie') . '!');
        } else {
            $aminiteInfo = Aminite::query()->find($id);
            $aminiteInfo->delete();
            return redirect()->back()->with('success', __('Aminite deleted successfully') . '!');
        }
    }

    public function bulkDeleteCategoryAminites(Request $request)
    {
        $ids = $request['ids'];

        $listing = ListingContent::select('aminities')->get();
        $data = json_decode($listing, true);
        $found = false;
        $errorOccurred = false;

        foreach ($ids as $id) {
            $found = false;

            foreach ($data as $item) {

                $aminities = json_decode($item['aminities']);
                if (in_array($id, $aminities)) {
                    $found = true;
                    break;
                }
            }
            if ($found) {
                $errorOccurred = true;
                break;
            } else {
                $aminiteInfo = Aminite::query()->find($id);
                $aminiteInfo->delete();
            }
        }
        if ($errorOccurred == true) {
            Session::flash('warning', __('First delete all the listing of these Amenities') . '!');
        } else {
            Session::flash('success', __('Selected Informations deleted successfully') . '!');
        }
        return Response::json(['status' => 'success'], 200);
    }
    public function getCategory($id) {
        $categories = ListingCategory::where('language_id', $id)->get();
        return response()->json(['status' => 'success', 'categories' => $categories], 200);
    }
}